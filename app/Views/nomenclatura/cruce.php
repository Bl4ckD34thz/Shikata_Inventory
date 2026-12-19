<?php
use App\Services\Nomenclatura as N;
require __DIR__ . '/_tabs.php';
$secs = [
    'sin_registro' => ['Existen y no están registrados', 'question-circle', 'warning', 'Están en VMware, GCP o el inventario de servidores pero no en el registro. Los que siguen un esquema salen primero: casi seguro hay que registrarlos.'],
    'reservado_existe' => ['Reservados que ya existen', 'bookmark-check', 'info', 'Se reservaron y el servidor ya se creó: pásalos a «Asignado».'],
    'baja_existe' => ['Dados de baja que siguen existiendo', 'exclamation-octagon', 'danger', 'Están de baja en el registro pero el nombre sigue en uso. O se reactivan, o falta retirar el servidor.'],
    'no_existe' => ['Asignados que no aparecen en ningún lado', 'search', 'secondary', 'Están como asignados pero no hay VM ni servidor con ese nombre en Shikata. Puede ser un equipo físico o de otra plataforma, uno retirado (pásalo a «Baja») o uno de un vCenter que no se barre.'],
    'reserva_vieja' => ['Reservados hace más de ' . N::DIAS_RESERVA . ' días sin crearse', 'hourglass-split', 'secondary', 'Revisa si todavía se van a usar; si no, dalos de baja o bórralos para liberar el consecutivo.'],
];
?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <?php require __DIR__ . '/../layout/_sistema.php'; ?>
  <span class="small text-body-secondary">El selector filtra lo que sale del inventario (las tres primeras secciones). Las dos últimas salen solo del registro y no tienen sistema.</span>
</div>
<div class="row g-3 mb-3">
  <?php foreach ($secs as $k => [$t, $i, $c]): ?>
  <div class="col-6 col-lg"><a class="text-reset text-decoration-none" href="#s_<?= $k ?>"><div class="sg-kpi"><i class="bi bi-<?= $i ?> ico" style="background:var(--bs-<?= $c ?>-bg-subtle);color:var(--bs-<?= $c ?>)"></i><div><div class="v"><?= number_format(count($x[$k])) ?></div><div class="t"><?= $t ?></div></div></div></a></div>
  <?php endforeach ?>
</div>

