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

    public static function defaultCategories(): array
    {
        return [
            ['value' => self::TYPE_GOVERNMENT, 'label' => 'Pemerintah'],
            ['value' => self::TYPE_VENDOR, 'label' => 'Vendor'],
            ['value' => self::TYPE_PARTNER, 'label' => 'Mitra'],
            ['value' => self::TYPE_INTERNAL, 'label' => 'Internal'],
        ];
    }

    /**
     * Return active contact categories from system_settings, or defaults if not yet customized.
     */
    public static function categories(): array
    {
        $raw = SystemSetting::getValue('contact_categories', null);
        if (! is_array($raw) || $raw === []) {
            return self::defaultCategories();
        }

        $items = [];
        $seen = [];
        foreach ($raw as $entry) {
            $value = trim((string) ($entry['value'] ?? ''));
            $label = trim((string) ($entry['label'] ?? ''));
            if ($value === '' || $label === '' || isset($seen[$value])) {
                continue;
            }
            $seen[$value] = true;
            $items[] = ['value' => $value, 'label' => $label];
        }

        return $items !== [] ? $items : self::defaultCategories();
    }

    public static function categoryValues(): array
    {
        return array_column(self::categories(), 'value');
    }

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
