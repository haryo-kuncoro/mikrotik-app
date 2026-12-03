<?php $edit = $router !== null; $v = static fn ($k, $d = '') => old($k) ?? ($router[$k] ?? $d); ?>
<?= $this->extend('layouts/main') ?>
<?= $this->section('title') ?><?= $edit ? 'Ubah router' : 'Tambah router' ?><?= $this->endSection() ?>
<?= $this->section('content') ?>
<div class="row g-3">
<div class="col-lg-8">
<form class="card" id="routerForm" method="post" action="<?= base_url($edit ? 'router/' . $router['id'] . '/ubah' : 'router/simpan') ?>" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= $edit ? (int) $router['id'] : 0 ?>">
    <div class="card-header"><i class="bi bi-hdd-network text-accent"></i> Data router</div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-6"><label class="form-label">Nama router *</label><input class="form-control" name="nama" value="<?= esc($v('nama')) ?>" maxlength="100" required placeholder="mis. RB4011 Kantor Pusat"></div>
            <div class="col-md-6"><label class="form-label">Lokasi</label><input class="form-control" name="lokasi" value="<?= esc($v('lokasi')) ?>" maxlength="150" placeholder="mis. Gedung A lantai 2"></div>
            <div class="col-md-5"><label class="form-label">IP / Hostname *</label><input class="form-control mono" name="host" id="f_host" value="<?= esc($v('host')) ?>" maxlength="150" required placeholder="192.168.88.1"></div>
            <div class="col-md-3"><label class="form-label">Port API *</label><input class="form-control" type="number" name="port" id="f_port" value="<?= esc($v('port', 8728)) ?>" min="1" max="65535" required><div class="form-text">8728 (API) / 8729 (API-SSL)</div></div>
            <div class="col-md-4"><label class="form-label">Interval polling (detik) *</label><input class="form-control" type="number" name="poll_interval" value="<?= esc($v('poll_interval', 60)) ?>" min="10" max="3600" required></div>
            <div class="col-md-6"><label class="form-label">Username API *</label><input class="form-control" name="api_username" id="f_user" value="<?= esc($v('api_username')) ?>" maxlength="60" required placeholder="monitor"></div>
            <div class="col-md-6"><label class="form-label">Password API <?= $edit ? '' : '*' ?></label><input class="form-control" type="password" name="api_password" id="f_pass" autocomplete="new-password" <?= $edit ? '' : 'required' ?> placeholder="<?= $edit && ! empty($router['has_password']) ? '•••••••• (kosongkan bila tidak diubah)' : '' ?>"><div class="form-text">Disimpan terenkripsi (AES-256-GCM).</div></div>
            <div class="col-md-6"><label class="form-label">IP sumber Traffic Flow (opsional)</label><input class="form-control mono" name="flow_ip" value="<?= esc($v('flow_ip')) ?>" maxlength="45" placeholder="kosong = sama dengan Host"><div class="form-text">Alamat IP router yang tampil sebagai pengirim paket Traffic Flow di server ini. Isi bila berbeda dari Host (mis. router di belakang NAT/VPN).</div></div>
            <div class="col-md-6"><label class="form-label">Interface WAN (opsional)</label><input class="form-control mono" name="wan_interface" value="<?= esc($v('wan_interface')) ?>" maxlength="60" placeholder="mis. ether1 atau pppoe-out1"><div class="form-text">Dipakai untuk menghitung total trafik &amp; laporan. Kosong = jumlah semua interface fisik.</div></div>
            <div class="col-md-6 d-flex flex-column justify-content-center gap-2">
                <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="f_ssl" name="use_ssl" value="1" <?= $v('use_ssl') ? 'checked' : '' ?>><label class="form-check-label" for="f_ssl">Gunakan API-SSL (port 8729)</label></div>
                <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="f_ver" name="ssl_verify" value="1" <?= $v('ssl_verify') ? 'checked' : '' ?>><label class="form-check-label" for="f_ver">Verifikasi sertifikat SSL</label></div>
                <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="f_act" name="is_active" value="1" <?= (! $edit || $v('is_active')) ? 'checked' : '' ?>><label class="form-check-label" for="f_act">Aktifkan pemantauan</label></div>
            </div>
            <div class="col-12"><label class="form-label">Catatan</label><textarea class="form-control" name="catatan" rows="2" maxlength="1000"><?= esc($v('catatan')) ?></textarea></div>
        </div>
    </div>
    <div class="card-footer d-flex flex-wrap gap-2">
        <button class="btn btn-outline-accent" type="button" id="btnTest" data-no-lock><i class="bi bi-plug me-1"></i>Tes koneksi</button>
        <a class="btn btn-outline-secondary ms-auto" href="<?= base_url('router') ?>">Batal</a>
        <button class="btn btn-primary" type="submit"><i class="bi bi-save me-1"></i>Simpan</button>
    </div>
