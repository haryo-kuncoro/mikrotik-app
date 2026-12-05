<?php

namespace App\Controllers;

use App\Libraries\Audit;
use App\Libraries\Charts;
use App\Libraries\Crypt;
use App\Libraries\RouterOSClient;
use App\Libraries\RouterOSException;
use App\Models\UserModel;

/** Data & aksi langsung ke router (AJAX). Data di-cache singkat agar router tidak dibebani. */
class RouterLive extends BaseController
{
    private function connect(array $r): RouterOSClient
    {
        $api = new RouterOSClient($r['host'], (int) $r['port'], (bool) $r['use_ssl'], (bool) $r['ssl_verify'], 5);
        $api->connect($r['api_username'], Crypt::decrypt($r['api_password']));

        return $api;
    }

    public function chart(int $id)
    {
        $this->routerOr404($id);
        $range = (string) $this->request->getGet('range');
        $key   = 'rchart_' . $id . '_' . $range;
        $d     = cache()->get($key);
        if ($d === null) {
            $d = Charts::series($id, $range);
            cache()->save($key, $d, 15);
        }

        return $this->json($d);
    }

    public function data(int $id, string $what)
    {
        $r = $this->routerOr404($id);
        if (! in_array($what, ['resource', 'interfaces', 'active', 'dhcp', 'arp', 'logs'], true)) {
            return $this->json(['ok' => false, 'message' => 'Jenis data tidak dikenal.'], 404);
        }
        $key    = 'live_' . $id . '_' . $what . (can('router.dhcp') ? '_m' : '');
        $cached = cache()->get($key);
        if ($cached !== null) {
            return $this->json($cached);
        }
        try {
            $api = $this->connect($r);
            switch ($what) {
                case 'resource':
                    $res = $api->comm('/system/resource/print')[0] ?? [];
                    $out = ['ok' => true, 'resource' => [
                        'Identity' => $api->comm('/system/identity/print')[0]['name'] ?? '-',
                        'Board' => $res['board-name'] ?? '-', 'Versi RouterOS' => $res['version'] ?? '-', 'Arsitektur' => $res['architecture-name'] ?? '-',
                        'CPU' => ($res['cpu'] ?? '-') . ' × ' . ($res['cpu-count'] ?? '?') . ' (' . ($res['cpu-frequency'] ?? '?') . ' MHz)',
                        'Beban CPU' => ($res['cpu-load'] ?? '0') . '%', 'Uptime' => $res['uptime'] ?? '-',
                        'Memori bebas' => fmt_bytes($res['free-memory'] ?? 0) . ' / ' . fmt_bytes($res['total-memory'] ?? 0),
                        'Disk bebas' => fmt_bytes($res['free-hdd-space'] ?? 0) . ' / ' . fmt_bytes($res['total-hdd-space'] ?? 0),
                    ]];
                    break;
                case 'interfaces':
                    $rows = $api->comm('/interface/print', ['.proplist' => 'name,type,running,disabled,comment,rx-byte,tx-byte,mac-address']);
                    $st   = [];
                    foreach (db_connect()->table('interface_state')->where('router_id', $id)->get()->getResultArray() as $s) {
                        $st[$s['name']] = $s;
                    }
                    $out = ['ok' => true, 'rows' => array_map(static fn ($i) => [
                        'name' => $i['name'] ?? '', 'type' => $i['type'] ?? '', 'running' => ($i['running'] ?? '') === 'true', 'disabled' => ($i['disabled'] ?? '') === 'true',
                        'comment' => $i['comment'] ?? '', 'mac' => $i['mac-address'] ?? '', 'rx' => fmt_bytes($i['rx-byte'] ?? 0), 'tx' => fmt_bytes($i['tx-byte'] ?? 0),
                        'rx_bps' => fmt_bps($st[$i['name'] ?? '']['rx_bps'] ?? 0), 'tx_bps' => fmt_bps($st[$i['name'] ?? '']['tx_bps'] ?? 0),
                    ], $rows)];
                    break;
                case 'active':
                    $hs = $ppp = [];
                    try {
                        $hs = $api->comm('/ip/hotspot/active/print', ['.proplist' => '.id,user,address,mac-address,uptime,bytes-in,bytes-out,server']);
                    } catch (RouterOSException $e) {
                    }
                    try {
                        $ppp = $api->comm('/ppp/active/print', ['.proplist' => '.id,name,service,caller-id,address,uptime']);
                    } catch (RouterOSException $e) {
                    }
                    $out = ['ok' => true,
                        'hotspot' => array_map(static fn ($x) => ['id' => $x['.id'] ?? '', 'user' => $x['user'] ?? '', 'address' => $x['address'] ?? '', 'mac' => $x['mac-address'] ?? '', 'uptime' => $x['uptime'] ?? '', 'in' => fmt_bytes($x['bytes-in'] ?? 0), 'out' => fmt_bytes($x['bytes-out'] ?? 0), 'server' => $x['server'] ?? ''], $hs),
                        'ppp'     => array_map(static fn ($x) => ['id' => $x['.id'] ?? '', 'name' => $x['name'] ?? '', 'service' => $x['service'] ?? '', 'caller' => $x['caller-id'] ?? '', 'address' => $x['address'] ?? '', 'uptime' => $x['uptime'] ?? ''], $ppp),
                    ];
                    break;
                case 'dhcp':
                    $rows = [];
                    try {
                        $rows = $api->comm('/ip/dhcp-server/lease/print', ['.proplist' => '.id,address,mac-address,host-name,status,server,last-seen,comment,dynamic,disabled']);
                    } catch (RouterOSException $e) {
                    }
                    $servers = [];
                    try {
                        $servers = array_column($api->comm('/ip/dhcp-server/print', ['.proplist' => 'name']), 'name');
                    } catch (RouterOSException $e) {
                    }
                    $out = ['ok' => true, 'servers' => $servers, 'can_manage' => can('router.dhcp'), 'rows' => array_map(static fn ($x) => [
                        'id' => $x['.id'] ?? '', 'address' => $x['address'] ?? '', 'mac' => $x['mac-address'] ?? '', 'host' => $x['host-name'] ?? '', 'status' => $x['status'] ?? '',
                        'server' => $x['server'] ?? '', 'last' => $x['last-seen'] ?? '', 'comment' => $x['comment'] ?? '',
                        'static' => ($x['dynamic'] ?? 'true') === 'false', 'disabled' => ($x['disabled'] ?? '') === 'true',
                    ], array_slice($rows, 0, 5000))];
                    break;
                case 'arp':
                    $rows = [];
                    try {
                        $rows = $api->comm('/ip/arp/print', ['.proplist' => '.id,address,mac-address,interface,comment,dynamic,invalid,status']);
                    } catch (RouterOSException $e) {
                    }
                    $out = ['ok' => true, 'can_manage' => can('router.dhcp'), 'wan' => (string) $r['wan_interface'], 'rows' => array_map(static fn ($x) => [
                        'id' => $x['.id'] ?? '', 'address' => $x['address'] ?? '', 'mac' => $x['mac-address'] ?? '', 'interface' => $x['interface'] ?? '',
                        'comment' => $x['comment'] ?? '', 'static' => ($x['dynamic'] ?? 'true') === 'false', 'invalid' => ($x['invalid'] ?? '') === 'true',
                    ], array_slice($rows, 0, 5000))];
                    break;
                default: // logs
                    $rows = array_reverse(array_slice($api->comm('/log/print', ['.proplist' => 'time,topics,message']), -500));
                    $out  = ['ok' => true, 'rows' => array_map(static function ($x) {
                        [$sev, $risky] = \App\Libraries\LogClassifier::classify($x['topics'] ?? '', $x['message'] ?? '');

                        return ['time' => $x['time'] ?? '', 'topics' => $x['topics'] ?? '', 'message' => $x['message'] ?? '', 'severity' => $sev, 'risky' => $risky];
                    }, $rows)];
            }
            $api->close();
        } catch (RouterOSException $e) {
            return $this->json(['ok' => false, 'message' => $e->getMessage()]);
        }
        cache()->save($key, $out, 5);

        return $this->json($out);
    }

