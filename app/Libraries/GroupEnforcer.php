<?php

namespace App\Libraries;

/**
 * Menerapkan status grup perangkat ke router MikroTik.
 *
 * Prinsip: database adalah sumber kebenaran ("status efektif" = manual + jadwal). Router dibuat
 * mengikuti lewat rekonsiliasi: objek buatan aplikasi diberi comment `mtm-grp:<grup>:<mac>:<jenis>`,
 * dibandingkan dengan yang seharusnya ada, lalu ditambah/diubah/dihapus. Objek tanpa tag tidak pernah disentuh.
 *   - Blokir : /ip/firewall/filter drop forward (src-mac-address) + drop ke IP perangkat (dst-address)
 *   - Limit  : /queue/simple per perangkat (target = IP terkini perangkat)
 */
class GroupEnforcer
{
    public const TAG = 'mtm-grp:';

    // ------------------------------------------------------------------ status efektif

    /**
     * @param array<string,mixed>            $g         baris device_groups
     * @param list<array<string,mixed>>      $schedules baris device_group_schedules
     * @return array{state:string,down:?int,up:?int,why:string}
     */
    public static function effective(array $g, array $schedules, ?int $ts = null): array
    {
        $ts ??= time();
        $state = 'normal';
        $down  = null;
        $up    = null;
        $why   = '';
        $min   = static fn (?int $a, ?int $b): ?int => $a === null ? $b : ($b === null ? $a : min($a, $b));

        if ($g['mode'] === 'blocked') {
            $state = 'blocked';
            $why   = 'manual';
        } elseif ($g['mode'] === 'limited' && ((int) $g['limit_down_kbps'] > 0 || (int) $g['limit_up_kbps'] > 0)) {
            $state = 'limited';
            $down  = (int) $g['limit_down_kbps'] ?: null;
            $up    = (int) $g['limit_up_kbps'] ?: null;
            $why   = 'manual';
        }
        foreach ($schedules as $s) {
            if (! (int) $s['is_active'] || ! self::scheduleActive($s, $ts)) {
                continue;
            }
            $why = $why === 'manual' ? 'manual+jadwal' : 'jadwal';
            if ($s['action'] === 'block') {
                $state = 'blocked';
            } elseif ($state !== 'blocked') {
                $state = 'limited';
                $down  = $min($down, (int) $s['limit_down_kbps'] ?: null);
                $up    = $min($up, (int) $s['limit_up_kbps'] ?: null);
            }
        }
        if ($state !== 'limited') {
            $down = $up = null;
        }

        return ['state' => $state, 'down' => $down, 'up' => $up, 'why' => $why];
    }

    /** @param array<string,mixed> $s */
    public static function scheduleActive(array $s, int $ts): bool
    {
        $days = array_map('intval', explode(',', (string) $s['days']));
        $n    = (int) date('N', $ts);
        $prev = $n === 1 ? 7 : $n - 1;
        $cur  = date('H:i', $ts);
        $st   = (string) $s['start_time'];
        $en   = (string) $s['end_time'];
        if ($st < $en) {
            return in_array($n, $days, true) && $cur >= $st && $cur < $en;
        }
        if ($st > $en) { // melewati tengah malam: hari yang dihitung = hari mulai
            return (in_array($n, $days, true) && $cur >= $st) || (in_array($prev, $days, true) && $cur < $en);
        }

        return in_array($n, $days, true); // mulai = selesai → seharian
    }

