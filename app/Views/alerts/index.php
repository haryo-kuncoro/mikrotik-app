<?= $this->extend('layouts/main') ?>
<?= $this->section('title') ?>Peringatan<?= $this->endSection() ?>
<?= $this->section('actions') ?>
<?php if (can('alert.ack')): ?>
<form method="post" action="<?= base_url('peringatan/tangani-semua') ?>" data-confirm="Tandai semua peringatan terbuka sebagai sudah ditangani?" data-confirm-title="Tangani semua?" data-confirm-ok="Ya, tandai" data-confirm-icon="question"><?= csrf_field() ?><button class="btn btn-sm btn-outline-primary"><i class="bi bi-check2-all me-1"></i><span class="d-none d-sm-inline">Tandai semua</span></button></form>
<?php endif; ?>
<?= $this->endSection() ?>
<?= $this->section('content') ?>
<div class="card">
    <div class="card-header"><form class="d-flex gap-2 flex-wrap w-100" method="get">
        <input class="form-control form-control-sm w-auto flex-grow-1" style="max-width:260px" name="q" value="<?= esc($q) ?>" placeholder="Cari peringatan…">
        <select class="form-select form-select-sm w-auto" name="status"><option value="">Semua status</option><?php foreach (['open' => 'Terbuka', 'ack' => 'Ditangani', 'resolved' => 'Pulih'] as $k => $l): ?><option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
        <button class="btn btn-sm btn-primary"><i class="bi bi-search"></i> Cari</button>
        <small class="text-secondary ms-auto align-self-center"><?= number_format($total, 0, ',', '.') ?> peringatan</small>
    </form></div>
    <div class="table-responsive"><table class="table table-hover">
        <thead><tr><th>Waktu</th><th>Level</th><th>Peringatan</th><th>Router</th><th>Status</th><th>Telegram</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $a): ?>
            <tr>
                <td class="text-nowrap small"><?= esc(fmt_dt($a['created_at'], 'd/m/Y H:i')) ?></td>
                <td><?= severity_badge($a['severity']) ?></td>
                <td class="cell-wrap"><div class="fw-semibold"><?= esc($a['title']) ?></div><div class="small text-secondary" style="white-space:pre-line"><?= esc($a['message']) ?></div></td>
                <td><?= esc($a['router_nama'] ?? 'Sistem') ?></td>
                <td><?php if ($a['status'] === 'open'): ?><span class="badge badge-soft-danger">Terbuka</span><?php elseif ($a['status'] === 'ack'): ?><span class="badge badge-soft-info">Ditangani</span><div class="small text-secondary"><?= esc($a['ack_user'] ?? '') ?></div><?php else: ?><span class="badge badge-soft-success">Pulih</span><?php endif; ?></td>
                <td><?= $a['notified'] ? '<i class="bi bi-telegram text-primary" title="Terkirim"></i>' : '<span class="text-secondary">–</span>' ?></td>
                <td class="text-end"><?php if ($a['status'] === 'open' && can('alert.ack')): ?>
                    <form method="post" action="<?= base_url('peringatan/' . $a['id'] . '/tangani') ?>" data-confirm="Tandai peringatan ini sudah ditangani?" data-confirm-ok="Ya" data-confirm-icon="question"><?= csrf_field() ?><button class="btn btn-sm btn-outline-primary"><i class="bi bi-check2"></i></button></form>
                <?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (! $rows): ?><tr><td colspan="7" class="empty"><i class="bi bi-bell-slash"></i>Tidak ada peringatan.</td></tr><?php endif; ?>
        </tbody></table></div>
    <?= view('partials/pagebar', ['pager' => $pager, 'total' => $total, 'page' => $page, 'perPage' => $perPage]) ?>
</div>
<?= $this->endSection() ?>
