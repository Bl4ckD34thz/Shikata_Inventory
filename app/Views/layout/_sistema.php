<?php
/* Selector Linux | Windows: cada sección muestra un solo sistema. Antes del require: opcional $sisN = ['linux' => n, 'windows' => n] */
use App\Services\Sistema;
$sisAct = Sistema::actual(); $sisN = $sisN ?? null;
?>
<div class="btn-group btn-group-sm srv-sis" role="group" aria-label="Sistema operativo">
  <?php foreach (Sistema::NOMBRES as $k => [$t, $ic]): $act = $sisAct === $k; ?>
  <a href="<?= e(Sistema::url($k)) ?>" class="btn <?= $act ? 'btn-primary' : 'btn-outline-secondary' ?>"<?= $act ? ' aria-current="page"' : '' ?>>
    <i class="bi bi-<?= $ic ?> me-1"></i><?= $t ?><?php if ($sisN !== null): ?> <span class="badge rounded-pill <?= $act ? 'text-bg-light' : 'text-bg-secondary' ?>"><?= (int) ($sisN[$k] ?? 0) ?></span><?php endif ?></a>
  <?php endforeach ?>
</div>
