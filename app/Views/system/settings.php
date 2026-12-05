<?php $o = static fn ($k) => old($k) ?? ($s[$k] ?? ''); ?>
<?= $this->extend('layouts/main') ?>
<?= $this->section('title') ?>Pengaturan<?= $this->endSection() ?>
<?= $this->section('content') ?>
<form method="post" action="<?= base_url('sistem/pengaturan') ?>" autocomplete="off">
<?= csrf_field() ?>
<div class="row g-3">
<div class="col-xl-6">
    <div class="card mb-3"><div class="card-header"><i class="bi bi-telegram text-accent"></i> Notifikasi Telegram</div><div class="card-body"><div class="row g-3">
        <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="te" name="telegram_enabled" value="1" <?= $o('telegram_enabled') === '1' ? 'checked' : '' ?>><label class="form-check-label" for="te">Aktifkan notifikasi (router down, CPU/memori tinggi, lonjakan trafik, log berisiko, login mencurigakan)</label></div></div>
        <div class="col-12"><label class="form-label">Token bot <?= $s['telegram_token_set'] ? '<span class="badge badge-soft-success">tersimpan</span>' : '' ?></label><input class="form-control mono" type="password" name="telegram_token" autocomplete="new-password" placeholder="<?= $s['telegram_token_set'] ? '•••••• (kosongkan bila tidak diubah)' : '123456789:AAxxxxxxxx' ?>"></div>
        <div class="col-12"><label class="form-label">Chat ID (pisahkan dengan koma)</label><input class="form-control mono" name="telegram_chat_ids" value="<?= esc($o('telegram_chat_ids')) ?>" placeholder="123456789,-1001234567890"></div>
        <div class="col-12"><button class="btn btn-outline-accent" type="button" id="btnTg" data-no-lock><i class="bi bi-send me-1"></i>Kirim pesan tes</button> <small class="text-secondary ms-2">Simpan pengaturan dulu bila baru mengubah token.</small></div>
    </div></div></div>

    <div class="card mb-3"><div class="card-header"><i class="bi bi-bell text-accent"></i> Ambang peringatan</div><div class="card-body">
        <div class="alert alert-info py-2 small mb-3"><i class="bi bi-info-circle me-1"></i>Isi <b>0</b> pada ambang yang berlabel “0 = nonaktif” untuk mematikan peringatan tersebut. Perubahan berlaku pada polling berikutnya (maks. ±1 menit).</div>
        <div class="row g-3">
        <div class="col-6"><label class="form-label">CPU tinggi (%)</label><input class="form-control" type="number" name="thr_cpu" value="<?= esc($o('thr_cpu')) ?>" min="0" max="100" required><div class="form-text">Peringatan bila CPU router ≥ nilai ini. <b>0 = nonaktif.</b></div></div>
        <div class="col-6"><label class="form-label">… selama (polling berturut)</label><input class="form-control" type="number" name="thr_cpu_samples" value="<?= esc($o('thr_cpu_samples')) ?>" min="1" max="30" required><div class="form-text">Harus tinggi terus-menerus selama n polling, agar lonjakan sesaat tidak memicu peringatan.</div></div>
        <div class="col-6"><label class="form-label">Memori tinggi (%)</label><input class="form-control" type="number" name="thr_mem" value="<?= esc($o('thr_mem')) ?>" min="0" max="100" required><div class="form-text">Peringatan bila pemakaian memori ≥ nilai ini. <b>0 = nonaktif.</b></div></div>
        <div class="col-6"><label class="form-label">Cooldown notifikasi (menit)</label><input class="form-control" type="number" name="alert_cooldown" value="<?= esc($o('alert_cooldown')) ?>" min="1" max="1440" required><div class="form-text">Jeda minimum sebelum peringatan jenis yang sama (pada router yang sama) dibuat/dikirim lagi.</div></div>
        <div class="col-12"><hr class="my-1"></div>
        <div class="col-6"><label class="form-label">Lonjakan trafik (× rata-rata 24 jam)</label><input class="form-control" type="number" step="0.1" name="thr_traffic_factor" value="<?= esc($o('thr_traffic_factor')) ?>" min="0" max="100" required><div class="form-text">Peringatan bila trafik router (↓+↑) selama 3 polling berturut-turut lebih besar dari <i>nilai ini × rata-rata trafik 24 jam terakhir</i>. Contoh 3 → ambang = 3× rata-rata. Makin kecil makin sensitif. <b>0 = nonaktif.</b></div></div>
        <div class="col-6"><label class="form-label">Batas minimum lonjakan (Mbps)</label><input class="form-control" type="number" step="0.1" name="thr_traffic_min_mbps" value="<?= esc($o('thr_traffic_min_mbps')) ?>" min="0" required><div class="form-text"><b>Lantai pengaman</b> agar router yang sepi tidak sering memberi alarm palsu. Ambang efektif = <i>yang terbesar</i> antara (faktor × rata-rata) dan batas ini. Contoh: rata-rata 1 Mbps × 3 = 3 Mbps, tetapi batas minimum 10 Mbps → alarm baru muncul bila trafik &gt; 10 Mbps. Isi 0 untuk tanpa lantai (murni faktor).</div></div>
        <div class="col-6"><label class="form-label">Trafik turun drastis (% dari rata-rata 24 jam)</label><input class="form-control" type="number" step="0.1" name="thr_traffic_drop_pct" value="<?= esc($o('thr_traffic_drop_pct')) ?>" min="0" max="99.9" required><div class="form-text">Peringatan bila selama 5 polling berturut-turut trafik di bawah persentase ini dari rata-rata (indikasi uplink/ISP bermasalah). Hanya berlaku bila rata-rata di atas batas minimum. <b>0 = nonaktif.</b></div></div>
        <div class="col-6"><label class="form-label">Perangkat dengan trafik tinggi (Mbps)</label><input class="form-control" type="number" step="1" name="thr_device_mbps" value="<?= esc($o('thr_device_mbps')) ?>" min="0" required><div class="form-text">Peringatan bila satu perangkat (hotspot/PPP/Flow) melewati laju ini pada pembacaan terakhir. <b>0 = nonaktif.</b></div></div>
        <div class="col-12"><hr class="my-1"></div>
        <div class="col-12"><label class="form-label">Login gagal / 10 menit memicu peringatan</label><input class="form-control" type="number" name="thr_failed_login" value="<?= esc($o('thr_failed_login')) ?>" min="0" max="1000" required><div class="form-text">Jumlah percobaan login gagal (semua akun) dalam 10 menit yang dianggap serangan. <b>0 = nonaktif.</b></div></div>
        <div class="col-12"><label class="form-label">Kata kunci log berisiko (pisahkan koma)</label><textarea class="form-control" name="risky_keywords" rows="2"><?= esc($o('risky_keywords')) ?></textarea><div class="form-text">Log level <em>error</em>/<em>critical</em> selalu dianggap berisiko.</div></div>
    </div></div></div>
