<?php

namespace App\Controllers;

use App\Libraries\Audit;
use App\Libraries\DomainName;
use App\Libraries\DomainStats;
use App\Libraries\RouterScope;
use App\Libraries\Settings;

/** Aktivitas situs (domain) yang diakses perangkat — pasif dari DNS cache + Traffic Flow. */
class Domains extends BaseController
{
    public function index()
    {
        $db   = db_connect();
        $days = in_array((int) $this->request->getGet('hari'), [1, 7, 30, 90], true) ? (int) $this->request->getGet('hari') : 7;
        $rid  = (int) $this->request->getGet('router');
        if ($rid && ! RouterScope::allows($rid)) {
            $rid = 0;
        }
        $routers = RouterScope::apply($db->table('routers')->select('id,nama')->where('deleted_at', null), 'id')->orderBy('nama')->get()->getResultArray();

        $gb = $db->table('device_groups g')->select('g.id,g.nama')->where('g.deleted_at', null);
        if (RouterScope::restricted()) {
            $gb->where('EXISTS (SELECT 1 FROM device_group_members m WHERE m.group_id = g.id' . RouterScope::sql('m.router_id') . ')', null, false);
        }
        $groups = $gb->orderBy('g.nama')->get()->getResultArray();
        $gid    = (int) $this->request->getGet('grup');
        if ($gid && ! in_array($gid, array_map('intval', array_column($groups, 'id')), true)) {
            $gid = 0;
        }
        $dev = strtolower(trim((string) $this->request->getGet('dev')));
        if (! preg_match('/^([0-9a-f]{2}:){5}[0-9a-f]{2}$|^i:[0-9.]{7,15}$/', $dev)) {
            $dev = '';
        }
        $q = trim((string) $this->request->getGet('q'));

        $r = DomainStats::query(['from' => date('Y-m-d', time() - ($days - 1) * 86400), 'to' => date('Y-m-d'), 'router' => $rid ?: null, 'group' => $gid ?: null, 'dev' => $dev]);
        $list = $r['domains'];
        if ($q !== '') {
            $list = array_values(array_filter($list, static fn ($d) => stripos($d['domain'], $q) !== false || stripos($d['category'], $q) !== false));
        }
        $per  = per_page(20);
        $page = max(1, (int) $this->request->getGet('page'));
        $pages = max(1, (int) ceil(count($list) / $per));
        $page = min($page, $pages);

        return view('domains/index', ['r' => $r, 'rows' => array_slice($list, ($page - 1) * $per, $per), 'total' => count($list), 'page' => $page, 'per' => $per, 'pager' => service('pager')->store('default', $page, $per, count($list)),
            'days' => $days, 'rid' => $rid, 'gid' => $gid, 'dev' => $dev, 'q' => $q, 'routers' => $routers, 'groups' => $groups,
            'diag' => $this->diagnose($rid), 'enabled' => Settings::bool('track_domains') && Settings::bool('flow_enabled'), 'canManage' => can('domain.manage')]);
    }

    /** @return array<int,array{ok:?bool,label:string,info:string}> */
    private function diagnose(int $rid): array
    {
        $db = db_connect();
        $d  = [];
        $tables = $db->tableExists('dns_ip_map') && $db->tableExists('device_domain_daily') && $db->tableExists('domain_categories');
        $d[] = ['ok' => $tables, 'label' => 'Migrasi 000012', 'info' => $tables ? 'Tabel sudah ada.' : 'Tabel belum ada — jalankan menu Migrasi Database.'];
        $d[] = ['ok' => Settings::bool('flow_enabled'), 'label' => 'Terima Traffic Flow', 'info' => Settings::bool('flow_enabled') ? 'Aktif.' : 'Nonaktif — aktifkan di Pengaturan.'];
        $d[] = ['ok' => Settings::bool('track_domains'), 'label' => 'Deteksi domain/situs', 'info' => Settings::bool('track_domains') ? 'Aktif.' : 'Nonaktif — aktifkan di Pengaturan lalu simpan.'];
        $fs  = json_decode((string) Settings::get('flow_stat'), true) ?: null;
        $alive = $fs && (time() - (int) ($fs['at'] ?? 0)) < 60;
        $d[] = ['ok' => $alive, 'label' => 'Proses collector (mikrotik:flow)', 'info' => $alive ? 'Berjalan.' : 'Tidak terdeteksi berjalan.'];
        if ($alive) {
            $new = array_key_exists('domains', $fs);
            $d[] = ['ok' => $new && ! empty($fs['domains']), 'label' => 'Collector versi baru', 'info' => ! $new ? 'Collector masih versi LAMA — hentikan lalu jalankan ulang proses mikrotik:flow (restart supervisor/cron) agar memakai kode v1.8.x.' : (! empty($fs['domains']) ? 'Pencatatan domain aktif.' : 'Collector berjalan tetapi pencatatan domain nonaktif (cek dua pengaturan di atas; berlaku maks. 1 menit).')];
            if (! empty($fs['dom_err'])) {
                $d[] = ['ok' => false, 'label' => 'Simpan domain', 'info' => 'Gagal: ' . $fs['dom_err']];
            }
            $pk = 0;
            foreach ((array) ($fs['routers'] ?? []) as $r) {
                $pk += (int) ($r['packets'] ?? 0);
            }
            $d[] = ['ok' => $pk > 0, 'label' => 'Paket flow diterima', 'info' => $pk > 0 ? number_format($pk) . ' paket sejak collector start.' : 'Belum ada paket — cek Traffic Flow di router (target = IP server, port UDP).'];
        }
        if ($tables) {
            $ds = json_decode((string) Settings::get('dns_stat'), true) ?: [];
            if (! $ds) {
                $d[] = ['ok' => false, 'label' => 'Baca DNS cache router', 'info' => 'Poller belum pernah membaca DNS cache — pastikan poller (mikrotik:poll) dijalankan ulang dengan kode baru dan pengaturan di atas aktif.'];
            }
            foreach ($ds as $id => $x) {
                if (! RouterScope::allows((int) $id) || ($rid && (int) $id !== $rid)) {
                    continue;
                }
                $nm = (string) ($db->table('routers')->select('nama')->where('id', (int) $id)->get()->getRow('nama') ?? ('#' . $id));
                $ok = empty($x['err']) && (int) ($x['entries'] ?? 0) > 0;
                $d[] = ['ok' => $ok, 'label' => 'DNS cache — ' . $nm, 'info' => ! empty($x['err']) ? 'Gagal dibaca: ' . $x['err'] . ' (API user perlu policy read)' : ((int) $x['entries'] > 0 ? (int) $x['entries'] . ' entri dibaca.' : 'Cache kosong — klien belum memakai router sebagai DNS (lihat PANDUAN).')];
            }
            $rows = RouterScope::apply($db->table('device_domain_daily'), 'router_id')->countAllResults();
            $d[] = ['ok' => $rows > 0, 'label' => 'Data domain tersimpan', 'info' => $rows . ' baris. Data masuk tiap ±1 menit setelah ada trafik.'];
        }

        return $d;
    }

