<?php

namespace App\Libraries;

/**
 * Mengambil data dari router (CPU, memori, trafik, pengguna aktif, log), menyimpannya,
 * membuat rekap per jam, dan mengevaluasi kondisi tidak normal untuk peringatan.
 */
class Poller
{
    /** Tipe interface fisik: dihitung sebagai "total trafik" jika WAN tidak ditentukan (menghindari hitung ganda bridge/vlan). */
    private const PHYSICAL = ['ether', 'sfp', 'sfp-sfpplus', 'qsfpplus', 'wlan', 'wifi', 'lte', 'combo', 'cap'];
    private const GAP_LIMIT = 1800; // detik; selisih polling lebih besar dianggap celah data

    /** @return array{polled:int, ok:int, failed:int, skipped:int, locked:bool} */
    public function pollAll(bool $force = false): array
    {
        $summary = ['polled' => 0, 'ok' => 0, 'failed' => 0, 'skipped' => 0, 'locked' => false, 'pending_migration' => false];

        // Setelah update versi, tunggu superadmin menjalankan migrasi (hindari error skema di cron)
        if (MigrationService::pendingCount() > 0) {
            $summary['pending_migration'] = true;
            log_message('warning', 'Polling ditunda: ada migrasi database tertunda.');

            return $summary;
        }

        $dir = WRITEPATH . 'locks';
        if (! is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $lock = fopen($dir . '/poll.lock', 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            $summary['locked'] = true;

            return $summary;
        }

        try {
            $routers = db_connect()->table('routers')->where('deleted_at', null)->where('is_active', 1)->get()->getResultArray();
            foreach ($routers as $r) {
                $interval = max(30, (int) $r['poll_interval']);
                if (! $force && $r['last_poll'] !== null && (time() - strtotime($r['last_poll'])) < $interval - 5) {
                    $summary['skipped']++;
                    continue;
                }
                $res = $this->pollRouter($r);
                $summary['polled']++;
                $res['ok'] ? $summary['ok']++ : $summary['failed']++;
            }
            (new Maintenance())->runIfDue();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        return $summary;
    }

    /** @return array<string,mixed> */
    public function pollRouter(array $r): array
    {
        $db  = db_connect();
        $now = date('Y-m-d H:i:s');
        $rid = (int) $r['id'];

        try {
            $api = new RouterOSClient($r['host'], (int) $r['port'], (bool) $r['use_ssl'], (bool) $r['ssl_verify'], 5);
            $api->connect($r['api_username'], Crypt::decrypt($r['api_password']));

            $res   = $api->comm('/system/resource/print')[0] ?? [];
            $ident = $api->comm('/system/identity/print')[0]['name'] ?? ($r['identity'] ?? '');

            $ifaces = $api->comm('/interface/print', ['.proplist' => 'name,type,running,disabled,comment,rx-byte,tx-byte']);

            $hotspot = $this->optionalCount($api, '/ip/hotspot/active');
            $ppp     = $this->optionalCount($api, '/ppp/active');
            $dhcp    = $this->optionalCount($api, '/ip/dhcp-server/lease', ['?status=bound']);

            $logs = [];
            try {
                $logs = $api->comm('/log/print', ['.proplist' => 'time,topics,message']);
                $logs = array_slice($logs, -300);
            } catch (RouterOSException $e) {
                log_message('warning', 'Log router #' . $rid . ' tidak terbaca: ' . $e->getMessage());
            }
            $api->close();
        } catch (RouterOSException $e) {
            return $this->handleFailure($r, $e->getMessage(), $now);
        }

        // ---- Metrik sistem ----
        $memTotal = (int) ($res['total-memory'] ?? 0);
        $memFree  = (int) ($res['free-memory'] ?? 0);
        $memUsed  = max(0, $memTotal - $memFree);
        $memPct   = $memTotal > 0 ? (int) round($memUsed * 100 / $memTotal) : 0;
        $cpu      = (int) ($res['cpu-load'] ?? 0);

        // ---- Trafik per interface ----
        $prev = [];
        foreach ($db->table('interface_state')->where('router_id', $rid)->get()->getResultArray() as $p) {
            $prev[$p['name']] = $p;
        }
        $hour      = date('Y-m-d H:00:00');
        $samples   = [];
        $totalRx   = 0;
        $totalTx   = 0;
        $wan       = trim((string) ($r['wan_interface'] ?? ''));
        $wanDown   = false;

        foreach ($ifaces as $i) {
            $name = (string) ($i['name'] ?? '');
            if ($name === '') {
                continue;
            }
            $type     = (string) ($i['type'] ?? '');
            $running  = ($i['running'] ?? 'false') === 'true' ? 1 : 0;
            $disabled = ($i['disabled'] ?? 'false') === 'true' ? 1 : 0;
            $rx       = (int) ($i['rx-byte'] ?? 0);
            $tx       = (int) ($i['tx-byte'] ?? 0);
            $isTotal  = $wan !== '' ? ($name === $wan ? 1 : 0) : (in_array($type, self::PHYSICAL, true) ? 1 : 0);

            if ($wan !== '' && $name === $wan && ! $running) {
                $wanDown = true;
            }

            $rxDelta = 0;
            $txDelta = 0;
            $rxBps   = 0;
            $txBps   = 0;
            if (isset($prev[$name]) && $prev[$name]['polled_at']) {
                $elapsed = max(1, time() - strtotime($prev[$name]['polled_at']));
                $rxDelta = $rx >= (int) $prev[$name]['rx_byte'] ? $rx - (int) $prev[$name]['rx_byte'] : $rx; // counter reset
                $txDelta = $tx >= (int) $prev[$name]['tx_byte'] ? $tx - (int) $prev[$name]['tx_byte'] : $tx;
                if ($elapsed > self::GAP_LIMIT) {
                    $rxDelta = 0;
                    $txDelta = 0; // ada celah data (cron mati / router offline): jangan menimbulkan lonjakan palsu
                } else {
                    $rxBps = (int) round($rxDelta * 8 / $elapsed);
                    $txBps = (int) round($txDelta * 8 / $elapsed);
                }
            }

            DbUtil::upsert('interface_state', ['router_id', 'name'], [
                'router_id' => $rid, 'name' => $name, 'type' => $type, 'running' => $running, 'disabled' => $disabled,
                'comment' => mb_substr((string) ($i['comment'] ?? ''), 0, 150), 'rx_byte' => $rx, 'tx_byte' => $tx,
                'rx_bps' => $rxBps, 'tx_bps' => $txBps, 'is_total' => $isTotal, 'polled_at' => $now,
            ], [], [], ['type', 'running', 'disabled', 'comment', 'rx_byte', 'tx_byte', 'rx_bps', 'tx_bps', 'is_total', 'polled_at']);

            if ($disabled || $type === 'loopback') {
                continue;
            }
            if ($isTotal) {
                $totalRx += $rxBps;
                $totalTx += $txBps;
            }
            if (isset($prev[$name])) {
                $samples[] = [
                    'router_id' => $rid, 'iface' => $name, 'rx_bps' => $rxBps, 'tx_bps' => $txBps,
                    'rx_delta' => $rxDelta, 'tx_delta' => $txDelta, 'is_total' => $isTotal, 'recorded_at' => $now,
                ];
                DbUtil::upsert('traffic_hourly', ['router_id', 'iface', 'hour_start'], [
                    'router_id' => $rid, 'iface' => $name, 'hour_start' => $hour,
                    'rx_bytes' => $rxDelta, 'tx_bytes' => $txDelta, 'rx_peak_bps' => $rxBps, 'tx_peak_bps' => $txBps,
                    'samples' => 1, 'is_total' => $isTotal,
                ], ['rx_bytes', 'tx_bytes', 'samples'], ['rx_peak_bps', 'tx_peak_bps'], ['is_total']);
            }
        }
        if ($samples) {
            $db->table('traffic_samples')->insertBatch($samples);
        }

        $db->table('router_metrics')->insert([
            'router_id' => $rid, 'cpu_load' => $cpu, 'mem_used' => $memUsed, 'mem_total' => $memTotal,
            'active_hotspot' => $hotspot, 'active_ppp' => $ppp, 'dhcp_leases' => $dhcp,
            'rx_bps' => $totalRx, 'tx_bps' => $totalTx, 'recorded_at' => $now,
        ]);
        $users = $hotspot + $ppp;
        DbUtil::upsert('metrics_hourly', ['router_id', 'hour_start'], [
            'router_id' => $rid, 'hour_start' => $hour, 'cpu_sum' => $cpu, 'cpu_max' => $cpu,
            'mem_sum' => $memPct, 'mem_max' => $memPct, 'users_sum' => $users, 'users_max' => $users,
            'dhcp_sum' => $dhcp, 'dhcp_max' => $dhcp, 'samples' => 1,
        ], ['cpu_sum', 'mem_sum', 'users_sum', 'dhcp_sum', 'samples'], ['cpu_max', 'mem_max', 'users_max', 'dhcp_max']);

        // ---- Log router ----
        [$newLogs, $newRisky, $riskyMsgs, $hasCritical] = $this->storeLogs($rid, $logs, $now);

        // ---- Status router ----
        $wasDown = ($r['status'] === 'offline') || ((int) $r['fail_count'] >= 2);
        $db->table('routers')->where('id', $rid)->update([
            'status' => 'online', 'last_poll' => $now, 'last_seen' => $now, 'last_error' => null, 'fail_count' => 0,
            'identity' => mb_substr((string) $ident, 0, 100), 'board_name' => mb_substr((string) ($res['board-name'] ?? ''), 0, 100),
            'version' => mb_substr((string) ($res['version'] ?? ''), 0, 60), 'uptime' => mb_substr((string) ($res['uptime'] ?? ''), 0, 60),
        ]);
        if ($wasDown) {
            AlertManager::resolve($rid, 'router_down', 'Router kembali online', $r['nama'], 'Koneksi API ke router pulih.');
        }

        // ---- Deteksi kondisi tidak normal ----
        $firstPoll = $r['last_poll'] === null;
        $this->evaluate($r, $cpu, $memPct, $totalRx + $totalTx, $newRisky, $riskyMsgs, $hasCritical, $wanDown, $firstPoll);

        return [
            'ok' => true, 'cpu' => $cpu, 'mem_pct' => $memPct, 'users' => $users, 'interfaces' => count($ifaces),
            'rx_bps' => $totalRx, 'tx_bps' => $totalTx, 'new_logs' => $newLogs, 'risky_logs' => $newRisky,
            'identity' => $ident, 'version' => $res['version'] ?? '',
        ];
    }

    private function optionalCount(RouterOSClient $api, string $path, array $queries = []): int
    {
        try {
            return $api->count($path, $queries);
        } catch (RouterOSException $e) {
            return 0; // paket/fitur tidak terpasang di router ini
        }
    }

    /** @return array{0:int,1:int,2:list<string>,3:bool} */
    private function storeLogs(int $rid, array $logs, string $now): array
    {
        if ($logs === []) {
            return [0, 0, [], false];
        }
        $db    = db_connect();
        $items = [];
        foreach ($logs as $l) {
            $msg = (string) ($l['message'] ?? '');
            if ($msg === '') {
                continue;
            }
            $topics = (string) ($l['topics'] ?? '');
            $time   = LogClassifier::parseTime((string) ($l['time'] ?? ''));
            $fp     = sha1($rid . '|' . $time . '|' . $topics . '|' . $msg);
            [$sev, $risky] = LogClassifier::classify($topics, $msg);
            $items[$fp] = [
                'router_id' => $rid, 'fingerprint' => $fp, 'log_time' => $time, 'topics' => mb_substr($topics, 0, 150),
                'message' => mb_substr($msg, 0, 1000), 'severity' => $sev, 'is_risky' => $risky, 'created_at' => $now,
            ];
        }
        if ($items === []) {
            return [0, 0, [], false];
        }
        $existing = [];
        foreach (array_chunk(array_keys($items), 200) as $chunk) {
            foreach ($db->table('router_logs')->select('fingerprint')->where('router_id', $rid)->whereIn('fingerprint', $chunk)->get()->getResultArray() as $e) {
                $existing[$e['fingerprint']] = true;
            }
        }
        $new   = array_values(array_diff_key($items, $existing));
        $risky = 0;
        $msgs  = [];
        $crit  = false;
        foreach ($new as $n) {
            if ($n['is_risky']) {
                $risky++;
                if (count($msgs) < 5) {
                    $msgs[] = '[' . $n['log_time'] . '] ' . $n['message'];
                }
                if ($n['severity'] === 'critical') {
                    $crit = true;
                }
            }
        }
        if ($new) {
            $db->table('router_logs')->ignore(true)->insertBatch($new);
        }

        return [count($new), $risky, $msgs, $crit];
    }

    private function evaluate(array $r, int $cpu, int $memPct, int $totalBps, int $newRisky, array $riskyMsgs, bool $hasCritical, bool $wanDown, bool $firstPoll): void
    {
        $db   = db_connect();
        $rid  = (int) $r['id'];
        $name = $r['nama'];

        // CPU tinggi (n sampel berturut-turut)
        $thr = Settings::int('thr_cpu', 90);
        $n   = max(1, Settings::int('thr_cpu_samples', 3));
        $rows = $db->table('router_metrics')->select('cpu_load')->where('router_id', $rid)->orderBy('id', 'DESC')->limit($n)->get()->getResultArray();
        if (count($rows) >= $n && min(array_column($rows, 'cpu_load')) >= $thr) {
            AlertManager::raise($rid, 'cpu_high', $cpu >= 98 ? 'critical' : 'warning', "CPU tinggi ({$cpu}%)", "Beban CPU ≥ {$thr}% selama {$n} polling berturut-turut.", null, $name);
        } elseif ($cpu < $thr - 10) {
            AlertManager::resolve($rid, 'cpu_high');
        }

        // Memori tinggi
        $thrM = Settings::int('thr_mem', 90);
        if ($memPct >= $thrM) {
            AlertManager::raise($rid, 'mem_high', 'warning', "Memori tinggi ({$memPct}%)", "Pemakaian memori ≥ {$thrM}%.", null, $name);
        } elseif ($memPct < $thrM - 10) {
            AlertManager::resolve($rid, 'mem_high');
        }

        // Interface WAN mati
        if ($wanDown) {
            AlertManager::raise($rid, 'wan_down', 'critical', 'Interface WAN mati', 'Interface ' . $r['wan_interface'] . ' tidak running.', 10, $name);
        } else {
            AlertManager::resolve($rid, 'wan_down', 'Interface WAN kembali normal', $name);
        }

        // Trafik tidak normal dibanding rata-rata 24 jam terakhir
        $factor = max(1.5, Settings::float('thr_traffic_factor', 3));
        $floor  = Settings::float('thr_traffic_min_mbps', 10) * 1000000;
        $base   = $db->table('router_metrics')->select('AVG(rx_bps + tx_bps) AS a, COUNT(*) AS c', false)
            ->where('router_id', $rid)
            ->where('recorded_at >=', date('Y-m-d H:i:s', time() - 86400))
            ->where('recorded_at <', date('Y-m-d H:i:s', time() - 600))->get()->getRowArray();
        if ($base && (int) $base['c'] >= 60) {
            $avg   = (float) $base['a'];
            $limit = max($avg * $factor, $floor);
            $last3 = $db->table('router_metrics')->select('(rx_bps + tx_bps) AS t', false)->where('router_id', $rid)->orderBy('id', 'DESC')->limit(3)->get()->getResultArray();
            if (count($last3) === 3 && min(array_column($last3, 't')) > $limit) {
                AlertManager::raise($rid, 'traffic_spike', 'warning', 'Lonjakan trafik tidak normal',
                    sprintf('Trafik %s, rata-rata 24 jam %s (ambang %s).', self::mbps($totalBps), self::mbps((int) $avg), self::mbps((int) $limit)), null, $name);
            }
            if ($avg > $floor) {
                $last5 = $db->table('router_metrics')->select('(rx_bps + tx_bps) AS t', false)->where('router_id', $rid)->orderBy('id', 'DESC')->limit(5)->get()->getResultArray();
                if (count($last5) === 5 && max(array_column($last5, 't')) < $avg * 0.05) {
                    AlertManager::raise($rid, 'traffic_drop', 'warning', 'Trafik turun drastis',
                        sprintf('Trafik %s jauh di bawah rata-rata 24 jam %s. Periksa uplink/ISP.', self::mbps($totalBps), self::mbps((int) $avg)), null, $name);
                }
            }
        }

        // Log berisiko baru (tidak memicu notifikasi pada polling pertama = backlog lama)
        if ($newRisky > 0 && ! $firstPoll) {
            AlertManager::raise($rid, 'risky_log', $hasCritical ? 'critical' : 'warning', "{$newRisky} log berisiko baru",
                implode("\n", $riskyMsgs), 10, $name);
        }
    }

    private function handleFailure(array $r, string $error, string $now): array
    {
        $db   = db_connect();
        $fail = (int) $r['fail_count'] + 1;
        $upd  = ['last_poll' => $now, 'last_error' => mb_substr($error, 0, 255), 'fail_count' => $fail];
        if ($fail >= 2) {
            $upd['status'] = 'offline';
        }
        $db->table('routers')->where('id', $r['id'])->update($upd);
        if ($fail >= 2) {
            AlertManager::raise((int) $r['id'], 'router_down', 'critical', 'Router tidak dapat dihubungi', $error, 60, $r['nama']);
        }

        return ['ok' => false, 'error' => $error];
    }

    public static function mbps(int|float $bps): string
    {
        return number_format($bps / 1000000, 2, ',', '.') . ' Mbps';
    }
}
