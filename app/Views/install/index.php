<!DOCTYPE html>
<html lang="id" data-bs-theme="light">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-name" content="<?= csrf_token() ?>"><meta name="csrf-hash" content="<?= csrf_hash() ?>">
    <meta name="robots" content="noindex,nofollow">
    <title>Instalasi · MikroTik Monitor</title>
    <?= view('partials/pwa_head') ?>
    <script src="<?= asset('js/theme-init.js') ?>"></script>
    <link rel="stylesheet" href="<?= asset('vendor/bootstrap/bootstrap.min.css') ?>">
    <link rel="stylesheet" href="<?= asset('vendor/bootstrap-icons/bootstrap-icons.min.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/app.css') ?>">
</head>
<body class="auth-body">
<div class="auth-card wide glass">
    <div class="text-center mb-3">
        <div class="auth-logo"><i class="bi bi-router-fill"></i></div>
        <h1 class="h4 fw-bold mb-1">Instalasi MikroTik Monitor</h1>
        <p class="text-secondary mb-0">Ikuti 3 langkah singkat. Halaman ini otomatis terkunci setelah selesai.</p>
    </div>

    <?php if ($e = session()->getFlashdata('error')): ?><div class="alert alert-danger"><?= esc($e) ?></div><?php endif; ?>
    <?php if ($s = session()->getFlashdata('success')): ?><div class="alert alert-success"><?= esc($s) ?></div><?php endif; ?>

    <h2 class="h6 fw-bold"><span class="step-no me-2">1</span>Persyaratan server</h2>
    <ul class="list-group mb-4">
        <?php foreach ($reqs as $label => $ok): ?>
            <li class="list-group-item d-flex justify-content-between bg-transparent">
                <span><?= esc($label) ?></span>
                <?= $ok ? '<i class="bi bi-check-circle-fill text-success"></i>' : '<i class="bi bi-x-circle-fill text-danger"></i>' ?>
            </li>
        <?php endforeach; ?>
    </ul>

    <?php if (! $allOk): ?>
        <div class="alert alert-warning">Perbaiki persyaratan bertanda merah, lalu muat ulang halaman.</div>
    <?php else: ?>
    <div class="alert alert-info">
        <i class="bi bi-key me-1"></i> <strong>Kode instalasi</strong> (pengaman agar orang lain tidak bisa menginstal): buka file
        <code><?= esc($tokenFile) ?></code> di server (lewat File Manager/FTP) dan salin isinya ke kolom "Kode instalasi" di bawah.
    </div>

    <form action="<?= base_url('install/db') ?>" method="post" class="mb-4" autocomplete="off">
        <?= csrf_field() ?>
        <h2 class="h6 fw-bold"><span class="step-no me-2">2</span>Koneksi database MySQL/MariaDB</h2>
        <div class="row g-2">
            <div class="col-md-6"><label class="form-label">Host</label><input class="form-control" name="db_host" value="<?= esc(old('db_host') ?: 'localhost') ?>" required></div>
            <div class="col-md-6"><label class="form-label">Port</label><input class="form-control" name="db_port" type="number" value="<?= esc(old('db_port') ?: '3306') ?>" required></div>
            <div class="col-md-4"><label class="form-label">Nama database</label><input class="form-control" name="db_name" value="<?= esc(old('db_name') ?: 'mikrotik_monitor') ?>" required></div>
            <div class="col-md-4"><label class="form-label">Username</label><input class="form-control" name="db_user" value="<?= esc(old('db_user') ?: 'root') ?>" required></div>
            <div class="col-md-4"><label class="form-label">Password</label><input class="form-control" name="db_pass" type="password" autocomplete="new-password"></div>
            <div class="col-12"><label class="form-label">Kode instalasi</label><input class="form-control mono" name="install_token" required placeholder="isi dari writable/install.token"></div>
        </div>
        <button class="btn btn-primary mt-3" type="submit"><i class="bi bi-plug me-1"></i> Tes &amp; simpan koneksi</button>
        <?= $dbReady ? '<span class="badge badge-soft-success ms-2">Database terhubung</span>' : '' ?>
    </form>

    <form action="<?= base_url('install/finish') ?>" method="post" autocomplete="off" <?= $dbReady ? '' : 'class="opacity-50" inert' ?>>
        <?= csrf_field() ?>
        <h2 class="h6 fw-bold"><span class="step-no me-2">3</span>Buat akun Super Admin &amp; selesaikan</h2>
        <div class="row g-2">
            <div class="col-md-6"><label class="form-label">Nama lengkap</label><input class="form-control" name="nama" value="<?= esc(old('nama')) ?>" required></div>
            <div class="col-md-6"><label class="form-label">Username</label><input class="form-control" name="username" value="<?= esc(old('username')) ?>" required></div>
            <div class="col-md-6"><label class="form-label">Email (opsional)</label><input class="form-control" name="email" type="email" value="<?= esc(old('email')) ?>"></div>
            <div class="col-md-6"><label class="form-label">Password (min. 8, huruf + angka)</label><input class="form-control" name="password" type="password" minlength="8" required autocomplete="new-password"></div>
            <div class="col-12"><label class="form-label">Kode instalasi</label><input class="form-control mono" name="install_token" required></div>
        </div>
        <button class="btn btn-accent mt-3" type="submit"><i class="bi bi-check2-circle me-1"></i> Jalankan migrasi &amp; selesai</button>
    </form>
    <?php endif; ?>
</div>
<script src="<?= asset('vendor/bootstrap/bootstrap.bundle.min.js') ?>"></script>
</body>
</html>
