<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Disposition extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';
    public const STATUS_ACKNOWLEDGED = 'acknowledged';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_WAITING_VERIFICATION = 'waiting_verification';
    public const STATUS_COMPLETED = 'completed';

    public const INSTRUCTIONS = [
        'Tindak Lanjuti',
        'Telaah & Laporkan',
        'Hadiri/Wakili',
        'Koordinasikan',
        'Arsipkan',
    ];

    protected $fillable = [
        'correspondence_id',
        'parent_disposition_id',
        'from_user_id',
        'to_user_id',
        'to_unit_id',
        'instruction_type',
        'notes',
        'priority',
        'due_at',
        'read_at',
        'acknowledged_at',
        'completed_at',
        'status',
        'escalation_level',
        'last_reminded_h3_at',
        'last_reminded_h1_at',
        'last_reminded_h0_at',
        'last_escalated_at',
    ];

    protected function casts(): array
    {
        return [
            'due_at' => 'datetime',
            'read_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'completed_at' => 'datetime',
            'last_reminded_h3_at' => 'datetime',
            'last_reminded_h1_at' => 'datetime',
            'last_reminded_h0_at' => 'datetime',
            'last_escalated_at' => 'datetime',
            'escalation_level' => 'integer',
        ];
    }

    public function correspondence(): BelongsTo
    {
        return $this->belongsTo(Correspondence::class, 'correspondence_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Disposition::class, 'parent_disposition_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Disposition::class, 'parent_disposition_id');
    }

    public function fromUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    public function toUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    public function toUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'to_unit_id');
    }

    public function followUps(): HasMany
    {
        return $this->hasMany(FollowUp::class, 'disposition_id')->orderBy('created_at');
    }
}
