<?= $this->extend('layouts/main') ?>
<?= $this->section('title') ?>Grup Perangkat<?= $this->endSection() ?>
<?= $this->section('actions') ?><?php if (can('group.manage')): ?><a class="btn btn-accent btn-sm" href="<?= base_url('grup/baru') ?>"><i class="bi bi-plus-lg me-1"></i>Buat grup</a><?php endif; ?><?= $this->endSection() ?>
<?= $this->section('content') ?>
<div class="card">
    <div class="card-header"><form class="d-flex gap-2 w-100" method="get"><input class="form-control form-control-sm w-auto flex-grow-1" style="max-width:300px" name="q" value="<?= esc($q) ?>" placeholder="Cari nama grup…"><button class="btn btn-sm btn-primary"><i class="bi bi-search"></i> Cari</button><?php if ($q !== ''): ?><a class="btn btn-sm btn-outline-secondary" href="<?= base_url('grup') ?>">Reset</a><?php endif; ?></form></div>
    <div class="table-responsive"><table class="table table-hover">
        <thead><tr><th>Grup</th><th>Anggota</th><th>Status efektif</th><th>Tersinkron</th><th>Trafik hari ini</th><th class="text-end">Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $g): $t = $today[$g['id']] ?? ['down' => 0, 'up' => 0]; ?>
            <tr>
                <td class="fw-semibold"><a href="<?= base_url('grup/' . $g['id']) ?>" class="text-decoration-none"><?= esc($g['nama']) ?></a><div class="small text-secondary fw-normal"><?= esc($g['deskripsi'] ?? '') ?></div></td>
                <td><?= (int) $g['n_members'] ?> perangkat<div class="small text-secondary"><?= (int) $g['n_routers'] ?> router</div></td>
                <td><?= view('groups/_state', ['state' => $g['eff_state']]) ?>
                    <?php if ($g['eff_state'] === 'limited'): ?><div class="small text-secondary">↓ <?= esc(\App\Libraries\GroupEnforcer::fmtKbps((int) $g['eff_down'])) ?> · ↑ <?= esc(\App\Libraries\GroupEnforcer::fmtKbps((int) $g['eff_up'])) ?></div><?php endif; ?>
                    <?php if (! empty($g['eff_why'])): ?><div class="small text-secondary"><?= esc($g['eff_why']) ?></div><?php endif; ?></td>
                <td><?php $ok = (int) $g['n_synced'] === (int) $g['n_members']; ?><span class="badge badge-soft-<?= $ok ? 'success' : 'warning' ?>"><?= (int) $g['n_synced'] ?>/<?= (int) $g['n_members'] ?></span></td>
                <td class="small">↓ <?= esc(fmt_bytes($t['down'])) ?><div class="text-secondary">↑ <?= esc(fmt_bytes($t['up'])) ?></div></td>
                <td class="text-end text-nowrap">
                    <a class="btn btn-sm btn-outline-primary" href="<?= base_url('grup/' . $g['id']) ?>"><i class="bi bi-gear"></i> Kelola</a>
                    <?php if (can('group.manage')): ?><a class="btn btn-sm btn-outline-secondary" href="<?= base_url('grup/' . $g['id'] . '/ubah') ?>"><i class="bi bi-pencil"></i></a>
                    <form class="d-inline" method="post" action="<?= base_url('grup/' . $g['id'] . '/hapus') ?>" data-confirm="Grup '<?= esc($g['nama'], 'attr') ?>' dipindah ke tong sampah dan seluruh blokir/limit-nya dilepas dari router." data-confirm-title="Hapus grup?" data-confirm-ok="Ya, hapus" data-danger><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash3"></i></button></form><?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (! $rows): ?><tr><td colspan="6" class="empty"><i class="bi bi-collection"></i>Belum ada grup perangkat.</td></tr><?php endif; ?>
        </tbody></table></div>
    <?= view('partials/pagebar', ['pager' => $pager, 'total' => $total, 'page' => $page, 'perPage' => $perPage]) ?>
</div>
<?= $this->endSection() ?>
