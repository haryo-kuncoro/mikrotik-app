<?php

namespace App\Controllers;

use App\Libraries\Audit;
use App\Libraries\Crypt;
use App\Libraries\Poller;
use App\Libraries\RouterOSClient;
use App\Libraries\RouterOSException;
use App\Models\RouterModel;

class Routers extends BaseController
{
    public function index()
    {
        $m  = new RouterModel();
        $q  = trim((string) $this->request->getGet('q'));
        $st = (string) $this->request->getGet('status');
        if ($q !== '') {
            $m->groupStart()->like('nama', $q)->orLike('host', $q)->orLike('lokasi', $q)->orLike('identity', $q)->groupEnd();
        }
        if (in_array($st, ['online', 'offline', 'unknown'], true)) {
            $m->where('status', $st);
        }
        \App\Libraries\RouterScope::apply($m, 'id');
        $perPage = per_page(10);
        $rows    = $m->orderBy('nama', 'ASC')->paginate($perPage);

        return view('routers/index', ['rows' => $rows, 'pager' => $m->pager, 'q' => $q, 'status' => $st, 'total' => $m->pager->getTotal(), 'page' => $m->pager->getCurrentPage(), 'perPage' => $perPage]);
    }

    /** Menambah router baru hanya untuk pengguna tanpa batasan router (router baru tidak ada di cakupan pengguna terbatas). */
    private function denyIfScoped()
    {
        if (\App\Libraries\RouterScope::restricted()) {
            return $this->fail('Akun Anda dibatasi pada router tertentu, jadi tidak dapat menambah router baru. Hubungi superadmin.', 'router');
        }

        return null;
    }

    public function create()
    {
        if ($r = $this->denyIfScoped()) {
            return $r;
        }

        return view('routers/form', ['router' => null]);
    }

    public function show(int $id)
    {
        $router = $this->routerOr404($id);
        unset($router['api_password']);
        $metric = db_connect()->table('router_metrics')->where('router_id', $id)->orderBy('id', 'DESC')->limit(1)->get()->getRowArray();

        return view('routers/show', ['router' => $router, 'metric' => $metric]);
    }

    public function edit(int $id)
    {
        $router = $this->routerOr404($id);
        $router['has_password'] = $router['api_password'] !== '' && $router['api_password'] !== null;
        unset($router['api_password']);

        return view('routers/form', ['router' => $router]);
    }

    /** Aturan validasi bersama. */
    private function rules(bool $isNew): array
    {
        return [
            'nama'          => 'required|min_length[2]|max_length[100]',
            'host'          => 'required|max_length[150]',
            'port'          => 'required|is_natural_no_zero|less_than_equal_to[65535]',
            'api_username'  => 'required|max_length[60]',
            'api_password'  => $isNew ? 'required|max_length[200]' : 'permit_empty|max_length[200]',
            'poll_interval' => 'required|is_natural_no_zero|greater_than_equal_to[10]|less_than_equal_to[3600]',
            'wan_interface' => 'permit_empty|max_length[60]',
            'flow_ip'       => 'permit_empty|valid_ip',
            'lokasi'        => 'permit_empty|max_length[150]',
            'catatan'       => 'permit_empty|max_length[1000]',
        ];
    }

    public static function validHost(string $h): bool
    {
        $h = trim($h);
        if (filter_var($h, FILTER_VALIDATE_IP)) {
            // blokir link-local / metadata cloud
            return ! str_starts_with($h, '169.254.') && ! str_starts_with(strtolower($h), 'fe80:');
        }

        return (bool) preg_match('/^(?=.{1,253}$)([A-Za-z0-9]([A-Za-z0-9\-]{0,61}[A-Za-z0-9])?)(\.[A-Za-z0-9]([A-Za-z0-9\-]{0,61}[A-Za-z0-9])?)*$/', $h);
    }

    private function collect(bool $isNew, ?array $existing = null): array
    {
        $p = $this->request;
        $d = [
            'nama'          => trim((string) $p->getPost('nama')),
            'host'          => trim((string) $p->getPost('host')),
            'port'          => (int) $p->getPost('port'),
            'api_username'  => trim((string) $p->getPost('api_username')),
            'use_ssl'       => $p->getPost('use_ssl') ? 1 : 0,
            'ssl_verify'    => $p->getPost('ssl_verify') ? 1 : 0,
            'poll_interval' => (int) $p->getPost('poll_interval'),
            'wan_interface' => trim((string) $p->getPost('wan_interface')) ?: null,
            'flow_ip'       => trim((string) $p->getPost('flow_ip')) ?: null,
            'lokasi'        => trim((string) $p->getPost('lokasi')) ?: null,
            'catatan'       => trim((string) $p->getPost('catatan')) ?: null,
            'is_active'     => $p->getPost('is_active') ? 1 : 0,
        ];
        $pw = (string) $p->getPost('api_password');
        if ($pw !== '') {
            $d['api_password'] = Crypt::encrypt($pw);
        }

        return $d;
    }

