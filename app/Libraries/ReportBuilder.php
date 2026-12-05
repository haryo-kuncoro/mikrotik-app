<?php

namespace App\Libraries;

/** Laporan penggunaan trafik dari rekap per jam: harian, mingguan, bulanan, tahunan. */
class ReportBuilder
{
    public const PERIODS = ['daily' => 'Harian', 'weekly' => 'Mingguan', 'monthly' => 'Bulanan', 'yearly' => 'Tahunan'];

    /** @return array<string,mixed> */
    public static function build(?int $routerId, string $period, string $date): array
    {
        if (! isset(self::PERIODS[$period])) {
            $period = 'daily';
        }
        $ts = strtotime($date) ?: time();

        switch ($period) {
            case 'weekly':
                $dow   = (int) date('N', $ts);
                $start = strtotime('-' . ($dow - 1) . ' days', strtotime(date('Y-m-d', $ts)));
                $end   = strtotime('+6 days', $start);
                $len   = 10;
                $title = 'Minggu ' . date('d M Y', $start) . ' – ' . date('d M Y', $end);
                break;
            case 'monthly':
                $start = strtotime(date('Y-m-01', $ts));
                $end   = strtotime(date('Y-m-t', $ts));
                $len   = 10;
                $title = 'Bulan ' . self::monthName((int) date('n', $ts)) . ' ' . date('Y', $ts);
                break;
            case 'yearly':
                $start = strtotime(date('Y-01-01', $ts));
                $end   = strtotime(date('Y-12-31', $ts));
                $len   = 7;
                $title = 'Tahun ' . date('Y', $ts);
                break;
            default:
                $start = strtotime(date('Y-m-d', $ts));
                $end   = $start;
                $len   = 13;
                $title = 'Tanggal ' . date('d M Y', $ts);
        }
        $fromStr = date('Y-m-d 00:00:00', $start);
        $toStr   = date('Y-m-d 23:59:59', $end);

        // Kerangka bucket (supaya periode tanpa data tetap tampil 0)
        $rows = [];
        if ($period === 'daily') {
            for ($h = 0; $h < 24; $h++) {
                $rows[date('Y-m-d', $start) . sprintf(' %02d', $h)] = ['label' => sprintf('%02d:00', $h)];
            }
        } elseif ($period === 'yearly') {
            for ($m = 1; $m <= 12; $m++) {
                $rows[date('Y', $start) . sprintf('-%02d', $m)] = ['label' => self::monthName($m, true)];
            }
        } else {
            for ($t = $start; $t <= $end; $t = strtotime('+1 day', $t)) {
                $rows[date('Y-m-d', $t)] = ['label' => date('d M', $t) . ($period === 'weekly' ? ' (' . self::dayName((int) date('N', $t)) . ')' : '')];
            }
        }
        foreach ($rows as &$r) {
            $r += ['rx' => 0, 'tx' => 0, 'rx_peak' => 0, 'tx_peak' => 0, 'cpu_avg' => null, 'cpu_max' => null, 'mem_avg' => null, 'users_avg' => null, 'users_max' => null];
        }
        unset($r);

        $db = db_connect();
        $g  = "SUBSTR(hour_start, 1, {$len})";

        $b = $db->table('traffic_hourly')
            ->select("{$g} AS g, SUM(rx_bytes) AS rx, SUM(tx_bytes) AS tx, MAX(rx_peak_bps) AS rxp, MAX(tx_peak_bps) AS txp", false)
            ->where('is_total', 1)->where('hour_start >=', $fromStr)->where('hour_start <=', $toStr);
        $routerId ? $b->where('router_id', $routerId) : null;
        \App\Libraries\RouterScope::apply($b, 'router_id');
        foreach ($b->groupBy('g')->get()->getResultArray() as $r) {
            if (isset($rows[$r['g']])) {
                $rows[$r['g']]['rx']      = (int) $r['rx'];
                $rows[$r['g']]['tx']      = (int) $r['tx'];
                $rows[$r['g']]['rx_peak'] = (int) $r['rxp'];
                $rows[$r['g']]['tx_peak'] = (int) $r['txp'];
            }
        }

        // CPU / memori / pengguna aktif: hitung per router lalu gabungkan
        $b = $db->table('metrics_hourly')
            ->select("router_id, {$g} AS g, SUM(cpu_sum) AS cs, MAX(cpu_max) AS cm, SUM(mem_sum) AS ms, SUM(users_sum) AS us, MAX(users_max) AS um, SUM(samples) AS n", false)
            ->where('hour_start >=', $fromStr)->where('hour_start <=', $toStr);
        $routerId ? $b->where('router_id', $routerId) : null;
        \App\Libraries\RouterScope::apply($b, 'router_id');
        $acc = [];
        foreach ($b->groupBy('router_id, g')->get()->getResultArray() as $r) {
            $n = max(1, (int) $r['n']);
            $acc[$r['g']][] = ['cpu' => $r['cs'] / $n, 'cpu_max' => (int) $r['cm'], 'mem' => $r['ms'] / $n, 'users' => $r['us'] / $n, 'users_max' => (int) $r['um']];
        }
        foreach ($acc as $k => $list) {
            if (! isset($rows[$k])) {
                continue;
            }
            $c = count($list);
            $rows[$k]['cpu_avg']   = round(array_sum(array_column($list, 'cpu')) / $c, 1);
            $rows[$k]['cpu_max']   = max(array_column($list, 'cpu_max'));
            $rows[$k]['mem_avg']   = round(array_sum(array_column($list, 'mem')) / $c, 1);
            $rows[$k]['users_avg'] = (int) round(array_sum(array_column($list, 'users')));
            $rows[$k]['users_max'] = (int) array_sum(array_column($list, 'users_max'));
        }

        // Rincian per router & interface teratas
        $b = $db->table('traffic_hourly h')
            ->select('h.router_id, r.nama, SUM(h.rx_bytes) AS rx, SUM(h.tx_bytes) AS tx')
            ->join('routers r', 'r.id = h.router_id', 'left')
            ->where('h.is_total', 1)->where('h.hour_start >=', $fromStr)->where('h.hour_start <=', $toStr);
        $routerId ? $b->where('h.router_id', $routerId) : null;
        \App\Libraries\RouterScope::apply($b, 'h.router_id');
        $perRouter = $b->groupBy('h.router_id, r.nama')->orderBy('rx', 'DESC')->get()->getResultArray();

        $b = $db->table('traffic_hourly h')
            ->select('r.nama, h.iface, SUM(h.rx_bytes) AS rx, SUM(h.tx_bytes) AS tx')
            ->join('routers r', 'r.id = h.router_id', 'left')
            ->where('h.hour_start >=', $fromStr)->where('h.hour_start <=', $toStr);
        $routerId ? $b->where('h.router_id', $routerId) : null;
        \App\Libraries\RouterScope::apply($b, 'h.router_id');
        $topIf = $b->groupBy('r.nama, h.iface')->orderBy('rx', 'DESC')->limit(50)->get()->getResultArray();
        usort($topIf, static fn ($a, $b) => ($b['rx'] + $b['tx']) <=> ($a['rx'] + $a['tx']));
        $topIf = array_slice($topIf, 0, 10);

        $topDevices = self::topDevices($routerId, date('Y-m-d', $start), date('Y-m-d', $end));
        $topGroups  = self::topGroups(date('Y-m-d', $start), date('Y-m-d', $end));

        $tot = ['rx' => 0, 'tx' => 0, 'rx_peak' => 0, 'tx_peak' => 0, 'cpu_max' => 0];
        foreach ($rows as $r) {
            $tot['rx'] += $r['rx'];
            $tot['tx'] += $r['tx'];
            $tot['rx_peak'] = max($tot['rx_peak'], $r['rx_peak']);
            $tot['tx_peak'] = max($tot['tx_peak'], $r['tx_peak']);
            $tot['cpu_max'] = max($tot['cpu_max'], (int) $r['cpu_max']);
        }
        $tot['total'] = $tot['rx'] + $tot['tx'];

        return [
            'period' => $period, 'period_label' => self::PERIODS[$period], 'title' => $title, 'from' => date('Y-m-d', $start), 'to' => date('Y-m-d', $end),
            'rows' => array_values($rows), 'totals' => $tot, 'per_router' => $perRouter, 'top_interfaces' => $topIf, 'top_devices' => $topDevices, 'top_groups' => $topGroups,
        ];
    }

