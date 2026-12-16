<?php /* Modal de ventana. Antes del require: $v = ventana o null, $grupos */ $f = fn($k) => e($v[$k] ?? ''); $op = $v['op'] ?? ['seguridad' => 0, 'saltar' => 0, 'excluir' => []];
$dt = fn($k) => !empty($v[$k]) ? e(date('Y-m-d\TH:i', strtotime($v[$k]))) : ''; ?>
<div class="modal fade" id="mVentana" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-scrollable modal-lg"><form class="modal-content" method="post" action="/parches/guardar">
  <?= csrf_field() ?><?php if ($v): ?><input type="hidden" name="id" value="<?= (int) $v['id'] ?>"><?php endif ?>
  <div class="modal-header"><h5 class="modal-title"><i class="bi bi-calendar-event text-primary me-2"></i><?= $v ? 'Editar la ventana' : 'Nueva ventana de parches' ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body"><div class="row g-3">
    <div class="col-md-7"><label class="form-label" for="pvN">Nombre</label><input class="form-control" id="pvN" name="nombre" required maxlength="120" value="<?= $f('nombre') ?>"></div>
    <div class="col-md-5"><label class="form-label" for="pvF">CRQ o WO</label><input class="form-control" id="pvF" name="folio" maxlength="60" value="<?= $f('folio') ?>"><div class="form-text">Obligatorio si hay servidores de producción.</div></div>
    <div class="col-md-6"><label class="form-label" for="pvI">Inicio</label><input class="form-control" type="datetime-local" id="pvI" name="inicio" value="<?= $dt('inicio') ?>"></div>
    <div class="col-md-6"><label class="form-label" for="pvT">Fin</label><input class="form-control" type="datetime-local" id="pvT" name="fin" value="<?= $dt('fin') ?>"></div>
    <div class="col-12"><div class="form-text mt-0">Producción solo se parcha y se reinicia dentro de este horario.</div></div>
    <?php if (!$v): ?>
    <div class="col-12"><?php $ventanaId = 0; require __DIR__ . '/_buscador.php' ?></div>
    <div class="col-md-7"><label class="form-label" for="pvL">O pega una lista</label><textarea class="form-control font-monospace" id="pvL" name="lista" rows="2" placeholder="Pega hostnames o IPs"></textarea></div>
    <div class="col-md-5"><label class="form-label" for="pvG">O un grupo de aplicación</label><select class="form-select" id="pvG" name="grupo"><option value="">—</option><?php foreach ($grupos as $g): ?><option value="<?= (int) $g['id'] ?>"><?= e($g['nombre']) ?></option><?php endforeach ?></select></div>
    <?php endif ?>
    <div class="col-md-6">
      <div class="form-check"><input class="form-check-input" type="checkbox" id="pvS" name="seguridad" value="1" <?= $op['seguridad'] ? 'checked' : '' ?>><label class="form-check-label" for="pvS">Solo parches de seguridad</label></div>
      <div class="form-check"><input class="form-check-input" type="checkbox" id="pvB" name="saltar" value="1" <?= $op['saltar'] ? 'checked' : '' ?>><label class="form-check-label" for="pvB">Saltar los paquetes que tengan conflicto</label></div></div>
    <div class="col-md-6"><label class="form-label" for="pvE">No actualizar estos paquetes</label><input class="form-control font-monospace" id="pvE" name="excluir" value="<?= e(implode(' ', $op['excluir'])) ?>" placeholder="java-* tomcat*"></div>
    <div class="col-12"><label class="form-label" for="pvO">Notas</label><textarea class="form-control" id="pvO" name="notas" rows="2" maxlength="2000"><?= $f('notas') ?></textarea></div>
    <?php if ($v): ?><div class="col-12 form-text">Si cambias qué paquetes se actualizan, hay que validar y descargar de nuevo.</div><?php endif ?>
  </div></div>
  <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-primary">Guardar</button></div>
</form></div></div>
