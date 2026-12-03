<?php

namespace App\Libraries;

/** "Perangkat tersibuk sekarang": simpan cache singkat untuk dashboard dan picu peringatan bila melewati ambang. */
class DeviceLive
{
    /** @param array<int|string,array<string,mixed>> $acc baris berisi dev_key,name,ip,mac,source,pd,pu (bps) */
    public static function publish(int $rid, string $routerName, array $acc, string $cacheKey): void
    {
        $best = [];
        foreach ($acc as $a) {
            if ($a['pd'] <= 0 && $a['pu'] <= 0) {
                continue;
            }
            $k = $a['dev_key'];
            if (! isset($best[$k]) || ($a['pd'] + $a['pu']) > ($best[$k]['pd'] + $best[$k]['pu'])) {
                $best[$k] = $a;
            }
        }
        $list = array_values($best);
        usort($list, static fn ($x, $y) => ($y['pd'] + $y['pu']) <=> ($x['pd'] + $x['pu']));
        $list = array_slice($list, 0, 10);
        cache()->save($cacheKey, ['at' => time(), 'rows' => array_map(static fn ($a) => [
            'name' => $a['name'], 'ip' => $a['ip'], 'mac' => $a['mac'], 'source' => $a['source'], 'down_bps' => $a['pd'], 'up_bps' => $a['pu'],
        ], $list)], 600);

        $thr = Settings::float('thr_device_mbps', 0) * 1_000_000;
        if ($thr <= 0) {
            return;
        }
        $hot = array_values(array_filter($list, static fn ($a) => max($a['pd'], $a['pu']) >= $thr));
        if ($hot) {
            $lines = array_map(static fn ($a) => ($a['name'] !== '' ? $a['name'] : ($a['ip'] ?: $a['mac'])) . ($a['ip'] ? ' (' . $a['ip'] . ')' : '')
                . ' ↓ ' . round($a['pd'] / 1e6, 1) . ' Mbps / ↑ ' . round($a['pu'] / 1e6, 1) . ' Mbps', array_slice($hot, 0, 3));
            AlertManager::raise($rid, 'device_high', 'warning', 'Perangkat dengan trafik tinggi (' . count($hot) . ')',
                'Laju ≥ ' . Settings::get('thr_device_mbps') . " Mbps pada pembacaan terakhir:\n" . implode("\n", $lines), null, $routerName !== '' ? $routerName : null);
        }
    }
}
