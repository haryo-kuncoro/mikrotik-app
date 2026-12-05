<?php

namespace App\Libraries;

/** Trafik per grup / per anggota dari rekap harian perangkat (device_traffic_daily). */
class GroupStats
{
    /**
     * Total trafik tiap anggota (kunci = member id). Perangkat yang tercatat dari beberapa sumber
     * (mis. hotspot + flow) tidak dihitung ganda: diambil sumber dengan nilai terbesar.
     *
     * @return array<int,array{down:int,up:int}>
     */
    public static function byMember(string $from, string $to, ?int $groupId = null): array
    {
        $b = db_connect()->table('device_traffic_daily d')
            ->select('m.id AS mid, d.source, SUM(d.down_bytes) AS down, SUM(d.up_bytes) AS up', false)
            ->join('device_group_members m', 'm.router_id = d.router_id AND LOWER(m.mac) = d.dev_key', 'inner', false)
            ->join('device_groups g', 'g.id = m.group_id', 'inner')
            ->where('g.deleted_at', null)->where('d.day >=', $from)->where('d.day <=', $to);
        if ($groupId !== null) {
            $b->where('m.group_id', $groupId);
        }
        RouterScope::apply($b, 'm.router_id');
        $best = [];
        foreach ($b->groupBy('m.id, d.source')->get()->getResultArray() as $r) {
            $t = (int) $r['down'] + (int) $r['up'];
            if (! isset($best[$r['mid']]) || $t > $best[$r['mid']]['down'] + $best[$r['mid']]['up']) {
                $best[(int) $r['mid']] = ['down' => (int) $r['down'], 'up' => (int) $r['up']];
            }
        }

        return $best;
    }

    /** @return array<int,array{down:int,up:int}> kunci = id grup */
    public static function byGroup(string $from, string $to): array
    {
        $map = [];
        $mb = db_connect()->table('device_group_members m')->select('m.id, m.group_id')->join('device_groups g', 'g.id = m.group_id')->where('g.deleted_at', null);
        foreach (RouterScope::apply($mb, 'm.router_id')->get()->getResultArray() as $r) {
            $map[(int) $r['id']] = (int) $r['group_id'];
        }
        $out = [];
        foreach (self::byMember($from, $to) as $mid => $v) {
            $gid = $map[$mid] ?? null;
            if ($gid === null) {
                continue;
            }
            $out[$gid]['down'] = ($out[$gid]['down'] ?? 0) + $v['down'];
            $out[$gid]['up']   = ($out[$gid]['up'] ?? 0) + $v['up'];
        }

        return $out;
    }
}