    public function csv()
    {
        $days = in_array((int) $this->request->getGet('hari'), [1, 7, 30, 90], true) ? (int) $this->request->getGet('hari') : 7;
        $rid  = (int) $this->request->getGet('router');
        if ($rid && ! RouterScope::allows($rid)) {
            $rid = 0;
        }
        $gid = (int) $this->request->getGet('grup');
        $r   = DomainStats::query(['from' => date('Y-m-d', time() - ($days - 1) * 86400), 'to' => date('Y-m-d'), 'router' => $rid ?: null, 'group' => $gid ?: null]);
        Audit::log('ekspor', 'situs', 'Aktivitas situs', "Ekspor aktivitas situs {$days} hari ke CSV");
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, ['Domain', 'Kategori', 'Download (byte)', 'Upload (byte)', 'Total (byte)', 'Jumlah flow']);
        foreach ($r['domains'] as $d) {
            $c = static fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : $v;
            fputcsv($fh, [$c($d['domain']), $d['category'], $d['down'], $d['up'], $d['total'], $d['flows']]);
        }
        rewind($fh);

        return $this->response->setHeader('Content-Type', 'text/csv; charset=utf-8')->setHeader('Content-Disposition', 'attachment; filename="aktivitas-situs-' . date('Ymd') . '.csv"')->setBody(stream_get_contents($fh));
    }

    // ------------------------------------------------------------------ kategori

    public function categories()
    {
        $q = trim((string) $this->request->getGet('q'));
        $b = db_connect()->table('domain_categories');
        if ($q !== '') {
            $b->groupStart()->like('pattern', $q)->orLike('category', $q)->groupEnd();
        }
        $per   = per_page(50);
        $total = (clone $b)->countAllResults();
        $pages = max(1, (int) ceil($total / $per));
        $page  = min($pages, max(1, (int) $this->request->getGet('page')));
        $rows  = $b->orderBy('category')->orderBy('pattern')->limit($per, ($page - 1) * $per)->get()->getResultArray();
        $cats  = array_column(db_connect()->table('domain_categories')->select('category')->distinct()->orderBy('category')->get()->getResultArray(), 'category');

        return view('domains/categories', ['rows' => $rows, 'cats' => $cats, 'q' => $q, 'total' => $total, 'page' => $page, 'per' => $per, 'pager' => service('pager')->store('default', $page, $per, $total)]);
    }

    public function categorySave()
    {
        $pattern = DomainName::clean((string) $this->request->getPost('pattern'));
        $cat     = trim((string) $this->request->getPost('category'));
        if ($pattern === '' || ! str_contains($pattern, '.') || $cat === '' || mb_strlen($cat) > 60) {
            flash_alert('error', 'Domain tidak valid (contoh: youtube.com) atau kategori kosong.');

            return redirect()->back();
        }
        $t = db_connect()->table('domain_categories');
        $e = $t->where('pattern', $pattern)->get()->getRowArray();
        if ($e) {
            $t->where('id', $e['id'])->update(['category' => $cat]);
        } else {
            $t->insert(['pattern' => $pattern, 'category' => $cat, 'created_at' => date('Y-m-d H:i:s')]);
        }
        Audit::log($e ? 'ubah' : 'tambah', 'kategori situs', $pattern, "Kategori {$pattern} → {$cat}");
        flash_alert('success', "Kategori untuk {$pattern} disimpan.");

        return redirect()->to(site_url('situs/kategori'));
    }

    public function categoryDelete(int $id)
    {
        $row = db_connect()->table('domain_categories')->where('id', $id)->get()->getRowArray();
        if ($row) {
            db_connect()->table('domain_categories')->where('id', $id)->delete();
            Audit::log('hapus', 'kategori situs', $row['pattern'], 'Hapus aturan kategori ' . $row['pattern']);
            flash_alert('success', 'Aturan kategori dihapus.');
        }

        return redirect()->back();
    }
}
