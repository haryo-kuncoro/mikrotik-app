<?php
$role   = session()->get('role');
$pendingMig = ($role === 'superadmin') ? \App\Libraries\MigrationService::pendingCount() : 0;
$alertN = open_alert_count();
$menu = static function (string $href, string $icon, string $label, array $active, ?string $perm = null, ?int $badge = null) {
    if ($perm !== null && ! can($perm)) {
        return '';
    }
    $cls = nav_active(...$active);
    $b   = $badge ? '<span class="badge rounded-pill bg-accent ms-auto">' . (int) $badge . '</span>' : '';

    return '<a class="side-link ' . $cls . '" href="' . base_url($href) . '"><i class="bi bi-' . $icon . '"></i><span>' . esc($label) . '</span>' . $b . '</a>';
};
?>
<!DOCTYPE html>
<html lang="id" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-name" content="<?= csrf_token() ?>">
    <meta name="csrf-hash" content="<?= csrf_hash() ?>">
    <meta name="robots" content="noindex,nofollow">
    <title><?= $this->renderSection('title') ?> · <?= esc(app_name()) ?></title>
    <?= view('partials/pwa_head') ?>
    <script src="<?= asset('js/theme-init.js') ?>"></script>
    <link rel="stylesheet" href="<?= asset('vendor/bootstrap/bootstrap.min.css') ?>">
    <link rel="stylesheet" href="<?= asset('vendor/bootstrap-icons/bootstrap-icons.min.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/app.css') ?>">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar" id="sidebar">
        <a class="brand" href="<?= base_url('dashboard') ?>">
            <span class="brand-mark"><i class="bi bi-router-fill"></i></span>
            <span class="brand-text"><?= esc(app_name()) ?></span>
        </a>
        <nav class="side-nav">
            <div class="side-label">Monitoring</div>
            <?= $menu('dashboard', 'speedometer2', 'Dashboard', ['dashboard'], 'dashboard.view') ?>
            <?= $menu('router', 'hdd-network', 'Router MikroTik', ['router'], 'router.view') ?>
            <?= $menu('grup', 'collection', 'Grup Perangkat', ['grup'], 'group.view') ?>
            <?= $menu('situs', 'globe2', 'Aktivitas Situs', ['situs'], 'domain.view') ?>
            <?= $menu('laporan', 'bar-chart-line', 'Laporan Trafik', ['laporan'], 'report.view') ?>
            <?= $menu('log', 'journal-text', 'Log Router', ['log'], 'log.view') ?>
            <?= $menu('peringatan', 'bell', 'Peringatan', ['peringatan'], 'alert.view', $alertN) ?>

            <?php if (can('user.manage') || can('audit.view') || can('trash.view')): ?>
            <div class="side-label">Administrasi</div>
            <?= $menu('pengguna', 'people', 'Pengguna', ['pengguna'], 'user.manage') ?>
            <?= $menu('audit', 'shield-check', 'Audit Log', ['audit'], 'audit.view') ?>
            <?= $menu('tong-sampah', 'trash3', 'Tong Sampah', ['tong-sampah'], 'trash.view') ?>
            <?php endif; ?>

            <?php if (can('backup.manage') || can('settings.manage')): ?>
            <div class="side-label">Sistem</div>
            <?= $menu('sistem/backup', 'database-down', 'Backup Database', ['sistem/backup'], 'backup.manage') ?>
            <?= $menu('sistem/migrasi', 'database-up', 'Migrasi Database', ['sistem/migrasi'], 'migrate.manage', $pendingMig ?: null) ?>
            <?= $menu('sistem/pengaturan', 'gear', 'Pengaturan', ['sistem/pengaturan'], 'settings.manage') ?>
            <?php endif; ?>
        </nav>
        <div class="side-foot">
            <i class="bi bi-person-circle"></i>
            <div class="lh-sm">
                <div class="fw-semibold text-truncate"><?= esc(session()->get('nama')) ?></div>
                <small class="opacity-75"><?= esc(role_label($role)) ?></small>
            </div>
        </div>
    </aside>
    <div class="side-backdrop" id="sideBackdrop"></div>

    <div class="main">
        <header class="topbar glass">
            <button class="btn btn-icon d-lg-none" id="sideToggle" type="button" aria-label="Menu"><i class="bi bi-list fs-4"></i></button>
            <h1 class="page-title"><?= $this->renderSection('title') ?></h1>
            <div class="ms-auto d-flex align-items-center gap-1">
                <?= $this->renderSection('actions') ?>
                <?php if (can('alert.view')): ?>
                <a class="btn btn-icon position-relative" href="<?= base_url('peringatan?status=open') ?>" title="Peringatan terbuka">
                    <i class="bi bi-bell"></i>
                    <?php if ($alertN > 0): ?><span class="dot-badge"><?= $alertN > 99 ? '99+' : $alertN ?></span><?php endif; ?>
                </a>
                <?php endif; ?>
                <button class="btn btn-icon d-none" id="btnInstall" type="button" title="Pasang aplikasi" aria-label="Pasang aplikasi"><i class="bi bi-download"></i></button>
                <button class="btn btn-icon" id="themeToggle" type="button" title="Mode gelap / terang" aria-label="Ganti tema"><i class="bi bi-moon-stars"></i></button>
                <div class="dropdown">
                    <button class="btn btn-icon" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Akun"><i class="bi bi-person-circle fs-5"></i></button>
                    <ul class="dropdown-menu dropdown-menu-end shadow">
                        <li><h6 class="dropdown-header"><?= esc(session()->get('username')) ?> · <?= esc(role_label($role)) ?></h6></li>
                        <li><a class="dropdown-item" href="<?= base_url('profil') ?>"><i class="bi bi-person me-2"></i>Profil &amp; Password</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <form action="<?= base_url('logout') ?>" method="post" data-confirm="Keluar dari aplikasi?" data-confirm-ok="Ya, keluar" data-confirm-icon="question">
                                <?= csrf_field() ?>
                                <button class="dropdown-item text-danger" type="submit"><i class="bi bi-box-arrow-right me-2"></i>Keluar</button>
                            </form>
                        </li>
                    </ul>
                </div>
            </div>
        </header>

        <main class="content">
            <?php if ($pendingMig > 0): ?>
            <div class="alert alert-warning d-flex align-items-center gap-2 glass-soft">
                <i class="bi bi-exclamation-triangle-fill"></i>
                <div class="flex-grow-1"><strong><?= (int) $pendingMig ?> migrasi database tertunda.</strong> Pengguna non-superadmin sementara tidak dapat mengakses aplikasi.</div>
                <a class="btn btn-sm btn-primary" href="<?= base_url('sistem/migrasi') ?>">Jalankan migrasi</a>
            </div>
            <?php endif; ?>
            <?= $this->renderSection('content') ?>
        </main>
        <footer class="foot">&copy; <?= date('Y') ?> <?= esc(app_name()) ?> · Dibangun dengan CodeIgniter 4</footer>
    </div>
</div>

<?php $flash = session()->getFlashdata('alert'); $fe = session()->getFlashdata('error'); $fs = session()->getFlashdata('success'); ?>
<div id="flash-data" hidden
     data-type="<?= esc($flash['type'] ?? ($fe ? 'error' : ($fs ? 'success' : ''))) ?>"
     data-msg="<?= esc($flash['msg'] ?? ($fe ?: ($fs ?: ''))) ?>"></div>

<script src="<?= asset('vendor/bootstrap/bootstrap.bundle.min.js') ?>"></script>
<script src="<?= asset('vendor/sweetalert2/sweetalert2.all.min.js') ?>"></script>
<script src="<?= asset('js/app.js') ?>"></script>
<?= $this->renderSection('scripts') ?>
</body>
</html>
