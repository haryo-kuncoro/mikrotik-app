<?= $this->extend('layouts/main') ?>
<?= $this->section('title') ?>Backup Database<?= $this->endSection() ?>
<?= $this->section('actions') ?>
<form method="post" action="<?= base_url('sistem/backup/buat') ?>" class="d-inline" data-confirm="Buat backup database sekarang?" data-confirm-title="Buat backup" data-confirm-ok="Ya, buat" data-confirm-icon="question"><?= csrf_field() ?><button class="btn btn-sm btn-accent"><i class="bi bi-database-add me-1"></i>Buat backup</button></form>
<?= $this->endSection() ?>
<?= $this->section('content') ?>
<div class="alert alert-info glass-soft"><i class="bi bi-info-circle me-1"></i> Backup otomatis harian: <strong><?= $auto ? 'aktif' : 'nonaktif' ?></strong> (simpan <?= (int) $keep ?> terakhir) · Terakhir: <?= esc($last ? fmt_dt($last, 'd M Y H:i') : 'belum ada') ?>. File disimpan di folder <code>writable/backups</code> dan tidak bisa diakses lewat URL — hanya bisa diunduh lewat halaman ini.</div>
<div class="card">
    <div class="table-responsive"><table class="table table-hover">
        <thead><tr><th>File</th><th>Jenis</th><th>Ukuran</th><th>Dibuat</th><th class="text-end">Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($files as $f): ?>
            <tr>
                <td class="mono"><?= esc($f['name']) ?></td>
                <td><span class="badge badge-soft-<?= $f['type'] === 'manual' ? 'info' : ($f['type'] === 'auto' ? 'success' : 'warning') ?>"><?= esc($f['type']) ?></span></td>
                <td><?= esc(fmt_bytes($f['size'])) ?></td>
                <td class="small"><?= esc(date('d M Y H:i', $f['time'])) ?></td>
                <td class="text-end text-nowrap">
                    <a class="btn btn-sm btn-outline-secondary" href="<?= base_url('sistem/backup/unduh/' . $f['name']) ?>" title="Unduh"><i class="bi bi-download"></i></a>
                    <form class="d-inline" method="post" action="<?= base_url('sistem/backup/pulihkan') ?>" data-confirm="Database akan DITIMPA dengan isi backup ini. Sistem otomatis membuat backup pengaman terlebih dahulu." data-confirm-title="Restore database?" data-confirm-ok="Ya, restore" data-danger data-ask-password><?= csrf_field() ?><input type="hidden" name="name" value="<?= esc($f['name'], 'attr') ?>"><button class="btn btn-sm btn-outline-primary" title="Restore"><i class="bi bi-arrow-counterclockwise me-1"></i>Restore</button></form>
                    <form class="d-inline" method="post" action="<?= base_url('sistem/backup/hapus') ?>" data-confirm="Hapus file backup ini?" data-confirm-title="Hapus backup" data-confirm-ok="Ya, hapus" data-danger><?= csrf_field() ?><input type="hidden" name="name" value="<?= esc($f['name'], 'attr') ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash3"></i></button></form>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (! $files): ?><tr><td colspan="5" class="empty"><i class="bi bi-database"></i>Belum ada backup.</td></tr><?php endif; ?>
        </tbody></table></div>
</div>
<?= $this->endSection() ?>