    /** Trafik per grup perangkat (lintas router) pada periode. @return list<array<string,mixed>> */
    public static function topGroups(string $from, string $to, int $limit = 10): array
    {
        $tot = GroupStats::byGroup($from, $to);
        $out = [];
        $gs  = db_connect()->table('device_groups g')->select('g.id,g.nama,g.eff_state,(SELECT COUNT(*) FROM device_group_members m WHERE m.group_id=g.id' . RouterScope::sql('m.router_id') . ') AS n', false)->where('g.deleted_at', null);
        if (RouterScope::restricted()) { // hanya grup yang kosong atau punya anggota di router miliknya
            $gs->groupStart()->where('NOT EXISTS (SELECT 1 FROM device_group_members x WHERE x.group_id = g.id)', null, false)
                ->orWhere('EXISTS (SELECT 1 FROM device_group_members x WHERE x.group_id = g.id' . RouterScope::sql('x.router_id') . ')', null, false)->groupEnd();
        }
        $gs = $gs->get()->getResultArray();
        foreach ($gs as $g) {
            $t = $tot[(int) $g['id']] ?? ['down' => 0, 'up' => 0];
            $out[] = ['id' => (int) $g['id'], 'nama' => $g['nama'], 'state' => $g['eff_state'], 'members' => (int) $g['n'], 'down' => $t['down'], 'up' => $t['up'], 'total' => $t['down'] + $t['up']];
        }
        usort($out, static fn ($a, $b) => $b['total'] <=> $a['total']);

        return array_slice($out, 0, $limit);
    }

