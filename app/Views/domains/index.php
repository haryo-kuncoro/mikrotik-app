<?= $this->extend('layouts/main') ?>
<?= $this->section('title') ?>Aktivitas Situs<?= $this->endSection() ?>
<?= $this->section('actions') ?>
<a class="btn btn-sm btn-outline-secondary" href="<?= site_url('situs/csv') . '?' . http_build_query(['hari' => $days, 'router' => $rid, 'grup' => $gid]) ?>"><i class="bi bi-filetype-csv me-1"></i><span class="d-none d-sm-inline">Ekspor CSV</span></a>
<?php if ($canManage): ?><a class="btn btn-sm btn-outline-secondary" href="<?= site_url('situs/kategori') ?>"><i class="bi bi-tags me-1"></i><span class="d-none d-sm-inline">Kategori</span></a><?php endif; ?>
<?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php
$t = $r['totals'];
$base = ['hari' => $days, 'router' => $rid, 'grup' => $gid, 'dev' => $dev, 'q' => $q];
$url = static fn (array $o) => site_url('situs') . '?' . http_build_query(array_filter(array_merge($base, $o), static fn ($v) => $v !== '' && $v !== 0 && $v !== null));
?>
<?php if (! $enabled): ?><div class="alert alert-warning small"><i class="bi bi-exclamation-triangle me-1"></i>Deteksi situs belum aktif. Aktifkan <strong>Terima Traffic Flow</strong> dan <strong>Deteksi domain/situs</strong> di Pengaturan, lalu jalankan <code>php spark mikrotik:flow</code>. Router juga harus menjadi DNS server klien (lihat PANDUAN).</div><?php endif; ?>

<?php $bad = array_filter($diag, static fn ($x) => $x['ok'] === false); if ($t['all'] <= 0 || $bad): ?>
<div class="card mb-3"><div class="card-header"><i class="bi bi-clipboard2-pulse me-1"></i>Diagnostik deteksi situs</div>
<ul class="list-group list-group-flush"><?php foreach ($diag as $x): ?>
<li class="list-group-item small d-flex gap-2"><i class="bi <?= $x['ok'] ? 'bi-check-circle-fill text-success' : 'bi-x-circle-fill text-danger' ?>"></i><div><strong><?= esc($x['label']) ?></strong> — <?= esc($x['info']) ?></div></li>
<?php endforeach; ?></ul></div>
<?php endif; ?>
<div class="card mb-3"><div class="card-body">
<form class="row g-2 align-items-end" method="get">
    <div class="col-6 col-md-2"><label class="form-label">Periode</label><select class="form-select" name="hari"><?php foreach ([1 => 'Hari ini', 7 => '7 hari', 30 => '30 hari', 90 => '90 hari'] as $d => $lb): ?><option value="<?= $d ?>" <?= $days === $d ? 'selected' : '' ?>><?= $lb ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-3"><label class="form-label">Router</label><select class="form-select" name="router"><option value="0">Semua router</option><?php foreach ($routers as $x): ?><option value="<?= (int) $x['id'] ?>" <?= $rid === (int) $x['id'] ? 'selected' : '' ?>><?= esc($x['nama']) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-3"><label class="form-label">Grup perangkat</label><select class="form-select" name="grup"><option value="0">Semua</option><?php foreach ($groups as $x): ?><option value="<?= (int) $x['id'] ?>" <?= $gid === (int) $x['id'] ? 'selected' : '' ?>><?= esc($x['nama']) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-3"><label class="form-label">Cari domain / kategori</label><input class="form-control" name="q" value="<?= esc($q) ?>" placeholder="mis. youtube, Game"></div>
    <?php if ($dev !== ''): ?><input type="hidden" name="dev" value="<?= esc($dev) ?>"><?php endif; ?>
    <div class="col-12 col-md-1 d-grid"><button class="btn btn-primary"><i class="bi bi-search"></i></button></div>
</form>
<?php if ($dev !== ''): ?><div class="mt-2 small">Difilter ke perangkat <span class="mono"><?= esc($dev) ?></span> · <a href="<?= $url(['dev' => '']) ?>">hapus filter perangkat</a></div><?php endif; ?>
</div></div>

