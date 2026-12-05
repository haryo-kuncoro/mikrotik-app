<?= $this->extend('layouts/main') ?>
<?= $this->section('title') ?><?= esc($router['nama']) ?><?= $this->endSection() ?>
<?= $this->section('actions') ?>
<button class="btn btn-sm btn-outline-accent" id="btnPoll" data-no-lock><i class="bi bi-arrow-repeat me-1"></i><span class="d-none d-sm-inline">Poll sekarang</span></button>
<?php if (can('router.manage')): ?><a class="btn btn-sm btn-outline-primary" href="<?= base_url('router/' . $router['id'] . '/ubah') ?>"><i class="bi bi-pencil me-1"></i><span class="d-none d-sm-inline">Ubah</span></a><?php endif; ?>
<?php if (can('router.reboot')): ?>
<form class="d-inline" method="post" action="#" id="rebootForm"><button class="btn btn-sm btn-outline-danger" type="submit" data-no-lock><i class="bi bi-power me-1"></i><span class="d-none d-sm-inline">Reboot</span></button></form>
<?php endif; ?>
<?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php $id = (int) $router['id']; ?>
<div class="row g-3 mb-3">
    <div class="col-lg-5">
        <div class="card h-100"><div class="card-header"><i class="bi bi-info-circle text-accent"></i> Informasi</div>
        <div class="card-body"><dl class="kv">
            <dt>Status</dt><dd><?= status_badge($router['status']) ?></dd>
            <dt>Alamat API</dt><dd class="mono"><?= esc($router['host']) ?>:<?= (int) $router['port'] ?> <?= $router['use_ssl'] ? '(SSL)' : '' ?></dd>
            <dt>Identity</dt><dd><?= esc($router['identity'] ?: '-') ?></dd>
            <dt>Board / Versi</dt><dd><?= esc($router['board_name'] ?: '-') ?> · <?= esc($router['version'] ?: '-') ?></dd>
            <dt>Uptime</dt><dd><?= esc($router['uptime'] ?: '-') ?></dd>
            <?php if ($metric): ?><dt>Pengguna aktif</dt><dd>Hotspot <?= (int) $metric['active_hotspot'] ?> · PPP <?= (int) $metric['active_ppp'] ?> · DHCP bound <?= (int) $metric['dhcp_leases'] ?></dd><?php endif; ?>
            <dt>Interface WAN</dt><dd><?= esc($router['wan_interface'] ?: 'Semua interface fisik') ?></dd>
            <dt>Interval</dt><dd><?= (int) $router['poll_interval'] ?> detik</dd>
            <dt>Terakhir poll</dt><dd><?= esc(fmt_dt($router['last_poll'], 'd M Y H:i:s')) ?> (<?= esc(time_ago($router['last_poll'])) ?>)</dd>
            <?php if ($router['last_error']): ?><dt>Error terakhir</dt><dd class="text-danger"><?= esc($router['last_error']) ?></dd><?php endif; ?>
            <dt>Lokasi</dt><dd><?= esc($router['lokasi'] ?: '-') ?></dd>
            <?php if ($router['catatan']): ?><dt>Catatan</dt><dd><?= nl2br(esc($router['catatan'])) ?></dd><?php endif; ?>
        </dl></div></div>
    </div>
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-graph-up text-accent"></i> Grafik
                <div class="btn-group btn-group-sm ms-auto" id="rangeBtns">
                    <?php foreach (['1h' => '1j', '6h' => '6j', '24h' => '24j', '7d' => '7h', '30d' => '30h'] as $k => $l): ?><button type="button" class="btn btn-outline-secondary range-btn <?= $k === '24h' ? 'active' : '' ?>" data-range="<?= $k ?>"><?= $l ?></button><?php endforeach; ?>
                </div></div>
            <div class="card-body">
                <div class="small text-secondary fw-semibold mb-1">Trafik</div><div class="chart-box sm"><canvas id="chT"></canvas></div>
                <div class="small text-secondary fw-semibold mb-1 mt-2">CPU (%)</div><div class="chart-box sm" style="height:150px"><canvas id="chC"></canvas></div>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header p-0 pt-2 px-2 border-0">
        <ul class="nav nav-tabs w-100 border-0" id="liveTabs" role="tablist">
            <li class="nav-item"><button class="nav-link active" data-tab="resource" type="button">Sumber daya</button></li>
            <li class="nav-item"><button class="nav-link" data-tab="interfaces" type="button">Interface</button></li>
            <li class="nav-item"><button class="nav-link" data-tab="active" type="button">Pengguna aktif</button></li>
            <li class="nav-item"><button class="nav-link" data-tab="dhcp" type="button">DHCP</button></li>
            <li class="nav-item"><button class="nav-link" data-tab="arp" type="button">ARP / IP statis</button></li>
            <li class="nav-item"><button class="nav-link" data-tab="logs" type="button">Log live</button></li>
        </ul>
    </div>
    <div class="card-body" id="liveBody"><div class="empty"><i class="bi bi-hourglass-split"></i>Memuat…</div></div>
