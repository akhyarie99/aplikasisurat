<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CorrespondenceWatcher extends Model
{
    protected $fillable = [
        'correspondence_id',
        'unit_id',
    ];

    public function correspondence(): BelongsTo
    {
        return $this->belongsTo(Correspondence::class, 'correspondence_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }
}
