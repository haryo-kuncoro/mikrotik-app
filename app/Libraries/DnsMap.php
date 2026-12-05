<?php

namespace App\Libraries;

use Config\Database;

/** Peta IP → domain dari DNS cache router (A + CNAME). Entri terbaru menang. */
class DnsMap
{
    /** @param array<int,array<string,string>> $rows hasil /ip/dns/cache/print (name,type,data) */
    public static function sync(int $rid, array $rows): int
    {
        $cname = [];
        $a     = [];
        foreach ($rows as $r) {
            $type = strtoupper($r['type'] ?? '');
            $name = DomainName::clean($r['name'] ?? '');
            $data = (string) ($r['data'] ?? '');
            if ($name === '' || $data === '') {
                continue;
            }
            if ($type === 'CNAME') {
                $cname[DomainName::clean($data)] = $name;   // target → sumber
            } elseif ($type === 'A') {
                $a[] = [$data, $name];
            }
        }
        $map = [];
        foreach ($a as [$ip, $name]) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                continue;
            }
            $root = $name;
            for ($i = 0; $i < 6 && isset($cname[$root]); $i++) {
                $root = $cname[$root];
            }
            $dom = DomainName::registrable($root) ?: DomainName::registrable($name);
            if ($dom !== '') {
                $map[$ip] = $dom;
            }
        }
        if (! $map) {
            return 0;
        }

        $db   = Database::connect();
        $now  = date('Y-m-d H:i:s');
        $old  = [];
        foreach ($db->table('dns_ip_map')->select('ip,domain,last_seen')->where('router_id', $rid)->get()->getResultArray() as $o) {
            $old[$o['ip']] = $o;
        }
        $ins = [];
        $upd = [];
        $touch = [];
        $stale = date('Y-m-d H:i:s', time() - 1800);
        foreach ($map as $ip => $dom) {
            if (! isset($old[$ip])) {
                $ins[] = ['router_id' => $rid, 'ip' => $ip, 'domain' => $dom, 'last_seen' => $now];
            } elseif ($old[$ip]['domain'] !== $dom) {
                $upd[] = ['router_id' => $rid, 'ip' => $ip, 'domain' => $dom, 'last_seen' => $now];
            } elseif (($old[$ip]['last_seen'] ?? '') < $stale) {
                $touch[] = $ip;
            }
        }
        foreach (array_chunk($ins, 500) as $c) {
            $db->table('dns_ip_map')->insertBatch($c);
        }
        foreach ($upd as $u) {
            $db->table('dns_ip_map')->where(['router_id' => $rid, 'ip' => $u['ip']])->update(['domain' => $u['domain'], 'last_seen' => $now]);
        }
        foreach (array_chunk($touch, 500) as $c) {
            $db->table('dns_ip_map')->where('router_id', $rid)->whereIn('ip', $c)->update(['last_seen' => $now]);
        }
        $db->table('dns_ip_map')->where('last_seen <', date('Y-m-d H:i:s', time() - 14 * 86400))->delete();
        return count($ins) + count($upd);
    }

    /** @return array<string,string> ip → domain */
    public static function load(int $rid): array
    {
        $out = [];
        foreach (Database::connect()->table('dns_ip_map')->select('ip,domain')->where('router_id', $rid)->get()->getResultArray() as $r) {
            $out[$r['ip']] = $r['domain'];
        }
        return $out;
    }
}