    /**
     * Hitung ulang status efektif semua grup (dipanggil Poller tiap beberapa detik dan setelah aksi manual).
     * Bila berubah: simpan, tandai router perlu sinkron, kirim notifikasi Telegram.
     *
     * @return list<int> id grup yang berubah
     */
    public static function tick(bool $force = false): array
    {
        static $last = 0;
        if (! $force && time() - $last < 5) {
            return [];
        }
        $last = time();
        $db   = db_connect();
        $groups = $db->table('device_groups')->where('deleted_at', null)->get()->getResultArray();
        if (! $groups) {
            return [];
        }
        $sch = [];
        foreach ($db->table('device_group_schedules')->get()->getResultArray() as $s) {
            $sch[$s['group_id']][] = $s;
        }
        $changed = [];
        foreach ($groups as $g) {
            $eff = self::effective($g, $sch[$g['id']] ?? []);
            if ($g['eff_state'] === $eff['state'] && (int) $g['eff_down'] === (int) $eff['down'] && (int) $g['eff_up'] === (int) $eff['up']) {
                continue;
            }
            $db->table('device_groups')->where('id', $g['id'])->update([
                'eff_state' => $eff['state'], 'eff_down' => $eff['down'], 'eff_up' => $eff['up'],
                'eff_why' => $eff['why'] ?: null, 'eff_since' => date('Y-m-d H:i:s'),
            ]);
            $changed[] = (int) $g['id'];
            foreach (self::routerIds((int) $g['id']) as $rid) {
                cache()->delete('grpsync_' . $rid);
            }
            self::notifyChange($g, $eff);
        }

        return $changed;
    }

    /** @return list<int> */
    public static function routerIds(int $groupId): array
    {
        return array_map('intval', array_column(db_connect()->table('device_group_members')->select('router_id')->distinct()->where('group_id', $groupId)->get()->getResultArray(), 'router_id'));
    }

    /** @param array<string,mixed> $g @param array{state:string,down:?int,up:?int,why:string} $eff */
    private static function notifyChange(array $g, array $eff): void
    {
        $n = db_connect()->table('device_group_members')->where('group_id', $g['id'])->countAllResults();
        $by = str_contains($eff['why'], 'jadwal') ? 'jadwal otomatis' : 'aksi manual';
        $label = match ($eff['state']) {
            'blocked' => '🔒 DIBLOKIR',
            'limited' => '🐢 DIBATASI (↓ ' . self::fmtKbps($eff['down']) . ' / ↑ ' . self::fmtKbps($eff['up']) . ' per perangkat)',
            default   => '✅ NORMAL kembali',
        };
        if ($eff['why'] !== 'manual' && $eff['state'] !== 'normal') {
            Audit::system('grup_otomatis', 'grup', $g['nama'], "Grup '{$g['nama']}' {$eff['state']} oleh jadwal");
        } elseif ($eff['state'] === 'normal' && str_contains((string) $g['eff_why'], 'jadwal')) {
            Audit::system('grup_otomatis', 'grup', $g['nama'], "Grup '{$g['nama']}' kembali normal (jadwal selesai)");
        }
        try {
            Telegram::send("<b>Grup perangkat: " . Telegram::e($g['nama']) . "</b>\n{$label}\n{$n} perangkat · oleh {$by}");
        } catch (\Throwable $e) {
            log_message('warning', 'Telegram grup gagal: ' . $e->getMessage());
        }
    }

    public static function fmtKbps(?int $k): string
    {
        if (! $k) {
            return 'tanpa batas';
        }

        return $k >= 1000 ? rtrim(rtrim(number_format($k / 1000, 2, '.', ''), '0'), '.') . ' Mbps' : $k . ' kbps';
    }

    // ------------------------------------------------------------------ kapan router perlu disinkron

    public static function needsSync(int $rid): bool
    {
        if (cache()->get('grpsync_' . $rid) !== null) {
            return false;
        }
        $db  = db_connect();
        $has = $db->table('device_group_members m')->join('device_groups g', 'g.id = m.group_id')
                ->where('m.router_id', $rid)->where('g.deleted_at', null)->countAllResults() > 0;
        if (! $has) {
            $has = (int) ($db->table('routers')->select('grp_objects')->where('id', $rid)->get()->getRow('grp_objects') ?? 0) === 1;
        }
        cache()->save('grpsync_' . $rid, 1, 30);

        return $has;
    }

