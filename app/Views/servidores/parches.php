<?php
use App\Core\I18n;
$tr = fn(string $s) => I18n::t($s);
$n = array_count_values(array_column($filas, 'g')) + ['si' => 0, 'no' => 0, 'sin' => 0];
$n['reinicio'] = count(array_filter($filas, fn($x) => $x['reinicio'])); $tot = count($filas); $aprox = count(array_filter($filas, fn($x) => $x['aprox']));
$url = fn(array $q) => '/servidores/parches?' . http_build_query($q + ['sistema' => $sis, 'desde' => $desde] + ($ver !== '' ? ['ver' => $ver] : []));
$prodNo = count(array_filter($filas, fn($x) => $x['g'] === 'no' && $x['prod']));
?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <?php require __DIR__ . '/../layout/_sistema.php'; ?>
  <form method="get" action="/servidores/parches" class="d-flex flex-wrap align-items-center gap-2 ms-lg-3">
    <input type="hidden" name="sistema" value="<?= e($sis) ?>"><?php if ($ver !== ''): ?><input type="hidden" name="ver" value="<?= e($ver) ?>"><?php endif ?>
    <label class="small text-body-secondary" for="pDesde">Parchados desde</label>
    <input type="date" class="form-control form-control-sm w-auto" id="pDesde" name="desde" value="<?= e($desde) ?>" max="<?= date('Y-m-d') ?>" onchange="this.form.submit()">
    <div class="btn-group btn-group-sm" role="group" aria-label="Periodo">
      <?php foreach ([30, 60, 90, 180] as $d): $f = date('Y-m-d', strtotime("-$d days")); ?><a class="btn <?= $f === $desde ? 'btn-primary' : 'btn-outline-secondary' ?>" href="<?= e($url(['desde' => $f])) ?>"><?= $d ?> <span>días</span></a><?php endforeach ?></div>
  </form>
  <a class="btn btn-sm btn-outline-success ms-auto" id="pExcel" href="<?= e($url(['exportar' => 1])) ?>"><i class="bi bi-file-earmark-excel me-1"></i>Excel</a>
</div>

<div class="row g-3 mb-3">
  <?php foreach ([['bandaid', $n['si'], 'Parchados', 'success', ($tot ? round($n['si'] / $tot * 100) : 0) . ' %'], ['hourglass-split', $n['no'], 'Faltan', 'danger', $prodNo ? $prodNo . ' ' . $tr('de producción') : ''],
      ['question-circle', $n['sin'], 'Sin dato', 'secondary', ''], ['arrow-repeat', $n['reinicio'], 'Parchados sin reiniciar', 'warning', '']] as [$i, $v, $tx, $c, $sub]): ?>
    <div class="col-6 col-xl-3"><div class="sg-kpi h-100"><i class="bi bi-<?= $i ?> ico" style="background:var(--bs-<?= $c ?>-bg-subtle);color:var(--bs-<?= $c ?>)"></i><div><div class="v"><?= number_format($v) ?></div><div class="t"><span><?= $tx ?></span><?= $sub !== '' ? ' · ' . e($sub) : '' ?></div></div></div></div>
  <?php endforeach ?>
</div>
<?php if ($aprox): ?><div class="alert alert-warning small"><i class="bi bi-exclamation-triangle me-1"></i><b><?= number_format($aprox) ?></b> <span>servidores tienen fecha aproximada: es la del último paquete instalado, que pudo ser un agente y no un parche. Se corrige al volver a recolectar el inventario.</span></div><?php endif ?>

