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
        'show_header',
        'use_global_header',
        'body_template',
        'footer_html',
        'show_footer',
        'use_global_footer',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'show_header' => 'boolean',
            'use_global_header' => 'boolean',
            'show_footer' => 'boolean',
            'use_global_footer' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function correspondences(): HasMany
    {
        return $this->hasMany(Correspondence::class, 'template_id');
    }
}
