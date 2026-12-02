<?php

namespace App\Commands;

use App\Libraries\Poller;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class MikrotikPoll extends BaseCommand
{
    protected $group       = 'MikroTik';
    protected $name        = 'mikrotik:poll';
    protected $description = 'Ambil data semua router aktif (CPU, trafik, pengguna, log) + deteksi anomali + notifikasi Telegram.';
    protected $usage       = 'mikrotik:poll [--force]';
    protected $options     = ['--force' => 'Abaikan interval polling per router'];

    public function run(array $params)
    {
        $force = CLI::getOption('force') !== null;
        $res   = (new Poller())->pollAll($force);
        if ($res['pending_migration']) {
            CLI::write('Polling ditunda: ada migrasi database tertunda (jalankan dari menu Sistem → Migrasi Database).', 'yellow');

            return;
        }
        if ($res['locked']) {
            CLI::write('Polling lain masih berjalan, dilewati.', 'yellow');

            return;
        }
        CLI::write(sprintf('Selesai: %d dipoll, %d sukses, %d gagal, %d dilewati.', $res['polled'], $res['ok'], $res['failed'], $res['skipped']), $res['failed'] ? 'red' : 'green');
    }
}