<div class="atl-card">
  <div class="card-header d-flex flex-wrap align-items-center gap-2"><span><i class="bi bi-list-check me-2"></i>Servidores</span>
    <div class="btn-group btn-group-sm" role="group" aria-label="Ver" id="pVer">
      <?php foreach (['' => ['Todos', $tot], 'si' => ['Parchados', $n['si']], 'no' => ['Faltan', $n['no']], 'sin' => ['Sin dato', $n['sin']], 'reinicio' => ['Falta reiniciar', $n['reinicio']]] as $g => [$tx, $v]): ?>
      <a class="btn <?= $g === $ver ? 'btn-primary' : 'btn-outline-secondary' ?> py-0" href="<?= e($url(['ver' => $g])) ?>"><?= $tx ?> <span class="badge rounded-pill text-bg-light"><?= number_format($v) ?></span></a><?php endforeach ?></div></div>
  <div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0 small atl-dt atl-izq" data-pagina="50" id="tParchado">
    <thead class="table-light text-nowrap"><tr><th>Servidor</th><th>Estado</th><th>Último parche</th><th>Días</th><th>Paquetes</th><th>Ventana</th><th>Último arranque</th><th>Sistema operativo</th><th>Aplicativo</th><th>Sitio</th></tr></thead><tbody>
    <?php foreach ($filas as $x): if ($ver !== '' && ($ver === 'reinicio' ? !$x['reinicio'] : $x['g'] !== $ver)) continue; [$et, $ec] = ['si' => ['Parchado', 'success'], 'no' => ['Falta', 'danger'], 'sin' => ['Sin dato', 'secondary']][$x['g']]; ?>
      <tr><td class="text-nowrap" data-search="<?= e($x['host'] . ' ' . $x['ip']) ?>"><i class="bi bi-<?= $x['win'] ? 'windows srv-win' : 'tux' ?> me-1"></i><a class="fw-semibold text-decoration-none" href="/servidores/ver?id=<?= $x['id'] ?>"><?= e($x['host']) ?></a><?= $x['prod'] ? ' <span class="badge text-bg-danger">PROD</span>' : '' ?><div><code class="small"><?= e($x['ip']) ?></code></div></td>
        <td class="text-nowrap"><span class="badge text-bg-<?= $ec ?>"><?= $et ?></span><?= $x['reinicio'] ? ' <span class="badge text-bg-warning">Falta reiniciar</span>' : '' ?></td>
        <td class="text-nowrap" data-order="<?= e($x['fecha']) ?>"><?= $x['fecha'] ? fecha($x['fecha']) : '—' ?><?= $x['aprox'] ? ' <span class="badge text-bg-light border" title="' . e($tr('Fecha del último paquete instalado, el que sea')) . '">aproximada</span>' : '' ?><?php if ($x['nada'] && $x['nada'] > (string) $x['fecha']): ?><div class="text-body-secondary"><span>sin nada pendiente al</span> <?= fecha($x['nada']) ?></div><?php endif ?></td>
        <td data-order="<?= $x['dias'] ?? 99999 ?>"><?= $x['dias'] ?? '—' ?></td><td data-order="<?= $x['paquetes'] ?? -1 ?>"><?= $x['paquetes'] ?? '—' ?></td>
        <td><?php if ($x['ventana']): ?><a href="/parches/ver?id=<?= $x['ventana']['id'] ?>"><?= e($x['ventana']['nombre']) ?></a><?= $x['ventana']['folio'] !== '' ? '<div><code class="small">' . e($x['ventana']['folio']) . '</code></div>' : '' ?><?php elseif ($x['abierta']): ?><span class="text-body-secondary">en ventana abierta:</span> <a href="/parches/ver?id=<?= (int) $x['abierta']['id'] ?>"><?= e($x['abierta']['nombre']) ?></a><?php else: ?>—<?php endif ?></td>
        <td class="text-nowrap" data-order="<?= e($x['arranque']) ?>"><?= $x['arranque'] ? fecha($x['arranque']) : '—' ?></td><td><?= e($x['so']) ?></td><td><?= e($x['app']) ?></td><td class="text-nowrap"><?= e($x['sitio']) ?></td></tr>
    <?php endforeach ?></tbody></table></div>
  <p class="small text-body-secondary px-3 py-2 mb-0 border-top"><i class="bi bi-info-circle me-1"></i><span>La fecha sale de la última recolección; lo que se instala desde Parches aparece al terminar. No cuentan los servidores fuera de operación.</span> <a href="/ayuda#parches-estado">Qué cuenta como parche</a></p>
</div>
