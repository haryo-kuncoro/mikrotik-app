<?php $edit = $group !== null; $v = static fn ($k, $d = '') => old($k) ?? ($group[$k] ?? $d); ?>
<?= $this->extend('layouts/main') ?>
<?= $this->section('title') ?><?= $edit ? 'Ubah grup' : 'Buat grup' ?><?= $this->endSection() ?>
<?= $this->section('content') ?>
<form class="card mx-auto" style="max-width:640px" method="post" action="<?= base_url($edit ? 'grup/' . $group['id'] . '/ubah' : 'grup/simpan') ?>" autocomplete="off">
    <?= csrf_field() ?>
    <div class="card-body"><div class="row g-3">
        <div class="col-12"><label class="form-label">Nama grup *</label><input class="form-control" name="nama" value="<?= esc($v('nama')) ?>" maxlength="100" placeholder="mis. Grup Akademik" required></div>
        <div class="col-12"><label class="form-label">Deskripsi</label><input class="form-control" name="deskripsi" value="<?= esc($v('deskripsi')) ?>" maxlength="255"></div>
    </div></div>
    <div class="card-footer d-flex gap-2 justify-content-end"><a class="btn btn-outline-secondary" href="<?= base_url($edit ? 'grup/' . $group['id'] : 'grup') ?>">Batal</a><button class="btn btn-primary" type="submit"><i class="bi bi-save me-1"></i>Simpan</button></div>
</form>
<?= $this->endSection() ?>
