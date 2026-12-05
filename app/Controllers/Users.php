<?php

namespace App\Controllers;

use App\Libraries\Audit;
use App\Libraries\RouterScope;
use App\Models\UserModel;
use Config\Access;

class Users extends BaseController
{
    /** Role yang boleh dikelola oleh pengguna saat ini (admin hanya operator). */
    private function manageable(): array
    {
        return $this->me['role'] === 'superadmin' ? Access::ROLES : ['operator'];
    }

    private function userOr404(int $id): array
    {
        $u = (new UserModel())->find($id);
        if (! $u || ! in_array($u['role'], $this->manageable(), true)) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        return $u;
    }

    public function index()
    {
        $m = new UserModel();
        $q = trim((string) $this->request->getGet('q'));
        $m->whereIn('role', $this->manageable());
        if ($q !== '') {
            $m->groupStart()->like('nama', $q)->orLike('username', $q)->orLike('email', $q)->groupEnd();
        }
        $perPage = per_page(10);
        $rows    = $m->orderBy('role', 'ASC')->orderBy('nama', 'ASC')->paginate($perPage);

        $scopeInfo = [];
        if ($rows) {
            $uids = array_column($rows, 'id');
            try { // tabel baru dari migrasi 000011; abaikan bila belum dijalankan
                foreach (db_connect()->table('user_routers')->select('user_id, COUNT(*) AS n', false)->whereIn('user_id', $uids)->groupBy('user_id')->get()->getResultArray() as $x) {
                    $scopeInfo[(int) $x['user_id']] = (int) $x['n'];
                }
            } catch (\Throwable $e) {
            }
        }

        return view('users/index', ['scopeInfo' => $scopeInfo, 'rows' => $rows, 'pager' => $m->pager, 'q' => $q, 'total' => $m->pager->getTotal(), 'page' => $m->pager->getCurrentPage(), 'perPage' => $perPage]);
    }

    public function create()
    {
        return view('users/form', ['user' => null, 'roles' => $this->manageable()] + $this->scopeData(null));
    }

    public function edit(int $id)
    {
        $u = $this->userOr404($id);
        unset($u['password']);

        return view('users/form', ['user' => $u, 'roles' => $this->manageable()] + $this->scopeData($u));
    }

    /** Router yang boleh dipilih oleh pengguna saat ini + pemetaan yang sudah ada milik target. */
    private function scopeData(?array $target): array
    {
        $opts = RouterScope::apply(db_connect()->table('routers')->select('id,nama,host')->where('deleted_at', null), 'id')->orderBy('nama')->get()->getResultArray();
        $sel  = [];
        if ($target) {
            $sel = array_map('intval', array_column(db_connect()->table('user_routers')->select('router_id')->where('user_id', $target['id'])->get()->getResultArray(), 'router_id'));
        }

        return ['routerOptions' => $opts, 'routerSelected' => $sel, 'allRouters' => $target ? (int) ($target['all_routers'] ?? 1) === 1 : true, 'actorScoped' => RouterScope::restricted()];
    }

    /**
     * Simpan pemetaan router. Pengguna yang sendirinya dibatasi hanya mengatur router dalam cakupannya,
     * tidak bisa memberi akses "semua router", dan pemetaan di luar cakupannya dibiarkan apa adanya.
     *
     * @return string|null pesan error
     */
    private function saveScope(int $userId, string $role): ?string
    {
        $db = db_connect();
        if ($role === 'superadmin') {
            $db->table('users')->where('id', $userId)->update(['all_routers' => 1]);

            return null;
        }
        $mine     = RouterScope::ids(); // null = tanpa batas
        $existing = array_map('intval', array_column($db->table('user_routers')->select('router_id')->where('user_id', $userId)->get()->getResultArray(), 'router_id'));
        $valid    = array_map('intval', array_column($db->table('routers')->select('id')->where('deleted_at', null)->get()->getResultArray(), 'id'));
        $allowed  = $mine === null ? $valid : array_values(array_intersect($valid, $mine));
        $picked   = array_values(array_intersect(array_map('intval', (array) $this->request->getPost('router_ids')), $allowed));
        $all      = $mine === null && $this->request->getPost('akses_router') !== 'tertentu';
        if ($mine === null) {
            if (! $all && ! $picked) {
                return 'Pilih minimal satu router, atau pilih "Semua router".';
            }
        } else {
            // pemetaan di luar cakupan akun ini dipertahankan; yang di dalam cakupan diganti pilihan baru
            $picked = array_values(array_unique(array_merge(array_diff($existing, $mine), $picked)));
            if (! $picked) {
                return 'Pilih minimal satu router untuk akun ini.';
            }
        }
        $db->transStart();
        $db->table('user_routers')->where('user_id', $userId)->delete();
        if (! $all) {
            foreach ($picked as $rid) {
                $db->table('user_routers')->insert(['user_id' => $userId, 'router_id' => $rid]);
            }
        }
        $db->table('users')->where('id', $userId)->update(['all_routers' => $all ? 1 : 0]);
        $db->transComplete();
        RouterScope::flush();

        return null;
    }

    private function scopeLabel(int $userId): string
    {
        $u = db_connect()->table('users')->select('all_routers')->where('id', $userId)->get()->getRowArray();
        if (! $u || (int) $u['all_routers'] === 1) {
            return 'semua router';
        }
        $names = array_column(db_connect()->table('user_routers ur')->select('r.nama')->join('routers r', 'r.id = ur.router_id')->where('ur.user_id', $userId)->get()->getResultArray(), 'nama');

        return 'router: ' . ($names ? implode(', ', $names) : '(tidak ada)');
    }

