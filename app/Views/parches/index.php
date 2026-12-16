<?php $tab = 'ventanas'; require __DIR__ . '/_tabs.php'; ?>
<?php if ($snaps): ?>
<div class="alert alert-warning small"><i class="bi bi-camera me-1"></i><b><?= count($snaps) ?></b> <span>snapshot(s) con más de 3 días sin borrar:</span>
  <?php foreach (array_slice($snaps, 0, 12) as $s): ?><a class="me-2" href="/parches/ver?id=<?= (int) $s['ventana_id'] ?>"><?= e($s['host']) ?></a><?php endforeach ?><?= count($snaps) > 12 ? '…' : '' ?></div>
<?php endif ?>
<div class="atl-card">
  <div class="card-header d-flex align-items-center"><span><i class="bi bi-calendar-event me-2"></i>Ventanas de parches</span>
    <?php if (puede('operador')): ?><button class="btn btn-primary btn-sm ms-auto" data-bs-toggle="modal" data-bs-target="#mVentana"><i class="bi bi-plus-lg me-1"></i>Nueva ventana</button><?php endif ?></div>
  <div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0 small">
    <thead class="table-light"><tr><th>Ventana</th><th>CRQ o WO</th><th>Horario</th><th>Servidores</th><th>Validados</th><th>Snapshot</th><th>Parchados</th><th>Reiniciados</th><th>Estado</th></tr></thead><tbody>
    <?php foreach ($ventanas as $x): $n = (int) $x['n']; $cel = fn($k) => '<span class="' . ($n && (int) $x[$k] === $n ? 'text-success fw-semibold' : 'text-body-secondary') . '">' . (int) $x[$k] . ' / ' . $n . '</span>'; ?>
      <tr><td><a class="fw-semibold" href="/parches/ver?id=<?= (int) $x['id'] ?>"><?= e($x['nombre']) ?></a><div class="text-body-secondary"><?= e($x['creado_por']) ?> · <?= fecha($x['creado_en']) ?></div></td>
        <td><?= $x['folio'] ? '<code>' . e($x['folio']) . '</code>' : '—' ?></td><td><?= $x['inicio'] ? fecha($x['inicio'], true) . ' – ' . fecha($x['fin'], true) : '—' ?></td>
        <td><?= $n ?></td><td><?= $cel('val') ?></td><td><?= $cel('snap') ?></td><td><?= $cel('par') ?><?= $x['mal'] ? ' <span class="badge text-bg-danger">' . (int) $x['mal'] . ' con error</span>' : '' ?></td><td><?= $cel('rei') ?></td>
        <td><span class="badge text-bg-<?= $x['estado'] === 'abierta' ? 'primary' : 'secondary' ?>"><?= e($x['estado']) ?></span></td></tr>
    <?php endforeach ?>
    <?php if (!$ventanas): ?><tr><td colspan="9" class="p-4 text-center text-body-secondary">Todavía no hay ventanas. Crea una, pega tus servidores y empieza por «Validar»: es solo lectura.</td></tr><?php endif ?>
    </tbody></table></div>
</div>
<?php $v = null; if (puede('operador')) require __DIR__ . '/_form.php'; ?>
