<?php require __DIR__ . '/_tabs.php';
$lista = fn(array $a, int $n = 40) => e(implode(', ', array_slice($a, 0, $n))) . (count($a) > $n ? ' … y ' . (count($a) - $n) . ' más' : ''); ?>
<div class="atl-card p-3 mb-3">
  <h5 class="mb-1"><i class="bi bi-upload me-1"></i>Vista previa de <?= e($archivo) ?></h5>
  <p class="small text-body-secondary">Todavía no se guardó nada.</p>
  <?php if ($plan['error']): ?><div class="alert alert-danger small"><?= e($plan['error']) ?></div><?php endif ?>
  <div class="row g-3 mb-3">
    <?php foreach ([['plus-circle', $plan['nuevos'], 'Nombres nuevos que entran', 'primary'], ['check2-all', count($plan['existentes']), 'Ya registrados (no se tocan)', 'secondary'],
                   ['files', count($plan['repetidos']), 'Repetidos en el archivo (entra el primero)', count($plan['repetidos']) ? 'warning' : 'success'],
                   ['exclamation-triangle', count($plan['no_cuadran']), 'No siguen ningún esquema (entran marcados)', count($plan['no_cuadran']) ? 'danger' : 'success'],
                   ['dash-circle', $plan['vacias'], 'Filas con datos pero sin hostname (se saltan)', $plan['vacias'] ? 'warning' : 'success']] as [$i, $n, $t, $c]): ?>
    <div class="col-6 col-lg"><div class="sg-kpi"><i class="bi bi-<?= $i ?> ico" style="background:var(--bs-<?= $c ?>-bg-subtle);color:var(--bs-<?= $c ?>)"></i><div><div class="v"><?= number_format($n) ?></div><div class="t"><?= $t ?></div></div></div></div>
    <?php endforeach ?>
  </div>
  <h6>Hojas</h6>
  <ul class="small">
    <?php foreach ($plan['hojas'] as $h => $i): ?>
      <li><b><?= e($h) ?></b>: <?= $i['usada'] ? $i['filas'] . ' nombre(s) nuevos → grupo «' . e($h) . '». Columnas: ' . e(implode(', ', $i['columnas'])) : '<span class="text-body-secondary">se salta (' . e($i['motivo']) . ')</span>' ?></li>
    <?php endforeach ?>
  </ul>
  <?php if ($plan['repetidos']): ?><div class="small mb-2"><b>Repetidos:</b> <span class="font-monospace"><?= $lista($plan['repetidos']) ?></span></div><?php endif ?>
  <?php if ($plan['no_cuadran']): ?><div class="small mb-2"><b>No siguen ningún esquema:</b> <span class="font-monospace"><?= $lista($plan['no_cuadran']) ?></span>
    <div class="text-body-secondary">Revisa si son errores de dedo o si a algún esquema le falta un código. Puedes importarlos así y corregirlos después: el filtro «No siguen ningún esquema» los junta.</div></div><?php endif ?>
  <?php if ($plan['existentes']): ?><div class="small mb-2 text-body-secondary"><b>Ya estaban:</b> <span class="font-monospace"><?= $lista($plan['existentes'], 20) ?></span></div><?php endif ?>
</div>
<?php if ($plan['filas']): ?>
<div class="atl-card p-0 mb-3">
  <table class="table table-sm table-hover align-middle mb-0 small atl-dt text-nowrap" data-pagina="25">
    <thead><tr><th>Hostname</th><th>Estado</th><th>Grupo</th><th>Descripción</th><th>Folio</th><th>Notas</th></tr></thead>
    <tbody><?php foreach ($plan['filas'] as $f): ?>
      <tr><td class="font-monospace"><?= e($f['hostname']) ?></td><td><?= e($f['estado']) ?></td><td><?= e($f['grupo']) ?></td><td class="text-truncate" style="max-width:300px"><?= e($f['descripcion'] ?? '') ?></td><td><?= e($f['ticket'] ?? '') ?></td><td class="text-truncate" style="max-width:240px"><?= e($f['notas'] ?? '') ?></td></tr>
    <?php endforeach ?></tbody>
  </table>
</div>
<form method="post" action="/nomenclatura/importar/confirmar" class="d-flex gap-2"><?= csrf_field() ?><input type="hidden" name="tok" value="<?= e($tok) ?>">
  <button class="btn btn-primary btn-sm"><i class="bi bi-check2 me-1"></i>Importar <?= number_format($plan['nuevos']) ?> nombre(s)</button>
  <a class="btn btn-outline-secondary btn-sm" href="/nomenclatura">Cancelar</a>
</form>
<?php else: ?><a class="btn btn-outline-secondary btn-sm" href="/nomenclatura">Volver</a><?php endif ?>
