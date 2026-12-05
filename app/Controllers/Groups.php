<?php

namespace App\Controllers;

use App\Libraries\Audit;
use App\Libraries\GroupEnforcer;
use App\Libraries\GroupStats;
use App\Libraries\RouterScope;

/** Grup perangkat lintas router: blokir, limit bandwidth, reset, jadwal. */
class Groups extends BaseController
{
    // ------------------------------------------------------------------ daftar & CRUD grup

    public function index()
    {
        $db = db_connect();
        $q  = trim((string) $this->request->getGet('q'));
        $b  = $db->table('device_groups g')->where('g.deleted_at', null)
            ->select('g.*, (SELECT COUNT(*) FROM device_group_members m WHERE m.group_id = g.id' . RouterScope::sql('m.router_id') . ') AS n_members,'
                . ' (SELECT COUNT(DISTINCT m.router_id) FROM device_group_members m WHERE m.group_id = g.id' . RouterScope::sql('m.router_id') . ') AS n_routers,'
                . ' (SELECT COUNT(*) FROM device_group_members m WHERE m.group_id = g.id AND m.applied_state = g.eff_state' . RouterScope::sql('m.router_id') . ') AS n_synced', false);
        if (RouterScope::restricted()) { // grup kosong atau yang punya anggota di router miliknya
            $b->groupStart()->where('NOT EXISTS (SELECT 1 FROM device_group_members x WHERE x.group_id = g.id)', null, false)
                ->orWhere('EXISTS (SELECT 1 FROM device_group_members x WHERE x.group_id = g.id' . RouterScope::sql('x.router_id') . ')', null, false)->groupEnd();
        }
        if ($q !== '') {
            $b->groupStart()->like('g.nama', $q)->orLike('g.deskripsi', $q)->groupEnd();
        }
        $perPage = per_page(20);
        $page    = max(1, (int) $this->request->getGet('page'));
        $total   = (clone $b)->countAllResults(false);
        $rows    = $b->orderBy('g.nama', 'ASC')->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();
        $pager   = service('pager');
        $pager->makeLinks($page, $perPage, $total, 'bootstrap_full');
        $today = date('Y-m-d');

        return view('groups/index', ['rows' => $rows, 'q' => $q, 'pager' => $pager, 'total' => $total, 'page' => $page, 'perPage' => $perPage, 'today' => GroupStats::byGroup($today, $today)]);
    }

    public function create()
    {
        return view('groups/form', ['group' => null]);
    }

    public function store()
    {
        $d = $this->collect();
        if (is_string($d)) {
            return $this->fail($d, '', true);
        }
        $now = date('Y-m-d H:i:s');
        $db  = db_connect();
        $db->table('device_groups')->insert($d + ['mode' => 'normal', 'eff_state' => 'normal', 'created_by' => $this->me['id'], 'created_at' => $now, 'updated_at' => $now]);
        $id = (int) $db->insertID();
        Audit::log('tambah', 'grup', $d['nama'], "Membuat grup perangkat '{$d['nama']}'", null, $d);

        return $this->ok("Grup '{$d['nama']}' dibuat. Tambahkan perangkat ke grup ini.", 'grup/' . $id);
    }

    public function edit(int $id)
    {
        $g = $this->groupOr404($id);
        if ($r = $this->needFull($g)) {
            return $r;
        }

        return view('groups/form', ['group' => $g]);
    }

    public function update(int $id)
    {
        $g = $this->groupOr404($id);
        if ($r = $this->needFull($g)) {
            return $r;
        }
        $d = $this->collect($id);
        if (is_string($d)) {
            return $this->fail($d, '', true);
        }
        db_connect()->table('device_groups')->where('id', $id)->update($d + ['updated_at' => date('Y-m-d H:i:s')]);
        Audit::log('ubah', 'grup', $g['nama'], "Mengubah grup '{$g['nama']}'", ['nama' => $g['nama'], 'deskripsi' => $g['deskripsi']], $d);

        return $this->ok('Grup diperbarui.', 'grup/' . $id);
    }

