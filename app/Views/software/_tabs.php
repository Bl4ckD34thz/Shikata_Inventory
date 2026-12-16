<?php /* Pestañas de Software instalado. Antes del require: $tab; opcional $conSis, $sisN, $repQs, $repTipo */
use App\Services\{Sistema, Software};
$repQs = $repQs ?? ''; $repTipo = $repTipo ?? 'no_permitido';
$badgeSw = fn(string $e) => '<span class="badge text-bg-' . Software::ESTADOS[$e][1] . '"><i class="bi bi-' . Software::ESTADOS[$e][2] . ' me-1"></i>' . e(Software::ESTADOS[$e][0]) . '</span>'; ?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
<?php if (!empty($conSis)) require __DIR__ . '/../layout/_sistema.php'; ?>
<ul class="nav nav-pills gap-1 mb-0">
  <?php foreach (['servidores' => ['/software', 'hdd-stack', 'Servidores'], 'catalogo' => ['/software/catalogo', 'box-seam', 'Catálogo'], 'cambios' => ['/software/cambios', 'arrow-left-right', 'Cambios'], 'politica' => ['/software/politica', 'list-check', 'Política']] as $k => [$u, $i, $t]): ?>
  <li class="nav-item"><a class="nav-link py-1 <?= $tab === $k ? 'active' : '' ?>" href="<?= $u ?>"><i class="bi bi-<?= $i ?> me-1"></i><?= $t ?></a></li>
  <?php endforeach ?>
</ul>
<div class="dropdown ms-auto">
  <button class="btn btn-sm btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-file-earmark-arrow-down me-1"></i>Reporte</button>
  <ul class="dropdown-menu dropdown-menu-end small">
    <?php foreach (array_unique([$repTipo, ...array_keys(Software::REPORTES)]) as $i => $t): [$tt, $td] = Software::REPORTES[$t]; ?>
      <?php if ($i === 1): ?><li><hr class="dropdown-divider"></li><?php endif ?>
      <li class="px-3 pt-1 pb-1"><div class="fw-semibold"><?= e($tt) ?></div><div class="text-body-secondary" style="max-width:300px;white-space:normal"><?= e($td) ?></div>
        <div class="mt-1 d-flex gap-1">
          <a class="btn btn-sm btn-outline-success py-0" href="/software/reporte?tipo=<?= $t ?>&f=xlsx<?= e($repQs) ?>"><i class="bi bi-file-earmark-excel me-1"></i>Excel</a>
          <a class="btn btn-sm btn-outline-danger py-0" href="/software/reporte?tipo=<?= $t ?>&f=pdf<?= e($repQs) ?>"><i class="bi bi-file-earmark-pdf me-1"></i>PDF</a>
          <a class="btn btn-sm btn-outline-secondary py-0" href="/software/reporte?tipo=<?= $t ?>&f=csv<?= e($repQs) ?>"><i class="bi bi-filetype-csv me-1"></i>CSV</a></div></li>
    <?php endforeach ?>
  </ul>
</div>
</div>
