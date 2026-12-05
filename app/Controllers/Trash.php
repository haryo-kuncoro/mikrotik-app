<?php

namespace App\Controllers;

use App\Libraries\Audit;
use Config\Access;

/** Tong sampah untuk data yang dihapus (soft delete): pengguna, router & grup perangkat. */
class Trash extends BaseController
{
    private const MODULES = [
        'router' => ['table' => 'routers', 'label' => 'Router', 'name' => 'nama', 'sub' => 'host'],
        'user'   => ['table' => 'users', 'label' => 'Pengguna', 'name' => 'nama', 'sub' => 'username'],
        'group'  => ['table' => 'device_groups', 'label' => 'Grup Perangkat', 'name' => 'nama', 'sub' => 'deskripsi'],
    ];

    private static function auditModule(string $mod): string
    {
        return ['user' => 'pengguna', 'group' => 'grup'][$mod] ?? 'router';
    }

    /** Router & grup lintas router tidak boleh dikelola dari tong sampah oleh akun yang dibatasi router. */
    private function scopedBlocked(string $mod): bool
    {
        return in_array($mod, ['router', 'group'], true) && \App\Libraries\RouterScope::restricted();
    }

    public function index()
    {
        $db  = db_connect();
        $mod = (string) $this->request->getGet('modul');
        $mod = isset(self::MODULES[$mod]) ? $mod : 'router';
        $q   = trim((string) $this->request->getGet('q'));
        if ($this->scopedBlocked($mod)) {
            return $this->fail('Tong sampah router/grup hanya untuk akun tanpa batasan router.', 'tong-sampah?modul=user');
        }
        $cfg = self::MODULES[$mod];

        $b = $db->table($cfg['table'])->where('deleted_at IS NOT NULL', null, false);
        if ($mod === 'user' && $this->me['role'] !== 'superadmin') {
            $b->where('role', 'operator'); // admin hanya melihat operator
        }
        if ($q !== '') {
            $b->groupStart()->like($cfg['name'], $q)->orLike($cfg['sub'], $q)->groupEnd();
        }
        $perPage = per_page(10);
        $page    = max(1, (int) $this->request->getGet('page'));
        $total   = (clone $b)->countAllResults(false);
        $rows    = $b->orderBy('deleted_at', 'DESC')->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();
        $pager   = service('pager');
        $pager->makeLinks($page, $perPage, $total, 'bootstrap_full');

        $counts = [];
        foreach (self::MODULES as $k => $c) {
            $cb = $db->table($c['table'])->where('deleted_at IS NOT NULL', null, false);
            if ($k === 'user' && $this->me['role'] !== 'superadmin') {
                $cb->where('role', 'operator');
            }
            $counts[$k] = $cb->countAllResults();
        }

        return view('trash/index', ['rows' => $rows, 'pager' => $pager, 'total' => $total, 'page' => $page, 'perPage' => $perPage, 'mod' => $mod, 'cfg' => $cfg, 'q' => $q, 'counts' => $counts, 'modules' => self::MODULES]);
    }

    private function load(): array
    {
        $mod = (string) $this->request->getPost('modul');
        $id  = (int) $this->request->getPost('id');
        if (! isset(self::MODULES[$mod])) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        if ($this->scopedBlocked($mod)) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        $cfg = self::MODULES[$mod];
        $row = db_connect()->table($cfg['table'])->where('id', $id)->where('deleted_at IS NOT NULL', null, false)->get()->getRowArray();
        if (! $row) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound('Data tidak ada di tong sampah.');
        }
        if ($mod === 'user' && $this->me['role'] !== 'superadmin' && $row['role'] !== 'operator') {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        return [$mod, $cfg, $row];
    }

    public function restore()
    {
        [$mod, $cfg, $row] = $this->load();
        $db = db_connect();
        $label = $row[$cfg['name']];

        $db->table($cfg['table'])->where('id', $row['id'])->update(['deleted_at' => null, 'updated_at' => date('Y-m-d H:i:s')]);
        Audit::log('pulihkan', self::auditModule($mod), $label, "Memulihkan {$cfg['label']} '{$label}' dari tong sampah");

        return $this->ok("{$cfg['label']} '{$label}' berhasil dipulihkan.", 'tong-sampah?modul=' . $mod);
    }

    public function purge()
    {
        [$mod, $cfg, $row] = $this->load();
        $db    = db_connect();
        $label = $row[$cfg['name']];
        $db->transStart();
        if ($mod === 'router') {
            foreach (['interface_state', 'router_metrics', 'traffic_samples', 'traffic_hourly', 'metrics_hourly', 'router_logs', 'alerts'] as $t) {
                $db->table($t)->where('router_id', $row['id'])->delete();
            }
        }
        if ($mod === 'group') {
            $db->table('device_group_members')->where('group_id', $row['id'])->delete();
            $db->table('device_group_schedules')->where('group_id', $row['id'])->delete();
        }
        $db->table($cfg['table'])->where('id', $row['id'])->delete();
        $db->transComplete();
        Audit::log('hapus_permanen', self::auditModule($mod), $label, "Menghapus permanen {$cfg['label']} '{$label}'" . ($mod === 'router' ? ' beserta seluruh data trafik/log' : ''));

        return $this->ok("{$cfg['label']} '{$label}' dihapus permanen.", 'tong-sampah?modul=' . $mod);
    }

    public function empty()
    {
        $mod = (string) $this->request->getPost('modul');
        if (! isset(self::MODULES[$mod])) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        if ($this->scopedBlocked($mod)) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        $cfg = self::MODULES[$mod];
        $db  = db_connect();
        $ids = array_column($db->table($cfg['table'])->select('id')->where('deleted_at IS NOT NULL', null, false)->get()->getResultArray(), 'id');
        $db->transStart();
        if ($ids && $mod === 'router') {
            foreach (['interface_state', 'router_metrics', 'traffic_samples', 'traffic_hourly', 'metrics_hourly', 'router_logs', 'alerts'] as $t) {
                $db->table($t)->whereIn('router_id', $ids)->delete();
            }
        }
        if ($ids && $mod === 'group') {
            $db->table('device_group_members')->whereIn('group_id', $ids)->delete();
            $db->table('device_group_schedules')->whereIn('group_id', $ids)->delete();
        }
        if ($ids) {
            $db->table($cfg['table'])->whereIn('id', $ids)->delete();
        }
        $db->transComplete();
        Audit::log('kosongkan_sampah', self::auditModule($mod), null, 'Mengosongkan tong sampah ' . $cfg['label'] . ' (' . count($ids) . ' data)');

        return $this->ok(count($ids) . ' data dihapus permanen.', 'tong-sampah?modul=' . $mod);
    }
}
