<?= $this->extend('layouts/main') ?>
<?= $this->section('title') ?>Laporan Trafik<?= $this->endSection() ?>
<?= $this->section('actions') ?>
<?php if (can('report.export')): ?><a class="btn btn-sm btn-outline-secondary" id="btnCsv" href="#"><i class="bi bi-filetype-csv me-1"></i><span class="d-none d-sm-inline">Ekspor CSV</span></a><?php endif; ?>
<button class="btn btn-sm btn-outline-secondary" id="btnPrint" type="button"><i class="bi bi-printer me-1"></i><span class="d-none d-sm-inline">Cetak</span></button>
<?= $this->endSection() ?>
<?= $this->section('content') ?>
<div class="card mb-3 no-print"><div class="card-body">
    <form class="row g-2 align-items-end" id="fForm">
        <div class="col-6 col-md-3"><label class="form-label">Periode</label>
            <select class="form-select" id="fPeriod"><?php foreach ($periods as $k => $l): ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?></select></div>
        <div class="col-6 col-md-3"><label class="form-label" id="dateLabel">Tanggal</label><input class="form-control" type="date" id="fDate" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>"></div>
        <div class="col-12 col-md-4"><label class="form-label">Router</label>
            <select class="form-select" id="fRouter"><option value="0">Semua router</option><?php foreach ($routers as $r): ?><option value="<?= (int) $r['id'] ?>"><?= esc($r['nama']) ?></option><?php endforeach; ?></select></div>
        <div class="col-12 col-md-2 d-grid"><button class="btn btn-primary" id="btnShow" type="submit"><i class="bi bi-search me-1"></i>Tampilkan</button></div>
    </form>
</div></div>

<h2 class="h6 fw-bold mb-3" id="repTitle">Laporan</h2>
<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3"><div class="card stat"><div class="stat-icon navy"><i class="bi bi-arrow-down-circle"></i></div><div><div class="stat-label">Total download</div><div class="stat-value" id="sRx">–</div></div></div></div>
    <div class="col-6 col-lg-3"><div class="card stat"><div class="stat-icon orange"><i class="bi bi-arrow-up-circle"></i></div><div><div class="stat-label">Total upload</div><div class="stat-value" id="sTx">–</div></div></div></div>
    <div class="col-6 col-lg-3"><div class="card stat"><div class="stat-icon navy"><i class="bi bi-hdd"></i></div><div><div class="stat-label">Total trafik</div><div class="stat-value" id="sTot">–</div></div></div></div>
    <div class="col-6 col-lg-3"><div class="card stat"><div class="stat-icon orange"><i class="bi bi-speedometer"></i></div><div><div class="stat-label">Puncak (↓ / ↑)</div><div class="stat-value fs-6" id="sPeak">–</div></div></div></div>
</div>
<div class="card mb-3"><div class="card-header"><i class="bi bi-bar-chart-line text-accent"></i> Grafik penggunaan</div><div class="card-body"><div class="chart-box"><canvas id="chRep"></canvas></div></div></div>
<?php if (can('group.view')): ?><div class="card mb-3"><div class="card-header"><i class="bi bi-collection text-accent"></i> Trafik per grup perangkat <small class="text-secondary fw-normal">(lintas router, semua router — tidak terpengaruh filter router)</small></div>
    <div class="table-responsive"><table class="table table-sm table-hover align-middle text-nowrap mb-0"><thead><tr><th>Grup</th><th>Status</th><th class="text-end">Anggota</th><th class="text-end">Download</th><th class="text-end">Upload</th><th class="text-end">Total</th></tr></thead><tbody id="topGrp"></tbody></table></div></div><?php endif; ?>
<div class="card mb-3"><div class="card-header d-flex justify-content-between align-items-center"><span><i class="bi bi-trophy text-accent"></i> 10 perangkat dengan trafik tertinggi</span><small class="text-secondary" id="devCount"></small></div>
    <div class="table-responsive"><table class="table table-sm table-hover align-middle text-nowrap mb-0"><thead><tr><th style="width:42px">#</th><th>Perangkat</th><th>Router</th><th>Sumber</th><th class="text-end">Download</th><th class="text-end">Upload</th><th class="text-end">Total</th><th class="text-end">Puncak ↓</th><th class="text-end">Puncak ↑</th><th style="min-width:110px"></th></tr></thead><tbody id="topDev"></tbody></table></div>
    <div class="card-footer small text-secondary">
        Download = data ke perangkat, upload = data dari perangkat. Puncak = laju rata-rata tertinggi pada satu jendela pembacaan (bukan lonjakan sesaat); bernilai – bila belum ada pembacaan berurutan.
        Sumber: <b>Hotspot</b> dan <b>PPP</b> dibaca dari sesi aktif; <b>Flow</b> (perangkat DHCP/LAN lainnya) dari Traffic Flow router.
        <details class="mt-1"><summary class="text-primary" style="cursor:pointer">Cara mengaktifkan pelacakan perangkat DHCP/LAN (Traffic Flow)</summary>
            <div class="mt-2">Di terminal MikroTik (RouterOS v7), ganti <code>IP_SERVER</code> dengan alamat server aplikasi:
            <pre class="mb-1 p-2 rounded border bg-body-tertiary"><code>/ip traffic-flow set enabled=yes interfaces=all cache-entries=16k active-flow-timeout=30s inactive-flow-timeout=15s
