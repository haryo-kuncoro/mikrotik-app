<?php

namespace App\Commands;

use App\Libraries\DbUtil;
use App\Libraries\DeviceLive;
use App\Libraries\DeviceMap;
use App\Libraries\FlowParser;
use App\Libraries\Settings;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Penerima (collector) Traffic Flow MikroTik — NetFlow v5 lewat UDP.
 * Proses ini berjalan terus-menerus (systemd/supervisor), bukan lewat cron.
 */
class MikrotikFlow extends BaseCommand
{
    protected $group       = 'MikroTik';
    protected $name        = 'mikrotik:flow';
    protected $description = 'Terima Traffic Flow (NetFlow v5) dari router untuk trafik per perangkat secara hampir realtime.';
    protected $usage       = 'mikrotik:flow [--port 2055] [--bind 0.0.0.0]';
    protected $options     = [
        '--port' => 'Port UDP (bawaan: pengaturan "Port Traffic Flow", 2055)',
        '--bind' => 'Alamat bind (bawaan 0.0.0.0)',
    ];

    private const WINDOW   = 10; // detik: jendela hitung laju (live + puncak)
    private const DB_EVERY = 60; // detik: tulis akumulasi ke database

    public function run(array $params)
    {
        $port = (int) (CLI::getOption('port') ?: Settings::int('flow_port', 2055));
        $bind = (string) (CLI::getOption('bind') ?: '0.0.0.0');
        $sock = @stream_socket_server("udp://{$bind}:{$port}", $errno, $errstr, STREAM_SERVER_BIND);
        if (! $sock) {
            CLI::error("Tidak bisa membuka UDP {$bind}:{$port} — {$errstr}. Port dipakai proses lain atau butuh hak akses?");

            return EXIT_ERROR;
        }
        CLI::write("Collector Traffic Flow aktif di udp://{$bind}:{$port} (NetFlow v5). Hentikan dengan Ctrl+C.", 'green');

        $routers  = [];   // ip sumber => [id, nama]
        $maps     = [];   // rid => ip => info
        $stat     = [];   // rid => counters
        $rejected = 0;
        $lastBad  = '';
        $win      = [];   // rid => ip => [down, up]  (jendela berjalan)
        $acc      = [];   // rid => ip => [down, up, pd, pu]  (menunggu ditulis ke DB)
        $winStart = microtime(true);
        $dbAt     = time();
        $refresh  = 0;
        $enabled  = true;
        $names    = [];

        while (true) {
            $r = [$sock];
            $w = $e = null;
            if (@stream_select($r, $w, $e, 1) > 0) {
                $pkt = stream_socket_recvfrom($sock, 65535, 0, $peer);
                if ($pkt !== false && $pkt !== '') {
                    $src = explode(':', (string) $peer)[0];
                    if (! isset($routers[$src])) {
                        $rejected++;
                        $lastBad = $src;
                    } elseif ($enabled) {
                        $rid = $routers[$src][0];
                        $st  = &$stat[$rid];
                        $st  = $st ?? ['packets' => 0, 'flows' => 0, 'version' => 0, 'last_at' => 0];
                        $st['packets']++;
                        $st['last_at'] = time();
                        $parsed        = FlowParser::parse($pkt);
                        $st['version'] = $parsed['version'];
                        $st['flows']  += count($parsed['flows']);
                        foreach ($parsed['flows'] as [$a, $b, $bytes]) {
                            if (FlowParser::isIgnorable($a) || FlowParser::isIgnorable($b)) {
                                continue;
                            }
                            $info = $maps[$rid] ?? [];
                            if (($info[$a]['source'] ?? '') === 'self' || ($info[$b]['source'] ?? '') === 'self') {
                                continue; // trafik ke/dari router itu sendiri
                            }
                            $la = isset($info[$a]) || FlowParser::isPrivate($a);
                            $lb = isset($info[$b]) || FlowParser::isPrivate($b);
                            if ($la === $lb) {
                                continue; // LAN↔LAN atau luar↔luar: bukan trafik internet perangkat
                            }
                            if ($la) {
                                $win[$rid][$a][1] = ($win[$rid][$a][1] ?? 0) + $bytes; // upload (dari perangkat)
                            } else {
                                $win[$rid][$b][0] = ($win[$rid][$b][0] ?? 0) + $bytes; // download (ke perangkat)
                            }
                        }
                        unset($st);
                    }
                }
            }

            $now = microtime(true);
            // ---- tutup jendela: hitung laju, perbarui "sekarang", kumpulkan untuk DB ----
            if ($now - $winStart >= self::WINDOW) {
                $secs = max(1.0, $now - $winStart);
                foreach ($win as $rid => $ips) {
                    $rows = [];
                    foreach ($ips as $ip => $v) {
                        $down = (int) ($v[0] ?? 0);
                        $up   = (int) ($v[1] ?? 0);
                        $pd   = (int) round($down * 8 / $secs);
                        $pu   = (int) round($up * 8 / $secs);
                        $m    = $maps[$rid][$ip] ?? null;
                        $rows[] = ['dev_key' => $m && $m['mac'] ? strtolower($m['mac']) : 'i:' . $ip, 'name' => (string) ($m['name'] ?? ''), 'ip' => $ip,
                            'mac' => (string) ($m['mac'] ?? ''), 'source' => 'flow', 'pd' => $pd, 'pu' => $pu];
                        $c = &$acc[$rid][$ip];
                        $c = $c ?? [0, 0, 0, 0];
                        $c = [$c[0] + $down, $c[1] + $up, max($c[2], $pd), max($c[3], $pu)];
                        unset($c);
                    }
                    try {
                        DeviceLive::publish((int) $rid, $names[$rid] ?? '', $rows, 'topnow_flow_' . $rid);
                    } catch (\Throwable $ex) {
                        log_message('warning', 'Flow live gagal: ' . $ex->getMessage());
                    }
                }
                $win      = [];
                $winStart = $now;
                $this->writeStat($stat, $rejected, $lastBad);
            }

            // ---- muat ulang daftar router, pengaturan, dan peta perangkat ----
            if (time() - $refresh >= 60) {
                $refresh = time();
                try {
                    Settings::flush();
                    $enabled = Settings::bool('flow_enabled') && Settings::bool('track_devices');
                    [$routers, $names] = $this->loadRouters();
                    $maps = [];
                    foreach ($routers as [$rid]) {
                        $maps[$rid] = DeviceMap::load($rid);
                    }
                } catch (\Throwable $ex) {
                    log_message('warning', 'Flow refresh gagal: ' . $ex->getMessage());
                    db_connect()->reconnect();
                }
            }

            // ---- tulis akumulasi ke database ----
            if (time() - $dbAt >= self::DB_EVERY) {
                $dbAt = time();
                try {
                    $this->flushDb($acc, $maps);
                    $acc = [];
                } catch (\Throwable $ex) {
                    log_message('warning', 'Flow simpan gagal: ' . $ex->getMessage());
                    db_connect()->reconnect();
                }
            }
        }
    }