<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3"><div class="card stat"><div class="stat-icon navy"><i class="bi bi-globe2"></i></div><div><div class="stat-label">Domain terdeteksi</div><div class="stat-value"><?= number_format(count(array_filter($r['domains'], static fn ($d) => $d['domain'][0] !== '('))) ?></div></div></div></div>
    <div class="col-6 col-lg-3"><div class="card stat"><div class="stat-icon orange"><i class="bi bi-hdd"></i></div><div><div class="stat-label">Total trafik</div><div class="stat-value"><?= esc(fmt_bytes($t['all'])) ?></div></div></div></div>
    <div class="col-6 col-lg-3"><div class="card stat"><div class="stat-icon navy"><i class="bi bi-arrow-down-circle"></i></div><div><div class="stat-label">Download</div><div class="stat-value"><?= esc(fmt_bytes($t['down'])) ?></div></div></div></div>
    <div class="col-6 col-lg-3"><div class="card stat"><div class="stat-icon orange"><i class="bi bi-bullseye"></i></div><div><div class="stat-label">Cakupan nama domain</div><div class="stat-value"><?= $r['coverage'] === null ? '–' : esc($r['coverage']) . '%' ?></div></div></div></div>
</div>
<?php if ($r['coverage'] !== null && $r['coverage'] < 60): ?><div class="alert alert-info small"><i class="bi bi-info-circle me-1"></i>Hanya <?= esc($r['coverage']) ?>% trafik yang berhasil dipetakan ke nama domain. Pastikan klien memakai router sebagai DNS server (bukan 8.8.8.8 / DoH), lalu tunggu beberapa saat.</div><?php endif; ?>

<?php if ($t['all'] > 0): ?>
<div class="row g-3 mb-3">
    <div class="col-lg-4"><div class="card h-100"><div class="card-header">Kategori situs</div><div class="card-body"><div style="height:260px"><canvas id="chCat"></canvas></div></div></div></div>
    <div class="col-lg-8"><div class="card h-100"><div class="card-header">10 domain teratas</div><div class="card-body"><div style="height:260px"><canvas id="chTop"></canvas></div></div></div></div>
    <div class="col-12"><div class="card"><div class="card-header">Trafik per hari (berdasarkan domain tercatat)</div><div class="card-body"><div style="height:200px"><canvas id="chDay"></canvas></div></div></div></div>
</div>
<?php endif; ?>

<?php if (! $dev && $r['devices']): ?>
<div class="card mb-3"><div class="card-header">Perangkat teratas</div>
<div class="table-responsive"><table class="table table-hover mb-0"><thead><tr><th>Perangkat</th><th>IP</th><th>Domain terbanyak</th><th class="text-end">Total</th></tr></thead><tbody>
<?php foreach (array_slice($r['devices'], 0, 10) as $d): ?>
<tr><td><a href="<?= $url(['dev' => $d['dev_key'], 'page' => '']) ?>"><?= esc($d['name'] ?: $d['dev_key']) ?></a><div class="small text-secondary mono"><?= esc($d['dev_key']) ?></div></td><td class="mono"><?= esc($d['ip']) ?></td><td><?= esc($d['top'] ?: '—') ?></td><td class="text-end fw-semibold"><?= esc(fmt_bytes($d['total'])) ?></td></tr>
<?php endforeach; ?></tbody></table></div></div>
<?php endif; ?>

<div class="card"><div class="card-header">Daftar domain</div>
<div class="table-responsive"><table class="table table-hover mb-0"><thead><tr><th>Domain</th><th>Kategori</th><th class="text-end">Download</th><th class="text-end">Upload</th><th class="text-end">Total</th></tr></thead><tbody>
<?php foreach ($rows as $d): ?><tr><td><?= esc($d['domain']) ?></td><td><span class="badge badge-soft-info"><?= esc($d['category']) ?></span></td><td class="text-end"><?= esc(fmt_bytes($d['down'])) ?></td><td class="text-end"><?= esc(fmt_bytes($d['up'])) ?></td><td class="text-end fw-semibold"><?= esc(fmt_bytes($d['total'])) ?></td></tr><?php endforeach; ?>
<?php if (! $rows): ?><tr><td colspan="5" class="empty"><i class="bi bi-globe2"></i>Belum ada data situs untuk filter ini.</td></tr><?php endif; ?>
</tbody></table></div>
<?= view('partials/pagebar', ['pager' => $pager, 'total' => $total, 'page' => $page, 'perPage' => $per]) ?>
</div>
<div class="small text-secondary mt-2">Hanya <strong>nama domain</strong> yang terdeteksi (bukan alamat URL lengkap, karena HTTPS terenkripsi). Pemetaan IP→domain berasal dari DNS cache router sehingga bersifat perkiraan; situs di balik CDN bersama bisa tertukar. Pastikan pengguna jaringan diberi tahu bahwa aktivitas dipantau.</div>

