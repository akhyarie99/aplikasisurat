<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FollowUp extends Model
{
    public const UPDATED_AT = null;

    public const SOURCE_WEB = 'web';
    public const SOURCE_WA_WEBHOOK = 'wa_webhook';
    public const SOURCE_EMAIL = 'email';

    protected $fillable = [
        'correspondence_id',
        'disposition_id',
        'user_id',
        'action_note',
        'progress_percent',
        'attachment_path',
        'next_followup_at',
        'followup_reminded_at',
        'source',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'progress_percent' => 'integer',
            'next_followup_at' => 'datetime',
            'followup_reminded_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function correspondence(): BelongsTo
    {
        return $this->belongsTo(Correspondence::class, 'correspondence_id');
    }

    public function disposition(): BelongsTo
    {
        return $this->belongsTo(Disposition::class, 'disposition_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