</div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script src="<?= asset('vendor/chartjs/chart.umd.js') ?>"></script>
<script nonce="<?= csp_nonce() ?>">
(function () {
    var id = <?= $id ?>, base = '<?= base_url('router/' . $id) ?>', canKick = <?= can('router.control') ? 'true' : 'false' ?>, canDhcp = <?= can('router.dhcp') ? 'true' : 'false' ?>, dhcpServers = [], tab = 'resource', range = '24h';
    var C = App.chartColors();
    var T = App.lineChart(document.getElementById('chT'), { datasets: [{ label: 'Download', data: [], borderColor: C.rx, backgroundColor: App.alpha(C.rx, .12) }, { label: 'Upload', data: [], borderColor: C.tx, backgroundColor: App.alpha(C.tx, .12) }], fmt: App.bps, themed: [{ i: 0, key: 'rx' }, { i: 1, key: 'tx' }] });
    var CP = App.lineChart(document.getElementById('chC'), { datasets: [{ label: 'CPU %', data: [], borderColor: C.rx, backgroundColor: App.alpha(C.rx, .12) }], max: 100, hardMax: 100, fmt: function (v) { return v + '%'; }, themed: [{ i: 0, key: 'rx' }] });
    function loadChart() { App.get(base + '/grafik?range=' + range).then(function (d) { if (!d.labels) return; T.data.labels = d.labels; T.data.datasets[0].data = d.rx; T.data.datasets[1].data = d.tx; T.update('none'); CP.data.labels = d.labels; CP.data.datasets[0].data = d.cpu; CP.update('none'); }); }
    document.getElementById('rangeBtns').addEventListener('click', function (e) { var b = e.target.closest('[data-range]'); if (!b) return; range = b.dataset.range; this.querySelectorAll('.range-btn').forEach(function (x) { x.classList.toggle('active', x === b); }); loadChart(); });
    loadChart(); setInterval(function () { if (!document.hidden) loadChart(); }, 60000);

    var body = document.getElementById('liveBody');

    /* ---- Komponen tabel dengan pencarian + paginasi (sisi klien) ---- */
    var tables = {};
    function mkTable(id, head, rows, rowFn, textFn) {
        var t = tables[id] || { page: 1, size: 10, q: '' };
        t.head = head; t.rows = rows; t.row = rowFn; t.text = textFn; tables[id] = t;
        return '<div class="ptable mb-3" data-tbl="' + id + '"><div class="mb-2"><input class="form-control form-control-sm" style="max-width:280px" data-q placeholder="Cari…" value="' + App.esc(t.q) + '"></div><div class="ptable-body"></div></div>';
    }
    function pageList(cur, pages) {
        var out = [], s = Math.max(1, cur - 2), e = Math.min(pages, cur + 2);
        if (s > 1) { out.push(1); if (s > 2) out.push('…'); }
        for (var i = s; i <= e; i++) out.push(i);
        if (e < pages) { if (e < pages - 1) out.push('…'); out.push(pages); }
        return out;
    }
    function drawTable(id) {
        var t = tables[id], w = body.querySelector('[data-tbl="' + id + '"] .ptable-body'); if (!t || !w) return;
        var rows = t.rows;
        if (t.q) { var q = t.q.toLowerCase(); rows = rows.filter(function (r) { return t.text(r).toLowerCase().indexOf(q) > -1; }); }
        var total = rows.length, pages = Math.max(1, Math.ceil(total / t.size)); if (t.page > pages) t.page = pages;
        var from = (t.page - 1) * t.size, slice = rows.slice(from, from + t.size);
        var h = '<div class="table-responsive"><table class="table table-sm table-hover"><thead><tr>' + t.head.map(function (x) { return '<th>' + x + '</th>'; }).join('') + '</tr></thead><tbody>'
            + (slice.length ? slice.map(t.row).join('') : '<tr><td colspan="' + t.head.length + '" class="empty">Tidak ada data.</td></tr>') + '</tbody></table></div>';
        h += '<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2"><div class="small text-secondary">' + (total ? 'Menampilkan <strong>' + (from + 1) + '–' + (from + slice.length) + '</strong> dari <strong>' + total + '</strong> data' : 'Tidak ada data') + (t.q ? ' (difilter dari ' + t.rows.length + ')' : '') + '</div>'
            + '<div class="d-flex align-items-center gap-2 flex-wrap"><label class="small text-secondary mb-0 d-flex align-items-center gap-1">Baris <select class="form-select form-select-sm w-auto" data-size>' + [10, 25, 50, 100].map(function (n) { return '<option' + (n === t.size ? ' selected' : '') + '>' + n + '</option>'; }).join('') + '</select></label>';
        if (pages > 1) {
            h += '<ul class="pagination pagination-sm mb-0"><li class="page-item' + (t.page === 1 ? ' disabled' : '') + '"><button class="page-link" data-page="' + (t.page - 1) + '" aria-label="Sebelumnya"><i class="bi bi-chevron-left"></i></button></li>'
                + pageList(t.page, pages).map(function (n) { return n === '…' ? '<li class="page-item disabled"><span class="page-link">…</span></li>' : '<li class="page-item' + (n === t.page ? ' active' : '') + '"><button class="page-link" data-page="' + n + '">' + n + '</button></li>'; }).join('')
                + '<li class="page-item' + (t.page === pages ? ' disabled' : '') + '"><button class="page-link" data-page="' + (t.page + 1) + '" aria-label="Berikutnya"><i class="bi bi-chevron-right"></i></button></li></ul>';
        }
        w.innerHTML = h + '</div></div>';
    }
    function drawAll() { Object.keys(tables).forEach(drawTable); }
    function tblOf(el) { var w = el.closest('[data-tbl]'); return w ? w.dataset.tbl : null; }
    var qTimer;
    body.addEventListener('input', function (e) {
        if (!e.target.matches('[data-q]')) return; var id = tblOf(e.target); if (!id) return;
        clearTimeout(qTimer); qTimer = setTimeout(function () { tables[id].q = e.target.value.trim(); tables[id].page = 1; drawTable(id); }, 200);
    });
    body.addEventListener('change', function (e) {
        if (!e.target.matches('[data-size]')) return; var id = tblOf(e.target); if (!id) return;
        tables[id].size = +e.target.value; tables[id].page = 1; drawTable(id);
    });
    body.addEventListener('click', function (e) {
        var b = e.target.closest('[data-page]'); if (!b) return; var id = tblOf(b); if (!id) return;
        tables[id].page = Math.max(1, +b.dataset.page); drawTable(id);
    });

    function kickBtn(act, rid, label) { return canKick ? '<button class="btn btn-sm btn-outline-danger" data-kick="' + act + '" data-id="' + App.esc(rid) + '" data-label="' + App.esc(label) + '"><i class="bi bi-x-circle"></i> Putus</button>' : ''; }
    var sv = { critical: 'danger', error: 'danger', warning: 'warning', info: 'info' };
    var views = {
        resource: function (d) { return '<dl class="kv">' + Object.keys(d.resource).map(function (k) { return '<dt>' + App.esc(k) + '</dt><dd>' + App.esc(d.resource[k]) + '</dd>'; }).join('') + '</dl>'; },
        interfaces: function (d) {
            return mkTable('iface', ['Nama', 'Tipe', 'Status', 'Download', 'Upload', 'Total ↓', 'Total ↑', 'Komentar', ''], d.rows, function (i) {
                var st = i.disabled ? '<span class="badge badge-soft-secondary">Nonaktif</span>' : (i.running ? '<span class="badge badge-soft-success">Running</span>' : '<span class="badge badge-soft-danger">Down</span>');
                var btn = canKick ? '<button class="btn btn-sm btn-outline-secondary" data-iface="' + App.esc(i.name) + '" data-enable="' + (i.disabled ? 1 : 0) + '">' + (i.disabled ? 'Aktifkan' : 'Nonaktifkan') + '</button>' : '';
                return '<tr><td class="fw-semibold">' + App.esc(i.name) + '</td><td>' + App.esc(i.type) + '</td><td>' + st + '</td><td>' + App.esc(i.rx_bps) + '</td><td>' + App.esc(i.tx_bps) + '</td><td>' + App.esc(i.rx) + '</td><td>' + App.esc(i.tx) + '</td><td class="small">' + App.esc(i.comment) + '</td><td>' + btn + '</td></tr>';
            }, function (i) { return [i.name, i.type, i.comment, i.mac].join(' '); });
        },
        active: function (d) {
            return '<h6 class="fw-bold">Hotspot (' + d.hotspot.length + ')</h6>'
                + mkTable('hotspot', ['User', 'IP', 'MAC', 'Uptime', 'Masuk', 'Keluar', ''], d.hotspot, function (x) { return '<tr><td>' + App.esc(x.user) + '</td><td class="mono">' + App.esc(x.address) + '</td><td class="mono">' + App.esc(x.mac) + '</td><td>' + App.esc(x.uptime) + '</td><td>' + App.esc(x.in) + '</td><td>' + App.esc(x.out) + '</td><td>' + kickBtn('kick-hotspot', x.id, x.user) + '</td></tr>'; }, function (x) { return [x.user, x.address, x.mac, x.server].join(' '); })
                + '<h6 class="fw-bold mt-4">PPP (' + d.ppp.length + ')</h6>'
                + mkTable('ppp', ['Nama', 'Layanan', 'Caller ID', 'IP', 'Uptime', ''], d.ppp, function (x) { return '<tr><td>' + App.esc(x.name) + '</td><td>' + App.esc(x.service) + '</td><td class="mono">' + App.esc(x.caller) + '</td><td class="mono">' + App.esc(x.address) + '</td><td>' + App.esc(x.uptime) + '</td><td>' + kickBtn('kick-ppp', x.id, x.name) + '</td></tr>'; }, function (x) { return [x.name, x.service, x.caller, x.address].join(' '); });
        },
        dhcp: function (d) {
            dhcpServers = d.servers || [];
            var add = canDhcp ? '<div class="mb-2"><button class="btn btn-sm btn-primary" data-dhcp-add><i class="bi bi-plus-lg me-1"></i>Tambah lease statis</button> <span class="small text-secondary ms-2">Lease statis &amp; komentar disimpan langsung di MikroTik.</span></div>' : '';
            return add + mkTable('dhcp', ['IP', 'MAC', 'Hostname', 'Status', 'Server', 'Terakhir terlihat', 'Komentar', ''], d.rows, function (x) {
                var st = x.disabled ? '<span class="badge badge-soft-secondary">disabled</span>' : (x.status === 'bound' ? '<span class="badge badge-soft-success">bound</span>' : '<span class="badge badge-soft-secondary">' + App.esc(x.status) + '</span>');
                var type = x.static ? '<span class="badge badge-soft-info ms-1">Statis</span>' : '<span class="badge badge-soft-secondary ms-1">Dinamis</span>';
                var lbl = (x.comment || x.host || x.address);
                var btn = '';
                if (canDhcp) {
                    btn = (x.static ? '' : '<button class="btn btn-sm btn-outline-primary me-1" data-dhcp="static" data-id="' + App.esc(x.id) + '" data-label="' + App.esc(lbl) + '" data-comment="' + App.esc(x.comment) + '" title="Jadikan statis"><i class="bi bi-pin-angle"></i> Statis</button>')
                        + '<button class="btn btn-sm btn-outline-secondary me-1" data-dhcp="comment" data-id="' + App.esc(x.id) + '" data-label="' + App.esc(lbl) + '" data-comment="' + App.esc(x.comment) + '" title="Ubah komentar"><i class="bi bi-chat-left-text"></i></button>'
                        + (x.static ? '<button class="btn btn-sm btn-outline-danger" data-dhcp="remove" data-id="' + App.esc(x.id) + '" data-label="' + App.esc(lbl) + '" title="Hapus lease statis"><i class="bi bi-trash3"></i></button>' : '');
                }
                return '<tr><td class="mono">' + App.esc(x.address) + '</td><td class="mono">' + App.esc(x.mac) + '</td><td>' + App.esc(x.host) + '</td><td>' + st + type + '</td><td>' + App.esc(x.server) + '</td><td>' + App.esc(x.last) + '</td><td>' + App.esc(x.comment) + '</td><td class="text-nowrap">' + btn + '</td></tr>';
            }, function (x) { return [x.address, x.mac, x.host, x.status, x.server, x.comment, x.static ? 'statis' : 'dinamis'].join(' '); });
        },
        arp: function (d) {
            return '<div class="alert alert-info py-2 small">Perangkat ber-IP statis tidak punya lease DHCP, tetapi terlihat di tabel ARP selama aktif. Aplikasi memakai tabel ini (kecuali interface WAN <b>' + App.esc(d.wan || '-') + '</b>) untuk mengenali MAC-nya, sehingga trafiknya terdata dan bisa dimasukkan ke grup. Perangkat yang sedang mati tidak muncul.</div>'
                + mkTable('arp', ['IP', 'MAC', 'Interface', 'Jenis', 'Komentar', ''], d.rows, function (x) {
                    var btn = (canDhcp && x.static) ? '<button class="btn btn-sm btn-outline-secondary" data-arp-comment data-id="' + App.esc(x.id) + '" data-label="' + App.esc(x.address) + '" data-comment="' + App.esc(x.comment) + '" title="Ubah komentar"><i class="bi bi-chat-left-text"></i></button>' : '';
                    return '<tr><td class="mono">' + App.esc(x.address) + '</td><td class="mono">' + App.esc(x.mac) + '</td><td>' + App.esc(x.interface) + '</td><td>' + (x.static ? '<span class="badge badge-soft-info">Statis</span>' : '<span class="badge badge-soft-secondary">Dinamis</span>') + (x.invalid ? ' <span class="badge badge-soft-danger">invalid</span>' : '') + '</td><td>' + App.esc(x.comment) + '</td><td>' + btn + '</td></tr>';
                }, function (x) { return [x.address, x.mac, x.interface, x.comment, x.static ? 'statis' : 'dinamis'].join(' '); });
        },
        logs: function (d) {
            return mkTable('logs', ['Waktu', 'Topik', 'Pesan', ''], d.rows, function (x) { return '<tr' + (x.risky ? ' class="table-warning"' : '') + '><td class="text-nowrap small">' + App.esc(x.time) + '</td><td class="small">' + App.esc(x.topics) + '</td><td class="cell-wrap">' + App.esc(x.message) + '</td><td><span class="badge badge-soft-' + (sv[x.severity] || 'secondary') + '">' + App.esc(x.severity) + '</span></td></tr>'; }, function (x) { return [x.time, x.topics, x.message, x.severity].join(' '); });
        }
    };
    var seq = 0;
    function loadTab() {
        var my = ++seq; body.innerHTML = '<div class="empty"><i class="bi bi-hourglass-split"></i>Mengambil data dari router…</div>';
        App.get(base + '/live/' + tab).then(function (d) {
            if (my !== seq) return;
            if (!d.ok) { body.innerHTML = '<div class="alert alert-danger mb-0"><i class="bi bi-exclamation-triangle me-1"></i>' + App.esc(d.message || 'Gagal mengambil data.') + '</div>'; return; }
            body.innerHTML = views[tab](d); drawAll();
        });
    }
    document.getElementById('liveTabs').addEventListener('click', function (e) { var b = e.target.closest('[data-tab]'); if (!b) return; this.querySelectorAll('.nav-link').forEach(function (x) { x.classList.toggle('active', x === b); }); tab = b.dataset.tab; loadTab(); });
    loadTab();

    body.addEventListener('click', function (e) {
        var k = e.target.closest('[data-kick]'), f = e.target.closest('[data-iface]');
        if (k) {
            App.confirm({ title: 'Putus sesi?', text: "Sesi '" + k.dataset.label + "' akan diputus dari router.", ok: 'Ya, putus', icon: 'warning', danger: true }).then(function (r) {
                if (!r.isConfirmed) return;
                App.post(base + '/aksi/' + k.dataset.kick, { id: k.dataset.id, label: k.dataset.label }).then(function (d) { App.toast(d.ok ? 'success' : 'error', d.message); if (d.ok) loadTab(); });
            });
        }
        if (f) {
            var en = f.dataset.enable === '1';
            App.confirm({ title: (en ? 'Aktifkan' : 'Nonaktifkan') + ' interface?', text: "Interface '" + f.dataset.iface + "' akan " + (en ? 'diaktifkan.' : 'DINONAKTIFKAN — koneksi yang melewatinya akan terputus.'), ok: 'Ya, lanjutkan', icon: en ? 'question' : 'warning', danger: !en }).then(function (r) {
                if (!r.isConfirmed) return;
                App.post(base + '/aksi/iface', { name: f.dataset.iface, enable: en ? 1 : 0 }).then(function (d) { App.toast(d.ok ? 'success' : 'error', d.message); if (d.ok) loadTab(); });
            });
        }
    });


    function act(path, data) { return App.post(base + '/aksi/' + path, data).then(function (d) { App.toast(d.ok ? 'success' : 'error', d.message); if (d.ok) loadTab(); return d; }); }
    body.addEventListener('click', function (e) {
        var b = e.target.closest('[data-dhcp],[data-dhcp-add],[data-arp-comment]'); if (!b) return;
        if (b.matches('[data-dhcp-add]')) {
            var opts = '<option value="">(otomatis)</option>' + dhcpServers.map(function (n) { return '<option>' + App.esc(n) + '</option>'; }).join('');
            Swal.fire({ title: 'Tambah lease statis', showCancelButton: true, confirmButtonText: 'Simpan ke MikroTik', cancelButtonText: 'Batal', reverseButtons: true, focusConfirm: false,
                html: '<div class="text-start px-2"><label class="form-label small mb-1">IP</label><input id="la" class="form-control mb-2" placeholder="192.168.88.50"><label class="form-label small mb-1">MAC</label><input id="lm" class="form-control mb-2" placeholder="AA:BB:CC:DD:EE:FF"><label class="form-label small mb-1">DHCP server</label><select id="ls" class="form-select mb-2">' + opts + '</select><label class="form-label small mb-1">Komentar (mis. nama komputer)</label><input id="lc" class="form-control" maxlength="100" placeholder="PC Lab 01"></div>',
                preConfirm: function () { var v = { address: document.getElementById('la').value.trim(), mac: document.getElementById('lm').value.trim(), server: document.getElementById('ls').value, comment: document.getElementById('lc').value.trim() }; if (!v.address || !v.mac) { Swal.showValidationMessage('IP dan MAC wajib diisi'); return false; } return v; }
            }).then(function (r) { if (r.isConfirmed) act('dhcp-add', r.value); });
            return;
        }
        var id = b.dataset.id, label = b.dataset.label, cm = b.dataset.comment || '';
        if (b.matches('[data-arp-comment]') || b.dataset.dhcp === 'comment' || b.dataset.dhcp === 'static') {
            var kind = b.matches('[data-arp-comment]') ? 'arp-comment' : (b.dataset.dhcp === 'static' ? 'dhcp-static' : 'dhcp-comment');
            App.confirm({ title: kind === 'dhcp-static' ? 'Jadikan statis?' : 'Ubah komentar', text: kind === 'dhcp-static' ? "'" + label + "' akan memakai IP ini secara tetap (disimpan di MikroTik). Komentar (opsional):" : "Komentar untuk '" + label + "' (disimpan di MikroTik):", icon: 'question', ok: 'Simpan', input: 'text', inputValue: cm, inputAttributes: { maxlength: 100, placeholder: 'mis. PC Lab 01' } })
                .then(function (r) { if (r.isConfirmed) act(kind, { id: id, label: label, comment: r.value || '' }); });
        } else if (b.dataset.dhcp === 'remove') {
            App.confirm({ title: 'Hapus lease statis?', text: "Lease '" + label + "' dihapus dari MikroTik; perangkat akan mendapat IP dinamis.", ok: 'Ya, hapus', icon: 'warning', danger: true }).then(function (r) { if (r.isConfirmed) act('dhcp-remove', { id: id, label: label }); });
        }
    });

    document.getElementById('btnPoll').addEventListener('click', function () {
        var b = this; b.disabled = true;
        App.post(base + '/poll', {}).then(function (r) {
            b.disabled = false;
            if (r.ok) { App.toast('success', 'Poll berhasil: CPU ' + r.cpu + '%, ' + r.interfaces + ' interface, ' + r.new_logs + ' log baru.'); setTimeout(function () { location.reload(); }, 900); }
            else Swal.fire({ icon: 'error', title: 'Poll gagal', text: r.error || r.message || 'Router tidak dapat dihubungi.' });
        });
    });

    var rb = document.getElementById('rebootForm');
    if (rb) rb.addEventListener('submit', function (e) {
        e.preventDefault();
        App.confirm({ title: 'Reboot router?', text: 'Semua koneksi akan terputus beberapa menit.', icon: 'warning', ok: 'Lanjut', danger: true, input: 'password', inputLabel: 'Konfirmasi dengan password Anda', inputValidator: function (v) { if (!v) return 'Password wajib diisi'; } }).then(function (r) {
            if (!r.isConfirmed) return;
            App.post(base + '/aksi/reboot', { password: r.value }).then(function (d) { d.ok ? Swal.fire({ icon: 'success', title: 'Perintah dikirim', text: 'Router sedang reboot.' }) : Swal.fire({ icon: 'error', title: 'Gagal', text: d.message }); });
        });
    });
})();
</script>
<?= $this->endSection() ?>
