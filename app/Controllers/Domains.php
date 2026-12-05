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
            'enabled' => Settings::bool('track_domains') && Settings::bool('flow_enabled'), 'canManage' => can('domain.manage')]);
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
