<?php

namespace App\Libraries;

/** Nonce CSP per-request untuk <script> inline. */
class Csp
{
    private static ?string $nonce = null;

    public static function reset(): void
    {
        self::$nonce = null;
    }

    public static function nonce(): string
    {
        return self::$nonce ??= rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
    }
}