/ip traffic-flow target add dst-address=IP_SERVER port=2055 version=5</code></pre>
            Lalu jalankan penerima di server: <code>php spark mikrotik:flow</code>. Langkah lengkap + cara verifikasi ada di PANDUAN-MIKROTIK.md (bagian "Traffic Flow") dan status koneksi di Sistem → Pengaturan.</div>
        </details></div>
</div>
<div class="row g-3">
    <div class="col-xl-8"><div class="card"><div class="card-header"><i class="bi bi-table text-accent"></i> Rincian</div>
        <div class="table-responsive"><table class="table table-sm table-hover text-nowrap"><thead><tr><th>Periode</th><th class="text-end">Download</th><th class="text-end">Upload</th><th class="text-end">Total</th><th class="text-end">Puncak ↓</th><th class="text-end">Puncak ↑</th><th class="text-end">CPU rata²/maks</th><th class="text-end">Memori</th><th class="text-end">Pengguna rata²/puncak</th></tr></thead><tbody id="repBody"></tbody></table></div></div></div>
    <div class="col-xl-4">
        <div class="card mb-3"><div class="card-header"><i class="bi bi-hdd-network text-accent"></i> Per router</div><div class="table-responsive"><table class="table table-sm"><tbody id="perRouter"></tbody></table></div></div>
        <div class="card"><div class="card-header"><i class="bi bi-ethernet text-accent"></i> Interface teratas</div><div class="table-responsive"><table class="table table-sm"><tbody id="topIf"></tbody></table></div></div>
    </div>
