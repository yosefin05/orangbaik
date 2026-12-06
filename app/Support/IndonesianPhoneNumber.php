<?php

namespace App\Support;

class IndonesianPhoneNumber
{
    /**
     * Normalize Indonesian mobile numbers to the local 08xxxxxxxx format.
     * Unknown or non-mobile values are preserved so legacy contact data is not lost.
     */
    public static function toLocal(?string $phone): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }

        $original = trim($phone);
        $digits = preg_replace('/\D+/', '', $original);

        if (str_starts_with($digits, '0062')) {
            $digits = substr($digits, 4);
        } elseif (str_starts_with($digits, '62')) {
            $digits = substr($digits, 2);
        }

        if (str_starts_with($digits, '8')) {
            $digits = '0' . $digits;
        }

        return preg_match('/^08[0-9]{7,11}$/', $digits) === 1
            ? $digits
            : $original;
    }

    public static function toInternational(?string $phone): ?string
    {
        $local = self::toLocal($phone);

        if ($local === null || preg_match('/^08[0-9]{7,11}$/', $local) !== 1) {
            return null;
        }

        return '62' . substr($local, 1);
    }
}
