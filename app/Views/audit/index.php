<?= $this->extend('layouts/main') ?>
<?= $this->section('title') ?>Audit Log<?= $this->endSection() ?>
<?= $this->section('actions') ?><a class="btn btn-sm btn-outline-secondary" href="<?= base_url('audit/csv') . '?' . http_build_query(array_filter($f, static fn ($x) => $x !== null && $x !== '')) ?>"><i class="bi bi-filetype-csv me-1"></i><span class="d-none d-sm-inline">Ekspor CSV</span></a><?= $this->endSection() ?>
<?= $this->section('content') ?>
<div class="card">
    <div class="card-header"><form class="row g-2 w-100" method="get">
        <div class="col-md-3"><input class="form-control form-control-sm" name="q" value="<?= esc($f['q']) ?>" placeholder="Cari deskripsi / target / IP…"></div>
        <div class="col-6 col-md-2"><input class="form-control form-control-sm" name="user" value="<?= esc($f['user']) ?>" placeholder="Username"></div>
        <div class="col-6 col-md-2"><select class="form-select form-select-sm" name="module"><option value="">Semua modul</option><?php foreach ($modules as $m): ?><option <?= $f['module'] === $m ? 'selected' : '' ?>><?= esc($m) ?></option><?php endforeach; ?></select></div>
        <div class="col-6 col-md-2"><select class="form-select form-select-sm" name="action"><option value="">Semua aksi</option><?php foreach ($actions as $a): ?><option <?= $f['action'] === $a ? 'selected' : '' ?>><?= esc($a) ?></option><?php endforeach; ?></select></div>
        <div class="col-6 col-md-1"><input class="form-control form-control-sm" type="date" name="from" value="<?= esc($f['from']) ?>" title="Dari"></div>
        <div class="col-6 col-md-1"><input class="form-control form-control-sm" type="date" name="to" value="<?= esc($f['to']) ?>" title="Sampai"></div>
        <div class="col-6 col-md-1 d-flex gap-1"><button class="btn btn-sm btn-primary flex-grow-1"><i class="bi bi-search"></i></button><a class="btn btn-sm btn-outline-secondary" href="<?= base_url('audit') ?>"><i class="bi bi-x-lg"></i></a></div>
        <div class="col-12"><small class="text-secondary"><?= number_format($total, 0, ',', '.') ?> catatan</small></div>
    </form></div>
    <div class="table-responsive"><table class="table table-sm table-hover">
        <thead><tr><th>Waktu</th><th>User</th><th>Aksi</th><th>Modul</th><th>Deskripsi</th><th>IP</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): $bad = str_contains($r['action'], 'gagal') || str_contains($r['action'], 'ditolak') || str_contains($r['action'], 'diblokir'); ?>
            <tr>
                <td class="text-nowrap small"><?= esc(fmt_dt($r['created_at'], 'd/m/Y H:i:s')) ?></td>
                <td><span class="fw-semibold"><?= esc($r['username'] ?: 'sistem') ?></span><div class="small text-secondary"><?= esc($r['role'] ? role_label($r['role']) : '') ?></div></td>
                <td><span class="badge badge-soft-<?= $bad ? 'danger' : 'info' ?>"><?= esc($r['action']) ?></span></td>
                <td class="small"><?= esc($r['module']) ?></td>
                <td class="cell-wrap small"><?= esc($r['description']) ?></td>
                <td class="mono"><?= esc($r['ip']) ?></td>
                <td class="text-end"><?php if ($r['old_values'] || $r['new_values']): ?><button class="btn btn-sm btn-outline-secondary" data-audit="<?= (int) $r['id'] ?>" title="Lihat perubahan"><i class="bi bi-diff"></i></button><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (! $rows): ?><tr><td colspan="7" class="empty"><i class="bi bi-shield-check"></i>Belum ada catatan.</td></tr><?php endif; ?>
        </tbody></table></div>
    <?= view('partials/pagebar', ['pager' => $pager, 'total' => $total, 'page' => $page, 'perPage' => $perPage]) ?>
</div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script nonce="<?= csp_nonce() ?>">
document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-audit]'); if (!b) return;
    App.get('<?= base_url('audit') ?>/' + b.dataset.audit).then(function (d) {
        if (!d.ok) return;
        var r = d.row, keys = {}; [r.old_values, r.new_values].forEach(function (o) { if (o) Object.keys(o).forEach(function (k) { keys[k] = 1; }); });
        var fmt = function (v) { return v === undefined ? '<span class="text-secondary">–</span>' : '<span class="mono">' + App.esc(typeof v === 'object' ? JSON.stringify(v) : v) + '</span>'; };
        var rows = Object.keys(keys).map(function (k) { return '<tr><td class="fw-semibold">' + App.esc(k) + '</td><td class="text-danger">' + fmt((r.old_values || {})[k]) + '</td><td class="text-success">' + fmt((r.new_values || {})[k]) + '</td></tr>'; }).join('');
        Swal.fire({ title: 'Detail perubahan', width: 720, html: '<div class="text-start small mb-2">' + App.esc(r.description) + '<br><span class="text-secondary">' + App.esc(r.user_agent || '') + '</span></div><div class="table-responsive text-start"><table class="table table-sm"><thead><tr><th>Field</th><th>Sebelum</th><th>Sesudah</th></tr></thead><tbody>' + rows + '</tbody></table></div>', confirmButtonText: 'Tutup' });
    });
});
</script>
<?= $this->endSection() ?>
