<?= $this->extend('layouts/main') ?>
<?= $this->section('title') ?><?= $forced ? 'Ganti password' : 'Profil & Password' ?><?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php if ($forced): ?><div class="alert alert-warning"><i class="bi bi-shield-exclamation me-1"></i> Demi keamanan, Anda wajib mengganti password sebelum melanjutkan.</div><?php endif; ?>
<div class="row g-3">
    <?php if (! $forced): ?>
    <div class="col-lg-6"><form class="card h-100" method="post" action="<?= base_url('profil') ?>"><?= csrf_field() ?>
        <div class="card-header"><i class="bi bi-person text-accent"></i> Profil</div>
        <div class="card-body"><div class="row g-3">
            <div class="col-12"><label class="form-label">Username</label><input class="form-control mono" value="<?= esc($user['username']) ?>" disabled></div>
            <div class="col-12"><label class="form-label">Nama lengkap</label><input class="form-control" name="nama" value="<?= esc(old('nama') ?? $user['nama']) ?>" maxlength="100" required></div>
            <div class="col-12"><label class="form-label">Email</label><input class="form-control" type="email" name="email" value="<?= esc(old('email') ?? $user['email']) ?>" maxlength="150"></div>
            <div class="col-12 small text-secondary">Role: <strong><?= esc(role_label($user['role'])) ?></strong> · Login terakhir: <?= esc(fmt_dt($user['last_login'], 'd M Y H:i')) ?></div>
        </div></div>
        <div class="card-footer text-end"><button class="btn btn-primary"><i class="bi bi-save me-1"></i>Simpan profil</button></div>
    </form></div>
    <?php endif; ?>
    <div class="col-lg-6"><form class="card h-100" method="post" action="<?= base_url('profil/password') ?>" autocomplete="off"><?= csrf_field() ?>
        <div class="card-header"><i class="bi bi-key text-accent"></i> Ganti password</div>
        <div class="card-body"><div class="row g-3">
            <div class="col-12"><label class="form-label">Password saat ini</label><input class="form-control" type="password" name="current_password" required autocomplete="current-password"></div>
            <div class="col-12"><label class="form-label">Password baru</label><input class="form-control" type="password" name="new_password" minlength="8" maxlength="72" required autocomplete="new-password"><div class="form-text">Min. 8 karakter, mengandung huruf dan angka.</div></div>
            <div class="col-12"><label class="form-label">Ulangi password baru</label><input class="form-control" type="password" name="confirm_password" required autocomplete="new-password"></div>
        </div></div>
        <div class="card-footer text-end"><button class="btn btn-accent"><i class="bi bi-shield-lock me-1"></i>Ganti password</button></div>
    </form></div>
</div>
<?= $this->endSection() ?>
