<?php $edit = $user !== null; $v = static fn ($k, $d = '') => old($k) ?? ($user[$k] ?? $d); $self = $edit && (int) $user['id'] === (int) session()->get('user_id'); ?>
<?= $this->extend('layouts/main') ?>
<?= $this->section('title') ?><?= $edit ? 'Ubah pengguna' : 'Tambah pengguna' ?><?= $this->endSection() ?>
<?= $this->section('content') ?>
<form class="card mx-auto" style="max-width:720px" method="post" action="<?= base_url($edit ? 'pengguna/' . $user['id'] . '/ubah' : 'pengguna/simpan') ?>" autocomplete="off">
    <?= csrf_field() ?>
    <div class="card-body"><div class="row g-3">
        <div class="col-md-6"><label class="form-label">Nama lengkap *</label><input class="form-control" name="nama" value="<?= esc($v('nama')) ?>" maxlength="100" required></div>
        <div class="col-md-6"><label class="form-label">Username *</label><input class="form-control mono" name="username" value="<?= esc($v('username')) ?>" maxlength="50" <?= $edit ? 'disabled' : 'required' ?>></div>
        <div class="col-md-6"><label class="form-label">Email</label><input class="form-control" type="email" name="email" value="<?= esc($v('email')) ?>" maxlength="150"></div>
        <div class="col-md-6"><label class="form-label">Role *</label>
            <select class="form-select" name="role" <?= $self ? 'disabled' : '' ?>><?php foreach ($roles as $r): ?><option value="<?= $r ?>" <?= $v('role', 'operator') === $r ? 'selected' : '' ?>><?= esc(role_label($r)) ?></option><?php endforeach; ?></select>
            <?php if ($self): ?><input type="hidden" name="role" value="<?= esc($user['role']) ?>"><div class="form-text">Role akun sendiri tidak dapat diubah.</div><?php endif; ?></div>
        <div class="col-md-6"><label class="form-label"><?= $edit ? 'Reset password (opsional)' : 'Password *' ?></label><input class="form-control" type="password" name="password" minlength="8" maxlength="72" autocomplete="new-password" <?= $edit ? '' : 'required' ?>><div class="form-text">Min. 8 karakter, huruf + angka. Pengguna wajib menggantinya saat login berikutnya.</div></div>
        <div class="col-md-6 d-flex align-items-center"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="act" name="is_active" value="1" <?= (! $edit || $v('is_active')) ? 'checked' : '' ?> <?= $self ? 'disabled' : '' ?>><label class="form-check-label" for="act">Akun aktif</label></div></div>
    </div></div>
    <div class="card-footer d-flex gap-2 justify-content-end"><a class="btn btn-outline-secondary" href="<?= base_url('pengguna') ?>">Batal</a><button class="btn btn-primary" type="submit"><i class="bi bi-save me-1"></i>Simpan</button></div>
</form>
<?= $this->endSection() ?>
