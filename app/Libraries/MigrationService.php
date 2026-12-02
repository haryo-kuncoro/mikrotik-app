<?php

namespace App\Libraries;

use CodeIgniter\Database\MigrationRunner;

/**
 * Migrasi database lewat web: pengganti "php spark migrate" untuk shared hosting.
 */
class MigrationService
{
    public static function runner(): MigrationRunner
    {
        $r = \Config\Services::migrations();
        $r->setNamespace('App');

        return $r;
    }

    /**
     * @return array{items:list<array<string,mixed>>,pending:int,applied:int,error:?string}
     */
    public static function status(): array
    {
        try {
            $runner  = self::runner();
            $found   = $runner->findMigrations();
            $history = [];
            foreach ($runner->getHistory() as $h) {
                $history[$runner->getObjectUid($h)] = $h;
            }
            $items   = [];
            $pending = 0;
            foreach ($found as $uid => $m) {
                $done = isset($history[$uid]);
                if (! $done) {
                    $pending++;
                }
                $items[] = [
                    'version' => (string) $m->version,
                    'name'    => $m->name,
                    'applied' => $done,
                    'batch'   => $done ? (int) $history[$uid]->batch : null,
                    'time'    => $done ? (int) $history[$uid]->time : null,
                ];
            }

            return ['items' => $items, 'pending' => $pending, 'applied' => count($items) - $pending, 'error' => null];
        } catch (\Throwable $e) {
            return ['items' => [], 'pending' => 0, 'applied' => 0, 'error' => $e->getMessage()];
        }
    }

    /** Jumlah migrasi tertunda; di-cache singkat agar murah dipanggil tiap request. */
    public static function pendingCount(): int
    {
        $cache = cache();
        $v     = $cache->get('mig_pending');
        if ($v !== null) {
            return (int) $v;
        }
        $st = self::status();
        $n  = $st['error'] === null ? $st['pending'] : 0;
        $cache->save('mig_pending', $n, 60);

        return $n;
    }

    public static function forget(): void
    {
        cache()->delete('mig_pending');
    }

    /** @return array{0:bool,1:string} */
    public static function run(): array
    {
        @set_time_limit(0);
        try {
            $before = self::status()['pending'];
            $ok     = self::runner()->latest();
            self::forget();
            if ($ok === false) {
                return [false, 'Migrasi gagal dijalankan. Periksa writable/logs.'];
            }

            return [true, $before > 0 ? "Migrasi selesai: {$before} migrasi diterapkan." : 'Database sudah versi terbaru.'];
        } catch (\Throwable $e) {
            log_message('error', 'Migrasi gagal: ' . $e->getMessage());
            self::forget();

            return [false, 'Migrasi gagal: ' . $e->getMessage()];
        }
    }
}
