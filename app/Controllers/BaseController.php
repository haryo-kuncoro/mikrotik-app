<?php

namespace App\Controllers;

use CodeIgniter\Controller;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

abstract class BaseController extends Controller
{
    protected $helpers = ['app', 'form', 'url', 'text'];

    /** @var array<string,mixed>|null */
    protected ?array $me = null;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->me = session()->get('user_id') ? [
            'id'       => (int) session()->get('user_id'),
            'username' => session()->get('username'),
            'nama'     => session()->get('nama'),
            'role'     => session()->get('role'),
        ] : null;
    }

    /** Render halaman di dalam layout utama. */
    protected function page(string $view, array $data = [], string $title = ''): string
    {
        $data['pageTitle'] = $title;

        return view($view, $data);
    }

    protected function json(array $payload, int $status = 200)
    {
        return $this->response->setStatusCode($status)->setJSON($payload);
    }

    protected function ok(string $msg, string $redirect)
    {
        flash_alert('success', $msg);

        return redirect()->to(base_url($redirect));
    }

    protected function fail(string $msg, string $redirect = '', bool $withInput = false)
    {
        flash_alert('error', $msg);
        $r = $redirect === '' ? redirect()->back() : redirect()->to(base_url($redirect));

        return $withInput ? $r->withInput() : $r;
    }

    /** Ambil router (belum dihapus) atau 404. */
    protected function routerOr404(int $id): array
    {
        $r = (new \App\Models\RouterModel())->find($id);
        if (! $r || ! \App\Libraries\RouterScope::allows($id)) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound('Router tidak ditemukan.');
        }

        return $r;
    }
}
