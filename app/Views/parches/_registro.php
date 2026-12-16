<?php use App\Services\Parches; $corto = $corto ?? false; $cE = ['ok' => 'success', 'nada' => 'success', 'aviso' => 'warning', 'diferencias' => 'warning', 'corriendo' => 'primary', 'manual' => 'info', 'exento' => 'secondary', 'sin_tocar' => 'secondary']; ?>
<table class="table table-sm table-hover align-middle mb-0 small"><thead class="table-light"><tr><th>Fecha</th><?php if (!$corto): ?><th>Ventana</th><th>CRQ o WO</th><?php endif ?><th>Servidor</th><th>Acción</th><th>Estado</th><th>Resumen</th><th>Quién</th></tr></thead><tbody>
<?php foreach ($filas as $r): $cam = json_decode((string) $r['cambios'], true) ?: []; ?>
  <tr><td class="text-nowrap"><?= fecha($r['fecha'], true) ?></td><?php if (!$corto): ?><td><a href="/parches/ver?id=<?= (int) $r['ventana_id'] ?>"><?= e($r['ventana']) ?></a></td><td><?= $r['folio'] ? '<code>' . e($r['folio']) . '</code>' : '—' ?></td><?php endif ?>
    <td><b><?= e($r['host']) ?></b></td><td class="text-nowrap"><?= e(Parches::ACCIONES[$r['accion']][0] ?? $r['accion']) ?></td><td><span class="badge text-bg-<?= $cE[$r['estado']] ?? 'danger' ?>"><?= e(str_replace('_', ' ', $r['estado'])) ?></span></td>
    <td class="text-break"><?= e($r['resumen']) ?><?php if ($cam): ?><details><summary><?= count($cam) ?> paquete(s)</summary><?php foreach ($cam as [$n, $a, $d]): ?><div><code><?= e($n) ?></code> <?= e($a ?? '—') ?> → <?= e($d ?? '—') ?></div><?php endforeach ?></details><?php endif ?></td><td><?= e($r['por']) ?></td></tr>
<?php endforeach ?>
<?php if (!$filas): ?><tr><td colspan="8" class="p-4 text-center text-body-secondary">Sin movimientos todavía.</td></tr><?php endif ?>
</tbody></table>
