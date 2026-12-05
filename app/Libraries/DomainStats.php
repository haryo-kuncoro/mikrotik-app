<?php

namespace App\Libraries;

/** Statistik domain yang diakses per periode / router / grup / perangkat dari device_domain_daily. */
class DomainStats
{
    public const UNKNOWN = '(tidak dikenal)';
    public const OTHER   = '(lainnya)';

    /** @return array<string,string> pola => kategori */
    public static function patterns(): array
    {
        $out = [];
        foreach (db_connect()->table('domain_categories')->select('pattern,category')->get()->getResultArray() as $r) {
            $out[strtolower($r['pattern'])] = $r['category'];
        }

        return $out;
    }

    /** Kategori domain via kecocokan sufiks terpanjang. */
    public static function categorize(string $domain, array $patterns): string
    {
        if ($domain === self::UNKNOWN) {
            return 'Tidak dikenal';
        }
        $p = explode('.', strtolower($domain));
        while ($p) {
            $k = implode('.', $p);
            if (isset($patterns[$k])) {
                return $patterns[$k];
            }
            array_shift($p);
        }

        return 'Lainnya';
    }

    /**
     * @param array{from:string,to:string,router?:?int,group?:?int,dev?:string} $f
     * @return array<string,mixed>
     */
    public static function query(array $f): array
    {
        $b = db_connect()->table('device_domain_daily d')->where('d.day >=', $f['from'])->where('d.day <=', $f['to']);
        RouterScope::apply($b, 'd.router_id');
        if (! empty($f['router'])) {
            $b->where('d.router_id', (int) $f['router']);
        }
        if (! empty($f['group'])) {
            $b->where('EXISTS (SELECT 1 FROM device_group_members m WHERE m.group_id = ' . (int) $f['group'] . ' AND m.router_id = d.router_id AND LOWER(m.mac) = d.dev_key)', null, false);
        }
        if (! empty($f['dev'])) {
            $b->where('d.dev_key', strtolower($f['dev']));
        }
        $pat  = self::patterns();
        $doms = [];
        $cats = [];
        $devs = [];
        $days = [];
        $tot  = ['down' => 0, 'up' => 0, 'known' => 0];
        foreach ((clone $b)->select('d.domain, d.dev_key, d.day, d.router_id, SUM(d.down_bytes) AS down, SUM(d.up_bytes) AS up, SUM(d.flows) AS flows', false)
            ->groupBy('d.domain, d.dev_key, d.day, d.router_id')->get()->getResultArray() as $r) {
            $dn = (int) $r['down'];
            $up = (int) $r['up'];
            $t  = $dn + $up;
            $d  = $r['domain'];
            $doms[$d] = $doms[$d] ?? ['domain' => $d, 'down' => 0, 'up' => 0, 'flows' => 0];
            $doms[$d]['down'] += $dn;
            $doms[$d]['up']   += $up;
            $doms[$d]['flows'] += (int) $r['flows'];
            $c = self::categorize($d, $pat);
            if ($d !== self::OTHER || true) {
                $cats[$c] = ($cats[$c] ?? 0) + $t;
            }
            $dk = $r['router_id'] . '|' . $r['dev_key'];
            $devs[$dk] = $devs[$dk] ?? ['router_id' => (int) $r['router_id'], 'dev_key' => $r['dev_key'], 'total' => 0, 'top' => '', 'topv' => 0];
            $devs[$dk]['total'] += $t;
            if ($d !== self::UNKNOWN && $d !== self::OTHER && $t > $devs[$dk]['topv']) {
                $devs[$dk]['top'] = $d;
                $devs[$dk]['topv'] = $t;
            }
            $days[$r['day']] = ($days[$r['day']] ?? 0) + $t;
            $tot['down'] += $dn;
            $tot['up']   += $up;
            if ($d !== self::UNKNOWN) {
                $tot['known'] += $t;
            }
        }
        foreach ($doms as &$d) {
            $d['total']    = $d['down'] + $d['up'];
            $d['category'] = self::categorize($d['domain'], $pat);
        }
        unset($d);
        usort($doms, static fn ($x, $y) => $y['total'] <=> $x['total']);
        arsort($cats);
        uasort($devs, static fn ($x, $y) => $y['total'] <=> $x['total']);
        $devs = array_slice(array_values($devs), 0, 50);
        self::nameDevices($devs);
        ksort($days);
        $all = $tot['down'] + $tot['up'];

        return ['domains' => $doms, 'cats' => $cats, 'devices' => $devs, 'days' => $days, 'totals' => $tot + ['all' => $all],
            'coverage' => $all > 0 ? round($tot['known'] * 100 / $all, 1) : null];
    }

    /** Lengkapi nama/IP perangkat dari rekap trafik. */
    private static function nameDevices(array &$devs): void
    {
        if (! $devs) {
            return;
        }
        $keys = array_values(array_unique(array_column($devs, 'dev_key')));
        $b = db_connect()->table('device_traffic_daily')->select('router_id, dev_key, MAX(name) AS name, MAX(ip) AS ip', false)->whereIn('dev_key', $keys);
        RouterScope::apply($b, 'router_id');
        $m = [];
        foreach ($b->groupBy('router_id, dev_key')->get()->getResultArray() as $r) {
            $m[$r['router_id'] . '|' . $r['dev_key']] = $r;
        }
        foreach ($devs as &$d) {
            $r = $m[$d['router_id'] . '|' . $d['dev_key']] ?? [];
            $d['name'] = (string) ($r['name'] ?? '');
            $d['ip']   = (string) ($r['ip'] ?? '');
        }
    }
}
