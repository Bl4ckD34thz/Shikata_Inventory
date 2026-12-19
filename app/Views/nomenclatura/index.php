<?php
use App\Services\Nomenclatura as N;
require __DIR__ . '/_tabs.php';
$qs = http_build_query(array_filter($f, fn($v) => $v !== ''));
$badge = fn(string $e) => '<span class="badge text-bg-' . N::ESTADOS[$e][1] . '"><i class="bi bi-' . N::ESTADOS[$e][2] . ' me-1"></i>' . e(N::ESTADOS[$e][0]) . '</span>';
?>
<?php if (!$esquemas): ?>
<div class="alert alert-info small d-flex align-items-center gap-2"><i class="bi bi-info-circle fs-5"></i>
  <div class="me-auto">Aún no hay ningún <b>esquema de nomenclatura</b>. Con uno, Shikata entiende qué significa cada nombre, propone el siguiente consecutivo libre y avisa de los que no siguen la regla.</div>
  <?php if (puede('admin')): ?><a class="btn btn-sm btn-primary" href="/nomenclatura/esquema">Crear esquema</a><a class="btn btn-sm btn-outline-primary" href="/nomenclatura/esquema?ejemplo=1">Partir del ejemplo</a><?php endif ?>
</div>
<?php endif ?>

<div class="row g-3 mb-3">
  <?php foreach ([['input-cursor-text', $res['total'], 'Nombres registrados', 'primary', ''], ['check-circle', $res['asignado'], 'Asignados (en uso)', 'success', 'estado=asignado'],
                 ['bookmark', $res['reservado'], 'Reservados', 'warning', 'estado=reservado'], ['exclamation-triangle', $res['no_cuadra'], 'No siguen ningún esquema', $res['no_cuadra'] ? 'danger' : 'success', 'problema=no_cuadra'],
                 ['rulers', $res['fuera_rango'], 'Consecutivo fuera de rango', $res['fuera_rango'] ? 'warning' : 'success', 'problema=fuera_rango']] as [$i, $n, $t, $c, $q]): ?>
  <div class="col-6 col-lg"><a class="text-reset text-decoration-none" href="/nomenclatura<?= $q ? '?' . $q : '' ?>"><div class="sg-kpi"><i class="bi bi-<?= $i ?> ico" style="background:var(--bs-<?= $c ?>-bg-subtle);color:var(--bs-<?= $c ?>)"></i><div><div class="v"><?= number_format($n) ?></div><div class="t"><?= $t ?></div></div></div></a></div>
  <?php endforeach ?>
</div>

