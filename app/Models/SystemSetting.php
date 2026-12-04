<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SystemSetting extends Model
{
    protected $fillable = [
        'key',
        'value',
        'group',
    ];

    public static function getValue(string $key, mixed $default = null): mixed
    {
        $record = static::where('key', $key)->first();
        if (! $record) {
            return $default;
        }

        $decoded = json_decode((string) $record->value, true);
        return json_last_error() === JSON_ERROR_NONE ? $decoded : $record->value;
    }

    public static function setValue(string $key, mixed $value, string $group = 'general'): self
    {
        $stored = is_array($value) || is_bool($value) ? json_encode($value) : (string) $value;

        return static::updateOrCreate(
            ['key' => $key],
            ['value' => $stored, 'group' => $group]
        );
    }
}
