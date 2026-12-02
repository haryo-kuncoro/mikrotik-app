<?php

namespace App\Controllers;

use App\Libraries\Audit;
use App\Libraries\BackupService;
use App\Libraries\Settings;
use App\Models\UserModel;

class Backup extends BaseController
{
    public function index()
    {
        return view('system/backup', ['files' => BackupService::list(), 'last' => Settings::get('last_backup'), 'auto' => Settings::bool('backup_auto'), 'keep' => Settings::int('backup_keep', 14)]);
    }

    public function create()
    {
        $lite = (bool) $this->request->getPost('lite');
        [$ok, $msg, $name] = BackupService::create('manual', $lite);
        Audit::log($ok ? 'backup' : 'backup_gagal', 'backup', $name, $msg . ($lite ? ' (tanpa data mentah)' : ''));

        return $ok ? $this->ok('Backup berhasil dibuat: ' . $name, 'sistem/backup') : $this->fail($msg, 'sistem/backup');
    }

    public function download(string $name)
    {
        $path = BackupService::path($name);
        if ($path === null) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        Audit::log('unduh_backup', 'backup', $name, 'Mengunduh file backup ' . $name);

        return $this->response->download($path, null)->setFileName($name);
    }

    public function restore()
    {
        $name = (string) $this->request->getPost('name');
        $user = (new UserModel())->find($this->me['id']);
        if (! password_verify((string) $this->request->getPost('password'), $user['password'])) {
            Audit::log('restore_ditolak', 'backup', $name, 'Konfirmasi password salah saat restore database');

            return $this->fail('Password konfirmasi salah. Restore dibatalkan.', 'sistem/backup');
        }
        [$ok, $msg] = BackupService::restore($name);
        Audit::log($ok ? 'restore' : 'restore_gagal', 'backup', $name, $msg);

        return $ok ? $this->ok($msg . ' Jika data pengguna berubah, silakan login ulang.', 'sistem/backup') : $this->fail($msg, 'sistem/backup');
    }

    public function delete()
    {
        $name = (string) $this->request->getPost('name');
        $ok   = BackupService::delete($name);
        Audit::log($ok ? 'hapus_backup' : 'hapus_backup_gagal', 'backup', $name, ($ok ? 'Menghapus' : 'Gagal menghapus') . ' file backup ' . $name);

        return $ok ? $this->ok('File backup dihapus.', 'sistem/backup') : $this->fail('File tidak ditemukan.', 'sistem/backup');
    }
}
