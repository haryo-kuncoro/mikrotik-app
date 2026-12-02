<!DOCTYPE html>
<html lang="id" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-name" content="<?= csrf_token() ?>">
    <meta name="csrf-hash" content="<?= csrf_hash() ?>">
    <meta name="robots" content="noindex,nofollow">
    <title>Masuk · <?= esc($appName) ?></title>
    <?= view('partials/pwa_head') ?>
    <script src="<?= asset('js/theme-init.js') ?>"></script>
    <link rel="stylesheet" href="<?= asset('vendor/bootstrap/bootstrap.min.css') ?>">
    <link rel="stylesheet" href="<?= asset('vendor/bootstrap-icons/bootstrap-icons.min.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/app.css') ?>">
</head>
<body class="auth-body">
<div class="auth-card glass">
    <div class="d-flex justify-content-end gap-1"><button class="btn btn-icon d-none" id="btnInstall" type="button" title="Pasang aplikasi" aria-label="Pasang aplikasi"><i class="bi bi-download"></i></button><button class="btn btn-icon theme-toggle" type="button" aria-label="Ganti tema"><i class="bi bi-moon-stars"></i></button></div>
    <div class="text-center mb-3">
        <div class="auth-logo"><i class="bi bi-router-fill"></i></div>
        <h1 class="h4 fw-bold mb-1"><?= esc($appName) ?></h1>
        <p class="text-secondary mb-0">Masuk untuk memantau jaringan MikroTik</p>
    </div>

    <form id="loginForm" action="<?= base_url('login') ?>" method="post" autocomplete="off">
        <?= csrf_field() ?>
        <div class="hp-field" aria-hidden="true"><label>Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
        <input type="hidden" name="captcha_proof" id="captchaProof">

        <div class="mb-3">
            <label class="form-label" for="username">Username</label>
            <div class="input-group">
                <span class="input-group-text"><i class="bi bi-person"></i></span>
                <input class="form-control" id="username" name="username" maxlength="50" required autofocus autocomplete="username" value="<?= esc(old('username')) ?>">
            </div>
        </div>
        <div class="mb-3">
            <label class="form-label" for="password">Password</label>
            <div class="input-group">
                <span class="input-group-text"><i class="bi bi-lock"></i></span>
                <input class="form-control" id="password" type="password" name="password" maxlength="72" required autocomplete="current-password">
                <button class="btn btn-outline-secondary" type="button" id="togglePw" aria-label="Tampilkan password"><i class="bi bi-eye"></i></button>
            </div>
        </div>

        <div class="mb-3">
            <?php if ($captchaMode === 'turnstile'): ?>
                <div class="cf-turnstile" data-sitekey="<?= esc($siteKey) ?>"></div>
                <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
            <?php else: ?>
                <div class="robot-box" id="robotBox">
                    <input class="form-check-input" type="checkbox" id="robotCheck">
                    <span class="spin"></span>
                    <label for="robotCheck" class="mb-0 flex-grow-1" style="cursor:pointer">Saya bukan robot</label>
                    <i class="bi bi-shield-check text-accent fs-5"></i>
                </div>
            <?php endif; ?>
        </div>

        <button class="btn btn-accent w-100 py-2 fw-semibold" type="submit" id="loginBtn"><i class="bi bi-box-arrow-in-right me-1"></i> Masuk</button>
    </form>
</div>

<?php $fl = session()->getFlashdata('alert'); $fe = session()->getFlashdata('error'); $fs = session()->getFlashdata('success'); ?>
<div id="flash-data" hidden data-type="<?= esc($fl['type'] ?? ($fe ? 'error' : ($fs ? 'success' : ''))) ?>"
     data-msg="<?= esc($fl['msg'] ?? ($fe ?: ($fs ?: ''))) ?>"></div>
<script src="<?= asset('vendor/sweetalert2/sweetalert2.all.min.js') ?>"></script>
<script src="<?= asset('js/app.js') ?>"></script>
<script nonce="<?= csp_nonce() ?>">
(function () {
    var pw = document.getElementById('password');
    document.getElementById('togglePw').addEventListener('click', function () {
        var show = pw.type === 'password'; pw.type = show ? 'text' : 'password';
        this.firstElementChild.className = 'bi bi-' + (show ? 'eye-slash' : 'eye');
    });
    var form = document.getElementById('loginForm'), box = document.getElementById('robotBox');
    if (!box) return;
    var chk = document.getElementById('robotCheck'), proof = document.getElementById('captchaProof'), moves = 0;
    ['mousemove', 'keydown', 'touchstart', 'pointerdown'].forEach(function (ev) {
        document.addEventListener(ev, function () { moves++; }, { passive: true });
    });
    chk.addEventListener('change', function () {
        if (!chk.checked) { proof.value = ''; box.classList.remove('ok'); return; }
        box.classList.add('busy');
        // Jeda minimal agar bot yang mengisi form seketika ditolak server (min. 2 detik sejak halaman dibuka)
        var wait = 900;
        setTimeout(function () {
            App.post('<?= base_url('captcha/verify') ?>', { interactions: moves }).then(function (r) {
                box.classList.remove('busy');
                if (r.ok) { proof.value = r.proof; box.classList.add('ok'); }
                else { chk.checked = false; Swal.fire({ icon: 'info', title: 'Verifikasi', text: r.error || 'Coba lagi.' }); }
            }).catch(function () { box.classList.remove('busy'); chk.checked = false; });
        }, wait);
    });
    form.addEventListener('submit', function (e) {
        if (!proof.value) { e.preventDefault(); Swal.fire({ icon: 'warning', title: 'Verifikasi diperlukan', text: 'Centang "Saya bukan robot" terlebih dahulu.' }); document.getElementById('loginBtn').disabled = false; }
    });
})();
</script>
</body>
</html>
