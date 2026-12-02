<?= $this->extend('layouts/main') ?>
<?= $this->section('title') ?>Log Router<?= $this->endSection() ?>
<?= $this->section('content') ?>
<div class="card">
    <div class="card-header"><form class="row g-2 w-100" method="get">
        <div class="col-md-3"><input class="form-control form-control-sm" name="q" value="<?= esc($f['q']) ?>" placeholder="Cari pesan / topik…"></div>
        <div class="col-6 col-md-2"><select class="form-select form-select-sm" name="router"><option value="">Semua router</option><?php foreach ($routers as $r): ?><option value="<?= (int) $r['id'] ?>" <?= (int) $f['router'] === (int) $r['id'] ? 'selected' : '' ?>><?= esc($r['nama']) ?></option><?php endforeach; ?></select></div>
        <div class="col-6 col-md-2"><select class="form-select form-select-sm" name="severity"><option value="">Semua level</option><?php foreach (['info', 'warning', 'error', 'critical'] as $s): ?><option <?= $f['severity'] === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select></div>
        <div class="col-6 col-md-2"><input class="form-control form-control-sm" type="date" name="from" value="<?= esc($f['from']) ?>"></div>
        <div class="col-6 col-md-2"><input class="form-control form-control-sm" type="date" name="to" value="<?= esc($f['to']) ?>"></div>
        <div class="col-12 col-md-1 d-flex align-items-center"><div class="form-check mb-0"><input class="form-check-input" type="checkbox" name="risky" value="1" id="risky" <?= $f['risky'] === '1' ? 'checked' : '' ?>><label class="form-check-label small" for="risky">Berisiko</label></div></div>
        <div class="col-12 d-flex gap-2"><button class="btn btn-sm btn-primary" type="submit"><i class="bi bi-search"></i> Filter</button><a class="btn btn-sm btn-outline-secondary" href="<?= base_url('log') ?>">Reset</a><small class="text-secondary ms-auto align-self-center"><?= number_format($total, 0, ',', '.') ?> log</small></div>
    </form></div>
    <div class="table-responsive"><table class="table table-sm table-hover">
        <thead><tr><th>Waktu</th><th>Router</th><th>Topik</th><th>Pesan</th><th>Level</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr class="<?= $r['is_risky'] ? 'table-warning' : '' ?>">
                <td class="text-nowrap small"><?= esc(fmt_dt($r['log_time'], 'd/m/Y H:i:s')) ?></td>
                <td class="small"><?= esc($r['router_nama'] ?? '-') ?></td>
                <td class="small"><?= esc($r['topics']) ?></td>
                <td class="cell-wrap"><?= $r['is_risky'] ? '<i class="bi bi-exclamation-triangle-fill text-warning me-1" title="Berisiko"></i>' : '' ?><?= esc($r['message']) ?></td>
                <td><?= severity_badge($r['severity']) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (! $rows): ?><tr><td colspan="5" class="empty"><i class="bi bi-journal"></i>Tidak ada log.</td></tr><?php endif; ?>
        </tbody></table></div>
    <?= view('partials/pagebar', ['pager' => $pager, 'total' => $total, 'page' => $page, 'perPage' => $perPage]) ?>
</div>
<?= $this->endSection() ?>
