<?= $this->extend('layouts/main') ?>
<?= $this->section('title') ?>Router MikroTik<?= $this->endSection() ?>
<?= $this->section('actions') ?>
<?php if (can('router.manage')): ?><a class="btn btn-accent btn-sm" href="<?= base_url('router/baru') ?>"><i class="bi bi-plus-lg me-1"></i>Tambah router</a><?php endif; ?>
<?= $this->endSection() ?>
<?= $this->section('content') ?>
<div class="card">
    <div class="card-header">
        <form class="d-flex gap-2 flex-wrap w-100" method="get">
            <input class="form-control form-control-sm w-auto flex-grow-1" style="max-width:280px" name="q" value="<?= esc($q) ?>" placeholder="Cari nama / IP / lokasi…">
            <select class="form-select form-select-sm w-auto" name="status">
                <option value="">Semua status</option>
                <?php foreach (['online' => 'Online', 'offline' => 'Offline', 'unknown' => 'Belum diketahui'] as $k => $l): ?>
                    <option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= $l ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-sm btn-primary" type="submit"><i class="bi bi-search"></i> Cari</button>
            <?php if ($q !== '' || $status !== ''): ?><a class="btn btn-sm btn-outline-secondary" href="<?= base_url('router') ?>">Reset</a><?php endif; ?>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-hover">
            <thead><tr><th>Nama</th><th>Alamat API</th><th>Status</th><th>Versi</th><th>Terakhir poll</th><th>Aktif</th><th class="text-end">Aksi</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><a class="fw-semibold" href="<?= base_url('router/' . $r['id']) ?>"><?= esc($r['nama']) ?></a><div class="small text-secondary"><?= esc($r['lokasi'] ?: ($r['identity'] ?: '')) ?></div></td>
                    <td class="mono"><?= esc($r['host']) ?>:<?= (int) $r['port'] ?><?= $r['use_ssl'] ? ' <i class="bi bi-lock-fill text-success" title="SSL"></i>' : '' ?></td>
                    <td><?= status_badge($r['status']) ?><?php if ($r['status'] === 'offline' && $r['last_error']): ?><div class="small text-danger cell-wrap"><?= esc($r['last_error']) ?></div><?php endif; ?></td>
                    <td><?= esc($r['version'] ?: '-') ?></td>
                    <td><?= esc(time_ago($r['last_poll'])) ?></td>
                    <td><?= $r['is_active'] ? '<span class="badge badge-soft-success">Ya</span>' : '<span class="badge badge-soft-secondary">Tidak</span>' ?></td>
                    <td class="text-end text-nowrap">
                        <a class="btn btn-sm btn-outline-secondary" href="<?= base_url('router/' . $r['id']) ?>" title="Detail"><i class="bi bi-eye"></i></a>
                        <?php if (can('router.manage')): ?>
                        <a class="btn btn-sm btn-outline-primary" href="<?= base_url('router/' . $r['id'] . '/ubah') ?>" title="Ubah"><i class="bi bi-pencil"></i></a>
                        <form class="d-inline" method="post" action="<?= base_url('router/' . $r['id'] . '/hapus') ?>" data-confirm="Router '<?= esc($r['nama'], 'attr') ?>' akan dipindahkan ke tong sampah. Data trafik tetap aman dan bisa dipulihkan." data-confirm-title="Hapus router?" data-confirm-ok="Ya, hapus" data-danger>
                            <?= csrf_field() ?><button class="btn btn-sm btn-outline-danger" title="Hapus"><i class="bi bi-trash3"></i></button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (! $rows): ?><tr><td colspan="7" class="empty"><i class="bi bi-hdd-network"></i>Belum ada router.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
    <?= view('partials/pagebar', ['pager' => $pager, 'total' => $total, 'page' => $page, 'perPage' => $perPage]) ?>
</div>
<?= $this->endSection() ?>