    /** @return array{0:array<string,array{0:int}>,1:array<int,string>} */
    private function loadRouters(): array
    {
        $map   = [];
        $names = [];
        foreach (db_connect()->table('routers')->select('id,nama,host,flow_ip')->where('deleted_at', null)->where('is_active', 1)->get()->getResultArray() as $r) {
            $addr = trim((string) ($r['flow_ip'] ?: $r['host']));
            $ip   = filter_var($addr, FILTER_VALIDATE_IP) ? $addr : gethostbyname($addr);
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                $map[$ip] = [(int) $r['id']];
            }
            $names[(int) $r['id']] = (string) $r['nama'];
        }

        return [$map, $names];
    }

    /**
     * @param array<int,array<string,array{0:int,1:int,2:int,3:int}>> $acc
     * @param array<int,array<string,array<string,mixed>>>            $maps
     */
    private function flushDb(array $acc, array $maps): void
    {
        $day = date('Y-m-d');
        $db  = db_connect();
        $db->transStart();
        foreach ($acc as $rid => $ips) {
            foreach ($ips as $ip => [$down, $up, $pd, $pu]) {
                if ($down <= 0 && $up <= 0) {
                    continue;
                }
                $m   = $maps[$rid][$ip] ?? null;
                $mac = (string) ($m['mac'] ?? '');
                DbUtil::upsert('device_traffic_daily', ['router_id', 'day', 'dev_key', 'source'], [
                    'router_id' => $rid, 'day' => $day, 'dev_key' => $mac !== '' ? strtolower($mac) : 'i:' . $ip, 'source' => 'flow',
                    'name' => mb_substr((string) ($m['name'] ?? ''), 0, 100), 'ip' => $ip, 'mac' => $mac,
                    'down_bytes' => $down, 'up_bytes' => $up, 'peak_down_bps' => $pd, 'peak_up_bps' => $pu,
                ], ['down_bytes', 'up_bytes'], ['peak_down_bps', 'peak_up_bps'], ['name', 'ip', 'mac']);
            }
        }
        $db->transComplete();
    }

    /** @param array<int,array<string,mixed>> $stat */
    private function writeStat(array $stat, int $rejected, string $lastBad): void
    {
        try {
            Settings::set('flow_stat', json_encode(['at' => time(), 'routers' => $stat, 'rejected' => $rejected, 'last_rejected' => $lastBad]));
        } catch (\Throwable $e) {
            // abaikan
        }
    }
}