</div>

<div class="col-xl-6">
    <div class="card mb-3"><div class="card-header"><i class="bi bi-clock-history text-accent"></i> Jadwal polling (cron)</div><div class="card-body">
        <p class="small">Agar data dikumpulkan terus-menerus, jadwalkan salah satu (tiap <strong>1 menit</strong>):</p>
        <label class="form-label">A. Cron CLI (disarankan — VPS / cPanel "Cron Jobs")</label>
        <div class="code-block mb-1" id="cronCli">* * * * * <?= esc($cronCmd) ?> >/dev/null 2>&1</div>
        <button class="btn btn-sm btn-outline-secondary mb-3" type="button" data-copy="#cronCli"><i class="bi bi-clipboard"></i> Salin</button>
        <label class="form-label d-block">B. Cron web (hosting tanpa CLI / layanan cron eksternal)</label>
        <div class="code-block mb-1" id="cronWeb"><?= esc($cronUrl) ?></div>
        <button class="btn btn-sm btn-outline-secondary" type="button" data-copy="#cronWeb"><i class="bi bi-clipboard"></i> Salin</button>
        <button class="btn btn-sm btn-outline-danger" type="submit" formaction="<?= base_url('sistem/pengaturan/token-cron') ?>" formnovalidate data-no-lock>Buat ulang token</button>
        <p class="small text-secondary mt-2 mb-0">Token ini rahasia. Mengubah token membuat URL lama tidak berlaku.</p>
    </div></div>

    <?php $fs = $s['flow_stat']; $alive = $fs && (time() - (int) $fs['at']) < 40; ?>
    <div class="card mb-3"><div class="card-header"><i class="bi bi-broadcast text-accent"></i> Status Traffic Flow (perangkat DHCP/LAN)
        <span class="ms-auto badge <?= $alive ? 'badge-soft-success' : 'badge-soft-danger' ?>"><?= $alive ? 'Collector aktif' : 'Collector mati' ?></span></div><div class="card-body small">
        <?php if (! $alive): ?>
            <p class="mb-2">Proses penerima belum berjalan. Jalankan di server (lihat PANDUAN-MIKROTIK.md bagian "Traffic Flow"):</p>
            <div class="code-block mb-2">php <?= esc(ROOTPATH) ?>spark mikrotik:flow</div>
        <?php endif; ?>
        <?php if ($fs && $fs['routers']): ?>
            <table class="table table-sm mb-2"><thead><tr><th>Router</th><th>Paket terakhir</th><th class="text-end">Paket</th><th class="text-end">Flow</th></tr></thead><tbody>
            <?php foreach ($fs['routers'] as $rid => $r): ?>
                <tr><td><?= esc($routers[$rid] ?? '#' . $rid) ?></td>
                    <td><?= time() - (int) $r['last_at'] < 90 ? '<span class="text-success">' . (time() - (int) $r['last_at']) . ' dtk lalu</span>' : '<span class="text-danger">' . (time() - (int) $r['last_at']) . ' dtk lalu</span>' ?>
                        <?php if ((int) $r['version'] !== 5): ?><br><span class="text-danger">Versi NetFlow <?= (int) $r['version'] ?> tidak didukung — atur <code>version=5</code> di router.</span><?php endif; ?></td>
                    <td class="text-end"><?= number_format((int) $r['packets']) ?></td><td class="text-end"><?= number_format((int) $r['flows']) ?></td></tr>
            <?php endforeach; ?>
            </tbody></table>
        <?php elseif ($alive): ?>
            <p class="mb-2 text-warning">Collector aktif tetapi belum menerima paket dari router mana pun. Periksa konfigurasi <code>/ip traffic-flow</code> dan firewall.</p>
        <?php endif; ?>
        <?php if ($fs && (int) $fs['rejected'] > 0): ?>
            <p class="mb-0 text-warning">Ada <?= number_format((int) $fs['rejected']) ?> paket dari sumber tak dikenal (terakhir: <code><?= esc($fs['last_rejected']) ?></code>) yang diabaikan. Jika itu router Anda, isi kolom "IP sumber Traffic Flow" di menu Router → Ubah.</p>
        <?php endif; ?>
    </div></div>

    <div class="card mb-3"><div class="card-header"><i class="bi bi-shield-lock text-accent"></i> Keamanan login</div><div class="card-body"><div class="row g-3">
        <div class="col-6"><label class="form-label">Maks. percobaan gagal</label><input class="form-control" type="number" name="login_max_attempts" value="<?= esc($o('login_max_attempts')) ?>" min="3" max="50" required></div>
        <div class="col-6"><label class="form-label">Durasi blokir (menit)</label><input class="form-control" type="number" name="login_lock_minutes" value="<?= esc($o('login_lock_minutes')) ?>" min="1" max="1440" required></div>
        <div class="col-12"><label class="form-label">Verifikasi "Saya bukan robot"</label>
            <select class="form-select" name="captcha_mode" id="capMode"><option value="local" <?= $o('captcha_mode') === 'local' ? 'selected' : '' ?>>Bawaan (kotak centang + pengecekan perilaku) — tanpa akun luar</option><option value="turnstile" <?= $o('captcha_mode') === 'turnstile' ? 'selected' : '' ?>>Cloudflare Turnstile (lebih kuat, gratis)</option></select></div>
        <div class="col-md-6 ts"><label class="form-label">Turnstile Site key</label><input class="form-control mono" name="turnstile_site" value="<?= esc($o('turnstile_site')) ?>"></div>
        <div class="col-md-6 ts"><label class="form-label">Turnstile Secret key <?= $s['turnstile_secret_set'] ? '<span class="badge badge-soft-success">tersimpan</span>' : '' ?></label><input class="form-control mono" type="password" name="turnstile_secret" autocomplete="new-password" placeholder="<?= $s['turnstile_secret_set'] ? '•••••• (kosongkan bila tidak diubah)' : '' ?>"></div>
    </div></div></div>

    <div class="card mb-3"><div class="card-header"><i class="bi bi-hdd-stack text-accent"></i> Penyimpanan &amp; umum</div><div class="card-body"><div class="row g-3">
        <div class="col-12"><label class="form-label">Nama aplikasi</label><input class="form-control" name="app_name" value="<?= esc($o('app_name')) ?>" maxlength="60" required></div>
        <div class="col-6"><label class="form-label">Simpan sampel trafik mentah (hari)</label><input class="form-control" type="number" name="retention_samples_days" value="<?= esc($o('retention_samples_days')) ?>" min="1" required></div>
        <div class="col-6"><label class="form-label">Simpan log router (hari)</label><input class="form-control" type="number" name="retention_logs_days" value="<?= esc($o('retention_logs_days')) ?>" min="1" required></div>
        <div class="col-6"><label class="form-label">Simpan peringatan (hari)</label><input class="form-control" type="number" name="retention_alerts_days" value="<?= esc($o('retention_alerts_days')) ?>" min="1" required></div>
        <div class="col-6"><label class="form-label">Simpan audit log (hari, 0 = selamanya)</label><input class="form-control" type="number" name="retention_audit_days" value="<?= esc($o('retention_audit_days')) ?>" min="0" required></div>
        <div class="col-6"><label class="form-label">Simpan trafik per perangkat (hari)</label><input class="form-control" type="number" name="retention_devices_days" value="<?= esc($o('retention_devices_days')) ?>" min="1" required></div>
        <div class="col-6 d-flex flex-column justify-content-center gap-1">
            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="td" name="track_devices" value="1" <?= $o('track_devices') === '1' ? 'checked' : '' ?>><label class="form-check-label" for="td">Lacak trafik per perangkat</label></div>
            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="fe" name="flow_enabled" value="1" <?= $o('flow_enabled') === '1' ? 'checked' : '' ?>><label class="form-check-label" for="fe">Terima Traffic Flow (perangkat DHCP/LAN)</label></div>
        </div>
        <div class="col-6"><label class="form-label">Simpan aktivitas situs (hari)</label><input class="form-control" type="number" name="retention_domains_days" value="<?= esc($o('retention_domains_days')) ?>" min="1" max="3650" required></div>
        <div class="col-6 d-flex align-items-center"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="tdm" name="track_domains" value="1" <?= $o('track_domains') === '1' ? 'checked' : '' ?>><label class="form-check-label" for="tdm">Deteksi domain/situs yang diakses (pasif)</label></div></div>
        <div class="col-6"><label class="form-label">Port UDP Traffic Flow</label><input class="form-control" type="number" name="flow_port" value="<?= esc($o('flow_port')) ?>" min="1" max="65535" required><div class="form-text">Berubah setelah proses <code>mikrotik:flow</code> dijalankan ulang.</div></div>
        <div class="col-12 small text-secondary">Rekap trafik per jam untuk laporan harian/mingguan/bulanan/tahunan <strong>disimpan permanen</strong> dan tidak terpengaruh pengaturan di atas.</div>
        <div class="col-6 d-flex align-items-center"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="ba" name="backup_auto" value="1" <?= $o('backup_auto') === '1' ? 'checked' : '' ?>><label class="form-check-label" for="ba">Backup otomatis harian</label></div></div>
        <div class="col-6"><label class="form-label">Jumlah backup otomatis disimpan</label><input class="form-control" type="number" name="backup_keep" value="<?= esc($o('backup_keep')) ?>" min="1" required></div>
    </div></div></div>
</div>
</div>
<div class="text-end mt-1"><button class="btn btn-primary btn-lg" type="submit"><i class="bi bi-save me-1"></i>Simpan pengaturan</button></div>
</form>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script nonce="<?= csp_nonce() ?>">
(function () {
    var m = document.getElementById('capMode'), ts = document.querySelectorAll('.ts');
    function sync() { ts.forEach(function (e) { e.style.display = m.value === 'turnstile' ? '' : 'none'; }); } m.addEventListener('change', sync); sync();
    document.getElementById('btnTg').addEventListener('click', function () {
        var b = this; b.disabled = true;
        App.post('<?= base_url('sistem/pengaturan/tes-telegram') ?>', {}).then(function (r) { b.disabled = false; Swal.fire({ icon: r.ok ? 'success' : 'error', title: r.ok ? 'Berhasil' : 'Gagal', text: r.message }); });
    });
})();
</script>
<?= $this->endSection() ?>
