<?php

namespace App\Support;

class PhoneHelper
{
    /**
     * Normalize Indonesian phone numbers to 628xxx format.
     */
    public static function normalize(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $cleaned = preg_replace('/[^0-9+]/', '', trim($phone));
        if ($cleaned === '' || $cleaned === null) {
            return null;
        }

        if (str_starts_with($cleaned, '+')) {
            $cleaned = substr($cleaned, 1);
        }

        if (str_starts_with($cleaned, '08')) {
            $cleaned = '62' . substr($cleaned, 1);
        } elseif (str_starts_with($cleaned, '8')) {
            $cleaned = '62' . $cleaned;
        }

        return $cleaned;
    }
}
