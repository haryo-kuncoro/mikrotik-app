<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Matriks hak akses (RBAC). Kunci = nama permission, nilai = daftar role yang boleh.
 * Superadmin selalu diizinkan untuk semua permission.
 */
class Access extends BaseConfig
{
    public const ROLES = ['superadmin', 'admin', 'operator'];

    public const ROLE_LABELS = [
        'superadmin' => 'Super Admin',
        'admin'      => 'Admin',
        'operator'   => 'Operator',
    ];

    /** @var array<string, list<string>> */
    public array $permissions = [
        // Monitoring (semua role)
        'dashboard.view'    => ['admin', 'operator'],
        'router.view'       => ['admin', 'operator'],
        'report.view'       => ['admin', 'operator'],
        'report.export'     => ['admin', 'operator'],
        'log.view'          => ['admin', 'operator'],
        'alert.view'        => ['admin', 'operator'],
        'alert.ack'         => ['admin', 'operator'],

        // Grup perangkat: lihat & jalankan aksi (admin, operator); kelola grup/anggota/jadwal (admin)
        'domain.view'       => ['admin', 'operator'],
        'domain.manage'     => ['admin'],
        'group.view'        => ['admin', 'operator'],
        'group.act'         => ['admin', 'operator'],
        'group.manage'      => ['admin'],

        // Pengelolaan MikroTik
        'router.manage'     => ['admin'],              // tambah/ubah/hapus router
        'router.control'    => ['admin', 'operator'],  // putus pengguna aktif, aktif/nonaktif interface
        'router.dhcp'       => ['admin'],              // kelola DHCP lease (statis/komentar) & komentar ARP statis di router
        'router.reboot'     => [],                     // hanya superadmin

        // Pengguna aplikasi
        'user.manage'       => ['admin'],              // admin hanya boleh kelola operator (dicek di controller)

        // Sistem
        'audit.view'        => ['admin'],
        'trash.view'        => ['admin'],
        'trash.restore'     => ['admin'],
        'trash.purge'       => [],                     // hanya superadmin
        'backup.manage'     => [],                     // hanya superadmin
        'migrate.manage'    => [],                     // hanya superadmin
        'settings.manage'   => [],                     // hanya superadmin
    ];

    public static function can(?string $role, string $permission): bool
    {
        if ($role === null) {
            return false;
        }
        if ($role === 'superadmin') {
            return true;
        }
        $perms = (new self())->permissions;

        return isset($perms[$permission]) && in_array($role, $perms[$permission], true);
    }
}
