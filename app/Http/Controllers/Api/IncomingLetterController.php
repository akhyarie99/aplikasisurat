<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Correspondence;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AgendaNumberService;
use App\Services\AuditService;
use App\Services\CorrespondenceVisibilityService;
use App\Services\SignedUrlService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class IncomingLetterController extends Controller
{
    public function __construct(
        protected CorrespondenceVisibilityService $visibility,
        protected AgendaNumberService $agendaNumbers,
        protected SignedUrlService $signedUrls
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $mode = $request->query('mode');

        $query = Correspondence::query()
            ->where('type', Correspondence::TYPE_INCOMING)
            ->with([
                'contact:id,name,organization,phone,email',
                'targetLeader:id,name,email,role',
                'creator:id,name,role',
                'watcherUnits:id,name,code',
                'dispositions.toUnit:id,name,code',
                'dispositions.toUser:id,name',
            ])
            ->orderByDesc('id');

        if ($user->isUnitUser() || $mode === 'watching') {
            $query->where('status', '!=', Correspondence::STATUS_DRAFT);

            $query->where(function ($q) use ($user) {
                if ($user->isUnitUser()) {
                    // Confidential letters are hidden until a disposition directly targets the user/unit
                    $q->where(function ($normal) use ($user) {
                        $normal->where('priority', '!=', Correspondence::PRIORITY_RAHASIA)
                            ->where(function ($rel) use ($user) {
                                if ($user->unit_id) {
                                    $rel->whereHas('watchers', fn ($w) => $w->where('unit_id', $user->unit_id))
                                        ->orWhereHas('dispositions', fn ($d) => $d->where('to_unit_id', $user->unit_id));
                                }
                                $rel->orWhereHas('dispositions', fn ($d) => $d->where('to_user_id', $user->id));
                            });
                    })->orWhere(function ($secret) use ($user) {
                        $secret->where('priority', Correspondence::PRIORITY_RAHASIA)
                            ->whereHas('dispositions', function ($d) use ($user) {
                                $d->where('to_user_id', $user->id);
                                if ($user->unit_id) {
                                    $d->orWhere('to_unit_id', $user->unit_id);
                                }
                            });
                    });
                } elseif ($unitId = $request->query('unit_id')) {
                    $q->whereHas('watchers', fn ($w) => $w->where('unit_id', $unitId))
                        ->orWhereHas('dispositions', fn ($d) => $d->where('to_unit_id', $unitId));
                }
            });
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($priority = $request->query('priority')) {
            $query->where('priority', $priority);
        }

        if ($unitId = $request->query('unit_id')) {
            $query->where(function ($q) use ($unitId) {
                $q->whereHas('watchers', fn ($w) => $w->where('unit_id', $unitId))
                    ->orWhereHas('dispositions', fn ($d) => $d->where('to_unit_id', $unitId));
            });
        }

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('agenda_number', 'like', "%{$search}%")
                    ->orWhere('letter_number', 'like', "%{$search}%")
                    ->orWhere('subject', 'like', "%{$search}%")
                    ->orWhere('summary', 'like', "%{$search}%")
                    ->orWhereHas('contact', fn ($c) => $c->where('name', 'like', "%{$search}%")->orWhere('organization', 'like', "%{$search}%"));
            });
        }

        return response()->json($query->paginate((int) $request->query('per_page', 15)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validatePayload($request, true);

        $filePath = null;
        if ($request->hasFile('file')) {
            $disk = config('correspondence.storage_disk', 'private');
            $filePath = $request->file('file')->store('incoming/' . now()->format('Y/m'), $disk);
        }

        $correspondence = Correspondence::create([
            'type' => Correspondence::TYPE_INCOMING,
            'agenda_number' => isset($data['agenda_number']) && trim((string) $data['agenda_number']) !== '' ? trim((string) $data['agenda_number']) : null,
            'letter_number' => $data['letter_number'] ?? null,
            'subject' => $data['subject'],
            'summary' => $data['summary'] ?? null,
            'letter_date' => $data['letter_date'] ?? null,
            'received_date' => $data['received_date'] ?? now()->toDateString(),
            'classification_code' => $data['classification_code'] ?? null,
            'priority' => $data['priority'],
            'status' => Correspondence::STATUS_DRAFT,
            'contact_id' => $data['contact_id'] ?? null,
            'target_leader_id' => $data['target_leader_id'] ?? User::where('role', User::ROLE_PIMPINAN)->value('id'),
            'file_path' => $filePath,
            'sla_due_at' => $this->calculateDefaultSla($data['priority']),
            'created_by' => $request->user()->id,
        ]);

        if (! empty($data['watcher_unit_ids'])) {
            $correspondence->watcherUnits()->sync($data['watcher_unit_ids']);
        }

        AuditService::log('incoming.created_draft', $correspondence, null, $correspondence->toArray());

        return response()->json([
            'data' => $correspondence->load(['contact', 'targetLeader', 'watcherUnits', 'creator']),
        ], 201);
    }

    public function show(Request $request, Correspondence $correspondence): JsonResponse
    {
        abort_if($correspondence->type !== Correspondence::TYPE_INCOMING, 404);

        $user = $request->user();
        if (! $this->visibility->canViewLetter($user, $correspondence)) {
            return response()->json(['message' => 'Anda tidak berwenang melihat surat ini.'], 403);
        }

        // Auto Read Receipt when Pimpinan opens submitted letter
        if ($user->isPimpinan() && $correspondence->leader_read_at === null && $correspondence->status !== Correspondence::STATUS_DRAFT) {
            $oldStatus = $correspondence->status;
            $updates = ['leader_read_at' => now()];
            if ($correspondence->status === Correspondence::STATUS_SUBMITTED_TO_LEADER) {
                $updates['status'] = Correspondence::STATUS_READ_BY_LEADER;
            }
            $correspondence->update($updates);
            AuditService::log('correspondence.read_by_leader', $correspondence, ['status' => $oldStatus], ['status' => $correspondence->status, 'via' => 'web']);
        }

        $correspondence->load([
            'contact',
            'targetLeader:id,name,email,role',
            'creator:id,name,role',
            'watcherUnits:id,name,code',
            'dispositions.fromUser:id,name,role',
            'dispositions.toUser:id,name,email,role',
            'dispositions.toUnit:id,name,code',
            'followUps.user:id,name,role',
            'replies:id,agenda_number,letter_number,subject,status,parent_letter_id',
        ]);

        return response()->json([
            'data' => $correspondence,
            'can_access_attachment' => $this->visibility->canAccessAttachment($user, $correspondence),
            'timeline' => $this->buildTimeline($correspondence),
        ]);
    }

    public function update(Request $request, Correspondence $correspondence): JsonResponse
    {
        abort_if($correspondence->type !== Correspondence::TYPE_INCOMING, 404);

        if ($correspondence->status !== Correspondence::STATUS_DRAFT && ! $request->user()->isSuperAdmin()) {
            return response()->json(['message' => 'Metadata surat yang sudah diajukan ke Pimpinan telah dikunci.'], 422);
        }

        $data = $this->validatePayload($request, false);
        $old = $correspondence->toArray();

        if ($request->hasFile('file')) {
            $disk = config('correspondence.storage_disk', 'private');
            if ($correspondence->file_path) {
                Storage::disk($disk)->delete($correspondence->file_path);
            }
            $data['file_path'] = $request->file('file')->store('incoming/' . now()->format('Y/m'), $disk);
        }

        $watcherUnitIds = $data['watcher_unit_ids'] ?? null;
        unset($data['watcher_unit_ids'], $data['file']);

        if (isset($data['priority']) && $data['priority'] !== $correspondence->priority) {
            $data['sla_due_at'] = $this->calculateDefaultSla($data['priority']);
        }

        if (array_key_exists('agenda_number', $data)) {
            $trimmedAgenda = trim((string) $data['agenda_number']);
            $data['agenda_number'] = $trimmedAgenda !== '' ? $trimmedAgenda : null;
        }

        $correspondence->update($data);

        if (is_array($watcherUnitIds)) {
            $correspondence->watcherUnits()->sync($watcherUnitIds);
        }

        AuditService::log('incoming.updated', $correspondence, $old, $correspondence->fresh()->toArray());

        return response()->json([
            'data' => $correspondence->fresh(['contact', 'targetLeader', 'watcherUnits', 'creator']),
        ]);
    }

    public function submit(Request $request, Correspondence $correspondence): JsonResponse
    {
        abort_if($correspondence->type !== Correspondence::TYPE_INCOMING, 404);

        if ($correspondence->status !== Correspondence::STATUS_DRAFT) {
            return response()->json(['message' => 'Surat sudah diajukan sebelumnya.'], 422);
        }

        if ($this->agendaNumbers->getMode('incoming') === 'manual' && trim((string) $correspondence->agenda_number) === '') {
            return response()->json([
                'message' => 'Mode penomoran agenda surat masuk diset Manual. Silakan isi Nomor Agenda terlebih dahulu sebelum mengajukan ke Pimpinan.',
                'errors' => ['agenda_number' => ['Nomor Agenda wajib diisi pada mode Manual.']],
            ], 422);
        }

        $old = $correspondence->toArray();
        $agendaNumber = trim((string) $correspondence->agenda_number) ?: $this->agendaNumbers->nextIncomingNumber();

        $correspondence->update([
            'agenda_number' => $agendaNumber,
            'status' => Correspondence::STATUS_SUBMITTED_TO_LEADER,
            'submitted_at' => now(),
        ]);

        AuditService::log('incoming.submitted_to_leader', $correspondence, $old, [
            'agenda_number' => $agendaNumber,
            'status' => Correspondence::STATUS_SUBMITTED_TO_LEADER,
        ]);

        if (class_exists(\App\Jobs\DispatchIncomingSubmittedNotification::class)) {
            \App\Jobs\DispatchIncomingSubmittedNotification::dispatch($correspondence->id);
        }

        return response()->json([
            'message' => 'Surat berhasil diajukan ke Pimpinan.',
            'data' => $correspondence->fresh(['contact', 'targetLeader', 'watcherUnits', 'creator']),
        ]);
    }

    public function timeline(Request $request, Correspondence $correspondence): JsonResponse
    {
        abort_if($correspondence->type !== Correspondence::TYPE_INCOMING, 404);

        if (! $this->visibility->canViewLetter($request->user(), $correspondence)) {
            return response()->json(['message' => 'Anda tidak berwenang memantau surat ini.'], 403);
        }

        $correspondence->load([
            'creator:id,name',
            'targetLeader:id,name',
            'dispositions.toUnit:id,name,code',
            'dispositions.toUser:id,name',
            'followUps',
        ]);

        return response()->json([
            'correspondence_id' => $correspondence->id,
            'agenda_number' => $correspondence->agenda_number,
            'subject' => $correspondence->subject,
            'priority' => $correspondence->priority,
            'status' => $correspondence->status,
            'sla_due_at' => $correspondence->sla_due_at,
            'steps' => $this->buildTimeline($correspondence),
        ]);
    }

    public function signedUrl(Request $request, Correspondence $correspondence): JsonResponse
    {
        if (! $correspondence->file_path) {
            return response()->json(['message' => 'Dokumen lampiran belum tersedia.'], 404);
        }

        $user = $request->user();
        if (! $this->visibility->canAccessAttachment($user, $correspondence)) {
            AuditService::log('document.access_denied', $correspondence, null, ['reason' => 'rbac_or_confidential'], $user->id, $request->ip());
            return response()->json(['message' => 'Akses dokumen ditolak oleh kebijakan privasi/RBAC.'], 403);
        }

        $url = $this->signedUrls->forCorrespondence($correspondence);

        AuditService::log('document.signed_url_issued', $correspondence, null, [
            'expires_minutes' => (int) config('correspondence.signed_url_ttl_minutes', 15),
        ], $user->id, $request->ip());

        return response()->json(['url' => $url]);
    }

    protected function validatePayload(Request $request, bool $isCreate): array
    {
        return $request->validate([
            'agenda_number' => ['nullable', 'string', 'max:150'],
            'letter_number' => ['nullable', 'string', 'max:150'],
            'subject' => [$isCreate ? 'required' : 'sometimes', 'required', 'string', 'max:255'],
            'summary' => ['nullable', 'string'],
            'letter_date' => ['nullable', 'date'],
            'received_date' => ['nullable', 'date'],
            'classification_code' => ['nullable', 'string', 'max:50'],
            'priority' => [$isCreate ? 'required' : 'sometimes', Rule::in(Correspondence::PRIORITIES)],
            'contact_id' => ['nullable', 'exists:contacts,id'],
            'target_leader_id' => ['nullable', 'exists:users,id'],
            'watcher_unit_ids' => ['nullable', 'array'],
            'watcher_unit_ids.*' => ['integer', 'exists:units,id'],
            'file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);
    }

    protected function calculateDefaultSla(string $priority)
    {
        $rules = SystemSetting::getValue('sla_rules', [
            'segera' => 1,
            'penting' => 3,
            'biasa' => 7,
            'rahasia' => 2,
        ]);

        $days = (int) ($rules[$priority] ?? 7);

        return now()->addDays($days);
    }

    protected function buildTimeline(Correspondence $correspondence): array
    {
        $latestFollowUp = $correspondence->followUps->last();
        $firstDisposition = $correspondence->dispositions->first();
        $targets = $correspondence->dispositions->map(function ($d) {
            return $d->toUnit?->name ?? $d->toUser?->name ?? 'Unit';
        })->unique()->implode(', ');

        $maxProgress = (int) ($correspondence->followUps->max('progress_percent') ?? 0);
        if (in_array($correspondence->status, [Correspondence::STATUS_COMPLETED, Correspondence::STATUS_ARCHIVED], true)) {
            $maxProgress = 100;
        }

        return [
            [
                'key' => 'received',
                'label' => 'Diterima & Di-scan TU',
                'completed' => true,
                'timestamp' => $correspondence->created_at?->toIso8601String(),
                'meta' => $correspondence->creator?->name ? "Petugas: {$correspondence->creator->name}" : null,
            ],
            [
                'key' => 'submitted_to_leader',
                'label' => 'Diajukan ke Pimpinan',
                'completed' => $correspondence->submitted_at !== null,
                'timestamp' => $correspondence->submitted_at?->toIso8601String(),
                'meta' => $correspondence->agenda_number ? "No. Agenda: {$correspondence->agenda_number}" : null,
            ],
            [
                'key' => 'read_by_leader',
                'label' => 'Dibaca Pimpinan',
                'completed' => $correspondence->leader_read_at !== null,
                'timestamp' => $correspondence->leader_read_at?->toIso8601String(),
                'meta' => $correspondence->leader_read_at ? 'Read Receipt tercatat' : 'Menunggu Pimpinan membaca',
            ],
            [
                'key' => 'disposed',
                'label' => 'Didisposisikan',
                'completed' => $correspondence->dispositions->isNotEmpty(),
                'timestamp' => $firstDisposition?->created_at?->toIso8601String(),
                'meta' => $firstDisposition ? "Ke: {$targets} ({$firstDisposition->instruction_type})" : 'Belum didisposisikan',
            ],
            [
                'key' => 'in_progress',
                'label' => 'Dalam Tindak Lanjut',
                'completed' => $correspondence->followUps->isNotEmpty() || in_array($correspondence->status, [Correspondence::STATUS_IN_PROGRESS, Correspondence::STATUS_WAITING_VERIFICATION, Correspondence::STATUS_COMPLETED, Correspondence::STATUS_ARCHIVED], true),
                'timestamp' => $latestFollowUp?->created_at?->toIso8601String(),
                'meta' => $correspondence->followUps->isNotEmpty() ? "Progres: {$maxProgress}% — {$latestFollowUp->action_note}" : "Progres: {$maxProgress}%",
            ],
            [
                'key' => 'completed',
                'label' => 'Selesai',
                'completed' => in_array($correspondence->status, [Correspondence::STATUS_COMPLETED, Correspondence::STATUS_ARCHIVED], true),
                'timestamp' => $correspondence->completed_at?->toIso8601String(),
                'meta' => $correspondence->completed_at ? 'Tindak lanjut tuntas' : 'Menunggu penyelesaian',
            ],
        ];
    }
}