<div class="row g-3 mb-3">
  <div class="col-lg-5">
    <div class="atl-card p-3 h-100">
      <h6 class="mb-2"><i class="bi bi-search me-1"></i>¿Qué significa un nombre?</h6>
      <form class="d-flex gap-2 mb-2" method="get" action="/nomenclatura"><input class="form-control form-control-sm font-monospace" name="d" value="<?= e($decod['hostname'] ?? '') ?>" placeholder="p. ej. MXALPRVAS0012" maxlength="63" required><button class="btn btn-sm btn-outline-primary">Leer</button></form>
      <?php if ($decod): ?>
        <?php if ($decod['dec']): ?>
          <div class="small mb-1">Sigue el esquema <b><?= e($decod['dec']['esquema']['nombre']) ?></b>:</div>
          <div class="d-flex flex-wrap gap-1 mb-2">
            <?php foreach ($decod['dec']['partes'] as [$seg, $cod, $desc]): ?>
              <div class="border rounded px-2 py-1 text-center small"><div class="font-monospace fw-bold"><?= e($cod) ?></div><div class="text-body-secondary" style="font-size:.75rem"><?= e($seg) ?></div><div><?= e($desc) ?></div></div>
            <?php endforeach ?>
          </div>
        <?php else: ?><div class="alert alert-warning small py-1 mb-2"><b><?= e($decod['hostname']) ?></b> no sigue ningún esquema.</div><?php endif ?>
        <div class="small">
          <?= $decod['reg'] ? 'En el registro: ' . $badge($decod['reg']['estado']) . ' <a href="/nomenclatura/ver?id=' . (int) $decod['reg']['id'] . '">ver ficha</a>' : '<span class="text-body-secondary">No está en el registro.</span>' ?>
          · <?= $decod['inv'] ? 'Existe en ' . e(implode(', ', $decod['inv']['fuentes'])) : '<span class="text-body-secondary">No aparece en el inventario.</span>' ?>
        </div>
      <?php else: ?><p class="small text-body-secondary mb-0">Escribe un hostname y te digo, según tus esquemas, qué significa cada parte, si ya está registrado y si existe en el inventario.</p><?php endif ?>
    </div>
  </div>
  <div class="col-lg-7">
    <div class="atl-card p-3 h-100">
      <h6 class="mb-2"><i class="bi bi-funnel me-1"></i>Filtrar</h6>
      <form class="row g-2 small" method="get" action="/nomenclatura">
        <div class="col-md-4"><input class="form-control form-control-sm" name="q" value="<?= e($f['q']) ?>" placeholder="Nombre, descripción, folio…"></div>
        <div class="col-md-2"><select class="form-select form-select-sm" name="estado"><option value="">Estado: todos</option><?php foreach (N::ESTADOS as $k => [$t]): ?><option value="<?= $k ?>" <?= $f['estado'] === $k ? 'selected' : '' ?>><?= $t ?></option><?php endforeach ?></select></div>
        <div class="col-md-3"><select class="form-select form-select-sm" name="grupo"><option value="">Grupo: todos</option><?php foreach ($res['grupos'] as $g => $n): ?><option value="<?= e($g) ?>" <?= $f['grupo'] === (string) $g ? 'selected' : '' ?>><?= e($g) ?> (<?= $n ?>)</option><?php endforeach ?></select></div>
        <div class="col-md-3"><select class="form-select form-select-sm" name="esquema"><option value="">Esquema: todos</option><?php foreach ($esquemas as $e): ?><option value="<?= (int) $e['id'] ?>" <?= $f['esquema'] === (string) $e['id'] ? 'selected' : '' ?>><?= e($e['nombre']) ?></option><?php endforeach ?><option value="ninguno" <?= $f['esquema'] === 'ninguno' ? 'selected' : '' ?>>Ninguno</option></select></div>
        <input type="hidden" name="problema" value="<?= e($f['problema']) ?>">
        <div class="col-12 d-flex gap-2 flex-wrap">
          <button class="btn btn-sm btn-primary">Filtrar</button>
          <?php if ($qs): ?><a class="btn btn-sm btn-outline-secondary" href="/nomenclatura">Quitar filtros</a><?php endif ?>
          <?php if ($f['problema']): ?><span class="badge text-bg-warning align-self-center"><?= $f['problema'] === 'no_cuadra' ? 'Solo los que no siguen ningún esquema' : 'Solo consecutivo fuera de rango' ?></span><?php endif ?>
          <span class="ms-auto"></span>
          <a class="btn btn-sm btn-outline-success" href="/nomenclatura/reporte?<?= e($qs) ?>"><i class="bi bi-file-earmark-excel me-1"></i>Excel</a>
          <a class="btn btn-sm btn-outline-secondary" href="/nomenclatura/reporte?f=csv&<?= e($qs) ?>"><i class="bi bi-filetype-csv me-1"></i>CSV</a>
          <?php if (puede('operador')): ?>
            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#mAlta"><i class="bi bi-plus-lg me-1"></i>Registrar existentes</button>
            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#mImp"><i class="bi bi-upload me-1"></i>Importar Excel / CSV</button>
          <?php endif ?>
        </div>
      </form>
    </div>
  </div>
</div>

<form method="post" action="/nomenclatura/estado" id="fSel"><?= csrf_field() ?><input type="hidden" name="volver" value="/nomenclatura">
<div class="atl-card p-0">
  <?php if (puede('operador')): ?>
  <div class="d-flex flex-wrap gap-2 align-items-center p-2 border-bottom small">
    <span class="text-body-secondary">Marcados: <b id="nSel">0</b></span>
    <select name="nuevo" class="form-select form-select-sm w-auto"><option value="asignado">Pasar a Asignado</option><option value="reservado">Pasar a Reservado</option><option value="baja">Dar de baja</option></select>
    <input class="form-control form-control-sm w-auto" name="ticket" placeholder="Folio (opcional)" maxlength="60">
    <input class="form-control form-control-sm" style="max-width:280px" name="nota" placeholder="Nota (opcional, se agrega con fecha)" maxlength="300">
    <button class="btn btn-sm btn-primary" onclick="return document.querySelectorAll('.selN:checked').length > 0 || (alert('Marca al menos un nombre.'), false)">Aplicar</button>
  </div>
  <?php endif ?>
  <table class="table table-sm table-hover align-middle mb-0 small atl-dt text-nowrap" data-pagina="50" id="tNom">
    <thead><tr><?php if (puede('operador')): ?><th class="no-orden"><input type="checkbox" class="form-check-input" id="selTodo" title="Marcar los de esta página"></th><?php endif ?>
      <th>Hostname</th><th>Estado</th><th>Grupo</th><th>Descripción</th><th>Folio</th><th>Significado</th><th>Alta</th></tr></thead>
    <tbody>
    <?php foreach ($filas as $r): ?>
      <tr onclick="if (!event.target.closest('input,a')) location='/nomenclatura/ver?id=<?= (int) $r['id'] ?>'">
        <?php if (puede('operador')): ?><td><input type="checkbox" class="form-check-input selN" name="ids[]" value="<?= (int) $r['id'] ?>"></td><?php endif ?>
        <td class="font-monospace fw-semibold"><a href="/nomenclatura/ver?id=<?= (int) $r['id'] ?>"><?= e($r['hostname']) ?></a></td>
        <td data-order="<?= e($r['estado']) ?>"><?= $badge($r['estado']) ?></td>
        <td><?= e($r['grupo']) ?></td>
        <td class="text-truncate" style="max-width:280px" title="<?= e($r['descripcion']) ?>"><?= e($r['descripcion']) ?></td>
        <td><?= e($r['ticket']) ?></td>
        <td class="text-truncate" style="max-width:340px">
          <?php if (!$r['dec']): ?><span class="badge text-bg-danger-subtle text-danger-emphasis border border-danger-subtle" title="No sigue ningún esquema: revisa si es un error de dedo o si falta un código en el esquema">no sigue ningún esquema</span>
          <?php else: ?><?php if ($r['dec']['fuera_rango']): ?><span class="badge text-bg-warning me-1" title="El consecutivo no cae en ningún rango del esquema">fuera de rango</span><?php endif ?><span class="text-body-secondary" title="<?= e($r['dec']['esquema']['nombre']) ?>"><?= e(N::significado($r['dec'])) ?></span><?php endif ?>
        </td>
        <td data-order="<?= e($r['creado_en']) ?>"><?= e(substr((string) $r['creado_en'], 0, 10)) ?></td>
      </tr>
    <?php endforeach ?>
    <?php if (!$filas): ?><tr><td colspan="8" class="text-center text-body-secondary py-4">Sin nombres<?= $qs ? ' con esos filtros' : '. Registra los existentes, importa tu Excel o genera uno nuevo.' ?></td></tr><?php endif ?>
    </tbody>
  </table>
