<?php

namespace App\Support;

/** Turns whatever an admin pastes into a working https://m.me/{page} link. */
class MessengerLink
{
    /** Clean link, or null when the value cannot be a Messenger link. */
    public static function normalize(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        // Just the page username.
        if (preg_match('~^@?([A-Za-z0-9.]{3,60})$~', $value, $m) && ! preg_match('~\.(com|me|net|org)$~i', $value)) {
            return 'https://m.me/'.$m[1];
        }
        $rest = preg_replace('~^(https?://)?(www\.|m\.|web\.|mbasic\.)?(facebook\.com|messenger\.com|fb\.com|m\.me)/~i', '', $value, 1, $count);
        if (! $count) {
            return null;
        }
        $rest = preg_replace('~^(m\.me|messages/t|t)/~i', '', ltrim($rest, '/'));

        return preg_match('~^([A-Za-z0-9.]{3,60})/?(\?[^\s"<>]*)?$~', $rest, $m) && ! str_ends_with(strtolower($m[1]), '.php')
            ? 'https://m.me/'.$m[1].($m[2] ?? '')
            : null;
    }

    /** facebook.com/m.me/… opens Facebook's "Not Found" page. */
    public static function isBroken(?string $value): bool
    {
        return preg_match('~facebook\.com/+m\.me~i', (string) $value) === 1;
    }
}
