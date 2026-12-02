<?php

namespace App\Libraries;

/**
 * Backup & restore database tanpa mysqldump (murni PHP) sehingga jalan di shared hosting.
 * File disimpan di writable/backups (di luar webroot + .htaccess deny) dan hanya
 * bisa diunduh lewat controller yang memeriksa hak akses.
 */
class BackupService
{
    private const NAME_RE = '/^backup-(manual|auto|pra-restore)-\d{8}-\d{6}-[a-f0-9]{8}\.sql\.gz$/';
    private const LITE_SKIP = ['traffic_samples', 'router_metrics', 'router_logs'];

    public static function dir(): string
    {
        $dir = WRITEPATH . 'backups';
        if (! is_dir($dir)) {
            mkdir($dir, 0750, true);
            file_put_contents($dir . '/.htaccess', "<IfModule authz_core_module>\n\tRequire all denied\n</IfModule>\n<IfModule !authz_core_module>\n\tDeny from all\n</IfModule>\n");
            file_put_contents($dir . '/index.html', '');
        }

        return $dir;
    }

    public static function validName(string $name): bool
    {
        return (bool) preg_match(self::NAME_RE, $name);
    }

    public static function path(string $name): ?string
    {
        if (! self::validName($name)) {
            return null;
        }
        $p = self::dir() . DIRECTORY_SEPARATOR . $name;

        return is_file($p) ? $p : null;
    }

    /** @return list<array{name:string,type:string,size:int,time:int}> */
    public static function list(): array
    {
        $out = [];
        foreach (glob(self::dir() . '/backup-*.sql.gz') ?: [] as $f) {
            $n = basename($f);
            if (! self::validName($n)) {
                continue;
            }
            preg_match('/^backup-(manual|auto|pra-restore)-/', $n, $m);
            $out[] = ['name' => $n, 'type' => $m[1], 'size' => (int) filesize($f), 'time' => (int) filemtime($f)];
        }
        usort($out, static fn ($a, $b) => $b['time'] <=> $a['time']);

        return $out;
    }

    /** @return array{0:bool,1:string,2:?string} [ok, pesan, namaFile] */
    public static function create(string $type = 'manual', bool $lite = false): array
    {
        if (! in_array($type, ['manual', 'auto', 'pra-restore'], true)) {
            $type = 'manual';
        }
        @set_time_limit(0);
        $db     = db_connect();
        $sqlite = DbUtil::isSqlite($db);
        $name   = sprintf('backup-%s-%s-%s.sql.gz', $type, date('Ymd-His'), bin2hex(random_bytes(4)));
        $path   = self::dir() . DIRECTORY_SEPARATOR . $name;

        $gz = @gzopen($path, 'wb6');
        if (! $gz) {
            return [false, 'Tidak bisa menulis ke folder backup (periksa izin writable/backups).', null];
        }

        try {
            gzwrite($gz, "-- MikroTik Monitor backup\n-- Dibuat: " . date('Y-m-d H:i:s') . "\n");
            gzwrite($gz, $sqlite ? "PRAGMA foreign_keys=OFF;\n" : "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");

            foreach ($db->listTables() as $table) {
                $q = $db->escapeIdentifiers($table);
                gzwrite($gz, "DROP TABLE IF EXISTS {$q};\n");

                if ($sqlite) {
                    $ddl = $db->query("SELECT sql FROM sqlite_master WHERE type='table' AND name = ?", [$table])->getRow('sql');
                } else {
                    $row = $db->query('SHOW CREATE TABLE ' . $q)->getRowArray();
                    $ddl = $row['Create Table'] ?? ($row ? array_values($row)[1] : null);
                }
                if (! $ddl) {
                    continue;
                }
                gzwrite($gz, preg_replace('/\s*\R\s*/', ' ', (string) $ddl) . ";\n");

                if ($sqlite) {
                    foreach ($db->query("SELECT sql FROM sqlite_master WHERE type='index' AND tbl_name = ? AND sql IS NOT NULL", [$table])->getResultArray() as $ix) {
                        gzwrite($gz, preg_replace('/\s*\R\s*/', ' ', $ix['sql']) . ";\n");
                    }
                }
                if ($lite && in_array($table, self::LITE_SKIP, true)) {
                    continue;
                }

                $fields = $db->getFieldNames($table);
                $cols   = implode(',', array_map(static fn ($c) => $db->escapeIdentifiers($c), $fields));
                $order  = in_array('id', $fields, true);
                $offset = 0;
                $step   = 500;
                while (true) {
                    $b = $db->table($table);
                    if ($order) {
                        $b->orderBy('id', 'ASC');
                    }
                    $rows = $b->limit($step, $offset)->get()->getResultArray();
                    if ($rows === []) {
                        break;
                    }
                    $vals = [];
                    foreach ($rows as $r) {
                        $one = [];
                        foreach ($fields as $f) {
                            $v     = $r[$f] ?? null;
                            $one[] = $v === null ? 'NULL' : $db->escape((string) $v);
                        }
                        $vals[] = '(' . implode(',', $one) . ')';
                    }
                    gzwrite($gz, "INSERT INTO {$q} ({$cols}) VALUES " . implode(',', $vals) . ";\n");
                    $offset += $step;
                    if (count($rows) < $step) {
                        break;
                    }
                }
            }
            gzwrite($gz, $sqlite ? "PRAGMA foreign_keys=ON;\n" : "SET FOREIGN_KEY_CHECKS=1;\n");
            gzwrite($gz, "-- Selesai\n");
        } catch (\Throwable $e) {
            gzclose($gz);
            @unlink($path);
            log_message('error', 'Backup gagal: ' . $e->getMessage());

            return [false, 'Backup gagal: ' . $e->getMessage(), null];
        }
        gzclose($gz);
        @chmod($path, 0640);
        if ($type === 'auto') {
            Settings::set('last_backup', date('Y-m-d H:i:s'));
            self::prune();
        }

        return [true, 'Backup berhasil dibuat.', $name];
    }

