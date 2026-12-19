<?php /* Pestañas de Nomenclatura. Antes del require: $tab, $res; opcional $extraTabs (html a la derecha) */ ?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
<ul class="nav nav-pills gap-1 mb-0">
  <?php foreach (['registro' => ['/nomenclatura', 'list-ul', 'Registro'], 'generar' => ['/nomenclatura/generar', 'magic', 'Nuevo nombre'], 'cruce' => ['/nomenclatura/cruce', 'arrow-left-right', 'Cruce con inventario'],
                  'historial' => ['/nomenclatura/historial', 'clock-history', 'Historial'], 'esquemas' => ['/nomenclatura/esquemas', 'diagram-3', 'Esquemas']] as $k => [$u, $i, $t]): ?>
  <li class="nav-item"><a class="nav-link py-1 <?= $tab === $k ? 'active' : '' ?>" href="<?= $u ?>"><i class="bi bi-<?= $i ?> me-1"></i><?= $t ?></a></li>
  <?php endforeach ?>
</ul>
<div class="ms-auto small text-body-secondary"><?= number_format($res['total']) ?> nombres · <?= number_format($res['asignado']) ?> asignados · <?= number_format($res['reservado']) ?> reservados · <?= number_format($res['baja']) ?> de baja</div>
</div>
