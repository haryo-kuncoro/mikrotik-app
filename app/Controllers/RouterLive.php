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
        if (! in_array($what, ['resource', 'interfaces', 'active', 'dhcp', 'logs'], true)) {
            return $this->json(['ok' => false, 'message' => 'Jenis data tidak dikenal.'], 404);
        }
        $key    = 'live_' . $id . '_' . $what;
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
                        $rows = $api->comm('/ip/dhcp-server/lease/print', ['.proplist' => 'address,mac-address,host-name,status,server,last-seen,comment']);
                    } catch (RouterOSException $e) {
                    }
                    $out = ['ok' => true, 'rows' => array_map(static fn ($x) => ['address' => $x['address'] ?? '', 'mac' => $x['mac-address'] ?? '', 'host' => $x['host-name'] ?? '', 'status' => $x['status'] ?? '', 'server' => $x['server'] ?? '', 'last' => $x['last-seen'] ?? '', 'comment' => $x['comment'] ?? ''], array_slice($rows, 0, 5000))];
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
}
