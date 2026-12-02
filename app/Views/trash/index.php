<?= $this->extend('layouts/main') ?>
<?= $this->section('title') ?>Tong Sampah<?= $this->endSection() ?>
<?= $this->section('actions') ?>
<?php if (can('trash.purge') && $counts[$mod] > 0): ?>
<form method="post" action="<?= base_url('tong-sampah/kosongkan') ?>" data-confirm="Seluruh <?= (int) $counts[$mod] ?> data <?= esc(strtolower($cfg['label'])) ?> di tong sampah akan dihapus PERMANEN dan tidak bisa dipulihkan." data-confirm-title="Kosongkan tong sampah?" data-confirm-ok="Ya, hapus permanen" data-danger><?= csrf_field() ?><input type="hidden" name="modul" value="<?= esc($mod) ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash3-fill me-1"></i><span class="d-none d-sm-inline">Kosongkan</span></button></form>
<?php endif; ?>
<?= $this->endSection() ?>
<?= $this->section('content') ?>
<ul class="nav nav-tabs mb-3">
    <?php foreach ($modules as $k => $m): ?><li class="nav-item"><a class="nav-link <?= $mod === $k ? 'active' : '' ?>" href="<?= base_url('tong-sampah?modul=' . $k) ?>"><?= esc($m['label']) ?> <span class="badge rounded-pill badge-soft-secondary"><?= (int) $counts[$k] ?></span></a></li><?php endforeach; ?>
</ul>
<div class="card">
    <div class="card-header"><form class="d-flex gap-2 w-100" method="get"><input type="hidden" name="modul" value="<?= esc($mod) ?>"><input class="form-control form-control-sm w-auto flex-grow-1" style="max-width:280px" name="q" value="<?= esc($q) ?>" placeholder="Cari…"><button class="btn btn-sm btn-primary"><i class="bi bi-search"></i> Cari</button></form></div>
    <div class="table-responsive"><table class="table table-hover">
        <thead><tr><th><?= esc($cfg['label']) ?></th><th><?= $mod === 'router' ? 'Alamat' : 'Username' ?></th><th>Dihapus pada</th><th class="text-end">Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td class="fw-semibold"><?= esc($r[$cfg['name']]) ?></td>
                <td class="mono"><?= esc($r[$cfg['sub']]) ?></td>
                <td class="small"><?= esc(fmt_dt($r['deleted_at'], 'd M Y H:i')) ?> <span class="text-secondary">(<?= esc(time_ago($r['deleted_at'])) ?>)</span></td>
                <td class="text-end text-nowrap">
                    <?php if (can('trash.restore')): ?>
                    <form class="d-inline" method="post" action="<?= base_url('tong-sampah/pulihkan') ?>" data-confirm="Pulihkan '<?= esc($r[$cfg['name']], 'attr') ?>'?" data-confirm-title="Pulihkan data" data-confirm-ok="Ya, pulihkan" data-confirm-icon="question"><?= csrf_field() ?><input type="hidden" name="modul" value="<?= esc($mod) ?>"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm btn-outline-success"><i class="bi bi-arrow-counterclockwise me-1"></i>Pulihkan</button></form>
                    <?php endif; ?>
                    <?php if (can('trash.purge')): ?>
                    <form class="d-inline" method="post" action="<?= base_url('tong-sampah/hapus-permanen') ?>" data-confirm="'<?= esc($r[$cfg['name']], 'attr') ?>' akan dihapus permanen<?= $mod === 'router' ? ' beserta seluruh data trafik dan lognya' : '' ?>. Tindakan ini tidak dapat dibatalkan." data-confirm-title="Hapus permanen?" data-confirm-ok="Ya, hapus permanen" data-danger><?= csrf_field() ?><input type="hidden" name="modul" value="<?= esc($mod) ?>"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-x-octagon"></i></button></form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (! $rows): ?><tr><td colspan="4" class="empty"><i class="bi bi-trash3"></i>Tong sampah kosong.</td></tr><?php endif; ?>
        </tbody></table></div>
    <?= view('partials/pagebar', ['pager' => $pager, 'total' => $total, 'page' => $page, 'perPage' => $perPage]) ?>
</div>
<?= $this->endSection() ?>
