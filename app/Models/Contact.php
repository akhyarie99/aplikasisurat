<?php

namespace App\Models;

use App\Support\PhoneHelper;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Contact extends Model
{
    use HasFactory;

    public const TYPE_GOVERNMENT = 'government';
    public const TYPE_VENDOR = 'vendor';
    public const TYPE_PARTNER = 'partner';
    public const TYPE_INTERNAL = 'internal';

    protected $fillable = [
        'name',
        'organization',
        'phone',
        'email',
        'wa_crm_contact_id',
        'type',
        'address',
    ];

    protected function phone(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value) => PhoneHelper::normalize($value),
        );
    }

    public function correspondences(): HasMany
    {
        return $this->hasMany(Correspondence::class, 'contact_id');
    }
}