</div>
</form>

<?php if (puede('operador')): ?>
<div class="modal fade" id="mAlta" tabindex="-1"><div class="modal-dialog"><form class="modal-content" method="post" action="/nomenclatura/alta"><?= csrf_field() ?>
  <div class="modal-header"><h6 class="modal-title">Registrar nombres que ya existen</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body small">
    <label class="form-label">Hostnames (uno por línea, o separados por coma)</label>
    <textarea class="form-control form-control-sm font-monospace" name="hostnames" rows="5" required></textarea>
    <div class="row g-2 mt-1">
      <div class="col-6"><label class="form-label">Estado</label><select class="form-select form-select-sm" name="estado"><?php foreach (N::ESTADOS as $k => [$t]): ?><option value="<?= $k ?>" <?= $k === 'asignado' ? 'selected' : '' ?>><?= $t ?></option><?php endforeach ?></select></div>
      <div class="col-6"><label class="form-label">Grupo</label><input class="form-control form-control-sm" name="grupo" list="lGrupos" maxlength="80"></div>
      <div class="col-12"><label class="form-label">Descripción</label><input class="form-control form-control-sm" name="descripcion" maxlength="300"></div>
      <div class="col-6"><label class="form-label">Folio</label><input class="form-control form-control-sm" name="ticket" maxlength="60"></div>
      <div class="col-6"><label class="form-label">Solicitante</label><input class="form-control form-control-sm" name="solicitante" maxlength="120"></div>
    </div>
  </div>
  <div class="modal-footer"><button class="btn btn-sm btn-primary">Registrar</button></div>
</form></div></div>

<div class="modal fade" id="mImp" tabindex="-1"><div class="modal-dialog"><form class="modal-content" method="post" action="/nomenclatura/importar" enctype="multipart/form-data"><?= csrf_field() ?>
  <div class="modal-header"><h6 class="modal-title">Importar el Excel o CSV de nombres</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body small">
    <input class="form-control form-control-sm mb-2" type="file" name="archivo" accept=".xlsx,.xlsm,.csv,.txt" required>
    <ul class="mb-2 ps-3">
      <li>Se lee <b>cada hoja</b> que tenga una columna <b>Hostname</b> (también «Host», «Nombre» o «Servidor»); el nombre de la hoja queda como <b>Grupo</b>.</li>
      <li>Se reconocen «Observaciones/Descripción», «Ticket/Folio/CRQ/WO», «Estado» y «Solicitante». Las demás columnas con datos a la derecha del hostname van a <b>Notas</b>.</li>
      <li>Los códigos (país, sitio, ambiente…) no se leen de sus columnas: <b>salen del nombre mismo</b> con tus esquemas.</li>
      <li>Primero ves una <b>vista previa</b>; no se guarda nada hasta que confirmes. Los que ya estén registrados no se tocan.</li>
    </ul>
    <label class="form-label">Grupo para un CSV (opcional)</label><input class="form-control form-control-sm" name="grupo" maxlength="80" placeholder="Por omisión, el nombre del archivo">
  </div>
  <div class="modal-footer"><button class="btn btn-sm btn-primary">Ver vista previa</button></div>
</form></div></div>
<datalist id="lGrupos"><?php foreach (array_keys($res['grupos']) as $g): if ($g !== '—'): ?><option value="<?= e($g) ?>"><?php endif; endforeach ?></datalist>
<?php endif ?>

<script>
(() => {
  const n = () => document.getElementById('nSel') && (document.getElementById('nSel').textContent = document.querySelectorAll('.selN:checked').length);
  document.addEventListener('change', ev => { if (ev.target.classList.contains('selN')) n(); });
  document.getElementById('selTodo')?.addEventListener('change', ev => { document.querySelectorAll('#tNom tbody .selN').forEach(c => c.checked = ev.target.checked); n(); });
})();
</script>
