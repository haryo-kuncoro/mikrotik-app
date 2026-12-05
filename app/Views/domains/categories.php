<?= $this->extend('layouts/main') ?>
<?= $this->section('title') ?>Kategori Situs<?= $this->endSection() ?>
<?= $this->section('actions') ?><a class="btn btn-sm btn-outline-secondary" href="<?= site_url('situs') ?>"><i class="bi bi-arrow-left me-1"></i>Kembali</a><?= $this->endSection() ?>
<?= $this->section('content') ?>
<div class="row g-3">
<div class="col-lg-4"><form class="card" method="post" action="<?= site_url('situs/kategori') ?>"><?= csrf_field() ?>
    <div class="card-header">Tambah / ubah aturan</div>
    <div class="card-body vstack gap-2">
        <div><label class="form-label">Domain</label><input class="form-control" name="pattern" placeholder="mis. youtube.com" required maxlength="190"></div>
        <div><label class="form-label">Kategori</label><input class="form-control" name="category" list="catList" placeholder="mis. Video &amp; Streaming" required maxlength="60"><datalist id="catList"><?php foreach ($cats as $c): ?><option value="<?= esc($c) ?>"><?php endforeach; ?></datalist></div>
        <div class="form-text">Domain yang sudah ada akan diperbarui kategorinya. Subdomain ikut kategori domain induk.</div>
    </div>
    <div class="card-footer text-end"><button class="btn btn-primary btn-sm"><i class="bi bi-save me-1"></i>Simpan</button></div>
</form></div>
<div class="col-lg-8"><div class="card">
    <div class="card-header"><form class="d-flex gap-2" method="get"><input class="form-control form-control-sm" name="q" value="<?= esc($q) ?>" placeholder="Cari domain / kategori"><button class="btn btn-sm btn-outline-secondary"><i class="bi bi-search"></i></button></form></div>
    <div class="table-responsive"><table class="table table-hover mb-0"><thead><tr><th>Domain</th><th>Kategori</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $x): ?><tr><td><?= esc($x['pattern']) ?></td><td><span class="badge badge-soft-info"><?= esc($x['category']) ?></span></td>
        <td class="text-end"><form class="d-inline" method="post" action="<?= base_url('situs/kategori/' . $x['id'] . '/hapus') ?>" data-confirm="Aturan '<?= esc($x['pattern'], 'attr') ?>' dihapus." data-confirm-title="Hapus aturan?" data-confirm-ok="Ya, hapus" data-danger><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash3"></i></button></form></td></tr>
    <?php endforeach; ?>
    <?php if (! $rows): ?><tr><td colspan="3" class="empty"><i class="bi bi-tags"></i>Tidak ada aturan.</td></tr><?php endif; ?>
    </tbody></table></div>
    <?= view('partials/pagebar', ['pager' => $pager, 'total' => $total, 'page' => $page, 'perPage' => $per]) ?>
</div></div>
</div>
<?= $this->endSection() ?>