    // ------------------------------------------------------------------ terapkan ke router

    /**
     * Terapkan semua grup pada router-router ini (dipanggil dari aksi pengguna; membuka koneksi sendiri).
     *
     * @param list<int> $routerIds
     * @return array<int,array{nama:string,ok:bool,msg:string,changes:int}>
     */
    public static function applyRouters(array $routerIds): array
    {
        $out = [];
        foreach (array_unique($routerIds) as $rid) {
            $r = db_connect()->table('routers')->where('id', $rid)->where('deleted_at', null)->get()->getRowArray();
            if (! $r) {
                continue;
            }
            try {
                $api = new RouterOSClient($r['host'], (int) $r['port'], (bool) $r['use_ssl'], (bool) $r['ssl_verify'], 5);
                $api->connect($r['api_username'], Crypt::decrypt($r['api_password']));
                $res = self::syncRouter($api, $r, 15);
                $api->close();
            } catch (RouterOSException $e) {
                self::markFailed((int) $rid, 'Router tidak terjangkau: ' . $e->getMessage());
                $res = ['ok' => false, 'msg' => 'Router tidak terjangkau: ' . $e->getMessage(), 'changes' => 0];
            }
            cache()->delete('grpsync_' . $rid);
            $out[(int) $rid] = ['nama' => $r['nama']] + $res;
        }

        return $out;
    }

    /** @return array<int,array{nama:string,ok:bool,msg:string,changes:int}> */
    public static function applyGroup(int $groupId): array
    {
        return self::applyRouters(self::routerIds($groupId));
    }

    private static function markFailed(int $rid, string $msg): void
    {
        db_connect()->table('device_group_members')->where('router_id', $rid)->update(['sync_msg' => mb_substr($msg, 0, 250)]);
    }

    /**
     * Rekonsiliasi semua objek grup pada satu router yang sudah terhubung.
     *
     * @param array<string,mixed> $router
     * @return array{ok:bool,msg:string,changes:int}
     */
    public static function syncRouter(RouterOSClient $api, array $router, int $waitSec = 0): array
    {
        $rid = (int) $router['id'];
        $fh  = @fopen(WRITEPATH . 'locks/grp-' . $rid . '.lock', 'c');
        if ($fh) {
            $until = time() + $waitSec;
            while (! flock($fh, LOCK_EX | LOCK_NB)) {
                if (time() >= $until) {
                    fclose($fh);

                    return ['ok' => true, 'msg' => 'sinkron lain sedang berjalan', 'changes' => 0];
                }
                usleep(200000);
            }
        }
        try {
            return self::doSync($api, $router);
        } finally {
            if ($fh) {
                flock($fh, LOCK_UN);
                fclose($fh);
            }
        }
    }

