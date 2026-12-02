<?= $this->extend('layouts/main') ?>
<?= $this->section('title') ?>Migrasi Database<?= $this->endSection() ?>
<?= $this->section('content') ?>
<div class="row g-3">
<div class="col-lg-4">
    <div class="card"><div class="card-body text-center">
        <div class="display-5 <?= $st['pending'] > 0 ? 'text-accent' : 'text-success' ?>"><i class="bi bi-<?= $st['pending'] > 0 ? 'cloud-arrow-up' : 'check2-circle' ?>"></i></div>
        <h2 class="h5 mt-2"><?= $st['pending'] > 0 ? $st['pending'] . ' migrasi tertunda' : 'Database sudah terbaru' ?></h2>
        <p class="text-secondary small mb-3">Gunakan halaman ini setiap kali mengunggah versi baru aplikasi — tidak perlu perintah <code>php spark migrate</code>.</p>
        <?php if ($st['error']): ?><div class="alert alert-danger small text-start"><?= esc($st['error']) ?></div><?php endif; ?>
        <form method="post" action="<?= base_url('sistem/migrasi/jalankan') ?>" data-confirm="<?= $st['pending'] > 0 ? 'Jalankan ' . (int) $st['pending'] . ' migrasi sekarang?' : 'Tidak ada migrasi tertunda. Tetap jalankan pengecekan?' ?>" data-confirm-title="Jalankan migrasi" data-confirm-ok="Ya, jalankan" data-confirm-icon="question">
            <?= csrf_field() ?>
            <div class="form-check text-start mb-3"><input class="form-check-input" type="checkbox" id="bk" name="backup_first" value="1" checked><label class="form-check-label small" for="bk">Buat backup pengaman dulu (disarankan)</label></div>
            <button class="btn btn-accent w-100" <?= $st['pending'] < 1 ? '' : '' ?>><i class="bi bi-play-fill me-1"></i>Jalankan migrasi</button>
        </form>
    </div></div>
</div>
<div class="col-lg-8">
    <div class="card"><div class="card-header"><i class="bi bi-list-check text-accent"></i> Daftar migrasi</div>
    <div class="table-responsive"><table class="table table-sm table-hover">
        <thead><tr><th>Versi</th><th>Nama</th><th>Status</th><th>Batch</th><th>Dijalankan</th></tr></thead>
        <tbody>
        <?php foreach ($st['items'] as $m): ?>
            <tr><td class="mono"><?= esc($m['version']) ?></td><td><?= esc($m['name']) ?></td>
                <td><?= $m['applied'] ? '<span class="badge badge-soft-success">Selesai</span>' : '<span class="badge badge-soft-warning">Tertunda</span>' ?></td>
                <td><?= esc($m['batch'] ?? '-') ?></td><td class="small"><?= $m['time'] ? esc(date('d M Y H:i', $m['time'])) : '-' ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div></div>
</div>
</div>
<?= $this->endSection() ?>
