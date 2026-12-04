<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LetterTemplate extends Model
{
    protected $fillable = [
        'name',
        'code',
        'header_html',
        'body_template',
        'footer_html',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function correspondences(): HasMany
    {
        return $this->hasMany(Correspondence::class, 'template_id');
    }
}
