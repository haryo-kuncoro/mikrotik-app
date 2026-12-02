<?php

namespace App\Controllers;

use App\Libraries\Audit as AuditLib;

class Audit extends BaseController
{
    private function query(): \CodeIgniter\Database\BaseBuilder
    {
        $g = $this->request;
        $b = db_connect()->table('audit_logs');
        $u = trim((string) $g->getGet('user'));
        $m = (string) $g->getGet('module');
        $a = (string) $g->getGet('action');
        $q = trim((string) $g->getGet('q'));
        $f = (string) $g->getGet('from');
        $t = (string) $g->getGet('to');
        if ($u !== '') {
            $b->like('username', $u);
        }
        if ($m !== '' && preg_match('/^[a-z_]{1,40}$/', $m)) {
            $b->where('module', $m);
        }
        if ($a !== '' && preg_match('/^[a-z_]{1,40}$/', $a)) {
            $b->where('action', $a);
        }
        if ($q !== '') {
            $b->groupStart()->like('description', $q)->orLike('target', $q)->orLike('ip', $q)->groupEnd();
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) {
            $b->where('created_at >=', $f . ' 00:00:00');
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $t)) {
            $b->where('created_at <=', $t . ' 23:59:59');
        }

        return $b;
    }

    public function index()
    {
        $perPage = per_page(20);
        $page    = max(1, (int) $this->request->getGet('page'));
        $b       = $this->query();
        $total   = (clone $b)->countAllResults(false);
        $rows    = $b->orderBy('id', 'DESC')->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();
        $pager   = service('pager');
        $pager->makeLinks($page, $perPage, $total, 'bootstrap_full');
        $db = db_connect();

        return view('audit/index', [
            'rows' => $rows, 'pager' => $pager, 'total' => $total, 'page' => $page, 'perPage' => $perPage,
            'modules' => array_column($db->query('SELECT DISTINCT module FROM audit_logs ORDER BY module')->getResultArray(), 'module'),
            'actions' => array_column($db->query('SELECT DISTINCT action FROM audit_logs ORDER BY action')->getResultArray(), 'action'),
            'f' => ['user' => $this->request->getGet('user'), 'module' => $this->request->getGet('module'), 'action' => $this->request->getGet('action'),
                'q' => $this->request->getGet('q'), 'from' => $this->request->getGet('from'), 'to' => $this->request->getGet('to')],
        ]);
    }

    public function detail(int $id)
    {
        $r = db_connect()->table('audit_logs')->where('id', $id)->get()->getRowArray();
        if (! $r) {
            return $this->json(['ok' => false], 404);
        }
        $r['old_values'] = $r['old_values'] ? json_decode($r['old_values'], true) : null;
        $r['new_values'] = $r['new_values'] ? json_decode($r['new_values'], true) : null;

        return $this->json(['ok' => true, 'row' => $r]);
    }

    public function csv()
    {
        $rows = $this->query()->orderBy('id', 'DESC')->limit(20000)->get()->getResultArray();
        AuditLib::log('ekspor', 'audit', null, 'Ekspor audit log (' . count($rows) . ' baris) ke CSV');
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, ['ID', 'Waktu', 'User', 'Role', 'Aksi', 'Modul', 'Target', 'Deskripsi', 'IP', 'Nilai lama', 'Nilai baru']);
        foreach ($rows as $r) {
            fputcsv($fh, [$r['id'], $r['created_at'], Reports::safe((string) $r['username']), $r['role'], $r['action'], $r['module'], Reports::safe((string) $r['target']), Reports::safe((string) $r['description']), $r['ip'], $r['old_values'], $r['new_values']]);
        }
        rewind($fh);
        $csv = stream_get_contents($fh);
        fclose($fh);

        return $this->response->setHeader('Content-Type', 'text/csv; charset=utf-8')
            ->setHeader('Content-Disposition', 'attachment; filename="audit-log-' . date('Ymd-His') . '.csv"')->setBody($csv);
    }
}