    public function action(int $id, string $act)
    {
        $r   = $this->routerOr404($id);
        $p   = $this->request;
        $desc = '';
        try {
            $api = $this->connect($r);
            switch ($act) {
                case 'kick-hotspot':
                case 'kick-ppp':
                    $rid = (string) $p->getPost('id');
                    if (! preg_match('/^\*[0-9A-Fa-f]+$/', $rid)) {
                        return $this->json(['ok' => false, 'message' => 'ID sesi tidak valid.'], 422);
                    }
                    $api->comm($act === 'kick-hotspot' ? '/ip/hotspot/active/remove' : '/ppp/active/remove', ['.id' => $rid]);
                    $label = mb_substr((string) $p->getPost('label'), 0, 80);
                    $desc  = 'Memutus sesi ' . ($act === 'kick-hotspot' ? 'hotspot' : 'PPP') . " '{$label}' pada {$r['nama']}";
                    break;
                case 'iface':
                    $name = (string) $p->getPost('name');
                    if (! preg_match('/^[A-Za-z0-9 _.\-\/@:]{1,60}$/', $name)) {
                        return $this->json(['ok' => false, 'message' => 'Nama interface tidak valid.'], 422);
                    }
                    $enable = $p->getPost('enable') === '1';
                    $api->comm($enable ? '/interface/enable' : '/interface/disable', ['numbers' => $name]);
                    $desc = ($enable ? 'Mengaktifkan' : 'Menonaktifkan') . " interface '{$name}' pada {$r['nama']}";
                    break;
                case 'dhcp-static':   // jadikan lease dinamis menjadi statis (+ komentar opsional)
                case 'dhcp-comment':  // ubah komentar lease
                case 'dhcp-remove':   // hapus lease statis
                case 'dhcp-add':      // tambah lease statis manual
                case 'arp-comment':   // ubah komentar entri ARP statis
                    if (! can('router.dhcp')) {
                        return $this->json(['ok' => false, 'message' => 'Hanya admin yang boleh mengelola DHCP/ARP router.'], 403);
                    }
                    $desc = $this->manageAddress($api, $r, $act);
                    if (is_array($desc)) {
                        return $this->json($desc, 422);
                    }
                    foreach (['dhcp', 'arp'] as $w) {
                        cache()->delete('live_' . $id . '_' . $w);
                        cache()->delete('live_' . $id . '_' . $w . '_m');
                    }
                    cache()->delete('devmap_sync_' . $id); // peta perangkat diperbarui pada polling berikutnya
                    break;
                case 'reboot':
                    if (! can('router.reboot')) {
                        return $this->json(['ok' => false, 'message' => 'Hanya superadmin yang boleh me-reboot router.'], 403);
                    }
                    $user = (new UserModel())->find($this->me['id']);
                    if (! password_verify((string) $p->getPost('password'), $user['password'])) {
                        Audit::log('reboot_ditolak', 'router', $r['nama'], 'Konfirmasi password salah saat reboot router');

                        return $this->json(['ok' => false, 'message' => 'Password konfirmasi salah.'], 403);
                    }
                    try {
                        $api->comm('/system/reboot');
                    } catch (RouterOSException $e) {
                        // router menutup koneksi saat reboot -> normal
                    }
                    $desc = "Reboot router {$r['nama']}";
                    break;
                default:
                    return $this->json(['ok' => false, 'message' => 'Aksi tidak dikenal.'], 404);
            }
            $api->close();
        } catch (RouterOSException $e) {
            Audit::log('aksi_router_gagal', 'router', $r['nama'], "Aksi '{$act}' gagal: " . $e->getMessage());

            return $this->json(['ok' => false, 'message' => $e->getMessage()]);
        }
        cache()->delete('live_' . $id . '_active');
        cache()->delete('live_' . $id . '_interfaces');
        Audit::log('aksi_router', 'router', $r['nama'], $desc);

        return $this->json(['ok' => true, 'message' => $desc . ' — berhasil.']);
    }
    /** @return string|array deskripsi audit bila sukses, atau array error (422) */
    private function manageAddress(RouterOSClient $api, array $r, string $act)
    {
        $p       = $this->request;
        $comment = trim((string) $p->getPost('comment'));
        if (mb_strlen($comment) > 100 || preg_match('/[\x00-\x1F\x7F]/', $comment)) {
            return ['ok' => false, 'message' => 'Komentar maksimal 100 karakter tanpa karakter kontrol.'];
        }
        $id = (string) $p->getPost('id');
        $needId = $act !== 'dhcp-add';
        if ($needId && ! preg_match('/^\*[0-9A-Fa-f]+$/', $id)) {
            return ['ok' => false, 'message' => 'ID entri tidak valid.'];
        }
        $label = mb_substr(trim((string) $p->getPost('label')), 0, 80);
        $nm    = $r['nama'];
        switch ($act) {
            case 'dhcp-static':
                $api->comm('/ip/dhcp-server/lease/make-static', ['.id' => $id]);
                if ($comment !== '') {
                    $api->comm('/ip/dhcp-server/lease/set', ['.id' => $id, 'comment' => $comment]);
                }

                return "Menjadikan lease DHCP '{$label}' statis pada {$nm}" . ($comment !== '' ? " (komentar: {$comment})" : '');
            case 'dhcp-comment':
                $api->comm('/ip/dhcp-server/lease/set', ['.id' => $id, 'comment' => $comment]);

                return "Mengubah komentar lease DHCP '{$label}' pada {$nm} menjadi '{$comment}'";
            case 'dhcp-remove':
                $row = $api->comm('/ip/dhcp-server/lease/print', ['.proplist' => 'dynamic'], ['?.id=' . $id])[0] ?? null;
                if (! $row || ($row['dynamic'] ?? 'true') !== 'false') {
                    return ['ok' => false, 'message' => 'Hanya lease statis yang boleh dihapus dari sini.'];
                }
                $api->comm('/ip/dhcp-server/lease/remove', ['.id' => $id]);

                return "Menghapus lease statis '{$label}' pada {$nm}";
            case 'arp-comment':
                $row = $api->comm('/ip/arp/print', ['.proplist' => 'dynamic'], ['?.id=' . $id])[0] ?? null;
                if (! $row || ($row['dynamic'] ?? 'true') !== 'false') {
                    return ['ok' => false, 'message' => 'Komentar hanya bisa diubah pada entri ARP statis.'];
                }
                $api->comm('/ip/arp/set', ['.id' => $id, 'comment' => $comment]);

                return "Mengubah komentar ARP '{$label}' pada {$nm} menjadi '{$comment}'";
            default: // dhcp-add
                $ip  = (string) $p->getPost('address');
                $mac = strtoupper((string) $p->getPost('mac'));
                $srv = (string) $p->getPost('server');
                $h   = preg_replace('/[^0-9A-F]/', '', $mac);
                if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || strlen($h) !== 12) {
                    return ['ok' => false, 'message' => 'IP (IPv4) atau MAC tidak valid.'];
                }
                if ($srv !== '' && ! preg_match('/^[A-Za-z0-9 _.\-]{1,60}$/', $srv)) {
                    return ['ok' => false, 'message' => 'Nama DHCP server tidak valid.'];
                }
                $mac = implode(':', str_split($h, 2));
                $dup = $api->comm('/ip/dhcp-server/lease/print', ['.proplist' => 'address,mac-address'], ['?address=' . $ip]);
                if ($dup) {
                    return ['ok' => false, 'message' => "IP {$ip} sudah dipakai lease lain di router ini."];
                }
                $dupm = $api->comm('/ip/dhcp-server/lease/print', ['.proplist' => 'address'], ['?mac-address=' . $mac]);
                if ($dupm) {
                    return ['ok' => false, 'message' => "MAC {$mac} sudah punya lease ({$dupm[0]['address']}). Ubah lease itu, atau hapus dulu bila statis."];
                }
                $params = ['address' => $ip, 'mac-address' => $mac];
                if ($srv !== '') {
                    $params['server'] = $srv;
                }
                if ($comment !== '') {
                    $params['comment'] = $comment;
                }
                $api->comm('/ip/dhcp-server/lease/add', $params);

                return "Menambah lease statis {$ip} ({$mac}) pada {$nm}" . ($comment !== '' ? " — {$comment}" : '');
        }
    }
}
