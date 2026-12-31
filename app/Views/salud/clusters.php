<?php
use App\Core\I18n;
use App\Services\{Clusters, Salud, SaludClusters};
$qs = fn(array $x) => url('/salud/clusters', array_filter($x + ['vc' => $vc, 'f' => $f, 'rev' => $rev], fn($v) => (string) $v !== ''));
$tab = 'clusters'; $repCl = $vc !== '' ? '&vc=' . rawurlencode($vc) : ''; require __DIR__ . '/_tabs.php';
$grupoDe = fn($c) => match ($c['salud']) { 'CRIT', 'ERROR' => 'CRIT', 'WARN' => 'WARN', 'OK', 'INFO' => 'OK', default => 'NA' };
$todosVivos = array_values(array_filter($cl, fn($c) => $c['estado'] !== 'aislado'));
$vivos = array_values(array_filter($todosVivos, fn($c) => $vc === '' || $c['sede'][0] === $vc));
$aislados = array_values(array_filter($cl, fn($c) => $c['estado'] === 'aislado' && ($vc === '' || $c['sede'][0] === $vc)));
$ordenSede = array_flip(array_keys($sedes));
usort($vivos, fn($a, $b) => [$ordenSede[$a['sede'][0]], -Salud::peso($a['salud'] ?? 'OK'), strtolower((string) $a['nombre'])] <=> [$ordenSede[$b['sede'][0]], -Salud::peso($b['salud'] ?? 'OK'), strtolower((string) $b['nombre'])]);
$cnt = ['CRIT' => 0, 'WARN' => 0, 'OK' => 0, 'NA' => 0];
foreach ($vivos as $c) $cnt[$grupoDe($c)]++;
$porSede = [];
foreach ($todosVivos as $c) { $p = &$porSede[$c['sede'][0]]; $p ??= ['CRIT' => 0, 'WARN' => 0, 'OK' => 0, 'NA' => 0, 'cl' => 0, 'nodos' => 0, 'al' => 0, 'sin' => 0];
    $p[$grupoDe($c)]++; $p['cl']++; $p['nodos'] += count($c['nodos']); $p['al'] += count($c['alertas_l']); $p['sin'] += count(array_filter($c['alertas_l'], fn($a) => !$a['nota'])); unset($p); }
// Alertas abiertas (cluster + revisión) del sitio escogido
$al = []; foreach ($vivos as $c) foreach ($c['alertas_l'] as $a) $al[] = $a + ['c' => $c];
usort($al, fn($a, $b) => [-Salud::peso($a['estado']), $a['desde']] <=> [-Salud::peso($b['estado']), $b['desde']]);
$nAl = ['CRIT' => 0, 'WARN' => 0, 'con' => 0, 'sin' => 0]; $porRev = [];
foreach ($al as $a) { $e2 = $a['estado'] === 'WARN' ? 'WARN' : 'CRIT'; $nAl[$e2]++; $nAl[$a['nota'] ? 'con' : 'sin']++;
    $porRev[$a['revision']][$e2] = ($porRev[$a['revision']][$e2] ?? 0) + 1; }