<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<?php if ($t['all'] > 0): ?>
<script src="<?= asset('vendor/chartjs/chart.umd.js') ?>"></script>
<script nonce="<?= csp_nonce() ?>">
(function () {
    var D = <?= json_encode(['cats' => $r['cats'], 'top' => array_map(static fn ($d) => ['n' => $d['domain'], 'd' => $d['down'], 'u' => $d['up']], array_slice(array_values(array_filter($r['domains'], static fn ($d) => $d['domain'][0] !== '(')), 0, 10)), 'days' => $r['days']], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    var C = App.chartColors();
    var pal = ['#1f3a8a', '#f97316', '#0ea5e9', '#16a34a', '#a855f7', '#e11d48', '#eab308', '#14b8a6', '#64748b', '#be185d', '#84cc16'];
    var cl = Object.keys(D.cats);
    var cat = new Chart(document.getElementById('chCat'), { type: 'doughnut', data: { labels: cl, datasets: [{ data: cl.map(function (k) { return D.cats[k]; }), backgroundColor: pal, borderWidth: 0 }] },
        options: { responsive: true, maintainAspectRatio: false, animation: false, cutout: '60%', plugins: { legend: { position: 'right', labels: { color: C.text, boxWidth: 10, usePointStyle: true } }, tooltip: { callbacks: { label: function (x) { return ' ' + x.label + ': ' + App.bytes(x.parsed); } } } } } });
    var top = new Chart(document.getElementById('chTop'), { type: 'bar', data: { labels: D.top.map(function (x) { return x.n; }), datasets: [{ label: 'Download', data: D.top.map(function (x) { return x.d; }), backgroundColor: C.rx, borderRadius: 3 }, { label: 'Upload', data: D.top.map(function (x) { return x.u; }), backgroundColor: C.tx, borderRadius: 3 }] },
        options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, animation: false, plugins: { legend: { labels: { color: C.text, usePointStyle: true, boxWidth: 8 } }, tooltip: { callbacks: { label: function (x) { return ' ' + x.dataset.label + ': ' + App.bytes(x.parsed.x); } } } },
            scales: { x: { stacked: true, beginAtZero: true, ticks: { color: C.text, callback: App.bytes }, grid: { color: C.grid } }, y: { stacked: true, ticks: { color: C.text }, grid: { display: false } } } } });
    var dl = Object.keys(D.days);
    var dl = Object.keys(D.days);
    var day = new Chart(document.getElementById('chDay'), { type: 'bar', data: { labels: dl, datasets: [{ label: 'Trafik', data: dl.map(function (k) { return D.days[k]; }), backgroundColor: C.rx, borderRadius: 3 }] },
        options: { responsive: true, maintainAspectRatio: false, animation: false, plugins: { legend: { display: false }, tooltip: { callbacks: { label: function (x) { return ' ' + App.bytes(x.parsed.y); } } } },
            scales: { x: { ticks: { color: C.text, maxRotation: 0, autoSkip: true }, grid: { display: false } }, y: { beginAtZero: true, ticks: { color: C.text, callback: App.bytes }, grid: { color: C.grid } } } } });
    document.addEventListener('themechange', function () {
        var k = App.chartColors();
        cat.options.plugins.legend.labels.color = k.text; cat.update('none');
        top.options.scales.x.ticks.color = k.text; top.options.scales.y.ticks.color = k.text; top.options.scales.x.grid.color = k.grid; top.options.plugins.legend.labels.color = k.text;
        top.data.datasets[0].backgroundColor = k.rx; top.data.datasets[1].backgroundColor = k.tx; top.update('none');
        day.options.scales.x.ticks.color = k.text; day.options.scales.y.ticks.color = k.text; day.options.scales.y.grid.color = k.grid; day.data.datasets[0].backgroundColor = k.rx; day.update('none');
    });
})();
</script>
<?php endif; ?>
<?= $this->endSection() ?>
