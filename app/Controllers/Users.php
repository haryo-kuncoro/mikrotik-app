<?php

namespace App\Controllers;

use App\Libraries\Audit;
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

        return view('users/index', ['rows' => $rows, 'pager' => $m->pager, 'q' => $q, 'total' => $m->pager->getTotal(), 'page' => $m->pager->getCurrentPage(), 'perPage' => $perPage]);
    }

    public function create()
    {
        return view('users/form', ['user' => null, 'roles' => $this->manageable()]);
    }

    public function edit(int $id)
    {
        $u = $this->userOr404($id);
        unset($u['password']);

        return view('users/form', ['user' => $u, 'roles' => $this->manageable()]);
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
        (new UserModel())->insert($d);
        Audit::log('tambah', 'pengguna', $d['username'], "Menambah pengguna {$d['username']} ({$d['role']})", null, $d);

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
        (new UserModel())->update($id, $d);
        [$o, $n] = Audit::diff($old, $d);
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