    /** @return array{ok:bool,msg:string,changes:int} */
    private static function doSync(RouterOSClient $api, array $router): array
    {
        $db  = db_connect();
        $rid = (int) $router['id'];
        $now = date('Y-m-d H:i:s');

        $groups = [];
        foreach ($db->table('device_groups')->where('deleted_at', null)->get()->getResultArray() as $g) {
            $groups[$g['id']] = $g;
        }
        $members = array_values(array_filter($db->table('device_group_members')->where('router_id', $rid)->get()->getResultArray(), static fn ($m) => isset($groups[$m['group_id']])));

        // IP terkini tiap MAC (peta diperbarui Poller tiap ±60 dtk); fallback ARP langsung dari router
        $macIp = [];
        foreach (DeviceMap::load($rid) as $ip => $info) {
            if ($info['mac'] && $info['source'] !== 'self') {
                $macIp[strtoupper($info['mac'])] = $ip;
            }
        }

        $desired = []; // comment => ['path'=>…, 'attrs'=>[…]]
        $status  = []; // member id => [state, ip, msg]
        foreach ($members as $m) {
            $g     = $groups[$m['group_id']];
            $state = $g['eff_state'];
            $mac   = strtoupper($m['mac']);
            $key   = self::TAG . $g['id'] . ':' . str_replace(':', '', $mac);
            $ip    = null;
            if ($state !== 'normal') {
                $ip = $macIp[$mac] ?? null;
                if ($ip === null) {
                    try {
                        $arp = $api->comm('/ip/arp/print', ['.proplist' => 'address,mac-address'], ['?mac-address=' . $mac]);
                        $ip  = $arp[0]['address'] ?? null;
                    } catch (RouterOSException $e) {
                        $ip = null;
                    }
                }
            }
            if ($state === 'blocked') {
                $desired[$key . ':m'] = ['path' => '/ip/firewall/filter', 'attrs' => ['chain' => 'forward', 'action' => 'drop', 'src-mac-address' => $mac, 'comment' => $key . ':m']];
                if ($ip) {
                    $desired[$key . ':d'] = ['path' => '/ip/firewall/filter', 'attrs' => ['chain' => 'forward', 'action' => 'drop', 'dst-address' => $ip, 'comment' => $key . ':d']];
                }
                $status[$m['id']] = ['blocked', $ip, null];
            } elseif ($state === 'limited') {
                if ($ip) {
                    $desired[$key . ':q'] = ['path' => '/queue/simple', 'attrs' => [
                        'name' => 'mtm-' . $g['id'] . '-' . str_replace(':', '', $mac), 'target' => $ip . '/32',
                        'max-limit' => ((int) $g['eff_up']) . 'k/' . ((int) $g['eff_down']) . 'k', 'comment' => $key . ':q',
                    ]];
                    $status[$m['id']] = ['limited', $ip, null];
                } else {
                    $status[$m['id']] = ['pending', null, 'Menunggu IP: perangkat belum terlihat di router (offline?). Limit dipasang otomatis saat muncul.'];
                }
            } else {
                $status[$m['id']] = ['normal', null, null];
            }
        }

        $changes = 0;
        try {
            $filters = $api->comm('/ip/firewall/filter/print', ['.proplist' => '.id,comment,chain,action,src-mac-address,dst-address,disabled']);
            $queues  = $api->comm('/queue/simple/print', ['.proplist' => '.id,name,comment,target,max-limit,disabled']);
            $existing = ['/ip/firewall/filter' => [], '/queue/simple' => []];
            $extra    = []; // duplikat
            foreach (['/ip/firewall/filter' => $filters, '/queue/simple' => $queues] as $path => $rows) {
                foreach ($rows as $row) {
                    $c = (string) ($row['comment'] ?? '');
                    if (! str_starts_with($c, self::TAG)) {
                        continue;
                    }
                    if (isset($existing[$path][$c])) {
                        $extra[] = [$path, $row['.id']];
                    } else {
                        $existing[$path][$c] = $row;
                    }
                }
            }
            $firstFilter = $filters[0]['.id'] ?? null;
            $firstQueue  = $queues[0]['.id'] ?? null;

            foreach ($extra as [$path, $id]) {
                $api->comm($path . '/remove', ['.id' => $id]);
                $changes++;
            }
            // hapus yang tidak diinginkan lagi
            foreach ($existing as $path => $rows) {
                foreach ($rows as $c => $row) {
                    if (! isset($desired[$c]) || $desired[$c]['path'] !== $path) {
                        $api->comm($path . '/remove', ['.id' => $row['.id']]);
                        $changes++;
                    }
                }
            }
            // blokir: putus sesi hotspot yang sedang aktif saat baru diblokir
            foreach ($members as $m) {
                if (($status[$m['id']][0] ?? '') === 'blocked' && $m['applied_state'] !== 'blocked') {
                    try {
                        foreach ($api->comm('/ip/hotspot/active/print', ['.proplist' => '.id'], ['?mac-address=' . strtoupper($m['mac'])]) as $a) {
                            $api->comm('/ip/hotspot/active/remove', ['.id' => $a['.id']]);
                        }
                    } catch (RouterOSException $e) {
                        // paket hotspot tidak ada → abaikan
                    }
                }
            }
            // tambah / ubah
            foreach ($desired as $c => $d) {
                $path = $d['path'];
                $row  = $existing[$path][$c] ?? null;
                if ($row === null) {
                    $params = $d['attrs'];
                    $first  = $path === '/queue/simple' ? $firstQueue : $firstFilter;
                    if ($first) {
                        $params['place-before'] = $first; // di atas aturan lain agar tidak didahului
                    }
                    $api->comm($path . '/add', $params);
                    $changes++;
                } elseif (self::differs($path, $row, $d['attrs'])) {
                    $api->comm($path . '/set', ['.id' => $row['.id']] + $d['attrs'] + ['disabled' => 'no']);
                    $changes++;
                }
            }
        } catch (RouterOSException $e) {
            $msg = $e->getMessage();
            if (stripos($msg, 'permission') !== false) {
                $msg .= ' — user API router ini butuh policy "write" (lihat PANDUAN).';
            }
            self::markFailed($rid, 'Gagal menerapkan: ' . $msg);
            AlertManager::raise($rid, 'group_sync', 'warning', 'Gagal menerapkan grup perangkat', $msg, null, $router['nama'] ?? null);

            return ['ok' => false, 'msg' => $msg, 'changes' => $changes];
        }

        foreach ($members as $m) {
            [$st, $ip, $msg] = $status[$m['id']];
            $db->table('device_group_members')->where('id', $m['id'])->update([
                'applied_state' => $st, 'applied_ip' => $ip, 'applied_at' => $now, 'sync_msg' => $msg,
                'ip' => $ip ?: $m['ip'],
            ]);
        }
        $db->table('routers')->where('id', $rid)->update(['grp_objects' => $desired ? 1 : 0]);
        AlertManager::resolve($rid, 'group_sync', null, $router['nama'] ?? null);

        return ['ok' => true, 'msg' => '', 'changes' => $changes];
    }

