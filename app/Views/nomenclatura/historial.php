<?php require __DIR__ . '/_tabs.php'; ?>
<div class="atl-card p-0">
  <div class="p-3 pb-2 small text-body-secondary">Cada alta, reserva, cambio, baja, reactivación, borrado e importación queda aquí con quién y cuándo (los últimos 2,000; el Excel trae todo). Ya no hacen falta versiones del archivo.</div>
  <table class="table table-sm table-hover align-middle mb-0 small atl-dt" data-pagina="50">
    <thead><tr><th>Fecha</th><th>Hostname</th><th>Acción</th><th>Detalle</th><th>Usuario</th></tr></thead>
    <tbody><?php foreach ($hist as $h): ?>
      <tr><td class="text-nowrap" data-order="<?= (int) $h['id'] ?>"><?= e($h['en']) ?></td>
        <td class="font-monospace text-nowrap"><?= $h['registro_id'] ? '<a href="/nomenclatura/ver?id=' . (int) $h['registro_id'] . '">' . e($h['hostname']) . '</a>' : e($h['hostname']) ?></td>
        <td><span class="badge text-bg-light border"><?= e($h['accion']) ?></span></td><td class="text-break"><?= e($h['detalle']) ?></td><td><?= e($h['usuario']) ?></td></tr>
    <?php endforeach ?>
    <?php if (!$hist): ?><tr><td colspan="5" class="text-center text-body-secondary py-4">Sin movimientos todavía.</td></tr><?php endif ?></tbody>
  </table>
</div>
