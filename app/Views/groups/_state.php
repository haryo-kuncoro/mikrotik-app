<?php
$st = $state ?? 'normal';
$map = ['blocked' => ['danger', 'slash-circle', 'Diblokir'], 'limited' => ['warning', 'speedometer2', 'Dibatasi'], 'normal' => ['success', 'check-circle', 'Normal']];
[$c, $ic, $lb] = $map[$st] ?? $map['normal'];
?><span class="badge badge-soft-<?= $c ?>"><i class="bi bi-<?= $ic ?> me-1"></i><?= $lb ?></span>
