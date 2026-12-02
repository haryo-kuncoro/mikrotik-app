<?php

namespace App\Libraries;

/**
 * Enkripsi AES-256-GCM untuk menyimpan kredensial (password router, token Telegram).
 * Kunci acak dibuat otomatis di writable/keys/app.key (tidak bisa diakses lewat URL).
 */
class Crypt
{
    private static ?string $key = null;

    private static function key(): string
    {
        if (self::$key !== null) {
            return self::$key;
        }
        $dir  = WRITEPATH . 'keys';
        $file = $dir . DIRECTORY_SEPARATOR . 'app.key';
        if (! is_dir($dir)) {
            mkdir($dir, 0750, true);
            file_put_contents($dir . '/.htaccess', "<IfModule authz_core_module>\n\tRequire all denied\n</IfModule>\n<IfModule !authz_core_module>\n\tDeny from all\n</IfModule>\n");
            file_put_contents($dir . '/index.html', '');
        }
        if (! is_file($file)) {
            file_put_contents($file, bin2hex(random_bytes(32)), LOCK_EX);
            @chmod($file, 0600);
        }
        $hex = trim((string) file_get_contents($file));
        if (strlen($hex) !== 64 || ! ctype_xdigit($hex)) {
            throw new \RuntimeException('Kunci enkripsi rusak: ' . $file);
        }

        return self::$key = hex2bin($hex);
    }

    public static function encrypt(string $plain): string
    {
        if ($plain === '') {
            return '';
        }
        $iv  = random_bytes(12);
        $tag = '';
        $enc = openssl_encrypt($plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($enc === false) {
            throw new \RuntimeException('Gagal mengenkripsi data.');
        }

        return 'v1:' . base64_encode($iv . $tag . $enc);
    }

    public static function decrypt(?string $payload): string
    {
        if ($payload === null || $payload === '') {
            return '';
        }
        if (! str_starts_with($payload, 'v1:')) {
            return '';
        }
        $raw = base64_decode(substr($payload, 3), true);
        if ($raw === false || strlen($raw) < 29) {
            return '';
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));

        return $plain === false ? '' : $plain;
    }
}
