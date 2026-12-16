<?php use App\Services\Parches; $tab = 'registro'; require __DIR__ . '/_tabs.php'; ?>
<form class="d-flex flex-wrap gap-2 mb-3"><input class="form-control form-control-sm" style="width:280px" name="q" value="<?= e($q) ?>" placeholder="Servidor, CRQ, paquete, persona…">
  <select class="form-select form-select-sm w-auto" name="accion"><option value="">Todas las acciones</option><?php foreach (Parches::ACCIONES as $k => $a): ?><option value="<?= $k ?>" <?= $ac === $k ? 'selected' : '' ?>><?= $a[0] ?></option><?php endforeach ?></select>
  <button class="btn btn-sm btn-outline-primary"><i class="bi bi-search"></i></button><a class="btn btn-sm btn-outline-success ms-auto" href="/parches/registro?<?= e(http_build_query(['q' => $q, 'accion' => $ac, 'exportar' => 1])) ?>"><i class="bi bi-filetype-csv me-1"></i>CSV</a></form>
<div class="atl-card"><div class="table-responsive"><?php require __DIR__ . '/_registro.php' ?></div></div>
