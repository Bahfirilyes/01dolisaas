<?php

namespace App\Support;

class WhatsApp
{
    /** "0555 12 34 56", "+213 555…", "00213…" → "213555123456" */
    public static function normalize(?string $number): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $number);
        if ($digits === '') {
            return null;
        }
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (str_starts_with($digits, '0') && strlen($digits) === 10) {
            $digits = '213'.substr($digits, 1);
        }

        return $digits;
    }

    public static function link(string $number, string $text = ''): string
    {
        return 'https://wa.me/'.$number.($text !== '' ? '?text='.rawurlencode($text) : '');
    }
}
