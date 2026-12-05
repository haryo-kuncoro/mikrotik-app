<?php
use App\Libraries\GroupEnforcer;
$act = can('group.act') && $full; $mng = can('group.manage'); $mngAll = $mng && $full;
$base = base_url('grup/' . $g['id']);
$dn = [1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab', 7 => 'Min'];
$form = static fn (string $path, string $label, string $icon, string $cls, string $confirm = '', string $title = '', bool $danger = false) =>
    '<form class="d-inline" method="post" action="' . base_url($path) . '"' . ($confirm ? ' data-confirm="' . esc($confirm, 'attr') . '" data-confirm-title="' . esc($title, 'attr') . '" data-confirm-ok="Ya, lanjutkan"' . ($danger ? ' data-danger' : '') : '') . '>' . csrf_field() . '<button class="btn btn-sm ' . $cls . '"><i class="bi bi-' . $icon . ' me-1"></i>' . $label . '</button></form>';
?>
<?= $this->extend('layouts/main') ?>
<?= $this->section('title') ?><?= esc($g['nama']) ?><?= $this->endSection() ?>
<?= $this->section('actions') ?><a class="btn btn-outline-secondary btn-sm" href="<?= base_url('grup') ?>"><i class="bi bi-arrow-left me-1"></i>Semua grup</a><?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php if (! $full): ?><div class="alert alert-warning small"><i class="bi bi-shield-lock me-1"></i>Grup ini juga memiliki <b><?= (int) $hidden ?></b> perangkat di router di luar akses akun Anda (disembunyikan). Anda dapat menambah/mengeluarkan perangkat di router Anda, tetapi aksi untuk seluruh grup (blokir, limit, reset, jadwal, ubah, hapus) hanya bisa dilakukan akun tanpa batasan router agar router lain tidak ikut terpengaruh.</div><?php endif; ?>
<div class="card mb-3"><div class="card-body d-flex flex-wrap gap-3 justify-content-between align-items-center">
    <div>
        <div class="d-flex align-items-center gap-2 mb-1"><?= view('groups/_state', ['state' => $g['eff_state']]) ?>
            <?php if ($g['eff_state'] === 'limited'): ?><span class="small">↓ <?= esc(GroupEnforcer::fmtKbps((int) $g['eff_down'])) ?> · ↑ <?= esc(GroupEnforcer::fmtKbps((int) $g['eff_up'])) ?> per perangkat</span><?php endif; ?></div>
        <div class="small text-secondary"><?= esc($g['deskripsi'] ?? '') ?><?= $g['eff_why'] ? ' · ' . esc($g['eff_why']) : '' ?></div>
        <div class="small text-secondary">Mode manual: <b><?= esc($g['mode']) ?></b><?= $g['mode'] === 'limited' ? ' (↓ ' . esc(GroupEnforcer::fmtKbps((int) $g['limit_down_kbps'])) . ' · ↑ ' . esc(GroupEnforcer::fmtKbps((int) $g['limit_up_kbps'])) . ')' : '' ?></div>
    </div>
    <?php if ($act): ?><div class="d-flex flex-wrap gap-2">
        <?= $form('grup/' . $g['id'] . '/blokir', 'Blokir semua', 'slash-circle', 'btn-danger', "Seluruh perangkat di grup '{$g['nama']}' akan diblokir di semua router-nya.", 'Blokir grup?', true) ?>
        <?= $form('grup/' . $g['id'] . '/buka', 'Buka blokir/limit', 'unlock', 'btn-success', "Mode manual grup dikembalikan normal.", 'Buka grup?') ?>
        <button class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#limitModal"><i class="bi bi-speedometer2 me-1"></i>Limit bandwidth</button>
        <?= $form('grup/' . $g['id'] . '/reset', 'Reset', 'arrow-counterclockwise', 'btn-outline-secondary', 'Semua blokir/limit dilepas dari router dan seluruh jadwal grup dinonaktifkan.', 'Reset grup?', true) ?>
        <?= $form('grup/' . $g['id'] . '/sinkron', 'Sinkron ulang', 'arrow-repeat', 'btn-outline-primary') ?>
    </div><?php endif; ?>
</div></div>

<ul class="nav nav-tabs mb-3">
    <?php foreach (['anggota' => 'Anggota (' . count($members) . ')', 'jadwal' => 'Jadwal (' . count($schedules) . ')', 'trafik' => 'Trafik'] as $k => $lb): ?>
    <li class="nav-item"><a class="nav-link <?= $tab === $k ? 'active' : '' ?>" href="<?= $base ?>?tab=<?= $k ?>"><?= $lb ?></a></li><?php endforeach; ?>
    <?php if (can('domain.view')): ?><li class="nav-item"><a class="nav-link" href="<?= site_url('situs') ?>?grup=<?= (int) $g['id'] ?>"><i class="bi bi-globe2 me-1"></i>Situs</a></li><?php endif; ?>
</ul>

<?php if ($tab === 'anggota'): ?>
<div class="card">
    <?php if ($mng): ?><div class="card-header d-flex flex-wrap gap-2 justify-content-between">
        <a class="btn btn-sm btn-primary" href="<?= $base ?>/impor"><i class="bi bi-download me-1"></i>Impor dari router (DHCP/Hotspot/PPP)</a>
        <form class="d-flex flex-wrap gap-2" method="post" action="<?= $base ?>/anggota/tambah"><?= csrf_field() ?>
            <select class="form-select form-select-sm w-auto" name="router_id" required><?php foreach ($routers as $r): ?><option value="<?= $r['id'] ?>"><?= esc($r['nama']) ?></option><?php endforeach; ?></select>
            <input class="form-control form-control-sm mono" style="width:160px" name="mac" placeholder="AA:BB:CC:DD:EE:FF" required>
            <input class="form-control form-control-sm" style="width:140px" name="hostname" placeholder="Hostname">
            <input class="form-control form-control-sm" style="width:120px" name="ip" placeholder="IP (opsional)">
            <button class="btn btn-sm btn-outline-primary"><i class="bi bi-plus-lg"></i> Tambah manual</button>
        </form></div><?php endif; ?>
    <div class="table-responsive"><table class="table table-hover">
        <thead><tr><th>Hostname</th><th>MAC</th><th>IP</th><th>Router</th><th>Status di router</th><?php if ($mng): ?><th class="text-end">Aksi</th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach ($members as $m): $ok = $m['applied_state'] === $g['eff_state']; ?>
            <tr><td><?= esc($m['hostname'] ?: '—') ?></td><td class="mono"><?= esc($m['mac']) ?></td><td class="mono"><?= esc($m['applied_ip'] ?: ($m['ip'] ?: '—')) ?></td><td><?= esc($m['router_nama']) ?></td>
                <td><?= $m['applied_state'] ? view('groups/_state', ['state' => $m['applied_state']]) : '<span class="badge badge-soft-secondary">Belum</span>' ?>
                    <?php if (! $ok): ?><i class="bi bi-exclamation-triangle text-warning ms-1" title="Belum sama dengan status grup"></i><?php endif; ?>
                    <?php if (! empty($m['sync_msg'])): ?><div class="small text-secondary"><?= esc($m['sync_msg']) ?></div><?php endif; ?></td>
                <?php if ($mng): ?><td class="text-end"><form class="d-inline" method="post" action="<?= $base ?>/anggota/<?= $m['id'] ?>/hapus" data-confirm="Perangkat dikeluarkan dari grup dan blokir/limit-nya dilepas dari router." data-confirm-title="Keluarkan perangkat?" data-confirm-ok="Ya, keluarkan" data-danger><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger"><i class="bi bi-x-lg"></i></button></form></td><?php endif; ?></tr>
        <?php endforeach; ?>
        <?php if (! $members): ?><tr><td colspan="6" class="empty"><i class="bi bi-hdd-network"></i>Belum ada anggota.</td></tr><?php endif; ?>
        </tbody></table></div>
</div>

<?php elseif ($tab === 'jadwal'): ?>
<div class="row g-3">
<div class="col-lg-7"><div class="card"><div class="table-responsive"><table class="table">
    <thead><tr><th>Aksi</th><th>Hari</th><th>Jam</th><th>Status</th><?php if ($mngAll): ?><th class="text-end">Aksi</th><?php endif; ?></tr></thead><tbody>
    <?php foreach ($schedules as $s): ?>
        <tr><td><?= $s['action'] === 'block' ? '<span class="badge badge-soft-danger">Blokir</span>' : '<span class="badge badge-soft-warning">Limit</span><div class="small text-secondary">↓ ' . esc(GroupEnforcer::fmtKbps((int) $s['limit_down_kbps'])) . ' · ↑ ' . esc(GroupEnforcer::fmtKbps((int) $s['limit_up_kbps'])) . '</div>' ?></td>
            <td class="small"><?= esc(implode(', ', array_map(static fn ($d) => $dn[(int) $d] ?? $d, explode(',', $s['days'])))) ?></td>
            <td class="mono small"><?= esc($s['start_time']) ?>–<?= esc($s['end_time']) ?><?= $s['end_time'] <= $s['start_time'] ? ' <span class="text-secondary">(lewat tengah malam)</span>' : '' ?></td>
            <td><?= $s['is_active'] ? '<span class="badge badge-soft-success">Aktif</span>' : '<span class="badge badge-soft-secondary">Nonaktif</span>' ?></td>
            <?php if ($mngAll): ?><td class="text-end text-nowrap">
                <form class="d-inline" method="post" action="<?= $base ?>/jadwal/<?= $s['id'] ?>/toggle"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary"><i class="bi bi-power"></i></button></form>
                <form class="d-inline" method="post" action="<?= $base ?>/jadwal/<?= $s['id'] ?>/hapus" data-confirm="Jadwal ini dihapus." data-confirm-title="Hapus jadwal?" data-confirm-ok="Ya, hapus" data-danger><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash3"></i></button></form></td><?php endif; ?></tr>
    <?php endforeach; ?>
    <?php if (! $schedules): ?><tr><td colspan="5" class="empty"><i class="bi bi-calendar-week"></i>Belum ada jadwal.</td></tr><?php endif; ?>
    </tbody></table></div></div></div>
<?php if ($mngAll): ?><div class="col-lg-5"><form class="card" method="post" action="<?= $base ?>/jadwal/tambah"><?= csrf_field() ?>
    <div class="card-header fw-semibold">Tambah jadwal</div>
    <div class="card-body"><div class="row g-2">
        <div class="col-12"><label class="form-label">Aksi</label><select class="form-select form-select-sm" name="action" id="sAct"><option value="block">Blokir</option><option value="limit">Limit bandwidth</option></select></div>
        <div class="col-12"><label class="form-label">Hari</label><div class="d-flex flex-wrap gap-2"><?php foreach ($dn as $i => $lb): ?><label class="form-check"><input class="form-check-input" type="checkbox" name="days[]" value="<?= $i ?>" checked> <?= $lb ?></label><?php endforeach; ?></div></div>
        <div class="col-6"><label class="form-label">Mulai</label><input type="time" class="form-control form-control-sm" name="start_time" value="22:00" required></div>
        <div class="col-6"><label class="form-label">Selesai</label><input type="time" class="form-control form-control-sm" name="end_time" value="05:00" required></div>
        <div class="col-6 lim d-none"><label class="form-label">Download (Mbps)</label><input class="form-control form-control-sm" name="down_mbps" placeholder="mis. 2"></div>
        <div class="col-6 lim d-none"><label class="form-label">Upload (Mbps)</label><input class="form-control form-control-sm" name="up_mbps" placeholder="mis. 1"></div>
        <div class="col-12 form-text">Jika jam selesai ≤ jam mulai, jadwal berlanjut melewati tengah malam (hari mulai yang dihitung). Jam mengikuti zona waktu server.</div>
    </div></div>
    <div class="card-footer text-end"><button class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Tambah</button></div>
</form></div><?php endif; ?>
</div>

<?php else: ?>
<div class="card">
    <div class="card-header d-flex gap-2 align-items-center"><span class="small text-secondary">Periode:</span>
        <?php foreach ([1 => 'Hari ini', 7 => '7 hari', 30 => '30 hari', 90 => '90 hari'] as $d => $lb): ?><a class="btn btn-sm <?= $days === $d ? 'btn-primary' : 'btn-outline-secondary' ?>" href="<?= $base ?>?tab=trafik&hari=<?= $d ?>"><?= $lb ?></a><?php endforeach; ?></div>
    <div class="table-responsive"><table class="table table-hover">
        <thead><tr><th>Hostname</th><th>MAC</th><th>Router</th><th class="text-end">Download</th><th class="text-end">Upload</th><th class="text-end">Total</th></tr></thead><tbody>
        <?php $sd = $su = 0; foreach ($members as $m): $t = $traffic[$m['id']] ?? ['down' => 0, 'up' => 0]; $sd += $t['down']; $su += $t['up']; ?>
            <tr><td><?= esc($m['hostname'] ?: '—') ?></td><td class="mono"><?= esc($m['mac']) ?></td><td><?= esc($m['router_nama']) ?></td><td class="text-end"><?= esc(fmt_bytes($t['down'])) ?></td><td class="text-end"><?= esc(fmt_bytes($t['up'])) ?></td><td class="text-end fw-semibold"><?= esc(fmt_bytes($t['down'] + $t['up'])) ?></td></tr>
        <?php endforeach; ?>
        <?php if (! $members): ?><tr><td colspan="6" class="empty"><i class="bi bi-graph-up"></i>Belum ada anggota.</td></tr><?php else: ?>
            <tr class="fw-semibold"><td colspan="3">Total grup</td><td class="text-end"><?= esc(fmt_bytes($sd)) ?></td><td class="text-end"><?= esc(fmt_bytes($su)) ?></td><td class="text-end"><?= esc(fmt_bytes($sd + $su)) ?></td></tr><?php endif; ?>
        </tbody></table></div>
    <div class="card-footer small text-secondary">Sumber: rekap harian trafik perangkat (butuh "Lacak perangkat" aktif; Traffic Flow memberi cakupan paling lengkap).</div>
</div>
<?php endif; ?>

<?php if ($act): ?>
<div class="modal fade" id="limitModal" tabindex="-1"><div class="modal-dialog"><form class="modal-content" method="post" action="<?= $base ?>/limit"><?= csrf_field() ?>
    <div class="modal-header"><h5 class="modal-title">Limit bandwidth per perangkat</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body"><div class="row g-3">
        <div class="col-6"><label class="form-label">Download (Mbps)</label><input class="form-control" name="down_mbps" value="<?= $g['limit_down_kbps'] ? esc(rtrim(rtrim(number_format($g['limit_down_kbps'] / 1000, 3, '.', ''), '0'), '.')) : '' ?>" placeholder="mis. 5"></div>
        <div class="col-6"><label class="form-label">Upload (Mbps)</label><input class="form-control" name="up_mbps" value="<?= $g['limit_up_kbps'] ? esc(rtrim(rtrim(number_format($g['limit_up_kbps'] / 1000, 3, '.', ''), '0'), '.')) : '' ?>" placeholder="mis. 2"></div>
        <div class="col-12 form-text">Batas berlaku untuk <b>tiap perangkat</b> di grup. Kosongkan salah satu untuk tanpa batas arah itu. Berupa Simple Queue di router; trafik yang di-FastTrack tidak terkena queue.</div>
    </div></div>
    <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button class="btn btn-warning">Terapkan limit</button></div>
</form></div></div>
<?php endif; ?>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script nonce="<?= csp_nonce() ?>">(function(){var s=document.getElementById('sAct');if(!s)return;function f(){document.querySelectorAll('.lim').forEach(e=>e.classList.toggle('d-none',s.value!=='limit'))}s.addEventListener('change',f);f();})();</script>
<?= $this->endSection() ?>
