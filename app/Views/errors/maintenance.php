<!DOCTYPE html>
<html lang="id" data-bs-theme="light"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Pembaruan sistem</title>
<?= view('partials/pwa_head') ?>
<script src="<?= asset('js/theme-init.js') ?>"></script>
<link rel="stylesheet" href="<?= asset('vendor/bootstrap/bootstrap.min.css') ?>"><link rel="stylesheet" href="<?= asset('vendor/bootstrap-icons/bootstrap-icons.min.css') ?>"><link rel="stylesheet" href="<?= asset('css/app.css') ?>"></head>
<body class="auth-body"><div class="auth-card glass text-center">
<div class="display-3 text-accent"><i class="bi bi-tools"></i></div>
<h1 class="h4 mt-2">Sedang ada pembaruan sistem</h1>
<p class="text-secondary">Database sedang menunggu pembaruan oleh superadmin. Silakan coba lagi beberapa saat lagi.</p>
<a class="btn btn-outline-secondary" href="<?= base_url('dashboard') ?>">Muat ulang</a>
</div></body></html>
