<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Correspondence;
use App\Services\AuditService;
use App\Services\CorrespondenceVisibilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ArchiveController extends Controller
{
    public function __construct(protected CorrespondenceVisibilityService $visibility)
    {
    }
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = Correspondence::with([
            'contact:id,name,organization',
            'watcherUnits:id,name,code',
            'classification:code,name,retention_active_years,retention_inactive_years',
        ])->orderByDesc('id');

        if ($user->isUnitUser()) {
            $query->where('status', '!=', Correspondence::STATUS_DRAFT)
                ->where(function ($q) use ($user) {
                    $q->where(function ($normal) use ($user) {
                        $normal->where('priority', '!=', Correspondence::PRIORITY_RAHASIA)
                            ->where(function ($rel) use ($user) {
                                if ($user->unit_id) {
                                    $rel->whereHas('watchers', fn ($w) => $w->where('unit_id', $user->unit_id))
                                        ->orWhereHas('dispositions', fn ($d) => $d->where('to_unit_id', $user->unit_id));
                                }
                                $rel->orWhereHas('dispositions', fn ($d) => $d->where('to_user_id', $user->id))
                                    ->orWhere('created_by', $user->id);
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
                });
        }

        if ($type = $request->query('type')) {
            $query->where('type', $type);
        }
        if ($priority = $request->query('priority')) {
            $query->where('priority', $priority);
        }
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($retention = $request->query('retention_status')) {
            $query->where('retention_status', $retention);
        }
        if ($unitId = $request->query('unit_id')) {
            $query->where(function ($q) use ($unitId) {
                $q->whereHas('watchers', fn ($w) => $w->where('unit_id', $unitId))
                    ->orWhereHas('dispositions', fn ($d) => $d->where('to_unit_id', $unitId));
            });
        }
        if ($from = $request->query('date_from')) {
            $query->whereDate('created_at', '>=', $from);
        }
        if ($to = $request->query('date_to')) {
            $query->whereDate('created_at', '<=', $to);
        }
        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('agenda_number', 'like', "%{$search}%")
                    ->orWhere('letter_number', 'like', "%{$search}%")
                    ->orWhere('subject', 'like', "%{$search}%")
                    ->orWhere('summary', 'like', "%{$search}%")
                    ->orWhereHas('contact', fn ($c) => $c->where('name', 'like', "%{$search}%")->orWhere('organization', 'like', "%{$search}%"))
                    ->orWhereHas('dispositions', fn ($d) => $d->where('notes', 'like', "%{$search}%"));
            });
        }

        return response()->json($query->paginate((int) $request->query('per_page', 20)));
    }

    public function archive(Request $request, Correspondence $correspondence): JsonResponse
    {
        $correspondence->load('classification');
        $activeYears = $correspondence->classification?->retention_active_years ?? 2;

        $isInactive = $correspondence->created_at->copy()->addYears($activeYears)->isPast();
        $retentionStatus = $request->input('retention_status') ?: ($isInactive ? 'inactive' : 'active');

        $correspondence->update([
            'status' => Correspondence::STATUS_ARCHIVED,
            'archived_at' => now(),
            'retention_status' => $retentionStatus,
        ]);

        AuditService::log('correspondence.archived', $correspondence, null, ['retention_status' => $retentionStatus]);

        return response()->json([
            'message' => 'Surat berhasil diarsipkan.',
            'data' => $correspondence->fresh(),
        ]);
    }

    public function show(Request $request, Correspondence $correspondence): JsonResponse
    {
        if (! $this->visibility->canViewLetter($request->user(), $correspondence)) {
            return response()->json(['message' => 'Anda tidak berwenang melihat arsip surat ini.'], 403);
        }

        return response()->json([
            'data' => $correspondence->load([
                'contact:id,name,organization,phone,email',
                'creator:id,name,role',
                'classification:code,name,retention_active_years,retention_inactive_years',
                'watcherUnits:id,name,code',
                'dispositions.toUnit:id,name,code',
                'dispositions.toUser:id,name',
                'approvalSteps.approver:id,name,role',
                'followUps.user:id,name',
            ]),
        ]);
    }

    public function unarchive(Request $request, Correspondence $correspondence): JsonResponse
    {
        $old = $correspondence->only(['status', 'archived_at']);

        if ($correspondence->type === Correspondence::TYPE_OUTGOING) {
            $restoredStatus = $correspondence->letter_number
                ? Correspondence::STATUS_APPROVED
                : Correspondence::STATUS_DRAFT;
        } else {
            $restoredStatus = $correspondence->dispositions()->exists()
                ? Correspondence::STATUS_COMPLETED
                : Correspondence::STATUS_SUBMITTED_TO_LEADER;
        }

        $correspondence->update([
            'status' => $restoredStatus,
            'archived_at' => null,
        ]);

        AuditService::log('correspondence.unarchived', $correspondence, $old, ['status' => $restoredStatus]);

        return response()->json([
            'message' => 'Surat dikembalikan dari arsip.',
            'data' => $correspondence->fresh(),
        ]);
    }

    public function updateMeta(Request $request, Correspondence $correspondence): JsonResponse
    {
        $data = $request->validate([
            'classification_code' => ['nullable', 'string', 'max:50'],
            'retention_status' => ['required', 'in:active,inactive'],
            'summary' => ['nullable', 'string'],
        ]);

        $old = $correspondence->only(['classification_code', 'retention_status', 'summary']);
        $correspondence->update([
            'classification_code' => $data['classification_code'] ?: null,
            'retention_status' => $data['retention_status'],
            'summary' => $data['summary'] ?? $correspondence->summary,
        ]);

        AuditService::log('correspondence.archive_meta_updated', $correspondence, $old, $correspondence->only(['classification_code', 'retention_status', 'summary']));

        return response()->json([
            'message' => 'Klasifikasi & retensi arsip diperbarui.',
            'data' => $correspondence->fresh('classification'),
        ]);
    }

    public function destroy(Correspondence $correspondence): JsonResponse
    {
        $old = $correspondence->toArray();
        $disk = config('correspondence.storage_disk', 'private');
        if ($correspondence->file_path) {
            Storage::disk($disk)->delete($correspondence->file_path);
        }

        AuditService::log('correspondence.deleted_from_archive', $correspondence, $old, null);
        $correspondence->delete();

        return response()->json([
            'message' => 'Data surat berhasil dihapus permanen oleh Super Admin.',
        ]);
    }
}
