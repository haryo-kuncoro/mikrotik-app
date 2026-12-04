<?= $this->extend('layouts/main') ?>
<?= $this->section('title') ?>Dashboard<?= $this->endSection() ?>

<?= $this->section('actions') ?>
<select class="form-select form-select-sm w-auto d-none d-sm-block" id="routerSel" aria-label="Pilih router">
    <option value="0">Semua router</option>
    <?php foreach ($routers as $r): ?><option value="<?= (int) $r['id'] ?>"><?= esc($r['nama']) ?></option><?php endforeach; ?>
</select>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php if (! $routers): ?>
<div class="card"><div class="card-body empty">
    <i class="bi bi-hdd-network"></i>
    <p class="mb-2">Belum ada router yang ditambahkan.</p>
    <?php if (can('router.manage')): ?><a class="btn btn-accent" href="<?= base_url('router/baru') ?>"><i class="bi bi-plus-lg me-1"></i>Tambah router pertama</a>
    <?php else: ?><p class="small">Minta admin untuk menambahkan router.</p><?php endif; ?>
</div></div>
<?php else: ?>

<div class="d-sm-none mb-3">
    <select class="form-select" id="routerSelM"><option value="0">Semua router</option>
        <?php foreach ($routers as $r): ?><option value="<?= (int) $r['id'] ?>"><?= esc($r['nama']) ?></option><?php endforeach; ?></select>
</div>

<div class="row g-3 mb-3">
    <div class="col-6 col-xl-3"><div class="card stat"><div class="stat-icon green"><i class="bi bi-hdd-network"></i></div><div><div class="stat-label">Router online</div><div class="stat-value" id="cOnline">–</div><div class="stat-sub" id="cOffline"></div></div></div></div>
    <div class="col-6 col-xl-3"><div class="card stat"><div class="stat-icon navy"><i class="bi bi-cpu"></i></div><div><div class="stat-label">CPU rata-rata</div><div class="stat-value" id="cCpu">–</div><div class="stat-sub">router online</div></div></div></div>
    <div class="col-6 col-xl-3"><div class="card stat"><div class="stat-icon orange"><i class="bi bi-people"></i></div><div><div class="stat-label">Pengguna aktif</div><div class="stat-value" id="cUsers">–</div><div class="stat-sub">hotspot + PPP</div></div></div></div>
    <div class="col-6 col-xl-3"><div class="card stat"><div class="stat-icon green"><i class="bi bi-diagram-3"></i></div><div><div class="stat-label">Pengguna DHCP (bound)</div><div class="stat-value" id="cDhcp">–</div><div class="stat-sub">lease aktif saat ini</div></div></div></div>
    <div class="col-6 col-xl-3"><div class="card stat"><div class="stat-icon red"><i class="bi bi-exclamation-octagon"></i></div><div><div class="stat-label">Log berisiko 24 jam</div><div class="stat-value" id="cRisky">–</div><div class="stat-sub" id="cAlerts"></div></div></div></div>
    <div class="col-6 col-xl-3"><div class="card stat"><div class="stat-icon navy"><i class="bi bi-arrow-down-circle"></i></div><div><div class="stat-label">Download sekarang</div><div class="stat-value" id="cRx">–</div><div class="stat-sub" id="cTodayRx"></div></div></div></div>
    <div class="col-6 col-xl-3"><div class="card stat"><div class="stat-icon orange"><i class="bi bi-arrow-up-circle"></i></div><div><div class="stat-label">Upload sekarang</div><div class="stat-value" id="cTx">–</div><div class="stat-sub" id="cTodayTx"></div></div></div></div>
    <div class="col-6 col-xl-3"><div class="card stat"><div class="stat-icon navy"><i class="bi bi-calendar-month"></i></div><div><div class="stat-label">Total trafik bulan ini</div><div class="stat-value" id="cMonth">–</div><div class="stat-sub">tersimpan permanen untuk laporan</div></div></div></div>
</div>

