<?php

namespace App\Controllers;

class Logs extends BaseController
{
    public function index()
    {
        $db  = db_connect();
        $rid = (int) $this->request->getGet('router');
        $sev = (string) $this->request->getGet('severity');
        $risk = (string) $this->request->getGet('risky');
        $q   = trim((string) $this->request->getGet('q'));
        $from = (string) $this->request->getGet('from');
        $to   = (string) $this->request->getGet('to');

        $b = $db->table('router_logs l')->select('l.*, r.nama AS router_nama')->join('routers r', 'r.id = l.router_id', 'left');
        $rid ? $b->where('l.router_id', $rid) : null;
        \App\Libraries\RouterScope::apply($b, 'l.router_id');
        in_array($sev, ['info', 'warning', 'error', 'critical'], true) ? $b->where('l.severity', $sev) : null;
        $risk === '1' ? $b->where('l.is_risky', 1) : null;
        if ($q !== '') {
            $b->groupStart()->like('l.message', $q)->orLike('l.topics', $q)->groupEnd();
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
            $b->where('l.log_time >=', $from . ' 00:00:00');
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
            $b->where('l.log_time <=', $to . ' 23:59:59');
        }
        $perPage = per_page(20);
        $page    = max(1, (int) $this->request->getGet('page'));
        $total   = (clone $b)->countAllResults(false);
        $rows    = $b->orderBy('l.log_time', 'DESC')->orderBy('l.id', 'DESC')->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();
        $pager   = service('pager');
        $pager->makeLinks($page, $perPage, $total, 'bootstrap_full');

        return view('logs/index', [
            'rows' => $rows, 'pager' => $pager, 'page' => $page, 'perPage' => $perPage, 'routers' => \App\Libraries\RouterScope::apply($db->table('routers')->select('id,nama')->where('deleted_at', null), 'id')->orderBy('nama')->get()->getResultArray(),
            'f' => ['router' => $rid, 'severity' => $sev, 'risky' => $risk, 'q' => $q, 'from' => $from, 'to' => $to], 'total' => $total,
        ]);
    }
}