uasort($porRev, fn($a, $b) => [array_sum($b), $b['CRIT'] ?? 0] <=> [array_sum($a), $a['CRIT'] ?? 0]);
$alV = array_values(array_filter($al, fn($a) => ($rev === '' || $a['revision'] === $rev) && match ($f) { 'CRIT' => $a['estado'] !== 'WARN', 'WARN' => $a['estado'] === 'WARN', 'con' => (bool) $a['nota'], 'sin' => !$a['nota'], default => true }));
$hace = function (?string $d): string { $n = max(0, (int) floor((time() - strtotime((string) $d)) / 86400)); return $n === 0 ? 'hoy' : ($n === 1 ? '1 día' : "$n días"); };
$edita = puede('operador');
$sedeOtras = fn($l) => array_values(array_filter($l, fn($n) => $vc === '' || $n['sede'] === $vc));
$pend = $sedeOtras($otras['pendientes']); $cerr = $sedeOtras($otras['cerradas']);
$js = fn(string $s) => json_encode(I18n::t($s), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
$datoNota = fn($c, $a) => e(json_encode(['o' => $c['base'], 'k' => $a['clave'], 't' => ($c['nombre'] ?: $c['clave']) . ' · ' . $a['revision'], 'f' => (string) ($a['nota']['folio'] ?? ''), 'n' => (string) ($a['nota']['nota'] ?? '')], JSON_UNESCAPED_UNICODE));
$verNota = function (array $n): string { return '<div class="sal-nota"><i class="bi bi-sticky me-1"></i>' . ($n['folio'] ? '<span class="badge text-bg-light border me-1">' . e($n['folio']) . '</span>' : '') . nl2br(e((string) $n['nota']))
    . '<div class="sal-nota-p">' . e((string) $n['por']) . ' · ' . fecha($n['en'], true) . '</div></div>'; };
$nodosDe = fn($c) => array_values(array_filter(array_map(fn($n) => $n['servidor_id'] && isset($revisables[$n['servidor_id']]) && !$revisables[$n['servidor_id']]['motivo']
    ? ['id' => (int) $n['servidor_id'], 'nombre' => $n['hostname'] ?: $n['nodo'], 'prod' => $revisables[$n['servidor_id']]['prod'] ? 1 : 0] : null, $c['nodos'])));
$todos = []; foreach ($vivos as $c) foreach ($nodosDe($c) as $x) $todos[$x['id']] = $x;
?>
<?php if ($enCurso): ?>
<div class="alert alert-primary d-flex align-items-center gap-2"><span class="spinner-border spinner-border-sm"></span>
  <div>Hay un healthcheck en curso (#<?= (int) $enCurso['id'] ?>).</div><a class="btn btn-sm btn-primary ms-auto" href="/salud/corrida?id=<?= (int) $enCurso['id'] ?>">Ver avance</a></div>
<?php endif ?>

<?php if (!$cl): ?>
  <div class="alert alert-info"><i class="bi bi-info-circle me-1"></i>No hay clusters detectados. Shikata los encuentra en la <b>recolección del SO</b> (Pacemaker/Corosync, Oracle RAC y Veritas VCS):
    corre una en <a href="/corridas">Barridos y recolección</a> y regresa aquí.</div>
<?php else: ?>

<?php /* Sitios: un vCenter por ficha; clic para ver solo ese */ ?>
<div class="sal-sedes mb-3">
  <a class="sal-sede <?= $vc === '' ? 'activa' : '' ?>" href="<?= e($qs(['vc' => ''])) ?>" <?= $vc === '' ? 'aria-current="true"' : '' ?>><div class="sal-sede-t"><i class="bi bi-globe2"></i><span>Todos los sitios</span></div>
    <div class="sal-sede-n"><b><?= count($todosVivos) ?></b> <span>clusters</span></div><div class="sal-sede-p"><b><?= array_sum(array_column($porSede, 'al')) ?></b> <span>alertas abiertas</span></div></a>
  <?php foreach ($sedes as $k => $nom): $p = $porSede[$k]; ?>
  <a class="sal-sede <?= $vc === (string) $k ? 'activa' : '' ?>" href="<?= e($qs(['vc' => $k])) ?>" <?= $vc === (string) $k ? 'aria-current="true"' : '' ?>><div class="sal-sede-t"><i class="bi bi-<?= $k[0] === 'x' ? 'pc-display' : 'building' ?>"></i><span><?= e($nom) ?></span></div>
    <div class="sal-sede-n"><b><?= $p['cl'] ?></b> <span>clusters</span> · <b><?= $p['nodos'] ?></b> <span>nodos</span></div>
    <div class="sg-tramo my-2"><?php foreach (['CRIT' => ['Crítico', 'crit'], 'WARN' => ['Advertencia', 'warn'], 'OK' => ['Bien', 'ok'], 'NA' => ['Sin healthcheck', 'neutro']] as $e2 => [$tx, $co]) if ($p[$e2]): ?><div style="flex-grow:<?= $p[$e2] ?>;background:var(--sg-<?= $co ?>)" title="<?= e(I18n::t($tx)) ?>: <?= $p[$e2] ?>"></div><?php endif ?></div>
    <div class="sal-sede-p"><b><?= $p['al'] ?></b> <span>alertas abiertas</span><?php if ($p['sin']): ?> · <b><?= $p['sin'] ?></b> <span>sin nota</span><?php endif ?></div></a>
  <?php endforeach ?>
</div>

<div class="row g-3 mb-3">
  <?php foreach ([['CRIT', 'x-octagon', $nAl['CRIT'], 'Alertas críticas', 'danger'], ['WARN', 'exclamation-triangle', $nAl['WARN'], 'Advertencias', 'warning'],
                 ['sin', 'sticky', $nAl['sin'], 'Alertas sin nota', 'secondary'], ['con', 'sticky-fill', $nAl['con'], 'Alertas con nota', 'primary']] as [$k, $i, $v, $tx, $co]): ?>
    <div class="col-6 col-lg-3"><a href="<?= e($qs(['f' => $f === $k ? '' : $k])) ?>#alertas" class="text-decoration-none text-reset">
      <div class="sg-kpi <?= $f === $k ? 'border border-2 border-' . $co : '' ?>"><i class="bi bi-<?= $i ?> ico" style="background:var(--bs-<?= $co ?>-bg-subtle);color:var(--bs-<?= $co ?>)"></i>
        <div><div class="v"><?= $v ?></div><div class="t"><?= $tx ?></div></div></div></a></div>
  <?php endforeach ?>
</div>

<div class="row g-3 mb-3">
  <div class="col-xl-4"><div class="atl-card h-100"><div class="card-header"><i class="bi bi-pie-chart me-2"></i>Salud de los clusters</div><div class="p-3"><div id="gCl"></div></div></div></div>
  <div class="col-xl-4"><div class="atl-card h-100"><div class="card-header d-flex"><span><i class="bi bi-bar-chart me-2"></i>Qué falla más</span><small class="ms-auto text-body-secondary">clusters · clic para filtrar</small></div><div class="p-3"><div id="gRev"></div></div></div></div>
  <div class="col-xl-4"><div class="atl-card h-100"><div class="card-header"><i class="bi bi-graph-up me-2"></i>Alertas abiertas por día</div><div class="p-3"><div id="gTen"></div></div></div></div>
</div>

<?php /* Mapa: una fila por cluster y una columna por revisión, con el peor nodo */
$colsM = []; foreach ($vivos as $c) { foreach ($c['revs'] as $k => $rv) if ($k !== 'copia_aislada') $colsM[$k] ??= $rv['revision']; foreach ($c['alertas_l'] as $k => $a) $colsM[$k] ??= $a['revision']; }
$icoM = ['CRIT' => 'crit', 'ERROR' => 'err', 'WARN' => 'warn', 'OK' => 'ok', 'INFO' => 'ok', 'NA' => 'na']; ?>
<?php if ($colsM): ?>
<div class="atl-card mb-3"><div class="card-header d-flex flex-wrap gap-2"><span><i class="bi bi-grid-3x3-gap me-2"></i>Mapa de clusters</span><small class="ms-auto text-body-secondary">el peor nodo de cada revisión · clic para ir al cluster</small></div>
  <div class="table-responsive"><table class="sal-mapa"><thead><tr><th>Cluster</th><?php foreach ($colsM as $tx): ?><th><?= e($tx) ?></th><?php endforeach ?></tr></thead><tbody>
  <?php $sd = null; foreach ($vivos as $c): if ($vc === '' && $sd !== $c['sede'][0]): $sd = $c['sede'][0]; ?><tr class="sal-mapa-s"><td colspan="<?= count($colsM) + 1 ?>"><i class="bi bi-<?= $sd[0] === 'x' ? 'pc-display' : 'building' ?> me-1"></i><?= e($c['sede'][1]) ?></td></tr><?php endif ?>
    <tr><th scope="row"><a href="#cl-<?= (int) $c['id'] ?>"><?= e($c['nombre'] ?: $c['clave']) ?></a><?= $c['prod'] ? ' <span class="badge text-bg-danger">PROD</span>' : '' ?></th>
    <?php foreach ($colsM as $k => $tx): $pe = $c['alertas_l'][$k]['estado'] ?? null; if (!$pe) foreach ($c['revs'][$k]['estados'] ?? [] as $x) $pe = Salud::peor($pe, $x['estado']); ?>
      <td><?php if ($pe): [$te, , $ie] = Salud::est($pe); ?><a href="#cl-<?= (int) $c['id'] ?>" class="sal-c sal-c-<?= $icoM[$pe] ?? 'na' ?>" title="<?= e(($c['nombre'] ?: $c['clave']) . ' · ' . I18n::t($tx) . ': ' . I18n::t($te)) ?>" aria-label="<?= e(I18n::t($tx) . ': ' . I18n::t($te)) ?>"><i class="bi bi-<?= $ie ?>"></i><?php if (!empty($c['alertas_l'][$k]['nota'])): ?><i class="bi bi-sticky-fill sal-c-n"></i><?php endif ?></a>
        <?php else: ?><span class="text-body-tertiary" aria-hidden="true">·</span><?php endif ?></td>
    <?php endforeach ?></tr>
  <?php endforeach ?></tbody></table></div>
  <div class="sg-ley px-3 pb-2"><?php foreach (['CRIT', 'ERROR', 'WARN', 'OK', 'NA'] as $k): ?><span class="sal-l-<?= $icoM[$k] ?>"><i class="bi bi-<?= Salud::est($k)[2] ?> sal-ley"></i><span><?= Salud::est($k)[0] ?></span></span><?php endforeach ?><span><i class="bi bi-sticky-fill sal-ley"></i><span>con nota</span></span></div>
</div>
<?php endif ?>

<div class="atl-card mb-3" id="alertas">
  <div class="card-header d-flex flex-wrap align-items-center gap-2"><span><i class="bi bi-bell me-2"></i>Alertas y seguimiento</span>
    <span class="badge text-bg-light border fw-normal"><?= count($alV) ?></span>
    <?php if ($f !== '' || $rev !== ''): ?><a href="<?= e($qs(['f' => '', 'rev' => ''])) ?>#alertas" class="badge text-bg-primary fw-normal text-decoration-none"><span><?= e(['CRIT' => 'Alertas críticas', 'WARN' => 'Advertencias', 'con' => 'Alertas con nota', 'sin' => 'Alertas sin nota'][$f] ?? '') ?></span><?= $f !== '' && $rev !== '' ? ' · ' : '' ?><span><?= e($rev) ?></span> <i class="bi bi-x-lg ms-1" title="Quitar filtro"></i></a><?php endif ?>
    <?php if ($edita && $todos): ?><button type="button" class="btn btn-primary btn-sm ms-auto text-nowrap" id="btnTodos"><i class="bi bi-heart-pulse me-1"></i><?= $vc === '' ? 'Revisar todos los clusters' : 'Revisar los clusters de este sitio' ?></button><?php endif ?>
  </div>
  <?php if (!$alV): ?><div class="p-3 small text-body-secondary"><i class="bi bi-check2-circle me-1"></i><?= $al ? 'Ninguna alerta con ese filtro.' : ($cnt['NA'] === count($vivos) ? 'Todavía no hay healthcheck de cluster: dale «Revisar todos los clusters».' : 'Sin alertas abiertas.') ?></div>
  <?php else: ?>
  <div class="table-responsive"><table class="table table-sm table-hover mb-0 small align-middle">
    <thead class="table-light"><tr><th>Estado</th><th>Cluster</th><th>Alerta</th><th>Nodos</th><th>Desde</th><th style="min-width:240px">Nota de seguimiento</th></tr></thead><tbody>
    <?php foreach ($alV as $a): $c = $a['c']; ?>
    <tr><td><?= $bEst($a['estado']) ?></td>
      <td><a class="fw-semibold text-decoration-none" href="#cl-<?= (int) $c['id'] ?>"><?= e($c['nombre'] ?: $c['clave']) ?></a><?= $c['prod'] ? ' <span class="badge text-bg-danger">PROD</span>' : '' ?><div class="text-body-secondary"><?= e($c['sede'][1]) ?></div></td>
      <td class="fw-semibold"><?= e($a['revision']) ?><?php if ($a['nueva']): ?> <span class="badge text-bg-danger-subtle text-danger-emphasis fw-normal">nuevo</span><?php endif ?></td>
      <td style="white-space:normal;max-width:420px"><?php foreach ($a['nodos'] as $n): ?><div title="<?= e($n['detalle']) ?>"><?= $n['nombre'] !== '' ? '<b class="fw-semibold">' . e($n['nombre']) . '</b> ' : '' ?><span class="text-body-secondary"><?= e(mb_strimwidth($n['valor'], 0, 70, '…')) ?></span></div><?php endforeach ?></td>
      <td class="text-nowrap" title="<?= fecha($a['desde'], true) ?>"><span><?= $hace($a['desde']) ?></span><div class="text-body-secondary"><?= fecha($a['desde']) ?></div></td>
      <td style="white-space:normal;max-width:380px"><div class="d-flex align-items-start gap-2"><div class="flex-grow-1"><?= $a['nota'] ? $verNota($a['nota']) : '<span class="text-body-tertiary">sin nota</span>' ?></div>
        <?php if ($edita): ?><button type="button" class="btn btn-sm btn-outline-primary py-0 btnNota" data-nota="<?= $datoNota($c, $a) ?>" title="<?= $a['nota'] ? 'Editar nota' : 'Agregar nota' ?>" aria-label="<?= $a['nota'] ? 'Editar nota' : 'Agregar nota' ?>"><i class="bi bi-<?= $a['nota'] ? 'pencil' : 'plus-lg' ?>"></i></button><?php endif ?></div></td></tr>
    <?php endforeach ?></tbody></table></div>
  <?php endif ?>
  <?php if ($pend): ?><details class="px-3 py-2 small border-top" open><summary><span class="fw-semibold">Notas por confirmar</span> (<?= count($pend) ?>)</summary>
    <div class="text-body-secondary my-1">La alerta ya no se ve, pero falta comprobarla: algún nodo no respondió, no hubo permiso para leer el cluster, o el cluster cambió de nodos.</div>
    <?php foreach ($pend as $n): ?><div class="d-flex align-items-start gap-2 mb-1"><div class="flex-grow-1"><b class="fw-semibold"><?= e($n['nombre'] . ' · ' . $n['revision']) ?></b><?= $verNota($n) ?></div>
      <?php if ($edita): ?><button type="button" class="btn btn-sm btn-outline-primary py-0 btnNota" title="Editar nota" aria-label="Editar nota" data-nota="<?= $datoNota(['base' => $n['objeto'], 'nombre' => $n['nombre'], 'clave' => ''], ['clave' => $n['clave'], 'revision' => $n['revision'], 'nota' => $n]) ?>"><i class="bi bi-pencil"></i></button><?php endif ?></div><?php endforeach ?></details><?php endif ?>
  <?php if ($cerr): ?><details class="px-3 py-2 small border-top"><summary><span class="fw-semibold">Notas de alertas corregidas, últimos 90 días</span> (<?= count($cerr) ?>)</summary>
    <?php foreach ($cerr as $n): ?><div class="mt-2"><i class="bi bi-check2-circle text-success me-1"></i><b class="fw-semibold"><?= e($n['nombre'] . ' · ' . $n['revision']) ?></b> <span class="text-body-secondary">corregida</span> <?= fecha($n['cerrada_en'], true) ?>
      <?php if ($n['corrida_id']): ?><a href="/salud/corrida?id=<?= (int) $n['corrida_id'] ?>">#<?= (int) $n['corrida_id'] ?></a><?php endif ?><?= $verNota($n) ?></div><?php endforeach ?></details><?php endif ?>
</div>

<?php $sd = null; foreach ($vivos as $c): [$tt, $ti] = Clusters::TIPOS[$c['tipo']] ?? [$c['tipo'], 'diagram-3']; $nodos = $c['nodos']; $ns = $nodosDe($c);
  $claves = array_keys($c['revs']); ?>
<?php if ($sd !== $c['sede'][0]): $sd = $c['sede'][0]; ?><h2 class="sal-h"><i class="bi bi-<?= $sd[0] === 'x' ? 'pc-display' : 'building' ?> me-2"></i><?= e($c['sede'][1]) ?></h2><?php endif ?>
<div class="atl-card mb-3" id="cl-<?= (int) $c['id'] ?>">
  <div class="card-header d-flex flex-wrap align-items-center gap-2">
    <span class="fw-semibold"><i class="bi bi-<?= $ti ?> me-2"></i><?= e($c['nombre'] ?: $c['clave']) ?></span>
    <span class="badge text-bg-light border fw-normal"><?= e($tt) ?></span><?= $c['prod'] ? '<span class="badge text-bg-danger">PROD</span>' : '' ?>
    <span class="text-body-secondary small"><?= e($c['sede'][1]) ?><?= $c['sedes_mas'] ? ' + ' . e(implode(', ', $c['sedes_mas'])) : '' ?></span>
    <?= $c['salud'] ? $bEst($c['salud']) : '<span class="badge text-bg-light border fw-normal">sin healthcheck</span>' ?>
    <?php if ($c['vips_l']): ?><span class="small text-body-secondary">VIP: <?= e(implode(', ', array_slice(array_map(fn($v) => is_array($v) ? ($v['ip'] ?? reset($v)) : $v, $c['vips_l']), 0, 4))) ?></span><?php endif ?>
    <span class="ms-auto small text-body-secondary"><?= $c['fecha'] ? 'revisado ' . fecha($c['fecha'], true) : '' ?></span>
    <?php if (puede('operador') && $ns): ?><button type="button" class="btn btn-sm btn-outline-primary btnCl" data-nodos='<?= e(json_encode($ns)) ?>'><i class="bi bi-heart-pulse me-1"></i>Revisar</button><?php endif ?>
  </div>
  <?php foreach ($c['avisos'] as [$ae, $at]): ?><div class="alert alert-<?= Salud::est($ae)[1] ?> small m-3 mb-0 py-2"><i class="bi bi-<?= Salud::est($ae)[2] ?> me-1"></i><?= e($at) ?></div><?php endforeach ?>
  <div class="table-responsive"><table class="table table-sm mb-0 small align-middle">
    <thead class="table-light"><tr><th style="min-width:200px">Revisión</th>
      <?php foreach ($nodos as $nd): ?><th><a href="<?= $nd['servidor_id'] ? '/salud/servidor?id=' . (int) $nd['servidor_id'] : '#' ?>" class="text-decoration-none"><?= e($nd['hostname'] ?: $nd['nodo']) ?></a>
        <div class="fw-normal text-body-secondary text-lowercase"><?= e((string) $nd['funcion']) ?></div></th><?php endforeach ?></tr></thead>
    <tbody>
      <tr><td class="text-body-secondary">Último healthcheck</td>
        <?php foreach ($nodos as $nd): $e = $nd['esc']; ?><td><?= !$nd['servidor_id'] ? '<span class="text-body-tertiary">no está en el inventario</span>' : (!$e ? '<span class="text-body-tertiary">sin revisar</span>'
          : ($e['estado'] !== 'ok' ? $bEst('ERROR') . ' <span class="text-body-secondary">' . e(mb_strimwidth((string) $e['error'], 0, 80, '…')) . '</span>' : fecha($e['fecha'], true) . ($e['root'] ? '' : ' <i class="bi bi-person text-body-secondary" title="sin sudo"></i>'))) ?></td><?php endforeach ?></tr>
      <?php foreach ($claves as $k): $rv = $c['revs'][$k]; ?>
      <?php $a = $c['alertas_l'][$k] ?? null; ?>
      <tr><td style="white-space:normal;max-width:300px"><div class="d-flex align-items-start gap-2"><span class="fw-semibold flex-grow-1"><?= e($rv['revision']) ?></span>
        <?php if ($a && $edita): ?><button type="button" class="btn btn-sm btn-outline-primary py-0 btnNota" data-nota="<?= $datoNota($c, $a) ?>" title="<?= $a['nota'] ? 'Editar nota' : 'Agregar nota' ?>" aria-label="<?= $a['nota'] ? 'Editar nota' : 'Agregar nota' ?>"><i class="bi bi-<?= $a['nota'] ? 'pencil' : 'plus-lg' ?>"></i></button><?php endif ?></div>
        <?= $a && $a['nota'] ? $verNota($a['nota']) : '' ?></td>
        <?php foreach ($nodos as $nd): $x = $rv['estados'][$nd['nodo']] ?? null; ?>
          <td style="max-width:360px;white-space:normal"><?php if ($x): ?><?= $bEst($x['estado'], $x['valor'] !== null && $x['valor'] !== '' ? mb_strimwidth((string) $x['valor'], 0, 40, '…') : null) ?>
            <?php if ($x['detalle'] && $x['estado'] !== 'OK'): ?><div class="text-body-secondary mt-1"><?= e(mb_strimwidth((string) $x['detalle'], 0, 240, '…')) ?></div><?php endif ?><?php endif ?></td>
        <?php endforeach ?></tr>
      <?php endforeach ?>
      <?php if (!$claves): ?><tr><td colspan="<?= count($nodos) + 1 ?>" class="text-body-secondary">Aún sin healthcheck de cluster. Dale <b>Revisar</b>.
        <?php if ($c['alertas_rec']): ?><div class="mt-1">La recolección ya avisó: <?= e(implode(' · ', array_map(fn($a) => is_array($a) ? implode(' ', $a) : $a, $c['alertas_rec']))) ?></div><?php endif ?></td></tr><?php endif ?>
    </tbody></table></div>
</div>
<?php endforeach ?>

<?php if ($aislados): ?>
<details class="atl-card p-3 small"><summary class="fw-semibold"><i class="bi bi-box-arrow-in-down-right me-1"></i><?= count($aislados) ?> copia(s) aislada(s) de clusters (clones de VM con pacemaker que solo se ven a sí mismos)</summary>
  <div class="mt-2"><?php foreach ($aislados as $c): ?><div><?= e($c['nombre'] ?: $c['clave']) ?>: <?= e(implode(', ', array_map(fn($n) => $n['hostname'] ?: $n['nodo'], $c['nodos']))) ?></div><?php endforeach ?></div>
  <div class="text-body-secondary mt-2">No se revisan como cluster: si alguna arranca pacemaker con la red del original puede pelear por las VIPs. Conviene apagar pacemaker en las copias.</div></details>
<?php endif ?>
<?php endif ?>

<?php if ($edita && ($al || $pend)): ?>
<div class="modal fade" id="mNota" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="post" action="/salud/clusters/nota">
  <?= csrf_field() ?><input type="hidden" name="objeto"><input type="hidden" name="clave">
  <input type="hidden" name="volver" value="<?= e(http_build_query(['vc' => $vc, 'f' => $f, 'rev' => $rev])) ?>">
  <div class="modal-header"><h5 class="modal-title"><i class="bi bi-sticky text-primary me-2"></i><span id="mNotaT"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body">
    <label class="form-label" for="mNotaFolio">Folio</label>
    <input class="form-control mb-3" id="mNotaFolio" name="folio" maxlength="60" placeholder="CRQ, WO, ticket…" autocomplete="off">
    <label class="form-label" for="mNotaTexto">Nota</label>
    <textarea class="form-control" id="mNotaTexto" name="nota" rows="4" maxlength="1000"></textarea>
    <div class="form-text">La nota se cierra sola cuando un healthcheck compruebe que la alerta se corrigió. Deja los dos campos vacíos para quitarla.</div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-primary">Guardar</button></div>
</form></div></div>
<?php endif ?>

<?php $modoDef = 'cluster'; require __DIR__ . '/_lanzar.php'; ?>
<?php ob_start() ?>
<script>
(() => {
  const el = id => document.getElementById(id);
  if (el('gCl')) SG.montar(el('gCl'), 'dona', {titulo: <?= $js('Clusters por salud') ?>, centro: {valor: <?= count($vivos) ?>, texto: 'clusters'}, items: [
    {label: <?= $js('Crítico') ?>, value: <?= $cnt['CRIT'] ?>, color: 'var(--sg-crit)'}, {label: <?= $js('Advertencia') ?>, value: <?= $cnt['WARN'] ?>, color: 'var(--sg-warn)'},
    {label: <?= $js('Bien') ?>, value: <?= $cnt['OK'] ?>, color: 'var(--sg-ok)'}, {label: <?= $js('Sin healthcheck') ?>, value: <?= $cnt['NA'] ?>, color: 'var(--sg-neutro)'}]});
  if (el('gRev')) SG.montar(el('gRev'), 'barrasH', {serie: 'Clusters', vacio: <?= $js('Sin alertas abiertas.') ?>,
    leyenda: [{color: 'var(--sg-crit)', nombre: <?= $js('Crítico') ?>}, {color: 'var(--sg-warn)', nombre: <?= $js('Advertencia') ?>}],
    items: <?= json_encode(array_map(fn($k, $v) => ['label' => I18n::t($k), 'value' => array_sum($v), 'partes' => [['label' => I18n::t('Crítico'), 'value' => $v['CRIT'] ?? 0, 'color' => 'var(--sg-crit)'], ['label' => I18n::t('Advertencia'), 'value' => $v['WARN'] ?? 0, 'color' => 'var(--sg-warn)']], 'href' => $qs(['rev' => $k, 'f' => '']) . '#alertas'], array_keys(array_slice($porRev, 0, 8, true)), array_slice($porRev, 0, 8, true)), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>});
  if (el('gTen')) SG.montar(el('gTen'), 'columnas', {foto: true, vacio: <?= $js(empty($tend['x']) ? 'Cada healthcheck de clusters la va llenando.' : 'Sin alertas en estos días.') ?>, x: <?= json_encode($tend['x']) ?>,
    series: [{nombre: <?= $js('Crítico') ?>, color: 'var(--sg-crit)', vals: <?= json_encode($tend['CRIT']) ?>}, {nombre: <?= $js('Sin respuesta') ?>, color: 'var(--sg-neutro)', vals: <?= json_encode($tend['ERROR']) ?>},
             {nombre: <?= $js('Advertencia') ?>, color: 'var(--sg-warn)', vals: <?= json_encode($tend['WARN']) ?>}]});
  document.querySelectorAll('.btnNota').forEach(b => b.addEventListener('click', () => {
    const d = JSON.parse(b.dataset.nota), fm = el('mNota').querySelector('form');
    fm.objeto.value = d.o; fm.clave.value = d.k; fm.folio.value = d.f; fm.nota.value = d.n; el('mNotaT').textContent = d.t;
    bootstrap.Modal.getOrCreateInstance(el('mNota')).show();
  }));
  el('mNota')?.addEventListener('shown.bs.modal', () => el('mNotaTexto').focus());
  document.querySelectorAll('.btnCl').forEach(b => b.addEventListener('click', () => salLanzar(JSON.parse(b.dataset.nodos), 'cluster')));
  el('btnTodos')?.addEventListener('click', () => salLanzar(<?= json_encode(array_values($todos), JSON_HEX_TAG) ?>, 'cluster'));
})();
</script>
<?php $scripts = ($scripts ?? '') . ob_get_clean() ?>