</form>
</div>
<div class="col-lg-4">
    <div class="card"><div class="card-header"><i class="bi bi-info-circle text-accent"></i> Cara cepat menyiapkan MikroTik</div>
    <div class="card-body small">
        <p>Jalankan di <strong>Terminal Winbox/WebFig</strong> router (ganti password &amp; IP server):</p>
        <div class="code-block" id="mtCmd">/user group add name=monitor policy=read,api
/user add name=monitor group=monitor password=GantiPasswordKuat123 address=IP_SERVER_APLIKASI/32
/ip service set api disabled=no address=IP_SERVER_APLIKASI/32</div>
        <button class="btn btn-sm btn-outline-secondary mt-2" type="button" data-copy="#mtCmd"><i class="bi bi-clipboard me-1"></i>Salin</button>
        <p class="mt-3 mb-1">Untuk fitur <em>putus pengguna / aktif-nonaktif interface</em>, grup perlu policy <code>write</code> (lihat panduan). Panduan lengkap ada di <code>PANDUAN-MIKROTIK.md</code>.</p>
    </div></div>
</div>
</div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script nonce="<?= csp_nonce() ?>">
(function () {
    var ssl = document.getElementById('f_ssl'), port = document.getElementById('f_port');
    ssl.addEventListener('change', function () { if (ssl.checked && port.value === '8728') port.value = 8729; else if (!ssl.checked && port.value === '8729') port.value = 8728; });
    document.getElementById('btnTest').addEventListener('click', function () {
        var b = this; b.disabled = true;
        Swal.fire({ title: 'Menguji koneksi…', text: 'Menghubungi router', allowOutsideClick: false, didOpen: function () { Swal.showLoading(); } });
        var f = document.getElementById('routerForm');
        App.post('<?= base_url('router/tes-koneksi') ?>', {
            id: f.elements.id.value, host: f.elements.host.value, port: f.elements.port.value, api_username: f.elements.api_username.value,
            api_password: f.elements.api_password.value, use_ssl: ssl.checked ? 1 : '', ssl_verify: document.getElementById('f_ver').checked ? 1 : ''
        }).then(function (r) {
            b.disabled = false;
            if (r.ok) Swal.fire({ icon: 'success', title: 'Terhubung!', html: '<div class="text-start small">Identity: <b>' + App.esc(r.identity) + '</b><br>Board: ' + App.esc(r.board) + '<br>RouterOS: ' + App.esc(r.version) + '<br>Uptime: ' + App.esc(r.uptime) + '<br>CPU: ' + App.esc(r.cpu) + '<br>Waktu respons: ' + r.ms + ' ms</div>' });
            else Swal.fire({ icon: 'error', title: 'Gagal terhubung', html: '<div class="text-start small"><b>' + App.esc(r.message || 'Error') + '</b>' + (r.hint ? '<hr class="my-2">' + App.esc(r.hint) : '') + '</div>' });
        }).catch(function () { b.disabled = false; Swal.fire({ icon: 'error', title: 'Error', text: 'Permintaan gagal.' }); });
    });
})();
</script>
<?= $this->endSection() ?>
