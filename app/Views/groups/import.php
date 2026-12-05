<?= $this->extend('layouts/main') ?>
<?= $this->section('title') ?>Impor perangkat — <?= esc($g['nama']) ?><?= $this->endSection() ?>
<?= $this->section('actions') ?><a class="btn btn-outline-secondary btn-sm" href="<?= base_url('grup/' . $g['id']) ?>"><i class="bi bi-arrow-left me-1"></i>Kembali</a><?= $this->endSection() ?>
<?= $this->section('content') ?>
<div class="card">
    <div class="card-header"><form class="d-flex flex-wrap gap-2 w-100" method="get">
        <select class="form-select form-select-sm w-auto" name="router"><?php foreach ($routers as $r): ?><option value="<?= $r['id'] ?>" <?= (int) $r['id'] === $rid ? 'selected' : '' ?>><?= esc($r['nama']) ?></option><?php endforeach; ?></select>
        <select class="form-select form-select-sm w-auto" name="sumber"><option value="">Semua sumber</option><?php foreach (['dhcp' => 'DHCP', 'hotspot' => 'Hotspot', 'ppp' => 'PPP', 'arp' => 'ARP / IP statis'] as $k => $lb): ?><option value="<?= $k ?>" <?= $src === $k ? 'selected' : '' ?>><?= $lb ?></option><?php endforeach; ?></select>
        <input class="form-control form-control-sm w-auto flex-grow-1" style="max-width:260px" name="q" value="<?= esc($q) ?>" placeholder="Cari hostname / IP / MAC…"><button class="btn btn-sm btn-primary"><i class="bi bi-search"></i> Cari</button>
    </form></div>
    <form method="post" action="<?= base_url('grup/' . $g['id'] . '/impor') ?>">
        <?= csrf_field() ?><input type="hidden" name="router_id" value="<?= (int) $rid ?>">
        <div class="table-responsive"><table class="table table-hover">
            <thead><tr><th style="width:40px"><input class="form-check-input" type="checkbox" id="all"></th><th>Hostname</th><th>IP</th><th>MAC</th><th>Sumber</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr><td><input class="form-check-input cb" type="checkbox" name="macs[]" value="<?= esc($r['mac'], 'attr') ?>"></td><td><?= esc($r['name'] ?: '—') ?></td><td class="mono"><?= esc($r['ip']) ?></td><td class="mono"><?= esc($r['mac']) ?></td><td><span class="badge badge-soft-secondary"><?= esc($r['source']) ?></span></td></tr>
            <?php endforeach; ?>
            <?php if (! $rows): ?><tr><td colspan="5" class="empty"><i class="bi bi-hdd-network"></i>Tidak ada perangkat yang bisa diimpor. Pastikan "Lacak perangkat" aktif di Pengaturan dan router sudah terpoll; perangkat yang sudah menjadi anggota grup tidak ditampilkan.</td></tr><?php endif; ?>
            </tbody></table></div>
        <div class="card-footer d-flex justify-content-between align-items-center"><span class="small text-secondary">Centang perangkat lalu tambahkan. Pilihan hanya berlaku pada halaman ini.</span><button class="btn btn-primary btn-sm" <?= $rows ? '' : 'disabled' ?>><i class="bi bi-plus-lg me-1"></i>Tambahkan ke grup</button></div>
    </form>
    <?= view('partials/pagebar', ['pager' => $pager, 'total' => $total, 'page' => $page, 'perPage' => $perPage]) ?>
</div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script nonce="<?= csp_nonce() ?>">document.querySelectorAll('select[name=router],select[name=sumber]').forEach(function(e){e.addEventListener('change',function(){e.form.submit()})});document.getElementById('all')?.addEventListener('change',function(){document.querySelectorAll('.cb').forEach(c=>c.checked=this.checked)});</script>
<?= $this->endSection() ?>
