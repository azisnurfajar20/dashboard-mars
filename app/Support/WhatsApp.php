<?php

namespace App\Support;

class WhatsApp
{
    public static function url(?string $phone, ?string $message = null): ?string
    {
        $digits = self::normalize($phone);
        if ($digits === null || preg_match('/^[1-9]\d{7,14}$/D', $digits) !== 1) {
            return null;
        }

        return 'https://wa.me/'.$digits.($message === null ? '' : '?text='.rawurlencode($message));
    }

    public static function normalize(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', $phone ?? '') ?? '';
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        }

        return $digits === '' ? null : $digits;
    }
}
