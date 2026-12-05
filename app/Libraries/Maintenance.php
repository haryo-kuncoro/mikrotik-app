<?php

namespace App\Libraries;

/**
 * Pekerjaan berkala (maks. sekali per jam): hapus data mentah lama, backup otomatis harian,
 * dan deteksi percobaan login mencurigakan.
 */
class Maintenance
{
    public function runIfDue(): void
    {
        $last = Settings::get('last_maintenance');
        if ($last !== '' && (time() - (int) strtotime($last)) < 3300) {
            return;
        }
        Settings::set('last_maintenance', date('Y-m-d H:i:s'));
        $this->run();
    }

    public function run(): void
    {
        $db = db_connect();

        $cut = static fn (int $days) => date('Y-m-d H:i:s', time() - max(1, $days) * 86400);

        $d = Settings::int('retention_samples_days', 30);
        $db->table('traffic_samples')->where('recorded_at <', $cut($d))->delete();
        $db->table('router_metrics')->where('recorded_at <', $cut($d))->delete();
        $db->table('device_traffic_daily')->where('day <', date('Y-m-d', time() - max(1, Settings::int('retention_devices_days', 400)) * 86400))->delete();
        $db->table('device_domain_daily')->where('day <', date('Y-m-d', time() - max(1, Settings::int('retention_domains_days', 90)) * 86400))->delete();
        $db->table('router_logs')->where('log_time <', $cut(Settings::int('retention_logs_days', 90)))->delete();
        $db->table('alerts')->where('status !=', 'open')->where('created_at <', $cut(Settings::int('retention_alerts_days', 180)))->delete();
        $db->table('login_attempts')->where('created_at <', $cut(30))->delete();
        $ad = Settings::int('retention_audit_days', 0);
        if ($ad > 0) {
            $db->table('audit_logs')->where('created_at <', $cut($ad))->delete();
        }

        // Percobaan login gagal beruntun (indikasi brute force)
        $limit = Settings::int('thr_failed_login', 10);
        if ($limit > 0) {
            $n = $db->table('login_attempts')->where('success', 0)->where('created_at >=', date('Y-m-d H:i:s', time() - 600))->countAllResults();
            if ($n >= $limit) {
                AlertManager::raise(null, 'login_bruteforce', 'warning', 'Banyak percobaan login gagal',
                    "{$n} percobaan login gagal dalam 10 menit terakhir pada aplikasi ini.", 30);
            }
        }

        // Backup otomatis harian
        if (Settings::bool('backup_auto') && substr(Settings::get('last_backup'), 0, 10) !== date('Y-m-d')) {
            [$ok, $msg, $name] = BackupService::create('auto');
            Audit::system($ok ? 'backup_auto' : 'backup_auto_gagal', 'backup', $name, $msg);
            if (! $ok) {
                AlertManager::raise(null, 'backup_failed', 'error', 'Backup otomatis gagal', $msg, 360);
            }
        }
    }
}
