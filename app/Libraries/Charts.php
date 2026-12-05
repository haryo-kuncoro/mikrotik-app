<?php

namespace App\Libraries;

/** Menyusun deret waktu untuk grafik dashboard / halaman router. */
class Charts
{
    public const RANGES = [
        '1h'  => [3600, 60, 'H:i'],          // detik, ukuran bucket (dtk), format label
        '6h'  => [21600, 300, 'H:i'],
        '24h' => [86400, 600, 'H:i'],
        '7d'  => [604800, 3600, 'd/m H:i'],
        '30d' => [2592000, 86400, 'd/m'],
    ];

    /** @return array<string,mixed> */
    public static function series(?int $routerId, string $range): array
    {
        if (! isset(self::RANGES[$range])) {
            $range = '1h';
        }
        [$span, $step, $fmt] = self::RANGES[$range];
        $db    = db_connect();
        $to    = time();
        $from  = $to - $span;

        $buckets = [];
        $init = static fn () => ['cpu_s' => 0, 'cpu_n' => 0, 'mem_s' => 0, 'mem_n' => 0, 'users' => [], 'dhcp' => [], 'rx' => [], 'tx' => []];

        if ($range === '7d' || $range === '30d') {
            // Gunakan rekap per jam (permanen) agar ringan
            $b = $db->table('metrics_hourly')->where('hour_start >=', date('Y-m-d H:00:00', $from));
            $routerId ? $b->where('router_id', $routerId) : null;
            \App\Libraries\RouterScope::apply($b, 'router_id');
            foreach ($b->get()->getResultArray() as $r) {
                $k = (int) floor(strtotime($r['hour_start']) / $step) * $step;
                $buckets[$k] ??= $init();
                $n = max(1, (int) $r['samples']);
                $buckets[$k]['cpu_s'] += $r['cpu_sum'] / $n;
                $buckets[$k]['cpu_n']++;
                $buckets[$k]['mem_s'] += $r['mem_sum'] / $n;
                $buckets[$k]['mem_n']++;
                $buckets[$k]['users'][$r['router_id']] = ($buckets[$k]['users'][$r['router_id']] ?? 0) + $r['users_sum'] / $n;
                $buckets[$k]['dhcp'][$r['router_id']]  = ($buckets[$k]['dhcp'][$r['router_id']] ?? 0) + $r['dhcp_sum'] / $n;
            }
            $b = $db->table('traffic_hourly')->where('is_total', 1)->where('hour_start >=', date('Y-m-d H:00:00', $from));
            $routerId ? $b->where('router_id', $routerId) : null;
            \App\Libraries\RouterScope::apply($b, 'router_id');
            foreach ($b->get()->getResultArray() as $r) {
                $k = (int) floor(strtotime($r['hour_start']) / $step) * $step;
                $buckets[$k] ??= $init();
                $buckets[$k]['rx'][] = $r['rx_bytes'] * 8 / 3600;
                $buckets[$k]['tx'][] = $r['tx_bytes'] * 8 / 3600;
            }
            // rata-rata bps per bucket = jumlah semua router/interface (per jam) -> dibagi jumlah jam dalam bucket
            $hoursPer = max(1, (int) ($step / 3600));
            foreach ($buckets as &$bk) {
                $bk['rx'] = $bk['rx'] ? [array_sum($bk['rx']) / $hoursPer] : [];
                $bk['tx'] = $bk['tx'] ? [array_sum($bk['tx']) / $hoursPer] : [];
                foreach ($bk['users'] as $rid => $v) {
                    $bk['users'][$rid] = $v / $hoursPer;
                }
                foreach ($bk['dhcp'] as $rid => $v) {
                    $bk['dhcp'][$rid] = $v / $hoursPer;
                }
            }
            unset($bk);
        } else {
            $b = $db->table('router_metrics')->select('router_id,cpu_load,mem_used,mem_total,active_hotspot,active_ppp,dhcp_leases,rx_bps,tx_bps,recorded_at')
                ->where('recorded_at >=', date('Y-m-d H:i:s', $from))->orderBy('recorded_at', 'ASC');
            $routerId ? $b->where('router_id', $routerId) : null;
            \App\Libraries\RouterScope::apply($b, 'router_id');
            $tmp = [];
            foreach ($b->get()->getResultArray() as $r) {
                $k = (int) floor(strtotime($r['recorded_at']) / $step) * $step;
                $tmp[$k][$r['router_id']][] = $r;
            }
            foreach ($tmp as $k => $perRouter) {
                $buckets[$k] = $init();
                $rxSum = 0;
                $txSum = 0;
                foreach ($perRouter as $rid => $rows) {
                    $c = count($rows);
                    $buckets[$k]['cpu_s'] += array_sum(array_column($rows, 'cpu_load')) / $c;
                    $buckets[$k]['cpu_n']++;
                    $memPct = 0;
                    foreach ($rows as $x) {
                        $memPct += $x['mem_total'] > 0 ? $x['mem_used'] * 100 / $x['mem_total'] : 0;
                    }
                    $buckets[$k]['mem_s'] += $memPct / $c;
                    $buckets[$k]['mem_n']++;
                    $buckets[$k]['users'][$rid] = (array_sum(array_column($rows, 'active_hotspot')) + array_sum(array_column($rows, 'active_ppp'))) / $c;
                    $buckets[$k]['dhcp'][$rid] = array_sum(array_column($rows, 'dhcp_leases')) / $c;
                    $rxSum += array_sum(array_column($rows, 'rx_bps')) / $c;
                    $txSum += array_sum(array_column($rows, 'tx_bps')) / $c;
                }
                $buckets[$k]['rx'] = [$rxSum];
                $buckets[$k]['tx'] = [$txSum];
            }
        }

        ksort($buckets);
        $out = ['range' => $range, 'labels' => [], 'cpu' => [], 'mem' => [], 'users' => [], 'dhcp' => [], 'rx' => [], 'tx' => []];
        foreach ($buckets as $k => $v) {
            $out['labels'][] = date($fmt, $k);
            $out['cpu'][]    = $v['cpu_n'] ? round($v['cpu_s'] / $v['cpu_n'], 1) : null;
            $out['mem'][]    = $v['mem_n'] ? round($v['mem_s'] / $v['mem_n'], 1) : null;
            $out['users'][]  = (int) round(array_sum($v['users']));
            $out['dhcp'][]   = (int) round(array_sum($v['dhcp']));
            $out['rx'][]     = (int) round(array_sum($v['rx']));
            $out['tx'][]     = (int) round(array_sum($v['tx']));
        }

        return $out;
    }
}
