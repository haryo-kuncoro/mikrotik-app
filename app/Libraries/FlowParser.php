<?php

namespace App\Libraries;

/** Parser paket NetFlow v5 (IPv4) dari MikroTik Traffic Flow. Murni fungsi, tanpa efek samping. */
class FlowParser
{
    /**
     * @return array{version:int, flows:list<array{0:string,1:string,2:int}>}  flows: [src, dst, bytes]
     */
    public static function parse(string $pkt): array
    {
        if (strlen($pkt) < 4) {
            return ['version' => 0, 'flows' => []];
        }
        $ver = unpack('n', $pkt)[1];
        if ($ver !== 5 || strlen($pkt) < 24) {
            return ['version' => $ver, 'flows' => []];
        }
        $count = unpack('n', substr($pkt, 2, 2))[1];
        if ($count < 1 || $count > 30 || strlen($pkt) < 24 + $count * 48) {
            return ['version' => 5, 'flows' => []];
        }
        $flows = [];
        for ($i = 0; $i < $count; $i++) {
            $r = unpack('Nsrc/Ndst/Nnh/ninp/nout/Npk/Nbytes', substr($pkt, 24 + $i * 48, 24));
            $flows[] = [long2ip($r['src']), long2ip($r['dst']), (int) $r['bytes']];
        }

        return ['version' => 5, 'flows' => $flows];
    }

    /** Alamat jaringan lokal (RFC1918 + CGNAT 100.64/10). */
    public static function isPrivate(string $ip): bool
    {
        $n = ip2long($ip);
        if ($n === false) {
            return false;
        }

        return ($n >> 24) === 10
            || ($n >> 20) === (172 << 4 | 1)      // 172.16.0.0/12
            || ($n >> 16) === (192 << 8 | 168)
            || ($n >> 22) === (100 << 2 | 1);     // 100.64.0.0/10
    }

    /** Multicast / broadcast / 0.0.0.0 tidak dihitung. */
    public static function isIgnorable(string $ip): bool
    {
        $n = ip2long($ip);

        return $n === false || $n === 0 || ($n >> 28) >= 14; // ≥ 224.0.0.0
    }
}
