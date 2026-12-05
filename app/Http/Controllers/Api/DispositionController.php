<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Correspondence;
use App\Models\Disposition;
use App\Models\FollowUp;
use App\Services\DispositionService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DispositionController extends Controller
{
    public function __construct(protected DispositionService $service) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = Disposition::with([
            'correspondence:id,agenda_number,letter_number,subject,priority,status,file_path,sla_due_at',
            'fromUser:id,name,role',
            'toUser:id,name,email,role,unit_id',
            'toUnit:id,name,code',
            'followUps.user:id,name,role',
            'children.toUser:id,name',
            'children.toUnit:id,name,code',
        ])->orderByDesc('id');

        if ($user->isUnitUser()) {
            $query->where(function ($q) use ($user) {
                $q->where('to_user_id', $user->id)
                    ->orWhere('from_user_id', $user->id);
                if ($user->unit_id) {
                    $q->orWhere('to_unit_id', $user->unit_id);
                }
            });
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return response()->json($query->paginate((int) $request->query('per_page', 20)));
    }

    public function store(Request $request, Correspondence $correspondence): JsonResponse
    {
        abort_if($correspondence->type !== Correspondence::TYPE_INCOMING, 404);

        $user = $request->user();

        $data = $request->validate([
            'targets' => ['required', 'array', 'min:1'],
            'targets.*.to_unit_id' => ['nullable', 'exists:units,id'],
            'targets.*.to_user_id' => ['nullable', 'exists:users,id'],
            'instruction_type' => ['required', 'string', Rule::in(Disposition::INSTRUCTIONS)],
            'notes' => ['nullable', 'string'],
            'priority' => ['nullable', Rule::in(['biasa', 'penting', 'segera'])],
            'due_at' => ['nullable', 'date'],
            'parent_disposition_id' => ['nullable', 'exists:dispositions,id'],
        ]);

        // Only leadership/admin can create top-level dispositions; unit users can create nested dispositions from their own disposition
        if ($user->isUnitUser() && empty($data['parent_disposition_id'])) {
            return response()->json(['message' => 'User Unit hanya dapat membuat disposisi berjenjang dari tugasnya.'], 403);
        }

        if (! empty($data['parent_disposition_id'])) {
            $parentDisposition = Disposition::find($data['parent_disposition_id']);
            if (! $parentDisposition || $parentDisposition->correspondence_id !== $correspondence->id) {
                return response()->json(['message' => 'Disposisi induk tidak sesuai dengan surat terkait.'], 422);
            }
            if ($user->isUnitUser() && ! $this->canActOnDisposition($user, $parentDisposition)) {
                return response()->json(['message' => 'Anda tidak berwenang mendelegasikan disposisi milik unit/pengguna lain.'], 403);
            }
        }

        $dueAt = ! empty($data['due_at']) ? Carbon::parse($data['due_at']) : null;

        $created = $this->service->createDispositions(
            $correspondence,
            $user,
            $data['targets'],
            $data['instruction_type'],
            $data['notes'] ?? null,
            $data['priority'] ?? null,
            $dueAt,
            $data['parent_disposition_id'] ?? null
        );

        return response()->json([
            'message' => 'Disposisi berhasil dikirim.',
            'data' => collect($created)->map->load(['toUser:id,name', 'toUnit:id,name,code']),
        ], 201);
    }

    public function acknowledge(Request $request, Disposition $disposition): JsonResponse
    {
        $user = $request->user();
        if (! $this->canActOnDisposition($user, $disposition)) {
            return response()->json(['message' => 'Anda bukan penerima disposisi ini.'], 403);
        }

        $updated = $this->service->acknowledge($disposition, $user);

        return response()->json([
            'message' => 'Disposisi diterima.',
            'data' => $updated,
        ]);
    }

    public function addFollowUp(Request $request, Disposition $disposition): JsonResponse
    {
        $user = $request->user();
        if (! $this->canActOnDisposition($user, $disposition)) {
            return response()->json(['message' => 'Anda tidak berwenang memperbarui disposisi ini.'], 403);
        }

        $data = $request->validate([
            'action_note' => ['required', 'string'],
            'progress_percent' => ['required', 'integer', 'min:0', 'max:100'],
            'next_followup_at' => ['nullable', 'date'],
            'needs_verification' => ['boolean'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:10240'],
        ]);

        $attachmentPath = null;
        if ($request->hasFile('attachment')) {
            $disk = config('correspondence.storage_disk', 'private');
            $attachmentPath = $request->file('attachment')->store('follow-ups/' . now()->format('Y/m'), $disk);
        }

        $followUp = $this->service->recordFollowUp(
            $disposition,
            $user,
            $data['action_note'],
            (int) $data['progress_percent'],
            $attachmentPath,
            ! empty($data['next_followup_at']) ? Carbon::parse($data['next_followup_at']) : null,
            FollowUp::SOURCE_WEB,
            (bool) ($data['needs_verification'] ?? false)
        );

        return response()->json([
            'message' => 'Progres tindak lanjut berhasil disimpan.',
            'data' => $followUp->load('user:id,name'),
            'disposition' => $disposition->fresh(),
        ], 201);
    }

    public function verify(Request $request, Disposition $disposition): JsonResponse
    {
        $updated = $this->service->verifyCompletion($disposition, $request->user());

        return response()->json([
            'message' => 'Penyelesaian disposisi terverifikasi.',
            'data' => $updated,
        ]);
    }

    protected function canActOnDisposition($user, Disposition $disposition): bool
    {
        if ($user->isSuperAdmin() || $user->isPimpinan() || $user->isTu()) {
            return true;
        }

        if ($disposition->to_user_id === $user->id) {
            return true;
        }

        return $user->unit_id && $disposition->to_unit_id === $user->unit_id;
    }
}