    /** @param array<string,mixed> $row @param array<string,string> $want */
    private static function differs(string $path, array $row, array $want): bool
    {
        if (($row['disabled'] ?? 'false') === 'true') {
            return true;
        }
        if ($path === '/ip/firewall/filter') {
            foreach (['chain', 'action'] as $k) {
                if (($row[$k] ?? '') !== $want[$k]) {
                    return true;
                }
            }
            if (isset($want['src-mac-address']) && strtoupper($row['src-mac-address'] ?? '') !== $want['src-mac-address']) {
                return true;
            }
            if (isset($want['dst-address']) && ($row['dst-address'] ?? '') !== $want['dst-address']) {
                return true;
            }

            return false;
        }
        $t = preg_replace('#/32$#', '', (string) ($row['target'] ?? ''));
        if ($t !== preg_replace('#/32$#', '', $want['target'])) {
            return true;
        }
        [$wu, $wd] = array_map('intval', explode('/', str_replace('k', '', $want['max-limit'])));
        [$ru, $rd] = array_pad(array_map([self::class, 'rateToKbps'], explode('/', (string) ($row['max-limit'] ?? '0/0'))), 2, 0);

        return $ru !== $wu || $rd !== $wd;
    }

    /** "5M" / "512k" / "1000000" (bps) → kbps. */
    public static function rateToKbps(string $v): int
    {
        if (! preg_match('/^(\d+(?:\.\d+)?)([kKmMgG]?)$/', trim($v), $m)) {
            return 0;
        }
        $n = (float) $m[1];

        return (int) round(match (strtolower($m[2])) {
            'k' => $n, 'm' => $n * 1000, 'g' => $n * 1000000, default => $n / 1000,
        });
    }
}
