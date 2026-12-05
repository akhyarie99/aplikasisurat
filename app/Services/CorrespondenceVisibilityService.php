<?php

namespace App\Services;

use App\Models\Correspondence;
use App\Models\User;

class CorrespondenceVisibilityService
{
    public function canViewLetter(User $user, Correspondence $correspondence): bool
    {
        if ($user->isSuperAdmin() || $user->isPimpinan()) {
            return true;
        }

        if ($user->isTu() || $user->isSekretaris()) {
            return true;
        }

        // Unit User rules
        if ($correspondence->type === Correspondence::TYPE_INCOMING) {
            // Unit users never see unsubmitted drafts
            if ($correspondence->status === Correspondence::STATUS_DRAFT) {
                return false;
            }

            $hasDirectDisposition = $this->userHasDisposition($user, $correspondence);

            // Confidential letters are hidden from unit users until an official disposition targets them
            if ($correspondence->isConfidential()) {
                return $hasDirectDisposition;
            }

            if ($hasDirectDisposition) {
                return true;
            }

            if ($user->unit_id && $correspondence->watchers()->where('unit_id', $user->unit_id)->exists()) {
                return true;
            }

            return false;
        }

        // Outgoing letters: creator, approvers, or unit members
        if ($correspondence->created_by === $user->id) {
            return true;
        }

        if ($correspondence->approvalSteps()->where('approver_id', $user->id)->exists()) {
            return true;
        }

        if ($user->unit_id && ! $correspondence->isConfidential() && $correspondence->creator?->unit_id === $user->unit_id) {
            return true;
        }

        return false;
    }

    public function canAccessAttachment(User $user, Correspondence $correspondence): bool
    {
        if (! $this->canViewLetter($user, $correspondence)) {
            return false;
        }

        // Critical PRD Sec 2 rule: TU cannot open attachments of 'rahasia' letters once submitted
        if ($correspondence->isConfidential()) {
            if ($user->isTu() && $correspondence->status !== Correspondence::STATUS_DRAFT) {
                return false;
            }

            if ($user->isSekretaris() && $correspondence->status !== Correspondence::STATUS_DRAFT) {
                return false;
            }

            if ($user->isUnitUser()) {
                return $this->userHasDisposition($user, $correspondence);
            }
        }

        return true;
    }

    protected function userHasDisposition(User $user, Correspondence $correspondence): bool
    {
        return $correspondence->dispositions()
            ->where(function ($q) use ($user) {
                $q->where('to_user_id', $user->id);
                if ($user->unit_id) {
                    $q->orWhere('to_unit_id', $user->unit_id);
                }
            })
            ->exists();
    }
}
