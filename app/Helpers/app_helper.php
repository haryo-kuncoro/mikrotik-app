<?php

use Config\Access;

if (! function_exists('can')) {
    function can(string $permission): bool
    {
        return Access::can(session()->get('role'), $permission);
    }
}

if (! function_exists('role_label')) {
    function role_label(?string $role): string
    {
        return Access::ROLE_LABELS[$role ?? ''] ?? (string) $role;
    }
}

if (! function_exists('fmt_bytes')) {
    function fmt_bytes($b, int $dec = 2): string
    {
        $b = (float) $b;
        $u = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
        $i = 0;
        while ($b >= 1024 && $i < count($u) - 1) {
            $b /= 1024;
            $i++;
        }

        return number_format($b, $i === 0 ? 0 : $dec, ',', '.') . ' ' . $u[$i];
    }
}

if (! function_exists('fmt_bps')) {
    function fmt_bps($b, int $dec = 2): string
    {
        $b = (float) $b;
        $u = ['bps', 'Kbps', 'Mbps', 'Gbps', 'Tbps'];
        $i = 0;
        while ($b >= 1000 && $i < count($u) - 1) {
            $b /= 1000;
            $i++;
        }

        return number_format($b, $i === 0 ? 0 : $dec, ',', '.') . ' ' . $u[$i];
    }
}

if (! function_exists('fmt_dt')) {
    function fmt_dt(?string $dt, string $format = 'd M Y H:i'): string
    {
        if (! $dt) {
            return '-';
        }
        $ts = strtotime($dt);

        return $ts ? date($format, $ts) : '-';
    }
}

if (! function_exists('time_ago')) {
    function time_ago(?string $dt): string
    {
        if (! $dt) {
            return 'belum pernah';
        }
        $d = time() - (int) strtotime($dt);
        if ($d < 5) {
            return 'baru saja';
        }
        if ($d < 60) {
            return $d . ' dtk lalu';
        }
        if ($d < 3600) {
            return floor($d / 60) . ' mnt lalu';
        }
        if ($d < 86400) {
            return floor($d / 3600) . ' jam lalu';
        }

        return floor($d / 86400) . ' hari lalu';
    }
}

if (! function_exists('status_badge')) {
    function status_badge(?string $status): string
    {
        $map = [
            'online'  => ['success', 'Online'],
            'offline' => ['danger', 'Offline'],
            'unknown' => ['secondary', 'Belum diketahui'],
        ];
        [$c, $l] = $map[$status ?? 'unknown'] ?? $map['unknown'];

        return '<span class="badge badge-soft-' . $c . '"><i class="bi bi-circle-fill me-1" style="font-size:.5rem"></i>' . $l . '</span>';
    }
}

if (! function_exists('severity_badge')) {
    function severity_badge(?string $sev): string
    {
        $map = ['info' => 'info', 'warning' => 'warning', 'error' => 'danger', 'critical' => 'danger'];
        $c   = $map[$sev ?? 'info'] ?? 'secondary';

        return '<span class="badge badge-soft-' . $c . ' text-uppercase">' . esc($sev ?? '-') . '</span>';
    }
}

if (! function_exists('flash_json')) {
    /** Kirim flash message tipe SweetAlert. */
    function flash_alert(string $type, string $msg)
    {
        return session()->setFlashdata('alert', ['type' => $type, 'msg' => $msg]);
    }
}

if (! function_exists('nav_active')) {
    function nav_active(string ...$prefixes): string
    {
        $path = trim(service('request')->getUri()->getPath(), '/');
        foreach ($prefixes as $p) {
            if ($path === $p || str_starts_with($path, $p . '/')) {
                return 'active';
            }
        }

        return '';
    }
}

if (! function_exists('asset')) {
    /** URL aset publik + cache busting berdasarkan waktu modifikasi file. */
    function asset(string $path): string
    {
        $file = FCPATH . 'assets/' . $path;

        return base_url('assets/' . $path) . (is_file($file) ? '?v=' . filemtime($file) : '');
    }
}

if (! function_exists('app_name')) {
    function app_name(): string
    {
        static $n = null;

        return $n ??= \App\Libraries\Settings::get('app_name', 'MikroTik Monitor');
    }
}

if (! function_exists('open_alert_count')) {
    function open_alert_count(): int
    {
        static $n = null;
        if ($n === null) {
            try {
                $n = \App\Libraries\RouterScope::apply(db_connect()->table('alerts')->where('status', 'open'), 'router_id')->countAllResults();
            } catch (\Throwable $e) {
                $n = 0;
            }
        }

        return $n;
    }
}

if (! function_exists('csp_nonce')) {
    function csp_nonce(): string
    {
        return \App\Libraries\Csp::nonce();
    }
}

if (! function_exists('per_page')) {
    /** Jumlah baris per halaman dari ?per_page= (hanya nilai yang diizinkan). */
    function per_page(int $default = 20): int
    {
        $v = (int) service('request')->getGet('per_page');

        return in_array($v, [10, 20, 50, 100], true) ? $v : $default;
    }
}
