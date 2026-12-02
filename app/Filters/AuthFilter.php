<?php

namespace App\Filters;

use App\Libraries\MigrationService;
use App\Models\UserModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Pastikan pengguna login & masih aktif (dicek ke database di tiap request),
 * wajib ganti password awal, dan tampilkan halaman pemeliharaan saat ada migrasi tertunda.
 */
class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $session = session();
        $uid     = (int) $session->get('user_id');
        $path    = trim($request->getUri()->getPath(), '/');

        if ($uid <= 0) {
            if ($request->isAJAX()) {
                return service('response')->setStatusCode(401)->setJSON(['ok' => false, 'message' => 'Sesi berakhir. Silakan login kembali.']);
            }
            $session->set('intended', ($request->getMethod() === 'GET') ? $path : 'dashboard');

            return redirect()->to(base_url('login'))->with('error', 'Silakan login terlebih dahulu.');
        }

        try {
            $user = (new UserModel())->find($uid);
        } catch (\Throwable $e) {
            $user = null;
        }
        if (! $user || (int) $user['is_active'] !== 1) {
            $session->destroy();

            return redirect()->to(base_url('login'))->with('error', 'Akun tidak aktif atau sudah dihapus.');
        }
        // Sinkronkan role dari database (perubahan role berlaku seketika)
        $session->set(['role' => $user['role'], 'nama' => $user['nama'], 'username' => $user['username']]);

        if ((int) $user['must_change_password'] === 1 && ! in_array($path, ['ganti-password', 'profil/password', 'logout'], true)) {
            return redirect()->to(base_url('ganti-password'));
        }

        // Migrasi tertunda: hanya superadmin boleh lanjut (untuk menjalankan migrasi)
        if (MigrationService::pendingCount() > 0 && $user['role'] !== 'superadmin') {
            return service('response')->setStatusCode(503)->setBody(view('errors/maintenance'));
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