</div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script src="<?= asset('vendor/chartjs/chart.umd.js') ?>"></script>
<script nonce="<?= csp_nonce() ?>">
(function () {
    var $ = function (id) { return document.getElementById(id); };
    var C = App.chartColors(), ch = null;
    function mk() {
        ch = new Chart($('chRep'), { type: 'bar', data: { labels: [], datasets: [{ label: 'Download', data: [], backgroundColor: C.rx, borderRadius: 3 }, { label: 'Upload', data: [], backgroundColor: C.tx, borderRadius: 3 }] },
            options: { responsive: true, maintainAspectRatio: false, animation: false, interaction: { mode: 'index', intersect: false },
                plugins: { legend: { labels: { color: C.text, usePointStyle: true, boxWidth: 8 } }, tooltip: { callbacks: { label: function (x) { return ' ' + x.dataset.label + ': ' + App.bytes(x.parsed.y); } } } },
                scales: { x: { ticks: { color: C.text, maxRotation: 0, autoSkip: true }, grid: { display: false } }, y: { beginAtZero: true, ticks: { color: C.text, callback: App.bytes }, grid: { color: C.grid } } } } });
        document.addEventListener('themechange', function () { var k = App.chartColors(); ch.data.datasets[0].backgroundColor = k.rx; ch.data.datasets[1].backgroundColor = k.tx; ch.options.scales.x.ticks.color = k.text; ch.options.scales.y.ticks.color = k.text; ch.options.scales.y.grid.color = k.grid; ch.options.plugins.legend.labels.color = k.text; ch.update('none'); });
    }
    function qs() { return 'period=' + $('fPeriod').value + '&date=' + $('fDate').value + '&router=' + $('fRouter').value; }
    function load() {
        var b = $('btnShow'); b.disabled = true;
        App.get('<?= base_url('laporan/data') ?>?' + qs()).then(function (d) {
            b.disabled = false; if (!d.rows) return;
            $('repTitle').textContent = 'Laporan ' + d.period_label + ' — ' + d.title;
            var t = d.totals;
            $('sRx').textContent = App.bytes(t.rx); $('sTx').textContent = App.bytes(t.tx); $('sTot').textContent = App.bytes(t.total);
            $('sPeak').textContent = App.bps(t.rx_peak) + ' / ' + App.bps(t.tx_peak);
            if (!ch) mk();
            ch.data.labels = d.rows.map(function (r) { return r.label; }); ch.data.datasets[0].data = d.rows.map(function (r) { return r.rx; }); ch.data.datasets[1].data = d.rows.map(function (r) { return r.tx; }); ch.update('none');
            $('repBody').innerHTML = d.rows.map(function (r) {
                return '<tr><td class="text-nowrap">' + App.esc(r.label) + '</td><td class="text-end">' + App.bytes(r.rx) + '</td><td class="text-end">' + App.bytes(r.tx) + '</td><td class="text-end fw-semibold">' + App.bytes(r.rx + r.tx) + '</td><td class="text-end small">' + App.bps(r.rx_peak) + '</td><td class="text-end small">' + App.bps(r.tx_peak) + '</td><td class="text-end small">' + (r.cpu_avg == null ? '–' : r.cpu_avg + '% / ' + r.cpu_max + '%') + '</td><td class="text-end small">' + (r.mem_avg == null ? '–' : r.mem_avg + '%') + '</td><td class="text-end small">' + (r.users_avg == null ? '–' : r.users_avg + ' / ' + r.users_max) + '</td></tr>';
            }).join('') + '<tr class="fw-bold"><td>TOTAL</td><td class="text-end">' + App.bytes(t.rx) + '</td><td class="text-end">' + App.bytes(t.tx) + '</td><td class="text-end">' + App.bytes(t.total) + '</td><td class="text-end small">' + App.bps(t.rx_peak) + '</td><td class="text-end small">' + App.bps(t.tx_peak) + '</td><td colspan="3"></td></tr>';
            $('perRouter').innerHTML = d.per_router.length ? d.per_router.map(function (r) { return '<tr><td>' + App.esc(r.nama || '(dihapus)') + '</td><td class="text-end small">↓ ' + App.bytes(r.rx) + '<br>↑ ' + App.bytes(r.tx) + '</td></tr>'; }).join('') : '<tr><td class="empty">Belum ada data.</td></tr>';
            $('topIf').innerHTML = d.top_interfaces.length ? d.top_interfaces.map(function (r) { return '<tr><td><div class="fw-semibold">' + App.esc(r.iface) + '</div><small class="text-secondary">' + App.esc(r.nama || '') + '</small></td><td class="text-end small">↓ ' + App.bytes(r.rx) + '<br>↑ ' + App.bytes(r.tx) + '</td></tr>'; }).join('') : '<tr><td class="empty">Belum ada data.</td></tr>';
            var tgp = $('topGrp'); if (tgp) { var gst = { blocked: ['danger', 'Diblokir'], limited: ['warning', 'Dibatasi'], normal: ['success', 'Normal'] }; tgp.innerHTML = (d.top_groups || []).length ? d.top_groups.map(function (g) { var c = gst[g.state] || gst.normal; return '<tr><td class="fw-semibold"><a class="text-decoration-none" href="<?= base_url('grup') ?>/' + g.id + '?tab=trafik">' + App.esc(g.nama) + '</a></td><td><span class="badge badge-soft-' + c[0] + '">' + c[1] + '</span></td><td class="text-end">' + g.members + '</td><td class="text-end">' + App.bytes(g.down) + '</td><td class="text-end">' + App.bytes(g.up) + '</td><td class="text-end fw-semibold">' + App.bytes(g.total) + '</td></tr>'; }).join('') : '<tr><td colspan="6" class="empty">Belum ada grup perangkat.</td></tr>'; }
            var dv = d.top_devices || { rows: [], count: 0 }, mx = dv.rows.length ? Math.max(1, dv.rows[0].total) : 1, src = { hotspot: 'Hotspot', ppp: 'PPP', dhcp: 'DHCP' };
            $('devCount').textContent = dv.count ? dv.count + ' perangkat tercatat' : '';
            $('topDev').innerHTML = dv.rows.length ? dv.rows.map(function (x, i) {
                var sub = [x.ip, x.mac].filter(Boolean).join(' · ');
                return '<tr><td>' + (i + 1) + '</td><td><div class="fw-semibold">' + App.esc(x.name || x.ip || x.mac || '(tanpa nama)') + '</div><small class="text-secondary">' + App.esc(sub) + '</small></td><td class="small">' + App.esc(x.nama || '') + '</td><td><span class="badge text-bg-light border">' + (src[x.source] || x.source) + '</span></td><td class="text-end">' + App.bytes(x.down) + '</td><td class="text-end">' + App.bytes(x.up) + '</td><td class="text-end fw-semibold">' + App.bytes(x.total) + '</td><td class="text-end small">' + (x.peak_down ? App.bps(x.peak_down) : '–') + '</td><td class="text-end small">' + (x.peak_up ? App.bps(x.peak_up) : '–') + '</td><td><div class="progress" style="height:6px"><div class="progress-bar bg-warning" style="width:' + Math.round(x.total * 100 / mx) + '%"></div></div></td></tr>';
            }).join('') : '<tr><td colspan="10" class="empty">Belum ada data perangkat pada periode ini. Hotspot/PPP terisi otomatis setelah polling berjalan; DHCP perlu IP Accounting (lihat petunjuk di bawah).</td></tr>';
            var csv = $('btnCsv'); if (csv) csv.href = '<?= base_url('laporan/csv') ?>?' + qs();
        });
    }
    $('fPeriod').addEventListener('change', function () { $('dateLabel').textContent = { daily: 'Tanggal', weekly: 'Tanggal dalam minggu', monthly: 'Tanggal dalam bulan', yearly: 'Tanggal dalam tahun' }[this.value]; });
    $('fForm').addEventListener('submit', function (e) { e.preventDefault(); load(); });
    $('btnPrint').addEventListener('click', function () { window.print(); });
    load();
})();
</script>
<?= $this->endSection() ?>
