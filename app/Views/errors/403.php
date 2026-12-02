<!DOCTYPE html>
<html lang="id" data-bs-theme="light"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>403 · Akses ditolak</title>
<?= view('partials/pwa_head') ?>
<script src="<?= asset('js/theme-init.js') ?>"></script>
<link rel="stylesheet" href="<?= asset('vendor/bootstrap/bootstrap.min.css') ?>"><link rel="stylesheet" href="<?= asset('vendor/bootstrap-icons/bootstrap-icons.min.css') ?>"><link rel="stylesheet" href="<?= asset('css/app.css') ?>"></head>
<body class="auth-body"><div class="auth-card glass text-center">
<div class="display-3 text-accent"><i class="bi bi-shield-lock"></i></div>
<h1 class="h4 mt-2">Akses ditolak</h1>
<p class="text-secondary">Peran Anda tidak memiliki izin untuk membuka halaman ini. Percobaan ini dicatat di audit log.</p>
<a class="btn btn-primary" href="<?= base_url('dashboard') ?>">Kembali ke dashboard</a>
</div></body></html>