    public function delete(int $id)
    {
        $g       = $this->groupOr404($id);
        if ($r = $this->needFull($g)) {
            return $r;
        }
        $routers = GroupEnforcer::routerIds($id);
        db_connect()->table('device_groups')->where('id', $id)->update(['deleted_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')]);
        $res = GroupEnforcer::applyRouters($routers); // hapus aturan/queue milik grup ini dari router
        Audit::log('hapus', 'grup', $g['nama'], "Memindahkan grup '{$g['nama']}' ke tong sampah (aturan di router dibersihkan)");
        $bad = array_filter($res, static fn ($r) => ! $r['ok']);
        if ($bad) {
            flash_alert('error', 'Grup dipindah ke tong sampah, tetapi sebagian router belum bisa dibersihkan: ' . $this->summ($bad) . ' Aturan berawalan "mtm-grp:" akan dihapus otomatis saat router terjangkau.');

            return redirect()->to(base_url('grup'));
        }

        return $this->ok("Grup '{$g['nama']}' dipindahkan ke tong sampah dan aturannya dihapus dari router.", 'grup');
    }

    // ------------------------------------------------------------------ detail

    public function show(int $id)
    {
        $g   = $this->groupOr404($id);
        $db  = db_connect();
        $tab = in_array($this->request->getGet('tab'), ['anggota', 'jadwal', 'trafik'], true) ? $this->request->getGet('tab') : 'anggota';
        $days = in_array((int) $this->request->getGet('hari'), [1, 7, 30, 90], true) ? (int) $this->request->getGet('hari') : 7;

        $mb = $db->table('device_group_members m')->select('m.*, r.nama AS router_nama, r.status AS router_status')->join('routers r', 'r.id = m.router_id', 'left')
            ->where('m.group_id', $id);
        $members = RouterScope::apply($mb, 'm.router_id')->orderBy('r.nama')->orderBy('m.hostname')->get()->getResultArray();
        $hidden  = $this->memberCount($id) - count($members); // anggota di router lain (disembunyikan)
        $schedules = $db->table('device_group_schedules')->where('group_id', $id)->orderBy('start_time')->get()->getResultArray();
        $traffic   = [];
        if ($tab === 'trafik') {
            $traffic = GroupStats::byMember(date('Y-m-d', time() - ($days - 1) * 86400), date('Y-m-d'), $id);
        }
        $routers = RouterScope::apply($db->table('routers')->select('id,nama')->where('deleted_at', null), 'id')->orderBy('nama')->get()->getResultArray();

        return view('groups/show', ['full' => $this->isFull($id), 'hidden' => $hidden, 'g' => $g, 'tab' => $tab, 'members' => $members, 'schedules' => $schedules, 'traffic' => $traffic, 'days' => $days, 'routers' => $routers]);
    }

    // ------------------------------------------------------------------ anggota

    public function import(int $id)
    {
        $g   = $this->groupOr404($id);
        $db  = db_connect();
        $routers = RouterScope::apply($db->table('routers')->select('id,nama')->where('deleted_at', null), 'id')->orderBy('nama')->get()->getResultArray();
        $rid = (int) $this->request->getGet('router') ?: (int) ($routers[0]['id'] ?? 0);
        if ($rid && ! RouterScope::allows($rid)) {
            $rid = (int) ($routers[0]['id'] ?? 0);
        }
        $q   = trim((string) $this->request->getGet('q'));
        $src = (string) $this->request->getGet('sumber');

        $b = $db->table('device_ip_map')->where('router_id', $rid)->where('source !=', 'self')->where('mac IS NOT NULL', null, false)->where("mac != ''", null, false)
            ->where("mac NOT IN (SELECT mac FROM device_group_members WHERE router_id = {$rid})", null, false);
        if (in_array($src, ['dhcp', 'hotspot', 'ppp', 'arp'], true)) {
            $b->where('source', $src);
        }
        if ($q !== '') {
            $b->groupStart()->like('name', $q)->orLike('ip', $q)->orLike('mac', $q)->groupEnd();
        }
        $perPage = per_page(20);
        $page    = max(1, (int) $this->request->getGet('page'));
        $total   = (clone $b)->countAllResults(false);
        $rows    = $b->orderBy('name')->orderBy('ip')->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();
        $pager   = service('pager');
        $pager->makeLinks($page, $perPage, $total, 'bootstrap_full');

        return view('groups/import', ['g' => $g, 'routers' => $routers, 'rid' => $rid, 'q' => $q, 'src' => $src, 'rows' => $rows, 'pager' => $pager, 'total' => $total, 'page' => $page, 'perPage' => $perPage]);
    }

    public function importSave(int $id)
    {
        $g   = $this->groupOr404($id);
        $rid = (int) $this->request->getPost('router_id');
        $this->routerOr404($rid);
        $macs = (array) $this->request->getPost('macs');
        $db   = db_connect();
        $added = 0;
        $now   = date('Y-m-d H:i:s');
        foreach (array_slice($macs, 0, 500) as $raw) {
            $mac = $this->mac((string) $raw);
            if ($mac === null || $db->table('device_group_members')->where('router_id', $rid)->where('mac', $mac)->countAllResults() > 0) {
                continue;
            }
            $info = $db->table('device_ip_map')->where('router_id', $rid)->where('mac', $mac)->get()->getRowArray();
            $db->table('device_group_members')->insert(['group_id' => $id, 'router_id' => $rid, 'mac' => $mac, 'hostname' => $info['name'] ?? null, 'ip' => $info['ip'] ?? null, 'created_at' => $now]);
            $added++;
        }
        if ($added === 0) {
            return $this->fail('Tidak ada perangkat yang dipilih (atau sudah menjadi anggota grup).', 'grup/' . $id . '/impor?router=' . $rid);
        }
        Audit::log('tambah_anggota', 'grup', $g['nama'], "Menambah {$added} perangkat ke grup '{$g['nama']}' (impor dari router)");
        $res = GroupEnforcer::applyRouters([$rid]);

        return $this->done($g, $res, "{$added} perangkat ditambahkan ke grup.");
    }

    public function memberAdd(int $id)
    {
        $g   = $this->groupOr404($id);
        $p   = $this->request;
        $rid = (int) $p->getPost('router_id');
        $this->routerOr404($rid);
        $mac = $this->mac((string) $p->getPost('mac'));
        if ($mac === null) {
            return $this->fail('Format MAC tidak valid (contoh AA:BB:CC:DD:EE:FF).', 'grup/' . $id . '?tab=anggota');
        }
        $host = mb_substr(trim((string) $p->getPost('hostname')), 0, 100);
        $ip   = trim((string) $p->getPost('ip'));
        if ($ip !== '' && ! filter_var($ip, FILTER_VALIDATE_IP)) {
            return $this->fail('Alamat IP tidak valid.', 'grup/' . $id . '?tab=anggota');
        }
        $db  = db_connect();
        $dup = $db->table('device_group_members m')->select('g.nama')->join('device_groups g', 'g.id = m.group_id')->where('m.router_id', $rid)->where('m.mac', $mac)->get()->getRowArray();
        if ($dup) {
            return $this->fail("Perangkat {$mac} pada router itu sudah menjadi anggota grup '{$dup['nama']}'. Satu perangkat hanya boleh di satu grup.", 'grup/' . $id . '?tab=anggota');
        }
        $db->table('device_group_members')->insert(['group_id' => $id, 'router_id' => $rid, 'mac' => $mac, 'hostname' => $host ?: null, 'ip' => $ip ?: null, 'created_at' => date('Y-m-d H:i:s')]);
        Audit::log('tambah_anggota', 'grup', $g['nama'], "Menambah perangkat {$mac} ({$host}) ke grup '{$g['nama']}'");
        $res = GroupEnforcer::applyRouters([$rid]);

        return $this->done($g, $res, 'Perangkat ditambahkan.', '?tab=anggota');
    }

    public function memberRemove(int $id, int $mid)
    {
        $g = $this->groupOr404($id);
        $m = db_connect()->table('device_group_members')->where('id', $mid)->where('group_id', $id)->get()->getRowArray();
        if (! $m) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        if (! RouterScope::allows((int) $m['router_id'])) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        db_connect()->table('device_group_members')->where('id', $mid)->delete();
        Audit::log('hapus_anggota', 'grup', $g['nama'], "Mengeluarkan perangkat {$m['mac']} ({$m['hostname']}) dari grup '{$g['nama']}'");
        $res = GroupEnforcer::applyRouters([(int) $m['router_id']]); // lepas blokir/limit perangkat ini

        return $this->done($g, $res, 'Perangkat dikeluarkan dari grup dan aturannya dilepas dari router.', '?tab=anggota');
    }

    // ------------------------------------------------------------------ aksi

    public function block(int $id)
    {
        $g = $this->groupOr404($id);
        if ($this->memberCount($id) === 0) {
            return $this->fail('Grup belum punya anggota.', 'grup/' . $id);
        }

        return $this->act($g, ['mode' => 'blocked'], 'blokir', "Memblokir seluruh perangkat grup '{$g['nama']}'", 'Grup diblokir.');
    }

    public function unblock(int $id)
    {
        $g = $this->groupOr404($id);

        return $this->act($g, ['mode' => 'normal', 'limit_down_kbps' => null, 'limit_up_kbps' => null], 'buka_blokir', "Membuka blokir/limit grup '{$g['nama']}'", 'Grup dikembalikan normal (aksi manual). Jadwal yang sedang aktif tetap berlaku.');
    }

    public function limit(int $id)
    {
        $g    = $this->groupOr404($id);
        $down = $this->mbpsToKbps($this->request->getPost('down_mbps'));
        $up   = $this->mbpsToKbps($this->request->getPost('up_mbps'));
        if ($down === false || $up === false) {
            return $this->fail('Nilai limit tidak valid (angka Mbps, mis. 5 atau 0.5; maks. 10000).', 'grup/' . $id);
        }
        if (! $down && ! $up) {
            return $this->fail('Isi minimal salah satu limit (download atau upload).', 'grup/' . $id);
        }
        if ($this->memberCount($id) === 0) {
            return $this->fail('Grup belum punya anggota.', 'grup/' . $id);
        }
        $desc = "Membatasi bandwidth tiap perangkat grup '{$g['nama']}': ↓ " . GroupEnforcer::fmtKbps($down) . ' / ↑ ' . GroupEnforcer::fmtKbps($up);

        return $this->act($g, ['mode' => 'limited', 'limit_down_kbps' => $down ?: null, 'limit_up_kbps' => $up ?: null], 'limit', $desc, 'Limit bandwidth diterapkan.');
    }

    public function reset(int $id)
    {
        $g = $this->groupOr404($id);
        db_connect()->table('device_group_schedules')->where('group_id', $id)->update(['is_active' => 0]);

        return $this->act($g, ['mode' => 'normal', 'limit_down_kbps' => null, 'limit_up_kbps' => null], 'reset', "Reset grup '{$g['nama']}': semua aturan dilepas dari router dan jadwal dinonaktifkan", 'Grup di-reset: aturan di router dihapus dan jadwal dinonaktifkan.');
    }

    public function sync(int $id)
    {
        $g = $this->groupOr404($id);
        if ($r = $this->needFull($g)) {
            return $r;
        }
        GroupEnforcer::tick(true);
        $res = GroupEnforcer::applyGroup($id);
        Audit::log('sinkron', 'grup', $g['nama'], "Sinkron ulang grup '{$g['nama']}' ke router");

        return $this->done($g, $res, 'Sinkron ulang selesai.');
    }

    // ------------------------------------------------------------------ jadwal

    public function scheduleAdd(int $id)
    {
        $g = $this->groupOr404($id);
        if ($r = $this->needFull($g)) {
            return $r;
        }
        $p = $this->request;
        $action = (string) $p->getPost('action');
        $days   = array_values(array_unique(array_filter(array_map('intval', (array) $p->getPost('days')), static fn ($d) => $d >= 1 && $d <= 7)));
        sort($days);
        $st = (string) $p->getPost('start_time');
        $en = (string) $p->getPost('end_time');
        $back = 'grup/' . $id . '?tab=jadwal';
        if (! in_array($action, ['block', 'limit'], true) || ! $days) {
            return $this->fail('Pilih aksi dan minimal satu hari.', $back);
        }
        if (! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $st) || ! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $en)) {
            return $this->fail('Jam mulai/selesai tidak valid (format HH:MM).', $back);
        }
        $down = $up = null;
        if ($action === 'limit') {
            $down = $this->mbpsToKbps($p->getPost('down_mbps'));
            $up   = $this->mbpsToKbps($p->getPost('up_mbps'));
            if ($down === false || $up === false || (! $down && ! $up)) {
                return $this->fail('Untuk jadwal limit, isi minimal salah satu limit (Mbps).', $back);
            }
        }
        db_connect()->table('device_group_schedules')->insert([
            'group_id' => $id, 'action' => $action, 'days' => implode(',', $days), 'start_time' => $st, 'end_time' => $en,
            'limit_down_kbps' => $down ?: null, 'limit_up_kbps' => $up ?: null, 'is_active' => 1, 'created_at' => date('Y-m-d H:i:s'),
        ]);
        Audit::log('tambah_jadwal', 'grup', $g['nama'], "Jadwal {$action} {$st}-{$en} hari " . implode(',', $days) . " untuk grup '{$g['nama']}'");

        return $this->afterScheduleChange($g, 'Jadwal ditambahkan.');
    }

    public function scheduleDelete(int $id, int $sid)
    {
        $g = $this->groupOr404($id);
        if ($r = $this->needFull($g)) {
            return $r;
        }
        db_connect()->table('device_group_schedules')->where('id', $sid)->where('group_id', $id)->delete();
        Audit::log('hapus_jadwal', 'grup', $g['nama'], "Menghapus jadwal #{$sid} grup '{$g['nama']}'");

        return $this->afterScheduleChange($g, 'Jadwal dihapus.');
    }

    public function scheduleToggle(int $id, int $sid)
    {
        $g  = $this->groupOr404($id);
        if ($r = $this->needFull($g)) {
            return $r;
        }
        $db = db_connect();
        $s  = $db->table('device_group_schedules')->where('id', $sid)->where('group_id', $id)->get()->getRowArray();
        if (! $s) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        $db->table('device_group_schedules')->where('id', $sid)->update(['is_active' => $s['is_active'] ? 0 : 1]);
        Audit::log('ubah_jadwal', 'grup', $g['nama'], ($s['is_active'] ? 'Menonaktifkan' : 'Mengaktifkan') . " jadwal #{$sid} grup '{$g['nama']}'");

        return $this->afterScheduleChange($g, 'Jadwal ' . ($s['is_active'] ? 'dinonaktifkan.' : 'diaktifkan.'));
    }

    // ------------------------------------------------------------------ helper

    /** @param array<string,mixed> $update */
    private function act(array $g, array $update, string $auditAction, string $desc, string $okMsg)
    {
        if ($r = $this->needFull($g)) {
            return $r;
        }
        db_connect()->table('device_groups')->where('id', $g['id'])->update($update + ['updated_at' => date('Y-m-d H:i:s')]);
        GroupEnforcer::tick(true);
        $res = GroupEnforcer::applyGroup((int) $g['id']);
        Audit::log($auditAction, 'grup', $g['nama'], $desc);

        return $this->done($g, $res, $okMsg);
    }

    private function afterScheduleChange(array $g, string $msg)
    {
        $changed = GroupEnforcer::tick(true);
        $res     = $changed ? GroupEnforcer::applyGroup((int) $g['id']) : [];

        return $this->done($g, $res, $msg, '?tab=jadwal');
    }

    /** @param array<int,array{nama:string,ok:bool,msg:string,changes:int}> $res */
    private function done(array $g, array $res, string $okMsg, string $suffix = '')
    {
        $bad = array_filter($res, static fn ($r) => ! $r['ok']);
        if ($bad) {
            flash_alert('error', $okMsg . ' Namun belum berhasil diterapkan di router: ' . $this->summ($bad) . ' Akan dicoba lagi otomatis saat polling berikutnya.');

            return redirect()->to(base_url('grup/' . $g['id'] . $suffix));
        }

        return $this->ok($okMsg, 'grup/' . $g['id'] . $suffix);
    }

    /** @param array<int,array{nama:string,ok:bool,msg:string,changes:int}> $res */
    private function summ(array $res): string
    {
        return implode(' ', array_map(static fn ($r) => "[{$r['nama']}: {$r['msg']}]", $res));
    }

    /** Semua anggota grup berada di router milik pengguna (atau pengguna tanpa batasan)? */
    private function isFull(int $gid): bool
    {
        $ids = RouterScope::ids();
        if ($ids === null) {
            return true;
        }
        $b = db_connect()->table('device_group_members')->where('group_id', $gid);
        $ids ? $b->whereNotIn('router_id', $ids) : null;

        return $b->countAllResults() === 0;
    }

    /** Aksi seluruh-grup (blokir/limit/reset/jadwal/ubah/hapus) hanya bila grup tidak menyentuh router di luar akses pengguna. */
    private function needFull(array $g)
    {
        if ($this->isFull((int) $g['id'])) {
            return null;
        }

        return $this->fail('Grup ini juga memiliki perangkat di router di luar akses Anda, sehingga aksi untuk seluruh grup (blokir, limit, reset, jadwal, ubah, hapus) hanya bisa dilakukan akun tanpa batasan router. Anda tetap dapat menambah/mengeluarkan perangkat di router Anda.', 'grup/' . $g['id']);
    }

    private function memberCount(int $id): int
    {
        return db_connect()->table('device_group_members')->where('group_id', $id)->countAllResults();
    }

    private function groupOr404(int $id): array
    {
        $g = db_connect()->table('device_groups')->where('id', $id)->where('deleted_at', null)->get()->getRowArray();
        if (! $g) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound('Grup tidak ditemukan.');
        }
        if (RouterScope::restricted()) {
            $total = db_connect()->table('device_group_members')->where('group_id', $id)->countAllResults();
            $mine  = RouterScope::apply(db_connect()->table('device_group_members')->where('group_id', $id), 'router_id')->countAllResults();
            if ($total > 0 && $mine === 0) {
                throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound('Grup tidak ditemukan.');
            }
        }

        return $g;
    }

    /** @return array<string,mixed>|string data atau pesan error */
    private function collect(?int $ignoreId = null)
    {
        $nama = trim((string) $this->request->getPost('nama'));
        $desk = trim((string) $this->request->getPost('deskripsi'));
        if (mb_strlen($nama) < 2 || mb_strlen($nama) > 100) {
            return 'Nama grup 2–100 karakter.';
        }
        if (mb_strlen($desk) > 255) {
            return 'Deskripsi maksimal 255 karakter.';
        }
        $b = db_connect()->table('device_groups')->where('deleted_at', null)->where('LOWER(nama)', mb_strtolower($nama));
        if ($ignoreId) {
            $b->where('id !=', $ignoreId);
        }
        if ($b->countAllResults() > 0) {
            return 'Sudah ada grup dengan nama itu.';
        }

        return ['nama' => $nama, 'deskripsi' => $desk ?: null];
    }

    private function mac(string $raw): ?string
    {
        $h = preg_replace('/[^0-9A-Fa-f]/', '', $raw);
        if (strlen($h) !== 12) {
            return null;
        }

        return strtoupper(implode(':', str_split($h, 2)));
    }

    /** @return int|false|null null/0 = tanpa batas, false = tidak valid */
    private function mbpsToKbps($v)
    {
        $v = trim((string) $v);
        if ($v === '' || $v === '0') {
            return 0;
        }
        if (! preg_match('/^\d{1,5}([.,]\d{1,3})?$/', $v)) {
            return false;
        }
        $k = (int) round((float) str_replace(',', '.', $v) * 1000);

        return ($k >= 64 && $k <= 10000000) ? $k : false;
    }
}
