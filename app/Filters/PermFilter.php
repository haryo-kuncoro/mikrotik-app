<?php

namespace App\Filters;

use App\Libraries\Audit;
use Config\Access;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/** Pemakaian: 'filter' => 'perm:router.manage' */
class PermFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $role = session()->get('role');
        foreach ((array) $arguments as $perm) {
            if (! Access::can($role, $perm)) {
                Audit::log('akses_ditolak', 'keamanan', trim($request->getUri()->getPath(), '/'), 'Mencoba mengakses fitur tanpa izin: ' . $perm);
                if ($request->isAJAX()) {
                    return service('response')->setStatusCode(403)->setJSON(['ok' => false, 'message' => 'Anda tidak memiliki izin untuk aksi ini.']);
                }

                return service('response')->setStatusCode(403)->setBody(view('errors/403'));
            }
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
