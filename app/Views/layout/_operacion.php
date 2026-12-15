<?php
/* Avisos de operación: producción apagada, candado detenido y servidores que volvieron. Antes del require: $oper = ['prod' => […], 'ret' => […], 'remedir' => […]] */
use App\Services\Operacion;
$lst = fn(array $n, int $max = 8) => e(implode(', ', array_slice($n, 0, $max))) . (count($n) > $max ? ' …' : '');
?>
<?php if ($oper['prod']): ?>
<div class="alert alert-danger d-flex flex-wrap align-items-center gap-2 py-2" role="alert"><i class="bi bi-exclamation-octagon-fill fs-5"></i>
  <div><b><?= count($oper['prod']) ?></b> <b>servidor(es) de producción fuera de operación:</b> <?php foreach (array_slice($oper['prod'], 0, 6) as $i => $s): ?><?= $i ? ' · ' : '' ?><a class="alert-link" href="/servidores/ver?id=<?= (int) $s['id'] ?>"><?= e($s['hostname']) ?></a> <small>(<?= e($s['estado_motivo'] ?: Operacion::ESTADOS[$s['estado']][0]) ?><?= $s['estado_desde'] ? ', ' . fecha($s['estado_desde'], true) : '' ?>)</small><?php endforeach ?><?= count($oper['prod']) > 6 ? ' …' : '' ?></div>
  <a class="btn btn-sm btn-danger ms-auto" href="/servidores?vista=fuera">Revisar</a></div>
<?php endif ?>
<?php foreach ($oper['ret'] as $r): ?>
<div class="alert alert-warning d-flex flex-wrap align-items-center gap-2 py-2"><i class="bi bi-shield-lock-fill"></i>
  <div><b><?= e($r['nombre']) ?>:</b> <b><?= (int) $r['n'] ?></b> <span>servidores saldrían de operación de un solo jalón, así que no se cambió ninguno. Suele ser un permiso que se perdió o un barrido incompleto.</span>
    <div class="small text-body-secondary"><?= $lst($r['nombres'], 15) ?></div></div>
  <?php if (puede('admin')): ?><form method="post" action="/servidores/operacion/aplicar" class="ms-auto m-0" onsubmit="return confirm(this.dataset.msg)" data-msg="<?= e(\App\Core\I18n::t('¿Ya confirmaste que de verdad están apagados o ya no existen? Saldrán de operación en todos los módulos.')) ?>"><?= csrf_field() ?>
    <input type="hidden" name="origen" value="<?= e($r['origen']) ?>"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm btn-warning">Sí es correcto, aplicar</button></form><?php endif ?></div>
<?php endforeach ?>
<?php if ($oper['remedir']): ?>
<div class="alert alert-info d-flex flex-wrap align-items-center gap-2 py-2 small"><i class="bi bi-arrow-repeat"></i>
  <div><b><?= count($oper['remedir']) ?></b> <span>servidor(es) volvieron a operación y hay que volver a medirlos:</span> <?= $lst(array_column($oper['remedir'], 'hostname'), 12) ?></div>
  <a class="btn btn-sm btn-outline-primary ms-auto" href="/csd">Ir a Cumplimiento</a></div>
<?php endif ?>