    public function store()
    {
        if ($r = $this->denyIfScoped()) {
            return $r;
        }
        if (! $this->validate($this->rules(true))) {
            return $this->fail(implode(' ', $this->validator->getErrors()), 'router/baru', true);
        }
        $d = $this->collect(true);
        if (! self::validHost($d['host'])) {
            return $this->fail('Host/IP router tidak valid.', 'router/baru', true);
        }
        $d['created_by'] = $this->me['id'];
        $m = new RouterModel();
        $id = $m->insert($d, true);
        Audit::log('tambah', 'router', $d['nama'], 'Menambah router ' . $d['nama'] . ' (' . $d['host'] . ':' . $d['port'] . ')', null, $d);

        return $this->ok('Router berhasil ditambahkan. Klik "Tes koneksi" / "Poll sekarang" untuk memastikan terhubung.', 'router/' . $id);
    }

    public function update(int $id)
    {
        $old = $this->routerOr404($id);
        if (! $this->validate($this->rules(false))) {
            return $this->fail(implode(' ', $this->validator->getErrors()), 'router/' . $id . '/ubah', true);
        }
        $d = $this->collect(false, $old);
        if (! self::validHost($d['host'])) {
            return $this->fail('Host/IP router tidak valid.', 'router/' . $id . '/ubah', true);
        }
        (new RouterModel())->update($id, $d);
        [$o, $n] = Audit::diff($old, $d);
        if (isset($d['api_password'])) {
            $o['api_password'] = '***';
            $n['api_password'] = '*** (diganti)';
        }
        Audit::log('ubah', 'router', $d['nama'], 'Mengubah router ' . $old['nama'], $o, $n);

        return $this->ok('Router berhasil diperbarui.', 'router/' . $id);
    }

    public function delete(int $id)
    {
        $r = $this->routerOr404($id);
        (new RouterModel())->delete($id);
        Audit::log('hapus', 'router', $r['nama'], 'Memindahkan router ke tong sampah: ' . $r['nama']);

        return $this->ok('Router dipindahkan ke tong sampah.', 'router');
    }

    /** Tes koneksi langsung (AJAX). Jika password dikosongkan pada form ubah, pakai password tersimpan. */
    public function testConnection()
    {
        $host = trim((string) $this->request->getPost('host'));
        $port = (int) $this->request->getPost('port');
        $user = trim((string) $this->request->getPost('api_username'));
        $pass = (string) $this->request->getPost('api_password');
        $id   = (int) $this->request->getPost('id');

        if (! self::validHost($host) || $port < 1 || $port > 65535 || $user === '') {
            return $this->json(['ok' => false, 'message' => 'Host, port, dan username wajib diisi dengan benar.'], 422);
        }
        if ($pass === '' && $id > 0) {
            $r    = (new RouterModel())->find($id);
            $pass = $r ? Crypt::decrypt($r['api_password']) : '';
        }
        $started = microtime(true);
        try {
            $api = new RouterOSClient($host, $port, (bool) $this->request->getPost('use_ssl'), (bool) $this->request->getPost('ssl_verify'), 6);
            $api->connect($user, $pass);
            $res   = $api->comm('/system/resource/print')[0] ?? [];
            $ident = $api->comm('/system/identity/print')[0]['name'] ?? '-';
            $api->close();
        } catch (RouterOSException $e) {
            Audit::log('tes_koneksi_gagal', 'router', $host, 'Tes koneksi gagal: ' . $e->getMessage());

            return $this->json(['ok' => false, 'message' => $e->getMessage(), 'hint' => $this->hint($e->getMessage())]);
        }
        Audit::log('tes_koneksi', 'router', $host, 'Tes koneksi berhasil ke ' . $host . ':' . $port);

        return $this->json([
            'ok' => true, 'identity' => $ident, 'board' => $res['board-name'] ?? '-', 'version' => $res['version'] ?? '-',
            'uptime' => $res['uptime'] ?? '-', 'cpu' => ($res['cpu-load'] ?? '0') . '%', 'ms' => (int) round((microtime(true) - $started) * 1000),
        ]);
    }

    private function hint(string $msg): string
    {
        $m = strtolower($msg);
        if (str_contains($m, 'login')) {
            return 'Username/password salah, atau user MikroTik belum punya policy "api" (grup read/write).';
        }
        if (str_contains($m, 'timeout') || str_contains($m, 'tidak bisa terhubung')) {
            return 'Periksa: IP router bisa dijangkau dari server, service API aktif (IP > Services), port benar, dan firewall mengizinkan IP server aplikasi.';
        }

        return 'Lihat panduan koneksi di PANDUAN-MIKROTIK.md.';
    }

    public function pollNow(int $id)
    {
        $r = $this->routerOr404($id);
        $res = (new Poller())->pollRouter($r);
        Audit::log('poll_manual', 'router', $r['nama'], 'Poll manual: ' . (($res['ok'] ?? false) ? 'berhasil' : 'gagal - ' . ($res['error'] ?? '')));

        return $this->json($res);
    }
}
