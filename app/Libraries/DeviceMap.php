<?php

namespace App\Libraries;

/** Peta IP → perangkat (MAC/nama) per router, diisi Poller dari lease DHCP, hotspot, PPP, dan alamat router sendiri. */
class DeviceMap
{
    /** @param array<string,mixed> $raw hasil Poller::fetchDevices */
    public static function sync(int $rid, array $raw): void
    {
        $isMac = static fn (string $m) => (bool) preg_match('/^([0-9A-F]{2}:){5}[0-9A-F]{2}$/i', $m);
        $map   = [];
        // ARP lebih dulu (prioritas terendah): perangkat ber-IP statis tanpa lease DHCP. Interface WAN diabaikan.
        $wan = (string) ($raw['wan'] ?? '');
        foreach ((array) ($raw['arp'] ?? []) as $a) {
            $ip = (string) ($a['address'] ?? '');
            $m  = strtoupper((string) ($a['mac-address'] ?? ''));
            if ($ip === '' || ! $isMac($m) || ($a['invalid'] ?? '') === 'true' || ($wan !== '' && ($a['interface'] ?? '') === $wan)) {
                continue;
            }
            $map[$ip] = ['mac' => $m, 'name' => (string) ($a['comment'] ?? ''), 'source' => 'arp'];
        }
        foreach ((array) ($raw['leases'] ?? []) as $l) {
            $ip = (string) ($l['address'] ?? '');
            // bound, atau lease statis (tidak dinamis & tidak disabled) walau perangkatnya sedang offline
            $static = ($l['dynamic'] ?? 'true') === 'false' && ($l['disabled'] ?? '') !== 'true';
            if ($ip !== '' && (($l['status'] ?? 'bound') === 'bound' || $static)) {
                $m    = strtoupper((string) ($l['mac-address'] ?? ''));
                $name = (string) ($l['comment'] ?? '') !== '' ? (string) $l['comment'] : (string) ($l['host-name'] ?? '');
                $map[$ip] = ['mac' => $isMac($m) ? $m : ($map[$ip]['mac'] ?? ''), 'name' => $name !== '' ? $name : ($map[$ip]['name'] ?? ''), 'source' => 'dhcp'];
            }
        }
        foreach ((array) ($raw['hotspot'] ?? []) as $h) {
            $ip = (string) ($h['address'] ?? '');
            if ($ip !== '') {
                $m = strtoupper((string) ($h['mac-address'] ?? ''));
                $map[$ip] = ['mac' => $isMac($m) ? $m : ($map[$ip]['mac'] ?? ''), 'name' => (string) ($h['user'] ?? ($map[$ip]['name'] ?? '')), 'source' => 'hotspot'];
            }
        }
        foreach ((array) ($raw['ppp'] ?? []) as $a) {
            $ip = (string) ($a['address'] ?? '');
            if ($ip !== '') {
                $m = strtoupper((string) ($a['caller-id'] ?? ''));
                $map[$ip] = ['mac' => $isMac($m) ? $m : '', 'name' => (string) ($a['name'] ?? ''), 'source' => 'ppp'];
            }
        }
        foreach ((array) ($raw['addrs'] ?? []) as $a) {
            $ip = explode('/', (string) ($a['address'] ?? ''))[0];
            if ($ip !== '') {
                $map[$ip] = ['mac' => '', 'name' => 'router', 'source' => 'self'];
            }
        }

        $db = db_connect();
        $db->transStart();
        $db->table('device_ip_map')->where('router_id', $rid)->delete();
        $rows = [];
        foreach ($map as $ip => $m) {
            $rows[] = ['router_id' => $rid, 'ip' => mb_substr($ip, 0, 45), 'mac' => $m['mac'] ?: null, 'name' => mb_substr($m['name'], 0, 100) ?: null, 'source' => $m['source']];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            $db->table('device_ip_map')->ignore(true)->insertBatch($chunk);
        }
        $db->transComplete();
    }

    /** @return array<string,array{mac:?string,name:?string,source:string}> */
    public static function load(int $rid): array
    {
        $out = [];
        foreach (db_connect()->table('device_ip_map')->where('router_id', $rid)->get()->getResultArray() as $r) {
            $out[$r['ip']] = ['mac' => $r['mac'], 'name' => $r['name'], 'source' => $r['source']];
        }

        return $out;
    }
}
