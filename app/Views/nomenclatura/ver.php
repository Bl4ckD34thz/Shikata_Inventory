<?php
use App\Services\Nomenclatura as N;
$res = N::resumen(\App\Core\Cuenta::id());
require __DIR__ . '/_tabs.php';
[$et, $col, $ico] = N::ESTADOS[$r['estado']];
?>
<div class="d-flex align-items-center gap-2 mb-3">
  <a class="btn btn-sm btn-outline-secondary" href="/nomenclatura"><i class="bi bi-arrow-left"></i></a>
  <h4 class="mb-0 font-monospace"><?= e($r['hostname']) ?></h4>
  <span class="badge text-bg-<?= $col ?>"><i class="bi bi-<?= $ico ?> me-1"></i><?= e($et) ?></span>
  <?= $inv ? '<span class="badge text-bg-info-subtle text-info-emphasis border">existe en ' . e(implode(', ', $inv['fuentes'])) . '</span>' : '<span class="badge text-bg-light border">no aparece en el inventario</span>' ?>
</div>
<div class="row g-3">
  <div class="col-lg-6">
    <div class="atl-card p-3 mb-3">
      <h6 class="mb-2">Qué significa</h6>
      <?php if ($r['dec']): ?>
        <div class="small mb-2">Esquema <b><?= e($r['dec']['esquema']['nombre']) ?></b><?= $r['dec']['fuera_rango'] ? ' · <span class="badge text-bg-warning">consecutivo fuera de rango</span>' : '' ?></div>
        <div class="d-flex flex-wrap gap-1">
          <?php foreach ($r['dec']['partes'] as [$seg, $cod, $desc]): ?>
            <div class="border rounded px-2 py-1 text-center small"><div class="font-monospace fw-bold"><?= e($cod) ?></div><div class="text-body-secondary" style="font-size:.75rem"><?= e($seg) ?></div><div><?= e($desc) ?></div></div>
          <?php endforeach ?>
        </div>
      <?php else: ?>
        <div class="alert alert-warning small mb-0">No sigue ningún esquema. Puede ser un error de dedo (corrígelo abajo en «Nombre»), un nombre de antes de la nomenclatura, o que al esquema le falte un código (se agrega en <a href="/nomenclatura/esquemas">Esquemas</a>).</div>
      <?php endif ?>
      <?php if ($inv): ?><div class="small text-body-secondary mt-2">Inventario: <?= e($inv['detalle']) ?><?php if ($inv['sid']): ?> · <a href="/servidores/ver?id=<?= (int) $inv['sid'] ?>">ficha del servidor</a><?php endif ?></div><?php endif ?>
    </div>

    <form class="atl-card p-3" method="post" action="/nomenclatura/guardar"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
      <h6 class="mb-2">Datos</h6>
      <?php $ro = puede('operador') ? '' : 'disabled'; ?>
      <div class="row g-2 small">
        <div class="col-md-6"><label class="form-label mb-1">Nombre</label><input class="form-control form-control-sm font-monospace text-uppercase" name="hostname" value="<?= e($r['hostname']) ?>" maxlength="63" required <?= $ro ?>></div>
        <div class="col-md-6"><label class="form-label mb-1">Estado</label><select class="form-select form-select-sm" name="estado" <?= $ro ?>><?php foreach (N::ESTADOS as $k => [$t]): ?><option value="<?= $k ?>" <?= $r['estado'] === $k ? 'selected' : '' ?>><?= $t ?></option><?php endforeach ?></select></div>
        <div class="col-12"><label class="form-label mb-1">Descripción</label><input class="form-control form-control-sm" name="descripcion" value="<?= e($r['descripcion']) ?>" maxlength="300" <?= $ro ?>></div>
        <div class="col-md-4"><label class="form-label mb-1">Folio</label><input class="form-control form-control-sm" name="ticket" value="<?= e($r['ticket']) ?>" maxlength="60" <?= $ro ?>></div>
        <div class="col-md-4"><label class="form-label mb-1">Grupo</label><input class="form-control form-control-sm" name="grupo" value="<?= e($r['grupo']) ?>" list="lGrupos" maxlength="80" <?= $ro ?>></div>
        <div class="col-md-4"><label class="form-label mb-1">Solicitante</label><input class="form-control form-control-sm" name="solicitante" value="<?= e($r['solicitante']) ?>" maxlength="120" <?= $ro ?>></div>
        <div class="col-12"><label class="form-label mb-1">Notas</label><textarea class="form-control form-control-sm" name="notas" rows="3" maxlength="2000" <?= $ro ?>><?= e($r['notas']) ?></textarea></div>
      </div>
      <div class="small text-body-secondary mt-2">Alta <?= e($r['creado_en']) ?> por <?= e($r['creado_por']) ?><?= $r['actualizado_en'] ? ' · último cambio ' . e($r['actualizado_en']) . ' por ' . e($r['actualizado_por']) : '' ?></div>
      <?php if (puede('operador')): ?><button class="btn btn-sm btn-primary mt-2">Guardar</button><?php endif ?>
    </form>
    <?php if (puede('admin')): ?>
    <form class="mt-2" method="post" action="/admin/nomenclatura/borrar" onsubmit="const m = prompt('¿Por qué se borra? Para un servidor retirado mejor usa «Baja»: así el nombre no se vuelve a dar.'); if (m === null) return false; this.motivo.value = m; return true;">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="motivo">
      <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash me-1"></i>Borrar del registro</button>
    </form>
    <?php endif ?>
  </div>
  <div class="col-lg-6">
    <div class="atl-card p-3">
      <h6 class="mb-2"><i class="bi bi-clock-history me-1"></i>Historial</h6>
      <?php if ($hist): ?>
      <ul class="list-unstyled small mb-0">
        <?php foreach ($hist as $h): ?>
        <li class="border-start border-3 ps-2 mb-2"><div><b><?= e($h['accion']) ?></b> · <?= e($h['en']) ?> · <?= e($h['usuario']) ?></div><div class="text-body-secondary text-break"><?= e($h['detalle']) ?></div></li>
        <?php endforeach ?>
      </ul>
      <?php else: ?><p class="small text-body-secondary mb-0">Sin movimientos.</p><?php endif ?>
    </div>
  </div>
</div>
<datalist id="lGrupos"><?php foreach ($grupos as $g): if ($g !== '—'): ?><option value="<?= e($g) ?>"><?php endif; endforeach ?></datalist>
