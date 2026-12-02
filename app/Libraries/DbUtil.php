<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;

class DbUtil
{
    public static function isSqlite(?BaseConnection $db = null): bool
    {
        $db ??= db_connect();

        return stripos((string) $db->DBDriver, 'sqlite') !== false;
    }

    /**
     * Insert-atau-update atomik (bind parameter penuh).
     *
     * @param list<string>         $keyCols kolom unik (konflik)
     * @param array<string,mixed>  $row     data yang diinsert
     * @param list<string>         $addCols kolom yang ditambah (col = col + baru)
     * @param list<string>         $maxCols kolom yang diambil nilai terbesar
     * @param list<string>         $setCols kolom yang ditimpa nilai baru
     */
    public static function upsert(string $table, array $keyCols, array $row, array $addCols = [], array $maxCols = [], array $setCols = []): void
    {
        $db   = db_connect();
        $t    = $db->escapeIdentifiers($db->prefixTable($table));
        $cols = array_keys($row);
        $qc   = array_map(static fn ($c) => $db->escapeIdentifiers($c), $cols);
        $ph   = implode(',', array_fill(0, count($cols), '?'));
        $sqlite = self::isSqlite($db);

        $upd = [];
        foreach ($addCols as $c) {
            $q     = $db->escapeIdentifiers($c);
            $upd[] = $sqlite ? "{$q} = {$q} + excluded.{$q}" : "{$q} = {$q} + VALUES({$q})";
        }
        foreach ($maxCols as $c) {
            $q     = $db->escapeIdentifiers($c);
            $upd[] = $sqlite ? "{$q} = MAX({$q}, excluded.{$q})" : "{$q} = GREATEST({$q}, VALUES({$q}))";
        }
        foreach ($setCols as $c) {
            $q     = $db->escapeIdentifiers($c);
            $upd[] = $sqlite ? "{$q} = excluded.{$q}" : "{$q} = VALUES({$q})";
        }
        if ($upd === []) {
            throw new \InvalidArgumentException('upsert tanpa kolom update');
        }

        if ($sqlite) {
            $keys = implode(',', array_map(static fn ($c) => $db->escapeIdentifiers($c), $keyCols));
            $sql  = "INSERT INTO {$t} (" . implode(',', $qc) . ") VALUES ({$ph}) ON CONFLICT ({$keys}) DO UPDATE SET " . implode(', ', $upd);
        } else {
            $sql = "INSERT INTO {$t} (" . implode(',', $qc) . ") VALUES ({$ph}) ON DUPLICATE KEY UPDATE " . implode(', ', $upd);
        }
        $db->query($sql, array_values($row));
    }
}