<div class="card mb-3">
    <div class="card-header">
        <i class="bi bi-graph-up text-accent"></i> Grafik
        <div class="btn-group btn-group-sm ms-auto" role="group" id="rangeBtns">
            <?php foreach (['1h' => '1 jam', '6h' => '6 jam', '24h' => '24 jam', '7d' => '7 hari', '30d' => '30 hari'] as $k => $l): ?>
                <button type="button" class="btn btn-outline-secondary range-btn <?= $k === '1h' ? 'active' : '' ?>" data-range="<?= $k ?>"><?= $l ?></button>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-lg-8"><div class="small text-secondary fw-semibold mb-1">Trafik (download / upload)</div><div class="chart-box"><canvas id="chTraffic"></canvas></div></div>
            <div class="col-lg-4"><div class="small text-secondary fw-semibold mb-1">Pengguna aktif</div><div class="chart-box"><canvas id="chUsers"></canvas></div></div>
            <div class="col-lg-4"><div class="small text-secondary fw-semibold mb-1">CPU (%)</div><div class="chart-box sm"><canvas id="chCpu"></canvas></div></div>
            <div class="col-lg-4"><div class="small text-secondary fw-semibold mb-1">Memori (%)</div><div class="chart-box sm"><canvas id="chMem"></canvas></div></div>
            <div class="col-lg-4"><div class="small text-secondary fw-semibold mb-1">Pengguna DHCP bound</div><div class="chart-box sm"><canvas id="chDhcp"></canvas></div></div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-xl-7">
        <div class="card mb-3">
            <div class="card-header"><i class="bi bi-hdd-network text-accent"></i> Status router <small class="text-secondary ms-auto fw-normal" id="updated"></small></div>
            <div class="table-responsive router-scroll"><table class="table table-hover table-sm mb-0">
                <thead><tr><th>Router</th><th>Status</th><th>CPU</th><th>Memori</th><th>Hotspot+PPP</th><th>DHCP</th><th>Trafik ↓ / ↑</th></tr></thead>
                <tbody id="tblRouters"><tr><td colspan="7" class="empty">Memuat…</td></tr></tbody>
            </table></div>
        </div>
        <div class="row g-3">
            <div class="col-md-6">
                <div class="card h-100">
                    <div class="card-header"><i class="bi bi-lightning-charge text-accent"></i> Perangkat tersibuk <small class="text-secondary ms-auto fw-normal text-nowrap" id="nowAge"></small></div>
                    <div class="table-responsive"><table class="table table-sm mb-0"><tbody id="tblNow"><tr><td class="empty">Memuat…</td></tr></tbody></table></div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card h-100">
                    <div class="card-header"><i class="bi bi-ethernet text-accent"></i> Interface tersibuk</div>
                    <div class="table-responsive"><table class="table table-sm mb-0"><tbody id="tblIf"></tbody></table></div>
                </div>
            </div>
        </div>
        <?php if (can('group.view')): ?>
        <div class="card mt-3">
            <div class="card-header"><i class="bi bi-collection text-accent"></i> Grup perangkat — hari ini <a class="ms-auto small" href="<?= base_url('grup') ?>">Kelola</a></div>
            <div class="table-responsive"><table class="table table-sm mb-0"><tbody id="tblGroups"><tr><td class="empty">Memuat…</td></tr></tbody></table></div>
        </div>
        <?php endif; ?>
    </div>
    <div class="col-xl-5">
        <div class="card mb-3">
            <div class="card-header"><i class="bi bi-bell text-accent"></i> Peringatan terbaru <a class="ms-auto small" href="<?= base_url('peringatan') ?>">Semua</a></div>
            <ul class="list-group list-group-flush" id="listAlerts"><li class="list-group-item bg-transparent empty">Memuat…</li></ul>
        </div>
        <div class="card">
            <div class="card-header"><i class="bi bi-exclamation-octagon text-accent"></i> Log berisiko terbaru <a class="ms-auto small" href="<?= base_url('log?risky=1') ?>">Semua</a></div>
            <ul class="list-group list-group-flush" id="listRisky"><li class="list-group-item bg-transparent empty">Memuat…</li></ul>
        </div>
    </div>
