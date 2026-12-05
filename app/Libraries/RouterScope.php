<?php

namespace App\Libraries;

/**
 * Cakupan router per pengguna. Superadmin, pengguna "semua router" (default), dan proses tanpa sesi (cron/CLI)
 * tidak dibatasi. Selain itu hanya router yang dipetakan di user_routers.
 */
class RouterScope
{
    /** @var array<int,?array<int,int>> */
    private static array $cache = [];

    public static function flush(): void
    {
        self::$cache = [];
    }

    /** @return int[]|null null = semua router */
    public static function idsFor(int $userId, string $role): ?array
    {
        if ($role === 'superadmin') {
            return null;
        }
        if (array_key_exists($userId, self::$cache)) {
            return self::$cache[$userId];
        }
        $db = db_connect();
        try {
            $u = $db->table('users')->select('all_routers')->where('id', $userId)->get()->getRowArray();
            if (! $u || (int) ($u['all_routers'] ?? 1) === 1) {
                return self::$cache[$userId] = null;
            }
            $ids = array_map('intval', array_column($db->table('user_routers')->select('router_id')->where('user_id', $userId)->get()->getResultArray(), 'router_id'));
        } catch (\Throwable $e) {
            return self::$cache[$userId] = null; // sebelum migrasi 000011
        }

        return self::$cache[$userId] = $ids;
    }

    /** @return int[]|null null = semua router (juga bila tidak ada sesi: cron/CLI) */
    public static function ids(): ?array
    {
        $uid = (int) session()->get('user_id');

        return $uid > 0 ? self::idsFor($uid, (string) session()->get('role')) : null;
    }

    /** Tanda cakupan untuk kunci cache agar hasil tidak tertukar antar pengguna ('all' atau hash daftar router). */
    public static function sig(): string
    {
        $ids = self::ids();
        if ($ids === null) {
            return 'all';
        }
        sort($ids);

        return 's' . substr(md5(implode(',', $ids)), 0, 10);
    }

    public static function restricted(): bool
    {
        return self::ids() !== null;
    }

    public static function allows(int $routerId): bool
    {
        $ids = self::ids();

        return $ids === null || in_array($routerId, $ids, true);
    }

    /** Potongan SQL " AND col IN (…)" untuk subquery mentah (id berupa integer terverifikasi); kosong bila tanpa batas. */
    public static function sql(string $col): string
    {
        $ids = self::ids();
        if ($ids === null) {
            return '';
        }

        return $ids ? " AND {$col} IN (" . implode(',', array_map('intval', $ids)) . ')' : ' AND 1 = 0';
    }

    /** Batasi query builder pada router yang boleh diakses. $col mis. 'router_id' atau 'r.id'. */
    public static function apply($builder, string $col = 'router_id')
    {
        $ids = self::ids();
        if ($ids === null) {
            return $builder;
        }

        return $ids ? $builder->whereIn($col, $ids) : $builder->where('1 = 0', null, false);
    }
}
