<?php
/** @var \CodeIgniter\Pager\PagerRenderer $pager */
$from = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
$to   = min($total, $page * $perPage);
?>
<div class="card-footer pagebar d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div class="small text-secondary">
        <?= $total > 0 ? 'Menampilkan <strong>' . number_format($from, 0, ',', '.') . '–' . number_format($to, 0, ',', '.') . '</strong> dari <strong>' . number_format($total, 0, ',', '.') . '</strong> data' : 'Tidak ada data' ?>
    </div>
    <div class="d-flex align-items-center gap-2 flex-wrap">
        <label class="small text-secondary mb-0 d-flex align-items-center gap-1">Baris
            <select class="form-select form-select-sm w-auto" data-per-page aria-label="Baris per halaman">
                <?php foreach ([10, 20, 50, 100] as $n): ?><option value="<?= $n ?>" <?= $n === (int) $perPage ? 'selected' : '' ?>><?= $n ?></option><?php endforeach; ?>
            </select>
        </label>
        <?= $pager->links('default', 'bootstrap_full') ?>
    </div>
</div>
