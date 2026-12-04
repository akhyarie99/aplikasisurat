<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClassificationCode extends Model
{
    protected $fillable = [
        'code',
        'name',
        'description',
        'retention_active_years',
        'retention_inactive_years',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'retention_active_years' => 'integer',
            'retention_inactive_years' => 'integer',
        ];
    }
}
