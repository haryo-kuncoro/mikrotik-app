<?php

namespace App\Controllers;

use App\Libraries\Audit;
use App\Libraries\Poller;
use App\Libraries\Settings;
use CodeIgniter\Controller;

/** Endpoint untuk cron berbasis web (cPanel "wget/curl"), dilindungi token rahasia. */
class Cron extends Controller
{
    public function poll()
    {
        $token = (string) ($this->request->getGet('token') ?? $this->request->getPost('token'));
        $real  = Settings::cronToken();
        if ($token === '' || ! hash_equals($real, $token)) {
            sleep(1); // perlambat tebakan token
            Audit::log('cron_ditolak', 'sistem', null, 'Token cron salah dari ' . $this->request->getIPAddress(), null, null, ['id' => null, 'username' => 'anonim', 'role' => null]);

            return $this->response->setStatusCode(403)->setBody('Forbidden');
        }
        @set_time_limit(55);
        $res = (new Poller())->pollAll();

        return $this->response->setJSON(['ok' => true] + $res);
    }
}