</div>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<?php if ($routers): ?>
<script src="<?= asset('vendor/chartjs/chart.umd.js') ?>"></script>
<script nonce="<?= csp_nonce() ?>">
(function () {
    var url = '<?= base_url('dashboard/data') ?>', range = '1h', router = 0, timer = null, busy = false;
    var C = App.chartColors();
    var ds = function (label, key, i) { return { label: label, data: [], borderColor: C[key], backgroundColor: App.alpha(C[key], .12) }; };
    var traffic = App.lineChart(document.getElementById('chTraffic'), { datasets: [ds('Download', 'rx'), ds('Upload', 'tx')], fmt: App.bps, themed: [{ i: 0, key: 'rx' }, { i: 1, key: 'tx' }] });
    var users = App.lineChart(document.getElementById('chUsers'), { datasets: [{ label: 'Pengguna', data: [], borderColor: C.tx, backgroundColor: App.alpha(C.tx, .12) }], themed: [{ i: 0, key: 'tx' }] });
    var cpu = App.lineChart(document.getElementById('chCpu'), { datasets: [{ label: 'CPU %', data: [], borderColor: C.rx, backgroundColor: App.alpha(C.rx, .12) }], max: 100, hardMax: 100, fmt: function (v) { return v + '%'; }, themed: [{ i: 0, key: 'rx' }] });
    var dhcpCh = App.lineChart(document.getElementById('chDhcp'), { datasets: [{ label: 'DHCP bound', data: [], borderColor: C.rx, backgroundColor: App.alpha(C.rx, .12) }], fmt: function (v) { return v; }, themed: [{ i: 0, key: 'rx' }] });
    var mem = App.lineChart(document.getElementById('chMem'), { datasets: [{ label: 'Memori %', data: [], borderColor: C.tx, backgroundColor: App.alpha(C.tx, .12) }], max: 100, hardMax: 100, fmt: function (v) { return v + '%'; }, themed: [{ i: 0, key: 'tx' }] });

    function set(ch, labels, series) { ch.data.labels = labels; series.forEach(function (s, i) { ch.data.datasets[i].data = s; }); ch.update('none'); }
    function txt(id, v) { document.getElementById(id).textContent = v; }
    function meter(p) { if (p == null) return '–'; var c = p >= 90 ? 'crit' : (p >= 75 ? 'warn' : ''); return '<div class="d-flex align-items-center gap-2"><div class="meter ' + c + ' flex-grow-1"><span style="width:' + p + '%"></span></div><small>' + p + '%</small></div>'; }

    function render(d) {
        var c = d.cards;
        txt('cOnline', c.routers_online + ' / ' + c.routers_total);
        txt('cOffline', c.routers_offline ? c.routers_offline + ' offline' : 'semua normal');
        txt('cCpu', c.cpu_avg == null ? '–' : c.cpu_avg + '%');
        txt('cUsers', c.users.toLocaleString('id-ID'));
        txt('cDhcp', c.dhcp.toLocaleString('id-ID'));
        txt('cRisky', c.risky_24h.toLocaleString('id-ID'));
        txt('cAlerts', c.alerts_open + ' peringatan terbuka');
        txt('cRx', App.bps(c.rx_bps)); txt('cTx', App.bps(c.tx_bps));
        txt('cTodayRx', 'Hari ini: ' + App.bytes(c.today_rx)); txt('cTodayTx', 'Hari ini: ' + App.bytes(c.today_tx));
        txt('cMonth', App.bytes(c.month_total));
        txt('updated', 'Diperbarui ' + d.generated);

        var ch = d.chart;
        set(traffic, ch.labels, [ch.rx, ch.tx]); set(users, ch.labels, [ch.users]); set(cpu, ch.labels, [ch.cpu]); set(mem, ch.labels, [ch.mem]); set(dhcpCh, ch.labels, [ch.dhcp]);

        document.getElementById('tblRouters').innerHTML = d.routers.length ? d.routers.map(function (r) {
            var st = r.status === 'online' ? '<span class="badge badge-soft-success">Online</span>' : (r.status === 'offline' ? '<span class="badge badge-soft-danger">Offline</span>' : '<span class="badge badge-soft-secondary">Belum diketahui</span>');
            return '<tr><td><a class="fw-semibold" href="<?= base_url('router') ?>/' + r.id + '">' + App.esc(r.nama) + '</a><div class="small text-secondary">' + App.esc(r.host) + (r.error ? ' · <span class="text-danger">' + App.esc(r.error) + '</span>' : '') + '</div></td><td>' + st + '<div class="small text-secondary">' + App.esc(r.last_poll) + '</div></td><td>' + meter(r.cpu) + '</td><td>' + meter(r.mem) + '</td><td>' + (r.users == null ? '–' : r.users) + '</td><td>' + (r.dhcp == null ? '–' : r.dhcp) + '</td><td class="small">' + (r.rx == null ? '–' : App.bps(r.rx) + ' / ' + App.bps(r.tx)) + '</td></tr>';
        }).join('') : '<tr><td colspan="7" class="empty">Tidak ada data.</td></tr>';

        var sev = { critical: 'danger', error: 'danger', warning: 'warning', info: 'info' };
        document.getElementById('listAlerts').innerHTML = d.alerts.length ? d.alerts.map(function (a) {
            return '<li class="list-group-item bg-transparent d-flex gap-2"><span class="badge badge-soft-' + (sev[a.severity] || 'secondary') + ' align-self-start text-uppercase">' + App.esc(a.severity) + '</span><div class="flex-grow-1"><div class="fw-semibold">' + App.esc(a.title) + (a.status === 'open' ? '' : ' <small class="text-secondary fw-normal">(' + (a.status === 'ack' ? 'ditangani' : 'pulih') + ')</small>') + '</div><small class="text-secondary">' + App.esc(a.nama || 'Sistem') + ' · ' + App.esc(a.ago) + '</small></div></li>';
        }).join('') : '<li class="list-group-item bg-transparent empty"><i class="bi bi-check-circle"></i>Tidak ada peringatan.</li>';

        document.getElementById('listRisky').innerHTML = d.risky.length ? d.risky.map(function (l) {
            return '<li class="list-group-item bg-transparent"><div class="small text-secondary">' + App.esc(l.time) + ' · ' + App.esc(l.nama || '') + ' · ' + App.esc(l.topics) + '</div><div class="cell-wrap">' + App.esc(l.message) + '</div></li>';
        }).join('') : '<li class="list-group-item bg-transparent empty"><i class="bi bi-shield-check"></i>Tidak ada log berisiko.</li>';

        var gr = d.groups || [], gst = { blocked: ['danger', 'Diblokir'], limited: ['warning', 'Dibatasi'], normal: ['success', 'Normal'] }, tg = document.getElementById('tblGroups');
        if (tg) tg.innerHTML = gr.length ? gr.map(function (g) { var c = gst[g.state] || gst.normal; return '<tr><td><a class="fw-semibold text-decoration-none" href="<?= base_url('grup') ?>/' + g.id + '">' + App.esc(g.nama) + '</a><div class="small text-secondary">' + g.members + ' perangkat</div></td><td><span class="badge badge-soft-' + c[0] + '">' + c[1] + '</span></td><td class="text-end small">↓ ' + App.bytes(g.down) + '<br>↑ ' + App.bytes(g.up) + '</td></tr>'; }).join('') : '<tr><td class="empty">Belum ada grup.</td></tr>';
        var tn = d.top_now || { rows: [], age: null };
        document.getElementById('nowAge').textContent = tn.age === null ? '' : tn.age + ' dtk lalu';
        document.getElementById('tblNow').innerHTML = tn.rows.length ? tn.rows.map(function (x) {
            return '<tr><td><div class="fw-semibold">' + App.esc(x.name || x.ip || x.mac || '(tanpa nama)') + '</div><small class="text-secondary">' + App.esc([x.ip, x.nama].filter(Boolean).join(' · ')) + '</small></td><td class="text-end small"><span style="color:var(--c-rx)">↓ ' + App.bps(x.down_bps) + '</span><br><span style="color:var(--c-tx)">↑ ' + App.bps(x.up_bps) + '</span></td></tr>';
        }).join('') : '<tr><td class="empty">Belum ada data perangkat (butuh dua polling berurutan).</td></tr>';

        document.getElementById('tblIf').innerHTML = d.top_if.length ? d.top_if.map(function (i) {
            return '<tr><td><div class="fw-semibold">' + App.esc(i.name) + '</div><small class="text-secondary">' + App.esc(i.nama) + '</small></td><td class="text-end small"><span style="color:var(--c-rx)">↓ ' + App.bps(i.rx_bps) + '</span><br><span style="color:var(--c-tx)">↑ ' + App.bps(i.tx_bps) + '</span></td></tr>';
        }).join('') : '<tr><td class="empty">Belum ada data.</td></tr>';
    }

    function load() {
        if (busy || document.hidden) return; busy = true;
        App.get(url + '?router=' + router + '&range=' + range).then(function (d) { if (d && d.cards) render(d); }).finally(function () { busy = false; });
    }
    function start() { clearInterval(timer); timer = setInterval(load, 10000); }

    document.getElementById('rangeBtns').addEventListener('click', function (e) {
        var b = e.target.closest('[data-range]'); if (!b) return;
        range = b.dataset.range; this.querySelectorAll('.range-btn').forEach(function (x) { x.classList.toggle('active', x === b); }); load();
    });
    ['routerSel', 'routerSelM'].forEach(function (id) {
        var s = document.getElementById(id); if (s) s.addEventListener('change', function () { router = +this.value; ['routerSel', 'routerSelM'].forEach(function (o) { var x = document.getElementById(o); if (x) x.value = router; }); load(); });
    });
    document.addEventListener('visibilitychange', function () { if (!document.hidden) load(); });
    load(); start();
})();
</script>
<?php endif; ?>
<?= $this->endSection() ?>