    /**
     * 10 perangkat (hotspot / PPP / DHCP) dengan trafik tertinggi pada periode.
     * Perangkat yang sama (MAC sama) bisa tercatat dari beberapa sumber (mis. hotspot + DHCP);
     * diambil sumber dengan nilai terbesar agar tidak terhitung ganda.
     *
     * @return array{rows:list<array<string,mixed>>,sources:list<string>,count:int}
     */
    public static function topDevices(?int $routerId, string $from, string $to, int $limit = 10): array
    {
        $b = db_connect()->table('device_traffic_daily d')
            ->select('d.router_id, r.nama, d.dev_key, d.source, MAX(d.name) AS name, MAX(d.ip) AS ip, MAX(d.mac) AS mac, SUM(d.down_bytes) AS down, SUM(d.up_bytes) AS up, MAX(d.peak_down_bps) AS pd, MAX(d.peak_up_bps) AS pu', false)
            ->join('routers r', 'r.id = d.router_id', 'left')
            ->where('d.day >=', $from)->where('d.day <=', $to);
        $routerId ? $b->where('d.router_id', $routerId) : null;
        \App\Libraries\RouterScope::apply($b, 'd.router_id');
        $best    = [];
        $sources = [];
        foreach ($b->groupBy('d.router_id, r.nama, d.dev_key, d.source')->get()->getResultArray() as $r) {
            $r['down']  = (int) $r['down'];
            $r['up']    = (int) $r['up'];
            $r['pd']    = (int) $r['pd'];
            $r['pu']    = (int) $r['pu'];
            $r['total'] = $r['down'] + $r['up'];
            $sources[$r['source']] = true;
            $k = $r['router_id'] . '|' . $r['dev_key'];
            if (! isset($best[$k]) || $r['total'] > $best[$k]['total']) {
                $best[$k] = $r;
            }
        }
        $rows = array_values($best);
        usort($rows, static fn ($a, $c) => $c['total'] <=> $a['total']);
        $count = count($rows);
        $rows  = array_map(static fn ($r) => [
            'nama' => $r['nama'], 'name' => (string) $r['name'], 'ip' => (string) $r['ip'], 'mac' => (string) $r['mac'],
            'source' => $r['source'], 'down' => $r['down'], 'up' => $r['up'], 'total' => $r['total'], 'peak_down' => $r['pd'], 'peak_up' => $r['pu'],
        ], array_slice($rows, 0, $limit));

        return ['rows' => $rows, 'sources' => array_keys($sources), 'count' => $count];
    }

    private static function monthName(int $m, bool $short = false): string
    {
        $n = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

        return $short ? mb_substr($n[$m], 0, 3) : $n[$m];
    }

    private static function dayName(int $n): string
    {
        return ['', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'][$n];
    }
}
