<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MagicLink extends Model
{
    public const PURPOSE_DISPOSITION = 'disposition';
    public const PURPOSE_APPROVAL = 'approval';

    protected $fillable = [
        'token_hash',
        'user_id',
        'correspondence_id',
        'purpose',
        'expires_at',
        'used_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    public function isValid(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isFuture();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function correspondence(): BelongsTo
    {
        return $this->belongsTo(Correspondence::class, 'correspondence_id');
    }
}
