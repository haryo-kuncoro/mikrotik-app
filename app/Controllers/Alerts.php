<?php

namespace App\Controllers;

use App\Libraries\Audit;

class Alerts extends BaseController
{
    public function index()
    {
        $db = db_connect();
        $st = (string) $this->request->getGet('status');
        $q  = trim((string) $this->request->getGet('q'));
        $b  = $db->table('alerts a')->select('a.*, r.nama AS router_nama, u.username AS ack_user')
            ->join('routers r', 'r.id = a.router_id', 'left')->join('users u', 'u.id = a.ack_by', 'left');
        \App\Libraries\RouterScope::apply($b, 'a.router_id'); // peringatan sistem (tanpa router) tidak ditampilkan ke pengguna terbatas
        in_array($st, ['open', 'ack', 'resolved'], true) ? $b->where('a.status', $st) : null;
        if ($q !== '') {
            $b->groupStart()->like('a.title', $q)->orLike('a.message', $q)->orLike('r.nama', $q)->groupEnd();
        }
        $perPage = per_page(15);
        $page    = max(1, (int) $this->request->getGet('page'));
        $total   = (clone $b)->countAllResults(false);
        $rows    = $b->orderBy('a.id', 'DESC')->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();
        $pager   = service('pager');
        $pager->makeLinks($page, $perPage, $total, 'bootstrap_full');

        return view('alerts/index', ['rows' => $rows, 'pager' => $pager, 'status' => $st, 'q' => $q, 'total' => $total, 'page' => $page, 'perPage' => $perPage]);
    }

    public function ack(int $id)
    {
        $db = db_connect();
        $a  = $db->table('alerts')->where('id', $id)->get()->getRowArray();
        if (! $a || (\App\Libraries\RouterScope::restricted() && ($a['router_id'] === null || ! \App\Libraries\RouterScope::allows((int) $a['router_id'])))) {
            return $this->fail('Peringatan tidak ditemukan.');
        }
        $db->table('alerts')->where('id', $id)->update(['status' => 'ack', 'ack_by' => $this->me['id'], 'ack_at' => date('Y-m-d H:i:s')]);
        Audit::log('tangani', 'peringatan', $a['title'], 'Menandai peringatan sebagai ditangani: ' . $a['title']);

        return $this->ok('Peringatan ditandai sudah ditangani.', 'peringatan');
    }

    public function ackAll()
    {
        $db = db_connect();
        $scope = static fn ($b) => \App\Libraries\RouterScope::apply($b->where('status', 'open'), 'router_id');
        $n  = $scope($db->table('alerts'))->countAllResults();
        $scope($db->table('alerts'))->update(['status' => 'ack', 'ack_by' => $this->me['id'], 'ack_at' => date('Y-m-d H:i:s')]);
        Audit::log('tangani_semua', 'peringatan', null, "Menandai {$n} peringatan terbuka sebagai ditangani");

        return $this->ok("{$n} peringatan ditandai sudah ditangani.", 'peringatan');
    }
}
