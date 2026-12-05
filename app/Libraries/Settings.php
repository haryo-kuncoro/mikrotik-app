<?php

namespace App\Libraries;

class Settings
{
    /** Pengaturan yang nilainya dienkripsi di database. */
    public const SECRETS = ['telegram_token', 'turnstile_secret'];

    public const DEFAULTS = [
        'app_name'               => 'MikroTik Monitor',
        // Telegram
        'telegram_enabled'       => '0',
        'telegram_token'         => '',
        'telegram_chat_ids'      => '',
        // Ambang peringatan
        'thr_cpu'                => '90', // 0 = nonaktif (berlaku juga untuk ambang lain bertanda 0 = off)
        'thr_cpu_samples'        => '3',
        'thr_mem'                => '90',
        'thr_traffic_factor'     => '3',
        'thr_traffic_min_mbps'   => '10',
        'thr_traffic_drop_pct'   => '5',  // 0 = nonaktif; peringatan bila trafik < n% rata-rata 24 jam
        'thr_failed_login'       => '10',
        'thr_device_mbps'        => '50', // 0 = nonaktif; peringatan bila satu perangkat melewati laju ini
        'alert_cooldown'         => '30',
        'risky_keywords'         => 'login failure,failed to log in,invalid user,authentication failed,bad password,brute,port scan,attack,flood,rejected,denied',
        // Retensi (hari). Rekap per jam disimpan permanen untuk laporan.
        'retention_samples_days' => '30',
        'retention_logs_days'    => '90',
        'retention_alerts_days'  => '180',
        'retention_audit_days'   => '0', // 0 = simpan selamanya
        'retention_devices_days' => '400',
        'track_devices'          => '1',
        'track_domains'          => '1',
        'retention_domains_days' => '90',
        'flow_enabled'           => '1', // terima Traffic Flow (NetFlow v5) dari router
        'flow_port'              => '2055',
        'dns_stat'               => '',  // diisi poller (status baca DNS cache)
        'flow_stat'              => '',  // diisi collector (status terakhir), bukan pengaturan
        // Backup
        'backup_auto'            => '1',
        'backup_keep'            => '14',
        // Keamanan login
        'login_max_attempts'     => '5',
        'login_lock_minutes'     => '15',
        'captcha_mode'           => 'local', // local | turnstile
        'turnstile_site'         => '',
        'turnstile_secret'       => '',
        // Sistem
        'cron_token'             => '',
        'last_maintenance'       => '',
        'last_backup'            => '',
    ];

    private static ?array $cache = null;

    public static function flush(): void
    {
        self::$cache = null;
    }

    /** @return array<string,string> */
    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $data = self::DEFAULTS;
        try {
            foreach (db_connect()->table('settings')->get()->getResultArray() as $r) {
                $v = (string) $r['svalue'];
                if (in_array($r['skey'], self::SECRETS, true)) {
                    $v = Crypt::decrypt($v);
                }
                $data[$r['skey']] = $v;
            }
        } catch (\Throwable $e) {
            // tabel belum ada (sebelum migrasi) -> pakai default
        }

        return self::$cache = $data;
    }

    public static function get(string $key, ?string $default = null): string
    {
        $all = self::all();

        return $all[$key] ?? ($default ?? '');
    }

    public static function int(string $key, int $default = 0): int
    {
        $v = self::get($key);

        return $v === '' ? $default : (int) $v;
    }

    public static function float(string $key, float $default = 0.0): float
    {
        $v = self::get($key);

        return $v === '' ? $default : (float) $v;
    }

    public static function bool(string $key): bool
    {
        return in_array(self::get($key), ['1', 'true', 'on', 'yes'], true);
    }

    public static function set(string $key, string $value): void
    {
        $stored = in_array($key, self::SECRETS, true) ? Crypt::encrypt($value) : $value;
        $b      = db_connect()->table('settings');
        $exists = $b->where('skey', $key)->countAllResults() > 0;
        $b      = db_connect()->table('settings');
        if ($exists) {
            $b->where('skey', $key)->update(['svalue' => $stored, 'updated_at' => date('Y-m-d H:i:s')]);
        } else {
            $b->insert(['skey' => $key, 'svalue' => $stored, 'updated_at' => date('Y-m-d H:i:s')]);
        }
        if (self::$cache !== null) {
            self::$cache[$key] = $value;
        }
    }

    /** Token cron: dibuat otomatis jika belum ada. */
    public static function cronToken(): string
    {
        $t = self::get('cron_token');
        if ($t === '') {
            $t = bin2hex(random_bytes(20));
            self::set('cron_token', $t);
        }

        return $t;
    }
}
