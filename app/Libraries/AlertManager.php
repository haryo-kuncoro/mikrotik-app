<?php

namespace App\Libraries;

/**
 * Membuat peringatan (tabel alerts) dengan cooldown agar tidak membanjiri,
 * lalu mengirim notifikasi Telegram bila diaktifkan.
 */
class AlertManager
{
    private const ICONS = ['info' => 'ℹ️', 'warning' => '⚠️', 'error' => '🔴', 'critical' => '🚨', 'ok' => '✅'];

    public static function raise(?int $routerId, string $type, string $severity, string $title, string $message = '', ?int $cooldownMin = null, ?string $routerName = null): ?int
    {
        $db       = db_connect();
        $cooldown = $cooldownMin ?? Settings::int('alert_cooldown', 30);
        $since    = date('Y-m-d H:i:s', time() - $cooldown * 60);

        $b = $db->table('alerts')->where('type', $type)->where('created_at >=', $since);
        $routerId === null ? $b->where('router_id', null) : $b->where('router_id', $routerId);
        if ($b->countAllResults() > 0) {
            return null; // masih dalam masa cooldown
        }

        $db->table('alerts')->insert([
            'router_id'  => $routerId,
            'type'       => $type,
            'severity'   => $severity,
            'title'      => mb_substr($title, 0, 150),
            'message'    => $message,
            'status'     => 'open',
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        $id = (int) $db->insertID();

        if (Telegram::enabled()) {
            $name = $routerName;
            if ($name === null && $routerId !== null) {
                $name = (string) ($db->table('routers')->select('nama')->where('id', $routerId)->get()->getRow('nama') ?? '');
            }
            $text = (self::ICONS[$severity] ?? '⚠️') . ' <b>' . Telegram::e($title) . '</b>' . "\n"
                . ($name ? '🖥 Router: <b>' . Telegram::e($name) . '</b>' . "\n" : '')
                . ($message !== '' ? Telegram::e($message) . "\n" : '')
                . '🕒 ' . date('d M Y H:i:s') . ' (' . Telegram::e(Settings::get('app_name')) . ')';
            [$ok] = Telegram::send($text);
            $db->table('alerts')->where('id', $id)->update(['notified' => $ok ? 1 : 0, 'notified_at' => $ok ? date('Y-m-d H:i:s') : null]);
        }

        return $id;
    }

    /** Tandai alert terbuka sebagai selesai; kirim pemberitahuan pulih jika diminta. */
    public static function resolve(?int $routerId, string $type, ?string $recoveryTitle = null, ?string $routerName = null, string $recoveryMsg = ''): void
    {
        $db = db_connect();
        $b  = $db->table('alerts')->where('type', $type)->where('status', 'open');
        $routerId === null ? $b->where('router_id', null) : $b->where('router_id', $routerId);
        $open = $b->countAllResults() > 0;

        $b = $db->table('alerts')->where('type', $type)->where('status', 'open');
        $routerId === null ? $b->where('router_id', null) : $b->where('router_id', $routerId);
        $b->update(['status' => 'resolved', 'ack_at' => date('Y-m-d H:i:s')]);

        if ($open && $recoveryTitle && Telegram::enabled()) {
            Telegram::send(self::ICONS['ok'] . ' <b>' . Telegram::e($recoveryTitle) . '</b>' . "\n"
                . ($routerName ? '🖥 Router: <b>' . Telegram::e($routerName) . '</b>' . "\n" : '')
                . ($recoveryMsg !== '' ? Telegram::e($recoveryMsg) . "\n" : '')
                . '🕒 ' . date('d M Y H:i:s'));
        }
    }
}
