<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/** Arahkan ke wizard instalasi selama aplikasi belum terpasang; kunci wizard setelahnya. */
class InstallFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (is_cli()) {
            return null;
        }
        $installed = is_file(WRITEPATH . 'installed.lock');
        $path      = trim($request->getUri()->getPath(), '/');
        $isInstall = $path === 'install' || str_starts_with($path, 'install/');

        if (! $installed && ! $isInstall) {
            return redirect()->to(base_url('install'));
        }
        if ($installed && $isInstall) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
