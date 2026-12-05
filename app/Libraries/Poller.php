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
    private const LOG_EVERY = 60;   // mode loop: log router dibaca paling sering tiap 60 detik (berat, tidak perlu tiap siklus)

    /** Mode loop: koneksi API dipertahankan antar siklus (1 login per proses, bukan per polling). */
    private bool $keepOpen = false;

    /** @var array<int,RouterOSClient> */
    private array $conns = [];

    /** @var array<int,int> */
    private array $logAt = [];

    public function keepOpen(bool $on = true): void
    {
        $this->keepOpen = $on;
    }

    public function closeAll(): void
    {
        foreach ($this->conns as $c) {
            $c->close();
        }
        $this->conns = [];
    }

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

        try {
            GroupEnforcer::tick(); // jadwal grup perangkat → status efektif (notifikasi bila berubah)
        } catch (\Throwable $e) {
            log_message('warning', 'Tick grup gagal: ' . $e->getMessage());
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
                $interval = max(10, (int) $r['poll_interval']);
                if (! $force && $r['last_poll'] !== null && (time() - strtotime($r['last_poll'])) < $interval - min(5, intdiv($interval, 5))) {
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

        $attempt = 0;
        while (true) {
            try {
            $reused = $this->keepOpen && isset($this->conns[$rid]);
            if ($reused) {
                $api = $this->conns[$rid];
            } else {
                $api = new RouterOSClient($r['host'], (int) $r['port'], (bool) $r['use_ssl'], (bool) $r['ssl_verify'], 5);
                $api->connect($r['api_username'], Crypt::decrypt($r['api_password']));
            }

            $res   = $api->comm('/system/resource/print')[0] ?? [];
            $ident = $api->comm('/system/identity/print')[0]['name'] ?? ($r['identity'] ?? '');

            $ifaces = $api->comm('/interface/print', ['.proplist' => 'name,type,running,disabled,comment,rx-byte,tx-byte']);

            $hotspot = $this->optionalCount($api, '/ip/hotspot/active');
            $ppp     = $this->optionalCount($api, '/ppp/active');
            $dhcp    = $this->optionalCount($api, '/ip/dhcp-server/lease', ['?status=bound']);

            $logs = [];
            try {
                if ($this->keepOpen && isset($this->logAt[$rid]) && time() - $this->logAt[$rid] < self::LOG_EVERY) {
                    throw new RouterOSException('lewati');
                }
                $this->logAt[$rid] = time();
                $logs = $api->comm('/log/print', ['.proplist' => 'time,topics,message']);
                $logs = array_slice($logs, -300);
            } catch (RouterOSException $e) {
                if ($e->getMessage() !== 'lewati') {
                    log_message('warning', 'Log router #' . $rid . ' tidak terbaca: ' . $e->getMessage());
                }
            }
            $devRaw = Settings::bool('track_devices') ? $this->fetchDevices($api, $rid, (string) ($r['wan_interface'] ?? '')) : null;
            try {
                if (GroupEnforcer::needsSync($rid)) {
                    GroupEnforcer::syncRouter($api, $r); // pakai koneksi yang sama: tanpa login tambahan
                }
            } catch (\Throwable $e) {
                log_message('warning', 'Sinkron grup router #' . $rid . ' gagal: ' . $e->getMessage());
            }
            if ($this->keepOpen) {
                $this->conns[$rid] = $api;
            } else {
                $api->close();
            }
            break;
            } catch (RouterOSException $e) {
                unset($this->conns[$rid]);
                if (isset($api)) {
                    $api->close();
                }
                if (! empty($reused) && $attempt++ === 0) {
                    continue; // koneksi lama mungkin sudah ditutup router: coba sekali dengan koneksi baru
                }

                return $this->handleFailure($r, $e->getMessage(), $now);
            }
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

        if ($devRaw !== null) {
            try {
                $devRaw['router_name'] = (string) $r['nama'];
                $this->storeDevices($rid, $devRaw, $ifaces, $now, $r['last_poll'] ?? null);
            } catch (\Throwable $e) {
                log_message('warning', 'Trafik perangkat router #' . $rid . ' gagal disimpan: ' . $e->getMessage());
            }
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
        [$newLogs, $newRisky, $riskyMsgs, $hasCritical] = $this->storeLogs($rid, $logs, $now, (string) $r['api_username']);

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

    /**
     * Ambil data perangkat dari router (hanya baca).
     * Tiap bagian opsional: bila fitur tidak ada/tidak diizinkan, bagian itu null.
     *
     * @return array<string,mixed>
     */
    private function fetchDevices(RouterOSClient $api, int $rid, string $wan = ''): array
    {
        $out = ['hotspot' => null, 'ppp' => null, 'leases' => null, 'addrs' => null];
        $try = static function (callable $fn) {
            try {
                return $fn();
            } catch (RouterOSException $e) {
                return null;
            }
        };
        $out['hotspot'] = $try(fn () => array_slice($api->comm('/ip/hotspot/active/print', ['.proplist' => '.id,user,address,mac-address,bytes-in,bytes-out']), 0, 5000));
        $out['ppp']     = $try(fn () => array_slice($api->comm('/ppp/active/print', ['.proplist' => 'name,service,address,caller-id']), 0, 5000));

        // Peta IP→perangkat untuk Traffic Flow (cukup tiap 60 detik; lease bisa ribuan baris)
        if (Settings::bool('track_devices') && cache()->get('devmap_sync_' . $rid) === null) {
            // semua lease (bound + statis yang sedang offline); disaring di DeviceMap
            $out['leases'] = $try(fn () => array_slice($api->comm('/ip/dhcp-server/lease/print', ['.proplist' => 'address,mac-address,host-name,comment,status,dynamic,disabled']), 0, 5000));
            // tabel ARP: menjangkau perangkat ber-IP statis yang tidak muncul di DHCP
            $out['arp']    = $try(fn () => array_slice($api->comm('/ip/arp/print', ['.proplist' => 'address,mac-address,interface,comment,dynamic,invalid']), 0, 5000));
            $out['wan']    = $wan;
            $out['addrs']  = $try(fn () => $api->comm('/ip/address/print', ['.proplist' => 'address']));
            $out['map_due'] = true;
            if (Settings::bool('track_domains') && Settings::bool('flow_enabled')) {
                try {
                    $dns = $api->comm('/ip/dns/cache/print', ['.proplist' => 'name,type,data']);
                    $out['dns'] = array_slice($dns, 0, 20000);
                } catch (RouterOSException $e) {
                    $out['dns'] = [];
                    $out['dns_err'] = mb_substr($e->getMessage(), 0, 150);
                }
            }
        }

        return $out;
    }

    /** @param array<string,mixed> $raw */
    private function storeDevices(int $rid, array $raw, array $ifaces, string $now, ?string $lastPoll = null): void
    {
        $db  = db_connect();
        $day = substr($now, 0, 10);
        // Selang sejak polling sebelumnya (untuk laju puncak); 0 = tidak valid (pertama kali / ada celah data)
        $elapsed = $lastPoll ? time() - strtotime($lastPoll) : 0;
        if ($elapsed < 1 || $elapsed > self::GAP_LIMIT) {
            $elapsed = 0;
        }
        $bps = static fn (int $bytes, bool $valid): int => ($valid && $elapsed > 0) ? (int) round($bytes * 8 / $elapsed) : 0;

        $prev = [];
        foreach ($db->table('device_state')->where('router_id', $rid)->get()->getResultArray() as $p) {
            $prev[$p['kind'] . '|' . $p['ref']] = $p;
        }
        $kindKnown = [];
        foreach ($prev as $k => $_) {
            $kindKnown[explode('|', $k, 2)[0]] = true;
        }

        $acc   = []; // source|dev_key => data
        $state = []; // kind => [ref => [in,out]]
        $add   = static function (string $source, string $key, string $name, string $ip, string $mac, int $down, int $up, int $pd = 0, int $pu = 0) use (&$acc): void {
            if ($down <= 0 && $up <= 0) {
                return;
            }
            $k = $source . '|' . $key;
            if (! isset($acc[$k])) {
                $acc[$k] = ['source' => $source, 'dev_key' => $key, 'name' => $name, 'ip' => $ip, 'mac' => $mac, 'down' => 0, 'up' => 0, 'pd' => 0, 'pu' => 0];
            }
            $acc[$k]['down'] += $down;
            $acc[$k]['up']   += $up;
            $acc[$k]['pd']    = max($acc[$k]['pd'], $pd);
            $acc[$k]['pu']    = max($acc[$k]['pu'], $pu);
        };
        $delta = static function (array $prev, string $kind, string $ref, int $cur, int $kindKnownFlag, string $col) : int {
            $pk = $kind . '|' . $ref;
            if (isset($prev[$pk])) {
                $old = (int) $prev[$pk][$col];

                return $cur >= $old ? $cur - $old : $cur; // sesi/counter di-reset
            }

            return $kindKnownFlag ? $cur : 0; // sesi baru → hitung semua; pertama kali dilihat → hanya baseline
        };
        $isMac = static fn (string $m) => (bool) preg_match('/^([0-9A-F]{2}:){5}[0-9A-F]{2}$/i', $m);

        // ---- Hotspot: bytes-in = dari pengguna (upload), bytes-out = ke pengguna (download) ----
        if (is_array($raw['hotspot'])) {
            $known = isset($kindKnown['hotspot']) ? 1 : 0;
            foreach ($raw['hotspot'] as $h) {
                $ref = (string) ($h['.id'] ?? '');
                if ($ref === '') {
                    continue;
                }
                $in  = (int) ($h['bytes-in'] ?? 0);
                $out = (int) ($h['bytes-out'] ?? 0);
                $state['hotspot'][$ref] = [$in, $out];
                $mac = strtoupper((string) ($h['mac-address'] ?? ''));
                $key = $isMac($mac) ? strtolower($mac) : 'u:' . ($h['user'] ?? $ref);
                $dd = $delta($prev, 'hotspot', $ref, $out, $known, 'out_byte');
                $du = $delta($prev, 'hotspot', $ref, $in, $known, 'in_byte');
                $ok = isset($prev['hotspot|' . $ref]); // sesi baru: selang tidak diketahui, jangan hitung puncak
                $add('hotspot', $key, (string) ($h['user'] ?? ''), (string) ($h['address'] ?? ''), $isMac($mac) ? $mac : '', $dd, $du, $bps($dd, $ok), $bps($du, $ok));
            }
        }

        // ---- PPP: counter dari interface dinamis <service-nama>; rx = dari pelanggan (upload), tx = ke pelanggan (download) ----
        if (is_array($raw['ppp'])) {
            $known = isset($kindKnown['ppp']) ? 1 : 0;
            $byName = [];
            foreach ($ifaces as $i) {
                $byName[(string) ($i['name'] ?? '')] = $i;
            }
            foreach ($raw['ppp'] as $a) {
                $name = (string) ($a['name'] ?? '');
                $svc  = (string) ($a['service'] ?? '');
                $if   = $byName['<' . $svc . '-' . $name . '>'] ?? ($byName[$name] ?? null);
                if ($name === '' || $if === null) {
                    continue;
                }
                $ref = $name;
                $in  = (int) ($if['rx-byte'] ?? 0);
                $out = (int) ($if['tx-byte'] ?? 0);
                $state['ppp'][$ref] = [$in, $out];
                $cid = strtoupper((string) ($a['caller-id'] ?? ''));
                $dd = $delta($prev, 'ppp', $ref, $out, $known, 'out_byte');
                $du = $delta($prev, 'ppp', $ref, $in, $known, 'in_byte');
                $ok = isset($prev['ppp|' . $ref]);
                $add('ppp', 'p:' . $name, $name, (string) ($a['address'] ?? ''), $isMac($cid) ? $cid : '', $dd, $du, $bps($dd, $ok), $bps($du, $ok));
            }
        }

        DeviceLive::publish($rid, (string) ($raw['router_name'] ?? ''), $acc, 'topnow_' . $rid);

        if (! empty($raw['map_due'])) {
            DeviceMap::sync($rid, $raw);
            if (isset($raw['dns'])) {
                try {
                    $n = $raw['dns'] ? DnsMap::sync($rid, $raw['dns']) : 0;
                    $st = json_decode(Settings::get('dns_stat') ?: '[]', true) ?: [];
                    $st[$rid] = ['at' => time(), 'entries' => count($raw['dns']), 'new' => $n, 'err' => (string) ($raw['dns_err'] ?? '')];
                    Settings::set('dns_stat', json_encode($st));
                } catch (\Throwable $e) {
                    log_message('error', 'DnsMap: ' . $e->getMessage());
                }
            }
            cache()->save('devmap_sync_' . $rid, 1, 60);
        }

        $db->transStart();
        foreach ($acc as $a) {
            DbUtil::upsert('device_traffic_daily', ['router_id', 'day', 'dev_key', 'source'], [
                'router_id' => $rid, 'day' => $day, 'dev_key' => mb_substr($a['dev_key'], 0, 80), 'source' => $a['source'],
                'name' => mb_substr($a['name'], 0, 100), 'ip' => mb_substr($a['ip'], 0, 45), 'mac' => $a['mac'],
                'down_bytes' => $a['down'], 'up_bytes' => $a['up'], 'peak_down_bps' => $a['pd'], 'peak_up_bps' => $a['pu'],
            ], ['down_bytes', 'up_bytes'], ['peak_down_bps', 'peak_up_bps'], ['name', 'ip', 'mac']);
        }
        // Simpan counter terakhir; buang sesi yang sudah tidak aktif
        foreach (['hotspot', 'ppp'] as $kind) {
            if (! is_array($raw[$kind])) {
                continue;
            }
            $db->table('device_state')->where('router_id', $rid)->where('kind', $kind)->delete();
            $rows = [['router_id' => $rid, 'kind' => $kind, 'ref' => '__init__', 'in_byte' => 0, 'out_byte' => 0, 'updated_at' => $now]]; // penanda: jenis ini sudah pernah dibaca
            foreach ($state[$kind] ?? [] as $ref => [$in, $out]) {
                $rows[] = ['router_id' => $rid, 'kind' => $kind, 'ref' => mb_substr((string) $ref, 0, 100), 'in_byte' => $in, 'out_byte' => $out, 'updated_at' => $now];
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                $db->table('device_state')->ignore(true)->insertBatch($chunk);
            }
        }
        $db->transComplete();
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
    private function storeLogs(int $rid, array $logs, string $now, string $apiUser = ''): array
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
            // Abaikan baris login/logout API milik aplikasi ini sendiri (muncul di setiap polling, hanya noise)
            if ($apiUser !== '' && preg_match('/^user ' . preg_quote($apiUser, '/') . ' logged (in|out)\b.*\bvia api(-ssl)?\b/i', $msg)) {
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
        if ($thr <= 0) {
            AlertManager::resolve($rid, 'cpu_high'); // 0 = peringatan CPU dimatikan
        } elseif (count($rows) >= $n && min(array_column($rows, 'cpu_load')) >= $thr) {
            AlertManager::raise($rid, 'cpu_high', $cpu >= 98 ? 'critical' : 'warning', "CPU tinggi ({$cpu}%)", "Beban CPU ≥ {$thr}% selama {$n} polling berturut-turut.", null, $name);
        } elseif ($cpu < $thr - 10) {
            AlertManager::resolve($rid, 'cpu_high');
        }

        // Memori tinggi
        $thrM = Settings::int('thr_mem', 90);
        if ($thrM <= 0) {
            AlertManager::resolve($rid, 'mem_high'); // 0 = peringatan memori dimatikan
        } elseif ($memPct >= $thrM) {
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
        $factor  = Settings::float('thr_traffic_factor', 3);   // 0 = peringatan lonjakan dimatikan
        $floor   = Settings::float('thr_traffic_min_mbps', 10) * 1000000;
        $dropPct = Settings::float('thr_traffic_drop_pct', 5); // 0 = peringatan trafik turun dimatikan
        if ($factor <= 0 && $dropPct <= 0) {
            $this->evaluateLogs($r, $newRisky, $riskyMsgs, $hasCritical, $firstPoll);

            return;
        }
        $base = $db->table('router_metrics')->select('AVG(rx_bps + tx_bps) AS a, COUNT(*) AS c', false)
            ->where('router_id', $rid)
            ->where('recorded_at >=', date('Y-m-d H:i:s', time() - 86400))
            ->where('recorded_at <', date('Y-m-d H:i:s', time() - 600))->get()->getRowArray();
        if ($base && (int) $base['c'] >= 60) {
            $avg = (float) $base['a'];
            if ($factor > 0) {
                $limit = max($avg * $factor, $floor);
                $last3 = $db->table('router_metrics')->select('(rx_bps + tx_bps) AS t', false)->where('router_id', $rid)->orderBy('id', 'DESC')->limit(3)->get()->getResultArray();
                if (count($last3) === 3 && min(array_column($last3, 't')) > $limit) {
                    AlertManager::raise($rid, 'traffic_spike', 'warning', 'Lonjakan trafik tidak normal',
                        sprintf('Trafik %s, rata-rata 24 jam %s. Ambang %s (= %s × rata-rata, minimum %s).', self::mbps($totalBps), self::mbps((int) $avg), self::mbps((int) $limit), rtrim(rtrim(number_format($factor, 2, '.', ''), '0'), '.'), self::mbps((int) $floor)), null, $name);
                }
            }
            if ($dropPct > 0 && $avg > $floor) {
                $last5 = $db->table('router_metrics')->select('(rx_bps + tx_bps) AS t', false)->where('router_id', $rid)->orderBy('id', 'DESC')->limit(5)->get()->getResultArray();
                if (count($last5) === 5 && max(array_column($last5, 't')) < $avg * ($dropPct / 100)) {
                    AlertManager::raise($rid, 'traffic_drop', 'warning', 'Trafik turun drastis',
                        sprintf('Trafik %s berada di bawah %s%% rata-rata 24 jam (%s). Periksa uplink/ISP.', self::mbps($totalBps), rtrim(rtrim(number_format($dropPct, 2, '.', ''), '0'), '.'), self::mbps((int) $avg)), null, $name);
                }
            }
        }

        $this->evaluateLogs($r, $newRisky, $riskyMsgs, $hasCritical, $firstPoll);
    }

    private function evaluateLogs(array $r, int $newRisky, array $riskyMsgs, bool $hasCritical, bool $firstPoll): void
    {
        $rid  = (int) $r['id'];
        $name = $r['nama'];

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
