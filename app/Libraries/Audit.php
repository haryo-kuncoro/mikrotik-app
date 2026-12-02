<?php

namespace App\Libraries;

/**
 * Pencatat audit_logs. Semua aksi penting (login, CRUD, backup, restore, migrasi,
 * pengaturan, aksi ke router) lewat sini. Nilai rahasia selalu disamarkan.
 */
class Audit
{
    private const SECRET_KEYS = ['password', 'pass', 'api_password', 'telegram_token', 'turnstile_secret', 'token', 'cron_token', 'secret'];

    public static function log(string $action, string $module, ?string $target = null, string $description = '', $old = null, $new = null, ?array $actor = null): void
    {
        try {
            $session = session();
            $actor ??= [
                'id'       => $session->get('user_id'),
                'username' => $session->get('username'),
                'role'     => $session->get('role'),
            ];
            $req = service('request');
            $ip  = method_exists($req, 'getIPAddress') ? $req->getIPAddress() : 'cli';
            $ua  = method_exists($req, 'getUserAgent') ? (string) $req->getUserAgent() : 'cli';

            db_connect()->table('audit_logs')->insert([
                'user_id'     => $actor['id'] ?? null,
                'username'    => $actor['username'] ?? 'sistem',
                'role'        => $actor['role'] ?? null,
                'action'      => mb_substr($action, 0, 40),
                'module'      => mb_substr($module, 0, 40),
                'target'      => $target !== null ? mb_substr($target, 0, 150) : null,
                'description' => mb_substr($description, 0, 500),
                'old_values'  => $old === null ? null : json_encode(self::mask($old), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'new_values'  => $new === null ? null : json_encode(self::mask($new), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'ip'          => $ip,
                'user_agent'  => mb_substr($ua, 0, 255),
                'created_at'  => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'Audit gagal: ' . $e->getMessage());
        }
    }

    /** Aksi yang dijalankan sistem/cron tanpa sesi pengguna. */
    public static function system(string $action, string $module, ?string $target = null, string $description = '', $new = null): void
    {
        self::log($action, $module, $target, $description, null, $new, ['id' => null, 'username' => 'sistem', 'role' => null]);
    }

    /** Hitung perbedaan field untuk audit pembaruan. @return array{0:array,1:array} */
    public static function diff(array $old, array $new): array
    {
        $o = [];
        $n = [];
        foreach ($new as $k => $v) {
            if (! array_key_exists($k, $old)) {
                continue;
            }
            if ((string) $old[$k] !== (string) $v) {
                $o[$k] = $old[$k];
                $n[$k] = $v;
            }
        }

        return [$o, $n];
    }

    private static function mask($data)
    {
        if (is_array($data)) {
            $out = [];
            foreach ($data as $k => $v) {
                $out[$k] = (is_string($k) && in_array(strtolower($k), self::SECRET_KEYS, true) && $v !== '' && $v !== null) ? '***' : self::mask($v);
            }

            return $out;
        }

        return $data;
    }
}
