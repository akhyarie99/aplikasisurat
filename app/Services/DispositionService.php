<?php

namespace App\Services;

use App\Jobs\DispatchDispositionNotification;
use App\Models\Correspondence;
use App\Models\Disposition;
use App\Models\FollowUp;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class DispositionService
{
    public function createDispositions(
        Correspondence $correspondence,
        User $fromUser,
        array $targets,
        string $instructionType,
        ?string $notes = null,
        ?string $priority = null,
        ?Carbon $dueAt = null,
        ?int $parentDispositionId = null
    ): array {
        $created = DB::transaction(function () use (
            $correspondence,
            $fromUser,
            $targets,
            $instructionType,
            $notes,
            $priority,
            $dueAt,
            $parentDispositionId
        ) {
            $items = [];
            $effectivePriority = $priority ?: ($correspondence->isConfidential() ? 'penting' : $correspondence->priority);
            $effectiveDueAt = $dueAt ?? $correspondence->sla_due_at ?? now()->addDays(3);

            foreach ($targets as $target) {
                $toUnitId = $target['to_unit_id'] ?? null;
                $toUserId = $target['to_user_id'] ?? null;

                if (! $toUserId && $toUnitId) {
                    $unit = Unit::find($toUnitId);
                    $toUserId = $unit?->head_user_id ?: User::where('unit_id', $toUnitId)->where('is_active', true)->value('id');
                }

                if (! $toUnitId && $toUserId) {
                    $toUnitId = User::whereKey($toUserId)->value('unit_id');
                }

                $disposition = Disposition::create([
                    'correspondence_id' => $correspondence->id,
                    'parent_disposition_id' => $parentDispositionId,
                    'from_user_id' => $fromUser->id,
                    'to_user_id' => $toUserId,
                    'to_unit_id' => $toUnitId,
                    'instruction_type' => $instructionType,
                    'notes' => $notes,
                    'priority' => $effectivePriority === Correspondence::PRIORITY_RAHASIA ? 'penting' : $effectivePriority,
                    'due_at' => $effectiveDueAt,
                    'status' => Disposition::STATUS_PENDING,
                ]);

                AuditService::log('disposition.created', $disposition, null, $disposition->toArray(), $fromUser->id);
                $items[] = $disposition;
            }

            $updates = [];
            if (in_array($correspondence->status, [
                Correspondence::STATUS_SUBMITTED_TO_LEADER,
                Correspondence::STATUS_READ_BY_LEADER,
                Correspondence::STATUS_DRAFT,
            ], true)) {
                $updates['status'] = Correspondence::STATUS_DISPOSED;
            }
            if ($correspondence->leader_read_at === null && $fromUser->isPimpinan()) {
                $updates['leader_read_at'] = now();
            }
            if ($dueAt && (! $correspondence->sla_due_at || $dueAt->lt($correspondence->sla_due_at))) {
                $updates['sla_due_at'] = $dueAt;
            }
            if ($updates !== []) {
                $correspondence->update($updates);
            }

            return $items;
        });

        foreach ($created as $disposition) {
            if (class_exists(DispatchDispositionNotification::class)) {
                DispatchDispositionNotification::dispatch($disposition->id);
            }
        }

        return $created;
    }

    public function acknowledge(Disposition $disposition, User $actor): Disposition
    {
        $old = $disposition->only(['status', 'acknowledged_at', 'read_at']);

        $disposition->update([
            'read_at' => $disposition->read_at ?? now(),
            'acknowledged_at' => $disposition->acknowledged_at ?? now(),
            'status' => $disposition->status === Disposition::STATUS_PENDING
                ? Disposition::STATUS_ACKNOWLEDGED
                : $disposition->status,
        ]);

        AuditService::log('disposition.acknowledged', $disposition, $old, $disposition->only(['status', 'acknowledged_at']), $actor->id);

        return $disposition->fresh();
    }

    public function recordFollowUp(
        Disposition $disposition,
        ?User $actor,
        string $actionNote,
        int $progressPercent,
        ?string $attachmentPath = null,
        ?Carbon $nextFollowupAt = null,
        string $source = FollowUp::SOURCE_WEB,
        bool $needsVerification = false
    ): FollowUp {
        $progress = max(0, min(100, $progressPercent));

        $followUp = FollowUp::create([
            'correspondence_id' => $disposition->correspondence_id,
            'disposition_id' => $disposition->id,
            'user_id' => $actor?->id,
            'action_note' => $actionNote,
            'progress_percent' => $progress,
            'attachment_path' => $attachmentPath,
            'next_followup_at' => $nextFollowupAt,
            'source' => $source,
            'created_at' => now(),
        ]);

        $newDispStatus = match (true) {
            $progress >= 100 && $needsVerification => Disposition::STATUS_WAITING_VERIFICATION,
            $progress >= 100 => Disposition::STATUS_COMPLETED,
            default => Disposition::STATUS_IN_PROGRESS,
        };

        $disposition->update([
            'read_at' => $disposition->read_at ?? now(),
            'acknowledged_at' => $disposition->acknowledged_at ?? now(),
            'status' => $newDispStatus,
            'completed_at' => $newDispStatus === Disposition::STATUS_COMPLETED ? now() : null,
        ]);

        $this->syncCorrespondenceStatus($disposition->correspondence);

        AuditService::log('followup.recorded', $followUp, null, [
            'disposition_id' => $disposition->id,
            'progress_percent' => $progress,
            'source' => $source,
        ], $actor?->id);

        return $followUp;
    }

    public function verifyCompletion(Disposition $disposition, User $verifier): Disposition
    {
        $disposition->update([
            'status' => Disposition::STATUS_COMPLETED,
            'completed_at' => now(),
        ]);

        $this->syncCorrespondenceStatus($disposition->correspondence);
        AuditService::log('disposition.verified', $disposition, null, ['status' => Disposition::STATUS_COMPLETED], $verifier->id);

        return $disposition->fresh();
    }

    public function syncCorrespondenceStatus(Correspondence $correspondence): void
    {
        $dispositions = $correspondence->dispositions()->whereNull('parent_disposition_id')->get();
        if ($dispositions->isEmpty()) {
            $dispositions = $correspondence->dispositions()->get();
        }

        if ($dispositions->isEmpty()) {
            return;
        }

        $allCompleted = $dispositions->every(fn (Disposition $d) => $d->status === Disposition::STATUS_COMPLETED);
        $anyWaiting = $dispositions->contains(fn (Disposition $d) => $d->status === Disposition::STATUS_WAITING_VERIFICATION);

        if ($allCompleted) {
            $correspondence->update([
                'status' => Correspondence::STATUS_COMPLETED,
                'completed_at' => $correspondence->completed_at ?? now(),
            ]);
        } elseif ($anyWaiting) {
            $correspondence->update(['status' => Correspondence::STATUS_WAITING_VERIFICATION]);
        } else {
            $correspondence->update(['status' => Correspondence::STATUS_IN_PROGRESS]);
        }
    }
}
