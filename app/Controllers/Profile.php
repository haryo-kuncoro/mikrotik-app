<?php

namespace App\Controllers;

use App\Libraries\Audit;
use App\Models\UserModel;

class Profile extends BaseController
{
    public function index()
    {
        $user = (new UserModel())->find($this->me['id']);
        unset($user['password']);

        return view('profile/index', ['user' => $user, 'forced' => false]);
    }

    public function forceChange()
    {
        $user = (new UserModel())->find($this->me['id']);
        unset($user['password']);

        return view('profile/index', ['user' => $user, 'forced' => true]);
    }

    public function update()
    {
        $rules = [
            'nama'  => 'required|min_length[3]|max_length[100]',
            'email' => 'permit_empty|valid_email|max_length[150]',
        ];
        if (! $this->validate($rules)) {
            return $this->fail(implode(' ', $this->validator->getErrors()), 'profil', true);
        }
        $m   = new UserModel();
        $old = $m->find($this->me['id']);
        $new = ['nama' => trim($this->request->getPost('nama')), 'email' => trim((string) $this->request->getPost('email')) ?: null];
        $m->update($this->me['id'], $new);
        [$o, $n] = Audit::diff($old, $new);
        Audit::log('ubah_profil', 'pengguna', $old['username'], 'Memperbarui profil sendiri', $o, $n);

        return $this->ok('Profil berhasil diperbarui.', 'profil');
    }

    public function password()
    {
        $rules = [
            'current_password' => 'required',
            'new_password'     => 'required|min_length[8]|max_length[72]',
            'confirm_password' => 'required|matches[new_password]',
        ];
        if (! $this->validate($rules)) {
            return $this->fail(implode(' ', $this->validator->getErrors()), '', false);
        }
        $new = (string) $this->request->getPost('new_password');
        if (! preg_match('/[A-Za-z]/', $new) || ! preg_match('/\d/', $new)) {
            return $this->fail('Password baru harus mengandung huruf dan angka.');
        }
        $m    = new UserModel();
        $user = $m->find($this->me['id']);
        if (! password_verify((string) $this->request->getPost('current_password'), $user['password'])) {
            Audit::log('ganti_password_gagal', 'pengguna', $user['username'], 'Password lama salah saat ganti password');

            return $this->fail('Password saat ini salah.');
        }
        if (password_verify($new, $user['password'])) {
            return $this->fail('Password baru tidak boleh sama dengan password lama.');
        }
        $m->update($this->me['id'], ['password' => password_hash($new, PASSWORD_DEFAULT), 'must_change_password' => 0]);
        Audit::log('ganti_password', 'pengguna', $user['username'], 'Mengganti password sendiri');

        return $this->ok('Password berhasil diganti.', 'dashboard');
    }
}