<?php foreach ($secs as $k => [$t, $i, $c, $txt]): $filas = $x[$k]; ?>
<div class="atl-card p-0 mb-3" id="s_<?= $k ?>">
  <div class="p-3 pb-2"><h6 class="mb-1"><i class="bi bi-<?= $i ?> me-1 text-<?= $c ?>"></i><?= $t ?> <span class="badge text-bg-<?= $c ?>"><?= count($filas) ?></span></h6><div class="small text-body-secondary"><?= $txt ?></div></div>
  <?php if (!$filas): ?><div class="px-3 pb-3 small text-success"><i class="bi bi-check2 me-1"></i>Nada aquí.</div>
  <?php elseif ($k === 'sin_registro'): ?>
    <form method="post" action="/nomenclatura/cruce/registrar"><?= csrf_field() ?>
      <?php if (puede('operador')): ?>
      <div class="d-flex flex-wrap gap-2 align-items-center px-3 pb-2 small">
        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="this.form.querySelectorAll('tbody input.dec').forEach(c => c.checked = true)">Marcar los que siguen un esquema</button>
        <input class="form-control form-control-sm w-auto" name="grupo" list="lGrupos" placeholder="Grupo (opcional)" maxlength="80">
        <button class="btn btn-sm btn-primary">Registrar marcados como asignados</button>
      </div>
      <?php endif ?>
      <table class="table table-sm table-hover align-middle mb-0 small atl-dt text-nowrap" data-pagina="25">
        <thead><tr><?php if (puede('operador')): ?><th class="no-orden"></th><?php endif ?><th>Nombre</th><th>Dónde existe</th><th>Detalle</th><th>Significado</th></tr></thead>
        <tbody><?php foreach ($filas as $s): ?>
          <tr><?php if (puede('operador')): ?><td><input type="checkbox" class="form-check-input <?= $s['dec'] ? 'dec' : '' ?>" name="hostnames[]" value="<?= e($s['hostname']) ?>"></td><?php endif ?>
            <td class="font-monospace"><a href="/nomenclatura?d=<?= urlencode($s['hostname']) ?>"><?= e($s['hostname']) ?></a></td><td><?= e(implode(', ', $s['inv']['fuentes'])) ?></td><td><?= e($s['inv']['detalle']) ?></td>
            <td data-order="<?= $s['dec'] ? 0 : 1 ?>"><?= $s['dec'] ? '<span class="text-body-secondary">' . e(N::significado($s['dec'])) . '</span>' : '<span class="badge text-bg-light border fw-normal">no sigue ningún esquema</span>' ?></td></tr>
        <?php endforeach ?></tbody>
      </table>
    </form>
  <?php else: ?>
    <form method="post" action="/nomenclatura/estado"><?= csrf_field() ?><input type="hidden" name="volver" value="/nomenclatura/cruce">
      <?php if (puede('operador')): ?>
      <div class="d-flex flex-wrap gap-2 align-items-center px-3 pb-2 small">
        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="this.form.querySelectorAll('tbody input[type=checkbox]').forEach(c => c.checked = !c.checked)">Invertir marcas</button>
        <select name="nuevo" class="form-select form-select-sm w-auto"><?php foreach (N::ESTADOS as $e => [$et]): ?><option value="<?= $e ?>" <?= ($k === 'reservado_existe' && $e === 'asignado') || ($k !== 'reservado_existe' && $k !== 'baja_existe' && $e === 'baja') || ($k === 'baja_existe' && $e === 'asignado') ? 'selected' : '' ?>>Pasar a <?= $et ?></option><?php endforeach ?></select>
        <input class="form-control form-control-sm w-auto" name="ticket" placeholder="Folio (opcional)" maxlength="60">
        <input class="form-control form-control-sm" style="max-width:260px" name="nota" placeholder="Nota (opcional)" maxlength="300" value="<?= $k === 'no_existe' ? 'No aparece en el inventario' : '' ?>">
        <button class="btn btn-sm btn-primary">Aplicar a marcados</button>
      </div>
      <?php endif ?>
      <table class="table table-sm table-hover align-middle mb-0 small atl-dt text-nowrap" data-pagina="25">
        <thead><tr><?php if (puede('operador')): ?><th class="no-orden"></th><?php endif ?><th>Nombre</th><th>Grupo</th><th>Descripción</th><th>Folio</th><th>Alta</th><?php if (isset($filas[0]['inv'])): ?><th>Dónde existe</th><?php endif ?></tr></thead>
        <tbody><?php foreach ($filas as $r): ?>
          <tr><?php if (puede('operador')): ?><td><input type="checkbox" class="form-check-input" name="ids[]" value="<?= (int) $r['id'] ?>"></td><?php endif ?>
            <td class="font-monospace"><a href="/nomenclatura/ver?id=<?= (int) $r['id'] ?>"><?= e($r['hostname']) ?></a></td><td><?= e($r['grupo']) ?></td>
            <td class="text-truncate" style="max-width:300px"><?= e($r['descripcion']) ?></td><td><?= e($r['ticket']) ?></td><td><?= e(substr((string) $r['creado_en'], 0, 10)) ?></td>
            <?php if (isset($r['inv'])): ?><td><?= e(implode(', ', $r['inv']['fuentes'])) ?> · <?= e($r['inv']['detalle']) ?></td><?php endif ?></tr>
        <?php endforeach ?></tbody>
      </table>
    </form>
  <?php endif ?>
</div>
<?php endforeach ?>
<datalist id="lGrupos"><?php foreach ($grupos as $g): if ($g !== '—'): ?><option value="<?= e($g) ?>"><?php endif; endforeach ?></datalist>
