<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class Correspondence extends Model
{
    use HasFactory;

    public const TYPE_INCOMING = 'incoming';
    public const TYPE_OUTGOING = 'outgoing';

    public const PRIORITY_BIASA = 'biasa';
    public const PRIORITY_PENTING = 'penting';
    public const PRIORITY_SEGERA = 'segera';
    public const PRIORITY_RAHASIA = 'rahasia';

    public const PRIORITIES = [
        self::PRIORITY_BIASA,
        self::PRIORITY_PENTING,
        self::PRIORITY_SEGERA,
        self::PRIORITY_RAHASIA,
    ];

    // Incoming states
    public const STATUS_DRAFT = 'draft';
    public const STATUS_SUBMITTED_TO_LEADER = 'submitted_to_leader';
    public const STATUS_READ_BY_LEADER = 'read_by_leader';
    public const STATUS_DISPOSED = 'disposed';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_WAITING_VERIFICATION = 'waiting_verification';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_ARCHIVED = 'archived';

    // Outgoing approval states
    public const STATUS_REVIEW_ATASAN = 'review_atasan';
    public const STATUS_PARAF_TU = 'paraf_tu';
    public const STATUS_SIGN_PIMPINAN = 'sign_pimpinan';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_SENT = 'sent';

    protected $fillable = [
        'type',
        'agenda_number',
        'letter_number',
        'subject',
        'summary',
        'body_html',
        'body_content',
        'template_id',
        'show_header',
        'show_footer',
        'letter_date',
        'received_date',
        'classification_code',
        'priority',
        'status',
        'contact_id',
        'target_leader_id',
        'parent_letter_id',
        'file_path',
        'verification_token',
        'retention_status',
        'submitted_at',
        'leader_read_at',
        'leader_reminded_4h_at',
        'leader_reminded_24h_at',
        'sla_due_at',
        'completed_at',
        'archived_at',
        'created_by',
    ];

    protected $appends = [
        'send_wa_notification',
    ];

    protected function casts(): array
    {
        return [
            'letter_date' => 'date',
            'received_date' => 'date',
            'show_header' => 'boolean',
            'show_footer' => 'boolean',
            'submitted_at' => 'datetime',
            'leader_read_at' => 'datetime',
            'leader_reminded_4h_at' => 'datetime',
            'leader_reminded_24h_at' => 'datetime',
            'sla_due_at' => 'datetime',
            'completed_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    public function isConfidential(): bool
    {
        return $this->priority === self::PRIORITY_RAHASIA;
    }

    public function getSendWaNotificationAttribute(): bool
    {
        if (! $this->id) {
            return true;
        }

        $skipped = Cache::rememberForever('outgoing_skip_wa_ids', function () {
            $raw = SystemSetting::getValue('outgoing_skip_wa_ids', []);

            return is_array($raw) ? array_values(array_unique(array_map('intval', $raw))) : [];
        });

        return ! in_array((int) $this->id, $skipped, true);
    }

    public function setWaNotificationEnabled(bool $enabled): void
    {
        if (! $this->id) {
            return;
        }

        $raw = SystemSetting::getValue('outgoing_skip_wa_ids', []);
        $skipped = is_array($raw) ? array_values(array_unique(array_map('intval', $raw))) : [];
        $id = (int) $this->id;

        if ($enabled) {
            $skipped = array_values(array_filter($skipped, fn (int $item) => $item !== $id));
        } elseif (! in_array($id, $skipped, true)) {
            $skipped[] = $id;
        }

        SystemSetting::setValue('outgoing_skip_wa_ids', $skipped, 'notification');
        Cache::forget('outgoing_skip_wa_ids');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function targetLeader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_leader_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(LetterTemplate::class, 'template_id');
    }

    public function parentLetter(): BelongsTo
    {
        return $this->belongsTo(Correspondence::class, 'parent_letter_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(Correspondence::class, 'parent_letter_id');
    }

    public function watchers(): HasMany
    {
        return $this->hasMany(CorrespondenceWatcher::class, 'correspondence_id');
    }

    public function watcherUnits(): BelongsToMany
    {
        return $this->belongsToMany(Unit::class, 'correspondence_watchers', 'correspondence_id', 'unit_id')
            ->withTimestamps();
    }

    public function dispositions(): HasMany
    {
        return $this->hasMany(Disposition::class, 'correspondence_id');
    }

    public function followUps(): HasMany
    {
        return $this->hasMany(FollowUp::class, 'correspondence_id')->orderBy('created_at');
    }

    public function approvalSteps(): HasMany
    {
        return $this->hasMany(ApprovalStep::class, 'correspondence_id')->orderBy('step_order');
    }

    public function magicLinks(): HasMany
    {
        return $this->hasMany(MagicLink::class, 'correspondence_id');
    }

    public function notificationLogs(): HasMany
    {
        return $this->hasMany(NotificationLog::class, 'correspondence_id');
    }

    public function classification(): BelongsTo
    {
        return $this->belongsTo(ClassificationCode::class, 'classification_code', 'code');
    }
}
