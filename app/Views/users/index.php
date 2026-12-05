<?= $this->extend('layouts/main') ?>
<?= $this->section('title') ?>Pengguna<?= $this->endSection() ?>
<?= $this->section('actions') ?><a class="btn btn-accent btn-sm" href="<?= base_url('pengguna/baru') ?>"><i class="bi bi-person-plus me-1"></i>Tambah pengguna</a><?= $this->endSection() ?>
<?= $this->section('content') ?>
<div class="card">
    <div class="card-header"><form class="d-flex gap-2 w-100" method="get"><input class="form-control form-control-sm w-auto flex-grow-1" style="max-width:300px" name="q" value="<?= esc($q) ?>" placeholder="Cari nama / username / email…"><button class="btn btn-sm btn-primary"><i class="bi bi-search"></i> Cari</button><?php if ($q !== ''): ?><a class="btn btn-sm btn-outline-secondary" href="<?= base_url('pengguna') ?>">Reset</a><?php endif; ?></form></div>
    <div class="table-responsive"><table class="table table-hover">
        <thead><tr><th>Nama</th><th>Username</th><th>Role</th><th>Akses router</th><th>Status</th><th>Login terakhir</th><th class="text-end">Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $u): ?>
            <tr>
                <td class="fw-semibold"><?= esc($u['nama']) ?><div class="small text-secondary fw-normal"><?= esc($u['email'] ?: '') ?></div></td>
                <td class="mono"><?= esc($u['username']) ?></td>
                <td><span class="badge badge-soft-<?= $u['role'] === 'superadmin' ? 'danger' : ($u['role'] === 'admin' ? 'info' : 'warning') ?>"><?= esc(role_label($u['role'])) ?></span></td>
                <td class="small"><?php if ($u['role'] === 'superadmin' || (int) ($u['all_routers'] ?? 1) === 1): ?><span class="badge badge-soft-success">Semua router</span><?php else: ?><span class="badge badge-soft-warning"><?= (int) ($scopeInfo[$u['id']] ?? 0) ?> router</span><?php endif; ?></td>
                <td><?= $u['is_active'] ? '<span class="badge badge-soft-success">Aktif</span>' : '<span class="badge badge-soft-secondary">Nonaktif</span>' ?></td>
                <td class="small"><?= esc(fmt_dt($u['last_login'], 'd M Y H:i')) ?><div class="text-secondary"><?= esc($u['last_ip'] ?? '') ?></div></td>
                <td class="text-end text-nowrap">
                    <a class="btn btn-sm btn-outline-primary" href="<?= base_url('pengguna/' . $u['id'] . '/ubah') ?>"><i class="bi bi-pencil"></i></a>
                    <?php if ((int) $u['id'] !== (int) session()->get('user_id')): ?>
                    <form class="d-inline" method="post" action="<?= base_url('pengguna/' . $u['id'] . '/hapus') ?>" data-confirm="Pengguna '<?= esc($u['username'], 'attr') ?>' akan dipindahkan ke tong sampah dan tidak bisa login. Bisa dipulihkan kapan saja." data-confirm-title="Hapus pengguna?" data-confirm-ok="Ya, hapus" data-danger><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash3"></i></button></form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (! $rows): ?><tr><td colspan="7" class="empty"><i class="bi bi-people"></i>Tidak ada pengguna.</td></tr><?php endif; ?>
        </tbody></table></div>
    <?= view('partials/pagebar', ['pager' => $pager, 'total' => $total, 'page' => $page, 'perPage' => $perPage]) ?>
</div>
<?= $this->endSection() ?>
