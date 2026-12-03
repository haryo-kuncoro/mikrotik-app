<?php

namespace App\Commands;

use App\Libraries\Poller;
use App\Libraries\Settings;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class MikrotikPoll extends BaseCommand
{
    protected $group       = 'MikroTik';
    protected $name        = 'mikrotik:poll';
    protected $description = 'Ambil data semua router aktif (CPU, trafik, pengguna, log) + deteksi anomali + notifikasi Telegram.';
    protected $usage       = 'mikrotik:poll [--force] [--loop 55]';
    protected $options     = [
        '--force' => 'Abaikan interval polling per router',
        '--loop'  => 'Ulangi polling selama N detik (mis. 55 untuk cron tiap menit). Koneksi API dipertahankan, jadi hanya 1 login per proses dan interval router bisa 10 detik.',
    ];

    public function run(array $params)
    {
        $force = CLI::getOption('force') !== null;
        $loop  = max(0, min(3500, (int) CLI::getOption('loop')));
        $poller = new Poller();
        if ($loop > 0) {
            $poller->keepOpen(true);
        }
        $end = time() + $loop;
        $n   = 0;
        do {
            if ($n++ > 0) {
                Settings::flush();
            }
            $res = $poller->pollAll($force);
            if ($res['pending_migration']) {
                CLI::write('Polling ditunda: ada migrasi database tertunda (jalankan dari menu Sistem → Migrasi Database).', 'yellow');
                break;
            }
            if ($res['locked']) {
                if ($n === 1) {
                    CLI::write('Polling lain masih berjalan, dilewati.', 'yellow');
                }
                break;
            }
            if ($loop <= 0) {
                CLI::write(sprintf('Selesai: %d dipoll, %d sukses, %d gagal, %d dilewati.', $res['polled'], $res['ok'], $res['failed'], $res['skipped']), $res['failed'] ? 'red' : 'green');
                break;
            }
            $force = false;
            sleep(1);
        } while (time() < $end);
        $poller->closeAll();
        if ($loop > 0) {
            CLI::write("Loop selesai ({$n} siklus).", 'green');
        }
    }
}
