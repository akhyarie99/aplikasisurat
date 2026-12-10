<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApprovalStep;
use App\Models\Correspondence;
use App\Models\FollowUp;
use App\Models\LetterTemplate;
use App\Models\MagicLink;
use App\Models\User;
use App\Services\AgendaNumberService;
use App\Services\AuditService;
use App\Services\CorrespondenceVisibilityService;
use App\Services\MagicLinkService;
use App\Services\NotificationService;
use App\Services\OutgoingPdfService;
use App\Services\SignedUrlService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class OutgoingLetterController extends Controller
{
    public function __construct(
        protected OutgoingPdfService $pdfService,
        protected AgendaNumberService $agendaNumbers,
        protected SignedUrlService $signedUrls,
        protected MagicLinkService $magicLinks,
        protected NotificationService $notifications,
        protected CorrespondenceVisibilityService $visibility
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = Correspondence::where('type', Correspondence::TYPE_OUTGOING)
            ->with([
                'contact:id,name,organization,phone,email',
                'creator:id,name,role',
                'parentLetter:id,agenda_number,subject',
                'approvalSteps.approver:id,name,role',
                'followUps.user:id,name',
            ])
            ->orderByDesc('id');

        if ($user->isUnitUser()) {
            $query->where(function ($q) use ($user) {
                $q->where('created_by', $user->id)
                    ->orWhereHas('approvalSteps', fn ($a) => $a->where('approver_id', $user->id));
                if ($user->unit_id) {
                    $q->orWhere(function ($u) use ($user) {
                        $u->where('priority', '!=', Correspondence::PRIORITY_RAHASIA)
                            ->whereHas('creator', fn ($c) => $c->where('unit_id', $user->unit_id));
                    });
                }
            });
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('letter_number', 'like', "%{$search}%")
                    ->orWhere('agenda_number', 'like', "%{$search}%")
                    ->orWhere('subject', 'like', "%{$search}%");
            });
        }

        return response()->json($query->paginate((int) $request->query('per_page', 15)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'letter_number' => ['nullable', 'string', 'max:150'],
            'summary' => ['nullable', 'string'],
            'body_content' => ['nullable', 'string'],
            'body_is_html' => ['nullable', 'boolean'],
            'template_id' => ['nullable', 'exists:letter_templates,id'],
            'attachment_note' => ['nullable', 'string', 'max:150'],
            'letter_date' => ['nullable', 'date'],
            'classification_code' => ['nullable', 'string', 'max:50'],
            'priority' => ['required', Rule::in(Correspondence::PRIORITIES)],
            'contact_id' => ['nullable', 'exists:contacts,id'],
            'parent_letter_id' => ['nullable', 'exists:correspondences,id'],
            'approval_steps' => ['nullable', 'array'],
            'approval_steps.*.step_name' => ['required', 'string'],
            'approval_steps.*.approver_id' => ['required', 'exists:users,id'],
            'submit_for_approval' => ['boolean'],
            'show_header' => ['nullable', 'boolean'],
            'show_footer' => ['nullable', 'boolean'],
            'send_wa_notification' => ['nullable', 'boolean'],
            'file' => ['nullable', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:15360'],
        ]);

        $manualLetterNo = trim((string) ($data['letter_number'] ?? ''));
        if (! empty($data['submit_for_approval']) && $this->agendaNumbers->getMode('outgoing') === 'manual' && $manualLetterNo === '') {
            return response()->json([
                'message' => 'Mode penomoran surat keluar diset Manual. Silakan isi Nomor Surat sesuai file/arsip offline terlebih dahulu.',
                'errors' => ['letter_number' => ['Nomor surat wajib diisi pada mode penomoran Manual.']],
            ], 422);
        }

        $letter = DB::transaction(function () use ($data, $request, $manualLetterNo) {
            $template = ! empty($data['template_id']) ? LetterTemplate::find($data['template_id']) : null;
            $uploadedPath = null;
            if ($request->hasFile('file')) {
                $disk = config('correspondence.storage_disk', 'private');
                $ext = $request->file('file')->getClientOriginalExtension() ?: 'pdf';
                $uploadedPath = $request->file('file')->storeAs(
                    'outgoing/' . now()->format('Y/m'),
                    'uploaded-' . Str::random(10) . '.' . $ext,
                    $disk
                );
            }

            $letter = Correspondence::create([
                'type' => Correspondence::TYPE_OUTGOING,
                'letter_number' => $manualLetterNo !== '' ? $manualLetterNo : null,
                'subject' => $data['subject'],
                'summary' => $data['summary'] ?? null,
                'body_content' => $data['body_content'] ?? null,
                'template_id' => $uploadedPath ? null : $template?->id,
                'show_header' => $request->has('show_header') ? $request->boolean('show_header') : null,
                'show_footer' => $request->has('show_footer') ? $request->boolean('show_footer') : null,
                'letter_date' => $data['letter_date'] ?? now()->toDateString(),
                'classification_code' => $data['classification_code'] ?? null,
                'priority' => $data['priority'],
                'status' => Correspondence::STATUS_DRAFT,
                'contact_id' => $data['contact_id'] ?? null,
                'parent_letter_id' => $data['parent_letter_id'] ?? null,
                'file_path' => $uploadedPath,
                'created_by' => $request->user()->id,
            ]);

            $sendWa = $request->has('send_wa_notification')
                ? $request->boolean('send_wa_notification')
                : true;
            $letter->setWaNotificationEnabled($sendWa);

            if (! $uploadedPath) {
                $letter->load('contact', 'template');
                $renderedHtml = $this->pdfService->renderBodyHtml(
                    $letter,
                    $template,
                    $data['body_content'] ?? $data['summary'] ?? '',
                    [
                        'show_header' => $request->has('show_header') ? $request->boolean('show_header') : null,
                        'show_footer' => $request->has('show_footer') ? $request->boolean('show_footer') : null,
                        'content_is_html' => $request->boolean('body_is_html'),
                        'lampiran' => $data['attachment_note'] ?? '-',
                    ]
                );
                $letter->update(['body_html' => $renderedHtml]);
            }

            $steps = $data['approval_steps'] ?? $this->defaultApprovalSteps();
            foreach (array_values($steps) as $idx => $step) {
                ApprovalStep::create([
                    'correspondence_id' => $letter->id,
                    'step_order' => $idx + 1,
                    'step_name' => $step['step_name'],
                    'approver_id' => $step['approver_id'],
                    'status' => ApprovalStep::STATUS_PENDING,
                ]);
            }

            if (! $uploadedPath) {
                $this->pdfService->generatePdf($letter, false);
            }

            AuditService::log('outgoing.created_draft', $letter, null, [
                'subject' => $letter->subject,
                'has_uploaded_file' => (bool) $uploadedPath,
            ]);

            return $letter;
        });

        if (! empty($data['submit_for_approval'])) {
            return $this->startApprovalWorkflow($letter->fresh());
        }

        return response()->json([
            'data' => $letter->fresh(['contact', 'approvalSteps.approver', 'parentLetter']),
        ], 201);
    }

    public function show(Request $request, Correspondence $correspondence): JsonResponse
    {
        abort_if($correspondence->type !== Correspondence::TYPE_OUTGOING, 404);

        if (! $this->visibility->canViewLetter($request->user(), $correspondence)) {
            return response()->json(['message' => 'Anda tidak berwenang melihat surat keluar ini.'], 403);
        }

        return response()->json([
            'data' => $correspondence->load([
                'contact',
                'creator:id,name,role',
                'parentLetter:id,agenda_number,subject',
                'approvalSteps.approver:id,name,role',
                'followUps.user:id,name',
            ]),
        ]);
    }

    public function update(Request $request, Correspondence $correspondence): JsonResponse
    {
        abort_if($correspondence->type !== Correspondence::TYPE_OUTGOING, 404);

        if (! $this->canManageOutgoing($request->user(), $correspondence)) {
            return response()->json(['message' => 'Anda tidak berwenang mengubah surat keluar ini.'], 403);
        }

        $isFinalLocked = in_array($correspondence->status, [
            Correspondence::STATUS_APPROVED,
            Correspondence::STATUS_SENT,
            Correspondence::STATUS_ARCHIVED,
        ], true);

        if ($isFinalLocked && ! $request->user()->isSuperAdmin()) {
            return response()->json([
                'message' => 'Surat keluar yang sudah disetujui final / terkirim tidak dapat diedit. Hubungi Super Admin atau buat surat ralat baru.',
            ], 422);
        }

        $data = $request->validate([
            'subject' => ['sometimes', 'required', 'string', 'max:255'],
            'letter_number' => ['nullable', 'string', 'max:150'],
            'summary' => ['nullable', 'string'],
            'body_content' => ['nullable', 'string'],
            'body_is_html' => ['nullable', 'boolean'],
            'template_id' => ['nullable', 'exists:letter_templates,id'],
            'attachment_note' => ['nullable', 'string', 'max:150'],
            'letter_date' => ['nullable', 'date'],
            'classification_code' => ['nullable', 'string', 'max:50'],
            'priority' => ['sometimes', 'required', Rule::in(Correspondence::PRIORITIES)],
            'contact_id' => ['nullable', 'exists:contacts,id'],
            'parent_letter_id' => ['nullable', 'exists:correspondences,id'],
            'submit_for_approval' => ['boolean'],
            'show_header' => ['nullable', 'boolean'],
            'show_footer' => ['nullable', 'boolean'],
            'send_wa_notification' => ['nullable', 'boolean'],
            'file' => ['nullable', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:15360'],
        ]);

        $old = $correspondence->toArray();

        DB::transaction(function () use ($correspondence, $data, $request) {
            $disk = config('correspondence.storage_disk', 'private');
            $uploadedPath = $correspondence->file_path;
            $hasNewUpload = $request->hasFile('file');

            if ($hasNewUpload) {
                if ($correspondence->file_path) {
                    Storage::disk($disk)->delete($correspondence->file_path);
                }
                $ext = $request->file('file')->getClientOriginalExtension() ?: 'pdf';
                $uploadedPath = $request->file('file')->storeAs(
                    'outgoing/' . now()->format('Y/m'),
                    'uploaded-' . Str::random(10) . '.' . $ext,
                    $disk
                );
            }

            $templateId = $hasNewUpload
                ? null
                : (array_key_exists('template_id', $data) ? $data['template_id'] : $correspondence->template_id);

            $showHeader = $request->has('show_header') ? $request->boolean('show_header') : $correspondence->show_header;
            $showFooter = $request->has('show_footer') ? $request->boolean('show_footer') : $correspondence->show_footer;
            $bodyContent = array_key_exists('body_content', $data) ? $data['body_content'] : $correspondence->body_content;

            $nextLetterNo = array_key_exists('letter_number', $data)
                ? (trim((string) $data['letter_number']) !== '' ? trim((string) $data['letter_number']) : null)
                : $correspondence->letter_number;

            $correspondence->update([
                'subject' => $data['subject'] ?? $correspondence->subject,
                'letter_number' => $nextLetterNo,
                'summary' => array_key_exists('summary', $data) ? $data['summary'] : $correspondence->summary,
                'body_content' => $bodyContent,
                'template_id' => $templateId,
                'show_header' => $showHeader,
                'show_footer' => $showFooter,
                'letter_date' => $data['letter_date'] ?? $correspondence->letter_date,
                'classification_code' => array_key_exists('classification_code', $data) ? $data['classification_code'] : $correspondence->classification_code,
                'priority' => $data['priority'] ?? $correspondence->priority,
                'contact_id' => array_key_exists('contact_id', $data) ? $data['contact_id'] : $correspondence->contact_id,
                'parent_letter_id' => array_key_exists('parent_letter_id', $data) ? $data['parent_letter_id'] : $correspondence->parent_letter_id,
                'file_path' => $uploadedPath,
            ]);

            if ($request->has('send_wa_notification')) {
                $correspondence->setWaNotificationEnabled($request->boolean('send_wa_notification'));
            }

            if (! $hasNewUpload && ! str_contains((string) $uploadedPath, '/uploaded-')) {
                $correspondence->load('contact', 'template');
                $template = $templateId ? LetterTemplate::find($templateId) : null;
                $rawContent = $bodyContent ?? $correspondence->summary ?? '';
                $renderedHtml = $this->pdfService->renderBodyHtml(
                    $correspondence,
                    $template,
                    $rawContent,
                    [
                        'show_header' => $showHeader,
                        'show_footer' => $showFooter,
                        'content_is_html' => $request->has('body_is_html')
                            ? $request->boolean('body_is_html')
                            : str_contains((string) $rawContent, '<'),
                        'lampiran' => $request->input('attachment_note', '-'),
                    ]
                );
                $correspondence->update(['body_html' => $renderedHtml]);
                $this->pdfService->generatePdf($correspondence->fresh(), (bool) $correspondence->verification_token);
            }
        });

        AuditService::log('outgoing.updated', $correspondence, $old, $correspondence->fresh()->toArray());

        if (! empty($data['submit_for_approval'])) {
            return $this->startApprovalWorkflow($correspondence->fresh());
        }

        return response()->json([
            'message' => 'Surat keluar berhasil diperbarui.',
            'data' => $correspondence->fresh(['contact', 'approvalSteps.approver', 'parentLetter']),
        ]);
    }

    public function destroy(Request $request, Correspondence $correspondence): JsonResponse
    {
        abort_if($correspondence->type !== Correspondence::TYPE_OUTGOING, 404);

        if (! $this->canManageOutgoing($request->user(), $correspondence)) {
            return response()->json(['message' => 'Anda tidak berwenang menghapus surat keluar ini.'], 403);
        }

        $isFinalLocked = in_array($correspondence->status, [
            Correspondence::STATUS_APPROVED,
            Correspondence::STATUS_SENT,
            Correspondence::STATUS_ARCHIVED,
        ], true);

        if ($isFinalLocked && ! $request->user()->isSuperAdmin()) {
            return response()->json([
                'message' => 'Surat keluar yang sudah disetujui final / memiliki nomor resmi tidak dapat dihapus.',
            ], 422);
        }

        $old = $correspondence->toArray();
        $disk = config('correspondence.storage_disk', 'private');
        if ($correspondence->file_path) {
            Storage::disk($disk)->delete($correspondence->file_path);
        }

        AuditService::log('outgoing.deleted', $correspondence, $old, null);
        $correspondence->setWaNotificationEnabled(true);
        $correspondence->delete();

        return response()->json([
            'message' => 'Surat keluar berhasil dihapus.',
        ]);
    }

    public function submitApproval(Request $request, Correspondence $correspondence): JsonResponse
    {
        abort_if($correspondence->type !== Correspondence::TYPE_OUTGOING, 404);

        if (! $this->canManageOutgoing($request->user(), $correspondence)) {
            return response()->json(['message' => 'Anda tidak berwenang mengajukan surat keluar ini.'], 403);
        }

        return $this->startApprovalWorkflow($correspondence);
    }

    public function uploadFile(Request $request, Correspondence $correspondence): JsonResponse
    {
        abort_if($correspondence->type !== Correspondence::TYPE_OUTGOING, 404);

        if (! $this->canManageOutgoing($request->user(), $correspondence)) {
            return response()->json(['message' => 'Anda tidak berwenang mengubah file surat keluar ini.'], 403);
        }

        $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:15360'],
        ]);

        $disk = config('correspondence.storage_disk', 'private');
        if ($correspondence->file_path) {
            Storage::disk($disk)->delete($correspondence->file_path);
        }

        $ext = $request->file('file')->getClientOriginalExtension() ?: 'pdf';
        $path = $request->file('file')->storeAs(
            'outgoing/' . now()->format('Y/m'),
            'uploaded-' . Str::random(10) . '.' . $ext,
            $disk
        );

        $correspondence->update(['file_path' => $path]);
        AuditService::log('outgoing.uploaded_signed_file', $correspondence, null, ['file_path' => $path]);

        return response()->json([
            'message' => 'Dokumen surat keluar (Word/PDF/Scan TTD) berhasil diunggah.',
            'data' => $correspondence->fresh(['contact', 'approvalSteps.approver', 'parentLetter']),
        ]);
    }

    public function approve(Request $request, Correspondence $correspondence): JsonResponse
    {
        abort_if($correspondence->type !== Correspondence::TYPE_OUTGOING, 404);

        $user = $request->user();
        $data = $request->validate(['notes' => ['nullable', 'string']]);

        $currentStep = $correspondence->approvalSteps()
            ->where('status', ApprovalStep::STATUS_PENDING)
            ->orderBy('step_order')
            ->first();

        if (! $currentStep) {
            return response()->json(['message' => 'Tidak ada langkah persetujuan yang menunggu.'], 422);
        }

        // PRD Sec 2: Sekretaris cannot sign/approve outgoing letter on behalf of Pimpinan
        $nextRemaining = $correspondence->approvalSteps()
            ->where('status', ApprovalStep::STATUS_PENDING)
            ->where('step_order', '>', $currentStep->step_order)
            ->count();
        $isFinalStep = $nextRemaining === 0;

        if ($isFinalStep && $user->isSekretaris()) {
            return response()->json(['message' => 'Sekretaris tidak berwenang menandatangani/menyetujui akhir surat keluar atas nama Pimpinan.'], 403);
        }

        if ($currentStep->approver_id !== $user->id && ! $user->isSuperAdmin()) {
            return response()->json(['message' => 'Anda bukan approver pada tahap ini.'], 403);
        }

        $currentStep->update([
            'status' => ApprovalStep::STATUS_APPROVED,
            'notes' => $data['notes'] ?? null,
            'acted_at' => now(),
        ]);

        AuditService::log('outgoing.step_approved', $correspondence, null, [
            'step_order' => $currentStep->step_order,
            'step_name' => $currentStep->step_name,
        ]);

        $nextStep = $correspondence->approvalSteps()
            ->where('status', ApprovalStep::STATUS_PENDING)
            ->orderBy('step_order')
            ->first();

        if ($nextStep) {
            $nextStatus = match (true) {
                str_contains(strtolower($nextStep->step_name), 'paraf') => Correspondence::STATUS_PARAF_TU,
                str_contains(strtolower($nextStep->step_name), 'tanda tangan') || str_contains(strtolower($nextStep->step_name), 'pimpinan') => Correspondence::STATUS_SIGN_PIMPINAN,
                default => Correspondence::STATUS_REVIEW_ATASAN,
            };

            $correspondence->update(['status' => $nextStatus]);
            $this->notifyApprover($correspondence, $nextStep);
        } else {
            if ($this->agendaNumbers->getMode('outgoing') === 'manual' && trim((string) $correspondence->letter_number) === '') {
                return response()->json([
                    'message' => 'Mode penomoran surat keluar diset Manual. Harap isi Nomor Surat terlebih dahulu sebelum persetujuan akhir.',
                    'errors' => ['letter_number' => ['Nomor surat wajib diisi pada mode Manual.']],
                ], 422);
            }

            // Final approval: lock and issue official letter number + verification QR + final PDF
            $officialNumber = trim((string) $correspondence->letter_number) !== ''
                ? trim((string) $correspondence->letter_number)
                : $this->agendaNumbers->nextOutgoingNumber();
            $token = $correspondence->verification_token ?: (string) Str::uuid();

            $correspondence->load('contact', 'template');
            $finalHtml = str_replace(
                '[DRAFT — NOMOR TERKUNCI SAAT APPROVED]',
                e($officialNumber),
                (string) $correspondence->body_html
            );

            $correspondence->update([
                'agenda_number' => $officialNumber,
                'letter_number' => $officialNumber,
                'verification_token' => $token,
                'body_html' => $finalHtml,
                'status' => Correspondence::STATUS_APPROVED,
            ]);

            // Preserve externally uploaded Word/PDF/scanned signed document if present
            if (! str_contains((string) $correspondence->file_path, '/uploaded-')) {
                $this->pdfService->generatePdf($correspondence->fresh(), true);
            }

            AuditService::log('outgoing.final_approved', $correspondence, null, [
                'letter_number' => $officialNumber,
                'verification_token' => $token,
            ]);
        }

        return response()->json([
            'message' => $nextStep ? 'Persetujuan tahap dicatat, diteruskan ke tahap berikutnya.' : 'Surat keluar disetujui final & QR verifikasi diterbitkan.',
            'data' => $correspondence->fresh(['contact', 'approvalSteps.approver', 'parentLetter']),
        ]);
    }

    public function reject(Request $request, Correspondence $correspondence): JsonResponse
    {
        abort_if($correspondence->type !== Correspondence::TYPE_OUTGOING, 404);

        $data = $request->validate(['notes' => ['required', 'string']]);
        $user = $request->user();

        $currentStep = $correspondence->approvalSteps()
            ->where('status', ApprovalStep::STATUS_PENDING)
            ->orderBy('step_order')
            ->first();

        if ($currentStep) {
            if ($currentStep->approver_id !== $user->id && ! $user->isSuperAdmin()) {
                return response()->json(['message' => 'Anda bukan approver pada tahap ini.'], 403);
            }
            $currentStep->update([
                'status' => ApprovalStep::STATUS_REJECTED,
                'notes' => $data['notes'],
                'acted_at' => now(),
            ]);
        }

        $correspondence->update(['status' => Correspondence::STATUS_REJECTED]);
        AuditService::log('outgoing.rejected', $correspondence, null, ['notes' => $data['notes']]);

        return response()->json([
            'message' => 'Surat dikembalikan untuk revisi.',
            'data' => $correspondence->fresh(['approvalSteps.approver']),
        ]);
    }

    public function sendExternal(Request $request, Correspondence $correspondence): JsonResponse
    {
        abort_if($correspondence->type !== Correspondence::TYPE_OUTGOING, 404);

        if (! in_array($correspondence->status, [Correspondence::STATUS_APPROVED, Correspondence::STATUS_SENT], true)) {
            return response()->json(['message' => 'Nomor surat belum diterbitkan. Surat harus berstatus Approved sebelum dikirim ke pihak eksternal.'], 422);
        }

        $contact = $correspondence->contact;
        if (! $contact) {
            return response()->json(['message' => 'Kontak penerima eksternal belum dipilih.'], 422);
        }

        $signedUrl = $this->signedUrls->forCorrespondence($correspondence, 15);
        $filename = str_replace('/', '-', (string) $correspondence->letter_number) . '.pdf';

        $brandName = \App\Services\NotificationService::brandName();
        $contactGreeting = trim($contact->name . ($contact->organization ? " ({$contact->organization})" : ''));

        if ($contact->phone && ! $correspondence->isConfidential() && $correspondence->send_wa_notification) {
            $this->notifications->queueWa(
                $contact->phone,
                'outgoing.external_distribution',
                'document',
                [
                    'url' => $signedUrl,
                    'filename' => $filename,
                    'mimetype' => 'application/pdf',
                    'caption' => "Yth. {$contactGreeting},\n\nTerlampir kami sampaikan Surat Resmi No. {$correspondence->letter_number} perihal \"{$correspondence->subject}\".\n\nHormat kami,\n{$brandName}",
                ],
                $correspondence->id,
                "wa:ext_dist:{$correspondence->id}:{$contact->id}"
            );
        }

        if ($contact->email) {
            $this->notifications->queueEmail(
                $contact->email,
                'outgoing.external_distribution.email',
                "Surat Resmi {$correspondence->letter_number} — {$correspondence->subject}",
                "Yth. {$contactGreeting},\n\nTerlampir kami sampaikan surat resmi nomor {$correspondence->letter_number} perihal \"{$correspondence->subject}\" dari {$brandName}.\n\nTerima kasih atas perhatian dan kerja samanya.",
                $correspondence->id,
                "email:ext_dist:{$correspondence->id}:{$contact->id}",
                rtrim((string) config('app.url'), '/') . '/verify/' . $correspondence->verification_token,
                'Verifikasi Keaslian Dokumen',
                $correspondence->isConfidential() ? null : $correspondence->file_path,
                $filename
            );
        }

        $correspondence->update(['status' => Correspondence::STATUS_SENT]);

        FollowUp::create([
            'correspondence_id' => $correspondence->id,
            'user_id' => $request->user()->id,
            'action_note' => "Surat keluar resmi ({$correspondence->letter_number}) didistribusikan ke {$contact->name}.",
            'progress_percent' => 100,
            'source' => FollowUp::SOURCE_WEB,
            'created_at' => now(),
        ]);

        AuditService::log('outgoing.sent_external', $correspondence, null, ['contact_id' => $contact->id]);

        return response()->json([
            'message' => 'Surat resmi berhasil didistribusikan ke kontak eksternal.',
            'data' => $correspondence->fresh(),
        ]);
    }

    public function signedUrl(Request $request, Correspondence $correspondence): JsonResponse
    {
        if (! $correspondence->file_path) {
            return response()->json(['message' => 'PDF surat keluar belum tersedia.'], 404);
        }

        if (! $this->visibility->canAccessAttachment($request->user(), $correspondence)) {
            return response()->json(['message' => 'Akses dokumen ditolak oleh kebijakan privasi/RBAC.'], 403);
        }

        return response()->json([
            'url' => $this->signedUrls->forCorrespondence($correspondence, 15),
        ]);
    }

    protected function canManageOutgoing(User $user, Correspondence $correspondence): bool
    {
        return $user->hasRole([User::ROLE_SUPER_ADMIN, User::ROLE_TU, User::ROLE_SEKRETARIS, User::ROLE_PIMPINAN])
            || $correspondence->created_by === $user->id;
    }

    public function verifyQr(string $token): JsonResponse
    {
        $letter = Correspondence::with(['contact:id,name,organization', 'approvalSteps.approver:id,name,role'])
            ->where('type', Correspondence::TYPE_OUTGOING)
            ->where('verification_token', $token)
            ->first();

        if (! $letter) {
            return response()->json(['valid' => false, 'message' => 'Dokumen tidak ditemukan atau QR tidak valid.'], 404);
        }

        return response()->json([
            'valid' => true,
            'data' => [
                'letter_number' => $letter->letter_number,
                'subject' => $letter->subject,
                'letter_date' => $letter->letter_date?->toDateString(),
                'recipient' => $letter->contact?->organization ?: $letter->contact?->name,
                'status' => $letter->status,
                'approvals' => $letter->approvalSteps->map(fn ($s) => [
                    'step_name' => $s->step_name,
                    'approver' => $s->approver?->name,
                    'status' => $s->status,
                    'acted_at' => $s->acted_at?->toIso8601String(),
                ]),
            ],
        ]);
    }

    protected function startApprovalWorkflow(Correspondence $correspondence): JsonResponse
    {
        if ($this->agendaNumbers->getMode('outgoing') === 'manual' && trim((string) $correspondence->letter_number) === '') {
            return response()->json([
                'message' => 'Mode penomoran surat keluar diset Manual. Silakan isi Nomor Surat terlebih dahulu sebelum mengajukan approval.',
                'errors' => ['letter_number' => ['Nomor surat wajib diisi pada mode Manual.']],
            ], 422);
        }

        // Reset rejected steps to pending if re-submitting after revision
        $correspondence->approvalSteps()->where('status', ApprovalStep::STATUS_REJECTED)->update([
            'status' => ApprovalStep::STATUS_PENDING,
            'acted_at' => null,
        ]);

        $firstPending = $correspondence->approvalSteps()
            ->where('status', ApprovalStep::STATUS_PENDING)
            ->orderBy('step_order')
            ->first();

        if (! $firstPending) {
            return response()->json(['message' => 'Tidak ada langkah approval.'], 422);
        }

        $correspondence->update(['status' => Correspondence::STATUS_REVIEW_ATASAN]);
        $this->notifyApprover($correspondence, $firstPending);

        return response()->json([
            'message' => 'Surat keluar diajukan untuk approval berjenjang.',
            'data' => $correspondence->fresh(['contact', 'approvalSteps.approver', 'parentLetter']),
        ]);
    }

    protected function notifyApprover(Correspondence $letter, ApprovalStep $step): void
    {
        $approver = User::find($step->approver_id);
        if (! $approver) {
            return;
        }

        $magicUrl = $this->magicLinks->createFor($approver, $letter, MagicLink::PURPOSE_APPROVAL);
        $approverGreeting = trim($approver->name . ($approver->position ? " ({$approver->position})" : ''));
        $brandFooter = \App\Services\NotificationService::messageFooter();
        $body = "*PERMINTAAN PERSETUJUAN SURAT KELUAR*\n\n"
            . "Yth. {$approverGreeting},\n\n"
            . "Terdapat draf surat keluar yang memerlukan peninjauan dan persetujuan Bapak/Ibu:\n\n"
            . "• *Tahap Approval:* {$step->step_name}\n"
            . "• *Perihal:* {$letter->subject}\n\n"
            . "*Tautan Peninjauan & Persetujuan:*\n{$magicUrl}";

        if ($approver->phone && $letter->send_wa_notification) {
            if (! $letter->isConfidential() && $letter->file_path) {
                $this->notifications->queueWa(
                    $approver->phone,
                    'outgoing.approval_document',
                    'document',
                    [
                        'url' => $this->signedUrls->forCorrespondence($letter, 15),
                        'filename' => "draft-surat-{$letter->id}.pdf",
                        'mimetype' => 'application/pdf',
                        'caption' => "Draf Surat Keluar — {$letter->subject}",
                    ],
                    $letter->id
                );
            }

            $this->notifications->queueWa(
                $approver->phone,
                'outgoing.approval_request',
                'buttons',
                [
                    'body' => $body,
                    'footer' => $brandFooter,
                    'buttons' => [
                        ['id' => "appr_open_{$letter->id}", 'text' => 'Buka & Setujui'],
                    ],
                ],
                $letter->id
            );
        }

        if ($approver->email) {
            $this->notifications->queueEmail(
                $approver->email,
                'outgoing.approval_email',
                "Permintaan Persetujuan ({$step->step_name}) — {$letter->subject}",
                $body,
                $letter->id,
                null,
                $magicUrl,
                'Review & Setujui Surat',
                $letter->isConfidential() ? null : $letter->file_path,
                "draft-surat-{$letter->id}.pdf"
            );
        }
    }

    protected function defaultApprovalSteps(): array
    {
        $tu = User::where('role', User::ROLE_TU)->where('is_active', true)->first();
        $sek = User::where('role', User::ROLE_SEKRETARIS)->where('is_active', true)->first();
        $pimpinan = User::where('role', User::ROLE_PIMPINAN)->where('is_active', true)->first();

        $steps = [];
        if ($sek) {
            $steps[] = ['step_name' => 'Review Sekretaris', 'approver_id' => $sek->id];
        }
        if ($tu) {
            $steps[] = ['step_name' => 'Paraf Tata Usaha', 'approver_id' => $tu->id];
        }
        if ($pimpinan) {
            $steps[] = ['step_name' => 'Tanda Tangan Pimpinan', 'approver_id' => $pimpinan->id];
        }

        return $steps;
    }
}