    /** Hapus backup otomatis lama melebihi batas simpan. */
    public static function prune(): void
    {
        $keep = max(1, Settings::int('backup_keep', 14));
        $auto = array_values(array_filter(self::list(), static fn ($f) => $f['type'] === 'auto'));
        foreach (array_slice($auto, $keep) as $old) {
            @unlink(self::dir() . DIRECTORY_SEPARATOR . $old['name']);
        }
    }

    public static function delete(string $name): bool
    {
        $p = self::path($name);

        return $p !== null && @unlink($p);
    }

    /** @return array{0:bool,1:string} */
    public static function restore(string $name): array
    {
        $p = self::path($name);
        if ($p === null) {
            return [false, 'File backup tidak ditemukan.'];
        }
        @set_time_limit(0);
        [$ok, $msg] = self::create('pra-restore');
        if (! $ok) {
            return [false, 'Gagal membuat backup pengaman sebelum restore: ' . $msg];
        }

        $db     = db_connect();
        $sqlite = DbUtil::isSqlite($db);
        $gz     = @gzopen($p, 'rb');
        if (! $gz) {
            return [false, 'File backup tidak bisa dibaca.'];
        }
        $count = 0;
        try {
            $buf     = '';
            $inQuote = false;
            while (! gzeof($gz)) {
                $line = gzgets($gz);
                if ($line === false) {
                    break;
                }
                if (! $inQuote && ($buf === '') && (trim($line) === '' || str_starts_with($line, '--'))) {
                    continue;
                }
                $buf .= $line;
                $inQuote = self::scanQuote($line, $inQuote, $sqlite);
                if (! $inQuote && str_ends_with(rtrim($buf), ';')) {
                    $sql = rtrim($buf);
                    $buf = '';
                    $sql = substr($sql, 0, -1);
                    if (! self::allowedStatement($sql)) {
                        throw new \RuntimeException('Pernyataan SQL tidak diizinkan dalam file backup.');
                    }
                    // Jejak audit & catatan login tidak pernah ditimpa oleh restore
                    $head = substr($sql, 0, 200);
                    if (str_contains($head, '`audit_logs`') || str_contains($head, '`login_attempts`')) {
                        continue;
                    }
                    $db->simpleQuery($sql);
                    $count++;
                }
            }
        } catch (\Throwable $e) {
            gzclose($gz);
            log_message('error', 'Restore gagal: ' . $e->getMessage());

            return [false, 'Restore gagal: ' . $e->getMessage() . ' (backup pengaman tersimpan).'];
        }
        gzclose($gz);
        Settings::flush();

        return [true, "Restore selesai ({$count} pernyataan dijalankan)."];
    }

    private static function scanQuote(string $line, bool $in, bool $sqlite): bool
    {
        $len = strlen($line);
        for ($i = 0; $i < $len; $i++) {
            $c = $line[$i];
            if ($in) {
                if (! $sqlite && $c === '\\') {
                    $i++;
                    continue;
                }
                if ($c === "'") {
                    $in = false;
                }
            } elseif ($c === "'") {
                $in = true;
            }
        }

        return $in;
    }

    private static function allowedStatement(string $sql): bool
    {
        return (bool) preg_match('/^\s*(INSERT INTO|DROP TABLE IF EXISTS|CREATE TABLE|CREATE (UNIQUE )?INDEX|SET NAMES|SET FOREIGN_KEY_CHECKS|PRAGMA foreign_keys)\b/i', $sql);
    }
}