    private function passwordOk(string $pw): ?string
    {
        if (strlen($pw) < 8 || strlen($pw) > 72) {
            return 'Password minimal 8 karakter.';
        }
        if (! preg_match('/[A-Za-z]/', $pw) || ! preg_match('/\d/', $pw)) {
            return 'Password harus mengandung huruf dan angka.';
        }

        return null;
    }

    public function store()
    {
        $rules = [
            'nama'     => 'required|min_length[3]|max_length[100]',
            'username' => 'required|alpha_dash|min_length[4]|max_length[50]|is_unique[users.username]',
            'email'    => 'permit_empty|valid_email|max_length[150]',
            'role'     => 'required|in_list[' . implode(',', $this->manageable()) . ']',
            'password' => 'required',
        ];
        if (! $this->validate($rules)) {
            return $this->fail(implode(' ', $this->validator->getErrors()), 'pengguna/baru', true);
        }
        $pw = (string) $this->request->getPost('password');
        if ($err = $this->passwordOk($pw)) {
            return $this->fail($err, 'pengguna/baru', true);
        }
        $d = [
            'nama' => trim($this->request->getPost('nama')), 'username' => trim($this->request->getPost('username')),
            'email' => trim((string) $this->request->getPost('email')) ?: null, 'role' => $this->request->getPost('role'),
            'password' => password_hash($pw, PASSWORD_DEFAULT), 'is_active' => $this->request->getPost('is_active') ? 1 : 0, 'must_change_password' => 1,
        ];
        $um = new UserModel();
        $um->insert($d);
        $newId = (int) $um->getInsertID();
        if ($err = $this->saveScope($newId, $d['role'])) {
            $um->delete($newId, true);

            return $this->fail($err, 'pengguna/baru', true);
        }
        Audit::log('tambah', 'pengguna', $d['username'], "Menambah pengguna {$d['username']} ({$d['role']}) — akses " . $this->scopeLabel($newId), null, $d);

        return $this->ok('Pengguna berhasil ditambahkan. Mereka akan diminta mengganti password saat login pertama.', 'pengguna');
    }

    public function update(int $id)
    {
        $old = $this->userOr404($id);
        $rules = [
            'nama'     => 'required|min_length[3]|max_length[100]',
            'email'    => 'permit_empty|valid_email|max_length[150]',
            'role'     => 'required|in_list[' . implode(',', $this->manageable()) . ']',
            'password' => 'permit_empty',
        ];
        if (! $this->validate($rules)) {
            return $this->fail(implode(' ', $this->validator->getErrors()), 'pengguna/' . $id . '/ubah', true);
        }
        $d = [
            'nama' => trim($this->request->getPost('nama')), 'email' => trim((string) $this->request->getPost('email')) ?: null,
            'role' => $this->request->getPost('role'), 'is_active' => $this->request->getPost('is_active') ? 1 : 0,
        ];
        if ($id === $this->me['id']) {
            $d['role']      = $old['role'];
            $d['is_active'] = 1; // tidak boleh menonaktifkan/menurunkan diri sendiri
        }
        if ($old['role'] === 'superadmin' && ($d['role'] !== 'superadmin' || ! $d['is_active']) && $this->countActiveSuperadmin($id) === 0) {
            return $this->fail('Harus tersisa minimal satu superadmin aktif.', 'pengguna/' . $id . '/ubah', true);
        }
        $pw = (string) $this->request->getPost('password');
        if ($pw !== '') {
            if ($err = $this->passwordOk($pw)) {
                return $this->fail($err, 'pengguna/' . $id . '/ubah', true);
            }
            $d['password']             = password_hash($pw, PASSWORD_DEFAULT);
            $d['must_change_password'] = 1;
        }
        $before = $this->scopeLabel($id);
        if ($id !== $this->me['id']) { // cakupan akun sendiri tidak dapat diubah sendiri
            if ($err = $this->saveScope($id, $d['role'])) {
                return $this->fail($err, 'pengguna/' . $id . '/ubah', true);
            }
        }
        (new UserModel())->update($id, $d);
        [$o, $n] = Audit::diff($old, $d);
        $after = $this->scopeLabel($id);
        if ($before !== $after) {
            $o['akses_router'] = $before;
            $n['akses_router'] = $after;
        }
        if ($pw !== '') {
            $o['password'] = '***';
            $n['password'] = '*** (direset)';
        }
        Audit::log('ubah', 'pengguna', $old['username'], 'Mengubah pengguna ' . $old['username'], $o, $n);

        return $this->ok('Data pengguna diperbarui.', 'pengguna');
    }

    private function countActiveSuperadmin(int $exceptId): int
    {
        return (new UserModel())->where('role', 'superadmin')->where('is_active', 1)->where('id !=', $exceptId)->countAllResults();
    }

    public function delete(int $id)
    {
        $u = $this->userOr404($id);
        if ($id === $this->me['id']) {
            return $this->fail('Anda tidak dapat menghapus akun sendiri.');
        }
        if ($u['role'] === 'superadmin' && $this->countActiveSuperadmin($id) === 0) {
            return $this->fail('Harus tersisa minimal satu superadmin aktif.');
        }
        (new UserModel())->delete($id);
        Audit::log('hapus', 'pengguna', $u['username'], 'Memindahkan pengguna ke tong sampah: ' . $u['username']);

        return $this->ok('Pengguna dipindahkan ke tong sampah.', 'pengguna');
    }
}
