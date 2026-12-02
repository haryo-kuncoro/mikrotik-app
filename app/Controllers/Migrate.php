<?php

namespace App\Controllers;

use App\Libraries\Audit;
use App\Libraries\BackupService;
use App\Libraries\MigrationService;

/** Migrasi database lewat web — tanpa "php spark migrate". */
class Migrate extends BaseController
{
    public function index()
    {
        return view('system/migrate', ['st' => MigrationService::status()]);
    }

    public function run()
    {
        $before = MigrationService::status();
        if ($before['pending'] > 0 && $this->request->getPost('backup_first')) {
            [$ok, $msg] = BackupService::create('pra-restore', true);
            if (! $ok) {
                return $this->fail('Backup pengaman gagal, migrasi dibatalkan: ' . $msg, 'sistem/migrasi');
            }
        }
        [$ok, $msg] = MigrationService::run();
        $after = MigrationService::status();
        Audit::log($ok ? 'migrasi' : 'migrasi_gagal', 'sistem', null, $msg, ['tertunda' => $before['pending']], ['tertunda' => $after['pending']]);

        return $ok ? $this->ok($msg, 'sistem/migrasi') : $this->fail($msg, 'sistem/migrasi');
    }
}
