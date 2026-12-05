<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */
$routes->setDefaultNamespace('App\Controllers');
$routes->setAutoRoute(false);
$routes->set404Override();

// ---- Instalasi (otomatis terkunci setelah selesai) ----
$routes->get('install', 'Install::index');
$routes->post('install/db', 'Install::saveDb');
$routes->post('install/finish', 'Install::finish');

// ---- PWA ----
$routes->get('manifest.webmanifest', 'Pwa::manifest');

// ---- Autentikasi ----
$routes->get('/', 'Auth::root');
$routes->get('login', 'Auth::login');
$routes->post('login', 'Auth::attempt');
$routes->post('captcha/verify', 'Auth::captchaVerify');
$routes->post('logout', 'Auth::logout', ['filter' => 'auth']);

// ---- Cron via web (token rahasia, tanpa sesi login) ----
$routes->get('cron/poll', 'Cron::poll');
$routes->post('cron/poll', 'Cron::poll');

// ---- Area terautentikasi ----
$routes->group('', ['filter' => 'auth'], static function ($routes) {
    $routes->get('dashboard', 'Dashboard::index', ['filter' => 'perm:dashboard.view']);
    $routes->get('dashboard/data', 'Dashboard::data', ['filter' => 'perm:dashboard.view']);

    // Profil & ganti password (semua role)
    $routes->get('profil', 'Profile::index');
    $routes->post('profil', 'Profile::update');
    $routes->post('profil/password', 'Profile::password');
    $routes->get('ganti-password', 'Profile::forceChange');

    // Router MikroTik
    $routes->get('router', 'Routers::index', ['filter' => 'perm:router.view']);
    $routes->get('router/baru', 'Routers::create', ['filter' => 'perm:router.manage']);
    $routes->post('router/simpan', 'Routers::store', ['filter' => 'perm:router.manage']);
    $routes->get('router/(:num)', 'Routers::show/$1', ['filter' => 'perm:router.view']);
    $routes->get('router/(:num)/ubah', 'Routers::edit/$1', ['filter' => 'perm:router.manage']);
    $routes->post('router/(:num)/ubah', 'Routers::update/$1', ['filter' => 'perm:router.manage']);
    $routes->post('router/(:num)/hapus', 'Routers::delete/$1', ['filter' => 'perm:router.manage']);
    $routes->post('router/tes-koneksi', 'Routers::testConnection', ['filter' => 'perm:router.manage']);
    $routes->post('router/(:num)/poll', 'Routers::pollNow/$1', ['filter' => 'perm:router.view']);

    // Data live dari router (AJAX)
    $routes->get('router/(:num)/live/(:segment)', 'RouterLive::data/$1/$2', ['filter' => 'perm:router.view']);
    $routes->post('router/(:num)/aksi/(:segment)', 'RouterLive::action/$1/$2', ['filter' => 'perm:router.control']);
    $routes->get('router/(:num)/grafik', 'RouterLive::chart/$1', ['filter' => 'perm:router.view']);

    // Grup perangkat (lintas router)
    $routes->get('grup', 'Groups::index', ['filter' => 'perm:group.view']);
    $routes->get('grup/baru', 'Groups::create', ['filter' => 'perm:group.manage']);
    $routes->post('grup/simpan', 'Groups::store', ['filter' => 'perm:group.manage']);
    $routes->get('grup/(:num)', 'Groups::show/$1', ['filter' => 'perm:group.view']);
    $routes->get('grup/(:num)/ubah', 'Groups::edit/$1', ['filter' => 'perm:group.manage']);
    $routes->post('grup/(:num)/ubah', 'Groups::update/$1', ['filter' => 'perm:group.manage']);
    $routes->post('grup/(:num)/hapus', 'Groups::delete/$1', ['filter' => 'perm:group.manage']);
    $routes->get('grup/(:num)/impor', 'Groups::import/$1', ['filter' => 'perm:group.manage']);
    $routes->post('grup/(:num)/impor', 'Groups::importSave/$1', ['filter' => 'perm:group.manage']);
    $routes->post('grup/(:num)/anggota/tambah', 'Groups::memberAdd/$1', ['filter' => 'perm:group.manage']);
    $routes->post('grup/(:num)/anggota/(:num)/hapus', 'Groups::memberRemove/$1/$2', ['filter' => 'perm:group.manage']);
    $routes->post('grup/(:num)/jadwal/tambah', 'Groups::scheduleAdd/$1', ['filter' => 'perm:group.manage']);
    $routes->post('grup/(:num)/jadwal/(:num)/hapus', 'Groups::scheduleDelete/$1/$2', ['filter' => 'perm:group.manage']);
    $routes->post('grup/(:num)/jadwal/(:num)/toggle', 'Groups::scheduleToggle/$1/$2', ['filter' => 'perm:group.manage']);
    $routes->post('grup/(:num)/blokir', 'Groups::block/$1', ['filter' => 'perm:group.act']);
    $routes->post('grup/(:num)/buka', 'Groups::unblock/$1', ['filter' => 'perm:group.act']);
    $routes->post('grup/(:num)/limit', 'Groups::limit/$1', ['filter' => 'perm:group.act']);
    $routes->post('grup/(:num)/reset', 'Groups::reset/$1', ['filter' => 'perm:group.act']);
    $routes->post('grup/(:num)/sinkron', 'Groups::sync/$1', ['filter' => 'perm:group.act']);

    // Laporan
    $routes->get('situs', 'Domains::index', ['filter' => 'perm:domain.view']);
    $routes->get('situs/csv', 'Domains::csv', ['filter' => 'perm:domain.view']);
    $routes->get('situs/kategori', 'Domains::categories', ['filter' => 'perm:domain.manage']);
    $routes->post('situs/kategori', 'Domains::categorySave', ['filter' => 'perm:domain.manage']);
    $routes->post('situs/kategori/(:num)/hapus', 'Domains::categoryDelete/$1', ['filter' => 'perm:domain.manage']);
    $routes->get('laporan', 'Reports::index', ['filter' => 'perm:report.view']);
    $routes->get('laporan/data', 'Reports::data', ['filter' => 'perm:report.view']);
    $routes->get('laporan/csv', 'Reports::csv', ['filter' => 'perm:report.export']);

    // Log router & peringatan
    $routes->get('log', 'Logs::index', ['filter' => 'perm:log.view']);
    $routes->get('peringatan', 'Alerts::index', ['filter' => 'perm:alert.view']);
    $routes->post('peringatan/(:num)/tangani', 'Alerts::ack/$1', ['filter' => 'perm:alert.ack']);
    $routes->post('peringatan/tangani-semua', 'Alerts::ackAll', ['filter' => 'perm:alert.ack']);

    // Pengguna aplikasi
    $routes->get('pengguna', 'Users::index', ['filter' => 'perm:user.manage']);
    $routes->get('pengguna/baru', 'Users::create', ['filter' => 'perm:user.manage']);
    $routes->post('pengguna/simpan', 'Users::store', ['filter' => 'perm:user.manage']);
    $routes->get('pengguna/(:num)/ubah', 'Users::edit/$1', ['filter' => 'perm:user.manage']);
    $routes->post('pengguna/(:num)/ubah', 'Users::update/$1', ['filter' => 'perm:user.manage']);
    $routes->post('pengguna/(:num)/hapus', 'Users::delete/$1', ['filter' => 'perm:user.manage']);

    // Audit log
    $routes->get('audit', 'Audit::index', ['filter' => 'perm:audit.view']);
    $routes->get('audit/(:num)', 'Audit::detail/$1', ['filter' => 'perm:audit.view']);
    $routes->get('audit/csv', 'Audit::csv', ['filter' => 'perm:audit.view']);

    // Tong sampah
    $routes->get('tong-sampah', 'Trash::index', ['filter' => 'perm:trash.view']);
    $routes->post('tong-sampah/pulihkan', 'Trash::restore', ['filter' => 'perm:trash.restore']);
    $routes->post('tong-sampah/hapus-permanen', 'Trash::purge', ['filter' => 'perm:trash.purge']);
    $routes->post('tong-sampah/kosongkan', 'Trash::empty', ['filter' => 'perm:trash.purge']);

    // Sistem (superadmin)
    $routes->get('sistem/backup', 'Backup::index', ['filter' => 'perm:backup.manage']);
    $routes->post('sistem/backup/buat', 'Backup::create', ['filter' => 'perm:backup.manage']);
    $routes->get('sistem/backup/unduh/(:segment)', 'Backup::download/$1', ['filter' => 'perm:backup.manage']);
    $routes->post('sistem/backup/pulihkan', 'Backup::restore', ['filter' => 'perm:backup.manage']);
    $routes->post('sistem/backup/hapus', 'Backup::delete', ['filter' => 'perm:backup.manage']);

    $routes->get('sistem/migrasi', 'Migrate::index', ['filter' => 'perm:migrate.manage']);
    $routes->post('sistem/migrasi/jalankan', 'Migrate::run', ['filter' => 'perm:migrate.manage']);

    $routes->get('sistem/pengaturan', 'Settings::index', ['filter' => 'perm:settings.manage']);
    $routes->post('sistem/pengaturan', 'Settings::save', ['filter' => 'perm:settings.manage']);
    $routes->post('sistem/pengaturan/tes-telegram', 'Settings::testTelegram', ['filter' => 'perm:settings.manage']);
    $routes->post('sistem/pengaturan/token-cron', 'Settings::regenCronToken', ['filter' => 'perm:settings.manage']);
});
