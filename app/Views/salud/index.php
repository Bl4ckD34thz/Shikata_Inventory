<?php
use App\Core\I18n;
use App\Services\Salud;
$tab = 'general'; $conSis = true; $repCl = $vc !== '' ? '&vc=' . rawurlencode($vc) : ''; require __DIR__ . '/_tabs.php';
$okU = array_filter($ult, fn($e) => $e['estado'] === 'ok');
$n = ['CRIT' => count(array_filter($okU, fn($e) => $e['peor'] === 'CRIT')), 'WARN' => count(array_filter($okU, fn($e) => $e['peor'] === 'WARN')),
      'OK' => count(array_filter($okU, fn($e) => in_array($e['peor'], ['OK', 'INFO'], true))), 'ERROR' => count($ult) - count($okU)];
$sinSudo = count(array_filter($okU, fn($e) => !$e['root']));
$qs = fn(array $x) => '/salud?' . http_build_query(array_filter($x + ['vc' => $vc, 'f' => $f, 'rev' => $rev, 'g' => $g], fn($v) => (string) $v !== ''));
$js = fn($s) => json_encode(is_string($s) ? I18n::t($s) : $s, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
$partes = fn($c, $w) => [['label' => I18n::t('Crítico'), 'value' => $c, 'color' => 'var(--sg-crit)'], ['label' => I18n::t('Advertencia'), 'value' => $w, 'color' => 'var(--sg-warn)']];
$ultF = $ult ? max(array_column($ult, 'fecha')) : null;
?>
<?php if ($enCurso): ?>
<div class="alert alert-primary d-flex align-items-center gap-2"><span class="spinner-border spinner-border-sm"></span>
  <div>Hay un healthcheck en curso (#<?= (int) $enCurso['id'] ?>).</div><a class="btn btn-sm btn-primary ms-auto" href="/salud/corrida?id=<?= (int) $enCurso['id'] ?>">Ver avance</a></div>
<?php endif ?>

<?php /* Sitios: un vCenter por ficha; clic para ver solo ese */
if (count($sedes) > 1): $tot = fn($k) => array_sum(array_column($sedes, $k)); ?>
<div class="sal-sedes mb-3">
  <?php foreach (['' => ['nombre' => 'Todos los sitios'] + array_combine($ks = ['CRIT', 'WARN', 'OK', 'ERROR', 'NA'], array_map($tot, $ks))] + $sedes as $k => $p): $k = (string) $k; $act = $vc === $k; ?>
  <a class="sal-sede <?= $act ? 'activa' : '' ?>" href="<?= e($qs(['vc' => $k])) ?>" <?= $act ? 'aria-current="true"' : '' ?>><div class="sal-sede-t"><i class="bi bi-<?= $k === '' ? 'globe2' : ($k[0] === 'x' ? 'pc-display' : 'building') ?>"></i><span><?= e($p['nombre']) ?></span></div>
    <div class="sal-sede-n"><b><?= number_format($p['CRIT'] + $p['WARN'] + $p['OK'] + $p['ERROR'] + $p['NA']) ?></b> <span>servidores</span></div>
    <div class="sg-tramo my-2"><?php foreach (['CRIT' => ['Crítico', 'crit'], 'WARN' => ['Advertencia', 'warn'], 'OK' => ['Bien', 'ok'], 'ERROR' => ['Sin respuesta', 'neutro'], 'NA' => ['Sin revisar', 'pista']] as $e2 => [$tx, $co]) if ($p[$e2]): ?><div style="flex-grow:<?= $p[$e2] ?>;background:var(--sg-<?= $co ?>)" title="<?= e(I18n::t($tx)) ?>: <?= $p[$e2] ?>"></div><?php endif ?></div>
    <div class="sal-sede-p"><b><?= $p['CRIT'] ?></b> <span>con críticos</span><?php if ($p['ERROR']): ?> · <b><?= $p['ERROR'] ?></b> <span>sin respuesta</span><?php endif ?></div></a>
  <?php endforeach ?>
</div>
<?php endif ?>

<div class="row g-3 mb-3">
  <?php foreach ([['', 'heart-pulse', count($ult), 'Servidores revisados', 'primary'], ['CRIT', 'x-octagon', $n['CRIT'], 'Con críticos', 'danger'],
                 ['WARN', 'exclamation-triangle', $n['WARN'], 'Con advertencias', 'warning'], ['ERROR', 'plug', $n['ERROR'], 'Sin respuesta', 'secondary']] as [$k, $i, $v, $t, $c]): ?>
    <div class="col-6 col-lg-3"><a href="<?= e($k ? $qs(['f' => $f === $k ? '' : $k]) : $qs(['f' => '', 'rev' => '', 'g' => ''])) ?>" class="text-decoration-none text-reset">
      <div class="sg-kpi <?= $f === $k && $k ? 'border border-2 border-' . $c : '' ?>"><i class="bi bi-<?= $i ?> ico" style="background:var(--bs-<?= $c ?>-bg-subtle);color:var(--bs-<?= $c ?>)"></i>
        <div><div class="v"><?= number_format($v) ?></div><div class="t"><?= $t ?></div></div></div></a></div>
  <?php endforeach ?>
</div>

<div class="row g-3 mb-3">
  <div class="col-xl-4"><div class="atl-card h-100"><div class="card-header d-flex"><span><i class="bi bi-pie-chart me-2"></i>Cómo están los servidores</span><?php if ($ultF): ?><small class="ms-auto text-body-secondary"><span>al</span> <?= fecha($ultF) ?></small><?php endif ?></div>
    <div class="p-3"><div id="gEst"></div>
      <?php if ($sinSudo): ?><div class="small text-body-secondary mt-3"><i class="bi bi-info-circle me-1"></i><?= $sinSudo ?> se revisaron sin sudo: lo que necesita root (mensajes del kernel, estado del cluster) puede salir «sin permiso».</div><?php endif ?></div></div></div>
  <div class="col-xl-4"><div class="atl-card h-100"><div class="card-header d-flex"><span><i class="bi bi-bar-chart me-2"></i>Qué falla más</span><small class="ms-auto text-body-secondary">servidores · clic para filtrar</small></div><div class="p-3"><div id="gRev"></div></div></div></div>
  <div class="col-xl-4"><div class="atl-card h-100"><div class="card-header d-flex"><span><i class="bi bi-graph-up me-2"></i>Estado por día</span><small class="ms-auto text-body-secondary">días con healthcheck</small></div><div class="p-3"><div id="gTen"></div></div></div></div>
</div>

<?php $colS = $vc !== '' ? [$vc => $sedes[$vc]] : $sedes; $rev1 = fn($p) => $p['CRIT'] + $p['WARN'] + $p['OK']; $areas = array_filter(array_keys(Salud::GRUPOS), fn($k) => isset($mapa[$k]));
usort($areas, fn($a, $b) => array_sum(array_map('count', $mapa[$b])) <=> array_sum(array_map('count', $mapa[$a]))); ?>
<div class="row g-3 mb-3">
  <?php if ($areas): ?>
  <div class="col-xl-5"><div class="atl-card h-100"><div class="card-header d-flex flex-wrap gap-2"><span><i class="bi bi-grid-3x3-gap me-2"></i>Dónde están los problemas</span><small class="ms-auto text-body-secondary">servidores con falla · clic para filtrar</small></div>
    <div class="table-responsive"><table class="sal-mapa sal-calor"><thead><tr><th>Área</th><?php foreach ($colS as $p): ?><th><?= e($p['nombre']) ?></th><?php endforeach ?></tr></thead><tbody>
    <?php foreach ($areas as $ar): ?><tr><th scope="row"><i class="bi bi-<?= Salud::GRUPOS[$ar] ?> me-2"></i><span><?= e($ar) ?></span></th>
      <?php foreach ($colS as $k => $p): $l = $mapa[$ar][$k] ?? []; $nT = count($l); $nC = count(array_filter($l, fn($x) => $x === 'CRIT')); $pct = $rev1($p) ? $nT / $rev1($p) * 100 : 0; ?>
      <td><?php if ($nT): ?><a class="sal-k" style="--p:<?= round(10 + sqrt(min(100, $pct) / 100) * 46) ?>%" href="<?= e($qs(['vc' => $k, 'g' => $ar, 'rev' => '', 'f' => ''])) ?>#lista" title="<?= e($p['nombre'] . ' · ' . I18n::t($ar) . ': ' . round($pct, 1) . ' %') ?>"><b><?= $nT ?></b><?php if ($nC): ?><span class="sal-k-c"><i class="bi bi-x-octagon-fill"></i><?= $nC ?></span><?php endif ?></a><?php else: ?><span class="text-body-tertiary" aria-hidden="true">·</span><?php endif ?></td>
      <?php endforeach ?></tr><?php endforeach ?></tbody></table></div>
    <div class="px-3 pb-3 small text-body-secondary"><span>Más oscuro: mayor parte de los servidores del sitio.</span> <i class="bi bi-x-octagon-fill" style="color:var(--sg-crit)"></i> <span>cuántos están en crítico.</span></div></div></div>
  <?php endif ?>
  <div class="<?= $areas ? 'col-xl-7' : 'col-12' ?>"><div class="row g-3 h-100">
    <div class="col-md-6"><div class="atl-card h-100"><div class="card-header"><i class="bi bi-hdd-stack me-2"></i>Servidores con más problemas</div><div class="p-3"><div id="gTop"></div></div></div></div>
    <div class="col-md-6"><div class="atl-card h-100"><div class="card-header"><i class="bi bi-device-hdd me-2"></i>Discos más llenos</div><div class="p-3"><div id="gDis"></div></div></div></div>
  </div></div>
</div>

<?php if ($nuevos || $corregidos): ?>
<div class="row g-3 mb-3">
  <?php foreach ([[$nuevos, 'Críticos nuevos', 'lightning-charge-fill', 'crit'], [$corregidos, 'Críticos corregidos', 'check-circle-fill', 'ok']] as [$l, $tx, $ic, $co]): ?>
  <div class="col-lg-6"><div class="atl-card h-100"><div class="card-header d-flex"><span><i class="bi bi-<?= $ic ?> me-2" style="color:var(--sg-<?= $co ?>)"></i><span><?= $tx ?></span> <span class="badge text-bg-light border fw-normal"><?= count($l) ?></span></span><small class="ms-auto text-body-secondary">contra el healthcheck anterior de cada servidor</small></div>
    <div class="px-3 py-2 small sal-lista"><?php if (!$l): ?><span class="text-body-secondary">Ninguno.</span><?php endif ?>
      <?php foreach ($l as $x): ?><div><a href="/salud/servidor?id=<?= (int) $x['servidor_id'] ?>" class="fw-semibold"><?= e($x['host']) ?></a> · <span><?= e($x['revision']) ?></span> <span class="text-body-secondary"><?= e(mb_strimwidth((string) $x['valor'], 0, 60, '…')) ?></span></div><?php endforeach ?></div></div></div>
  <?php endforeach ?>
</div>
<?php endif ?>

<div class="atl-card" id="lista">
  <div class="card-header d-flex flex-wrap align-items-center gap-2">
    <span><i class="bi bi-hdd-stack me-2"></i>Servidores</span>
    <?php if ($f || $rev || $g): ?><a href="<?= e($qs(['f' => '', 'rev' => '', 'g' => ''])) ?>" class="badge text-bg-primary fw-normal text-decoration-none" title="Quitar filtro"><?= implode(' · ', array_map(fn($x) => '<span>' . e($x) . '</span>', array_filter([$f ? Salud::est($f)[0] : '', $g, $rev]))) ?> <i class="bi bi-x-lg ms-1"></i></a><?php endif ?>
    <small class="text-body-secondary" id="selCuenta"></small>
    <?php if (puede('operador')): ?><button type="button" class="btn btn-sm btn-primary ms-auto" id="btnSal" disabled><i class="bi bi-heart-pulse me-1"></i>Revisar salud</button><?php endif ?>
  </div>
  <table class="table table-sm table-hover align-middle mb-0 small atl-dt atl-izq" data-pagina="50" id="tSal">
    <thead class="table-light"><tr><th class="no-orden"><input type="checkbox" class="form-check-input" id="selTodas" aria-label="Marcar todos"></th>
      <th>Servidor</th><th>Sitio</th><th>Estado</th><th>Hallazgos</th><th>Encendido</th><th>Revisado</th></tr></thead>
    <tbody>
    <?php foreach ($srv as $s): $u = $ult[$s['id']] ?? null; $ok = $u && $u['estado'] === 'ok'; $m = $malos[$s['id']] ?? [];
      usort($m, fn($a, $b) => Salud::peso($b['estado']) <=> Salud::peso($a['estado'])); ?>
      <tr data-sid="<?= (int) $s['id'] ?>">
        <td><?php if (!$s['motivo']): ?><input type="checkbox" class="form-check-input selS" value="<?= (int) $s['id'] ?>" data-nombre="<?= e($s['hostname']) ?>" data-prod="<?= $s['prod'] ? 1 : 0 ?>" aria-label="Marcar <?= e($s['hostname']) ?>"><?php endif ?></td>
        <td><a class="fw-semibold text-decoration-none" href="/salud/servidor?id=<?= (int) $s['id'] ?>"><?= e($s['hostname']) ?></a><?= $s['prod'] ? ' <span class="badge text-bg-danger">PROD</span>' : '' ?>
          <div class="text-body-secondary"><code class="small"><?= e($s['g_id'] ? $s['g_nombre'] : $s['ip_acceso']) ?></code></div></td>
        <td><?= e($s['sitio_n']) ?></td>
        <td data-order="<?= $u ? Salud::peso($u['peor']) : -1 ?>"><?= !$u ? '<span class="text-body-tertiary">sin revisar</span>' : ($ok ? $bEst($u['peor'] === 'INFO' ? 'OK' : $u['peor']) : $bEst('ERROR')) ?></td>
        <td style="white-space:normal;max-width:560px">
          <?php if ($u && !$ok): ?><span class="text-body-secondary"><?= e(mb_strimwidth((string) $u['error'], 0, 160, '…')) ?></span><?php endif ?>
          <?php foreach (array_slice($m, 0, 5) as $x): ?><span class="badge <?= $x['estado'] === 'CRIT' ? 'text-bg-danger' : 'text-bg-warning text-dark' ?> fw-normal me-1 mb-1" title="<?= e((string) $x['detalle']) ?>"><?= e($x['revision']) ?><?= $x['valor'] !== null && $x['valor'] !== '' ? ': ' . e(mb_strimwidth((string) $x['valor'], 0, 40, '…')) : '' ?></span><?php endforeach ?>
          <?= count($m) > 5 ? '<span class="text-body-secondary">+' . (count($m) - 5) . '</span>' : '' ?></td>
        <td data-order="<?= (int) ($u['uptime'] ?? -1) ?>"><?= $ok && $u['uptime'] !== null ? e(intdiv((int) $u['uptime'], 86400) . ' d') : '' ?></td>
        <td data-order="<?= e($u['fecha'] ?? '') ?>"><?php if ($u): ?><a href="/salud/corrida?id=<?= (int) $u['corrida_id'] ?>" class="text-decoration-none"><?= fecha($u['fecha'], true) ?></a>
          <?= $ok && !$u['root'] ? '<i class="bi bi-person text-body-secondary ms-1" title="Revisado sin sudo"></i>' : '' ?><?php endif ?></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
</div>

<?php if ($corridas): ?>
<div class="atl-card mt-3"><div class="card-header"><i class="bi bi-clock-history me-2"></i>Healthchecks recientes</div>
  <table class="table table-sm mb-0 small align-middle"><tbody>
  <?php foreach ($corridas as $c): ?><tr><td><a href="/salud/corrida?id=<?= (int) $c['id'] ?>">#<?= (int) $c['id'] ?></a></td><td><?= fecha($c['inicio'], true) ?></td><td><?= e($c['usuario']) ?></td><td><?= e($c['estado']) ?></td><td class="text-body-secondary"><?= e(error_humano($c['resumen'])) ?></td></tr><?php endforeach ?>
  </tbody></table></div>
<?php endif ?>

<?php $modoDef = 'todo'; require __DIR__ . '/_lanzar.php'; ?>
<?php ob_start() ?>
<script>
(() => {
  const el = id => document.getElementById(id);
  <?php $totS = $n['CRIT'] + $n['WARN'] + $n['OK'] + $n['ERROR'];
  $top = []; foreach ($malos as $sid => $l) { $c = count(array_filter($l, fn($x) => $x['estado'] === 'CRIT')); $top[] = ['label' => $ult[$sid]['host'], 'value' => count($l), 'partes' => $partes($c, count($l) - $c), 'c' => $c,
      'nota' => implode(' · ', array_map(fn($x) => I18n::t($x['revision']), array_slice($l, 0, 4))), 'href' => "/salud/servidor?id=$sid"]; }
  usort($top, fn($a, $b) => [$b['c'], $b['value'], $a['label']] <=> [$a['c'], $a['value'], $b['label']]); $rv = array_slice($porRev, 0, 9, true); ?>
  const ley = [{color: 'var(--sg-crit)', nombre: <?= $js('Crítico') ?>}, {color: 'var(--sg-warn)', nombre: <?= $js('Advertencia') ?>}];
  SG.montar(el('gEst'), 'dona', {titulo: <?= $js('Servidores por estado') ?>, vacio: <?= $js('Marca servidores y dale «Revisar salud».') ?>,
    centro: {valor: '<?= $totS ? round($n['OK'] / $totS * 100) : 0 ?> %', texto: <?= $js('bien') ?>}, items: [
    <?php foreach ([['Crítico', 'CRIT', 'crit'], ['Advertencia', 'WARN', 'warn'], ['Bien', 'OK', 'ok'], ['Sin respuesta', 'ERROR', 'neutro']] as [$tx, $k, $co]): ?>{label: <?= $js($tx) ?>, value: <?= $n[$k] ?>, color: 'var(--sg-<?= $co ?>)', href: <?= json_encode($qs(['f' => $k]) . '#lista') ?>},<?php endforeach ?>]});
  SG.montar(el('gRev'), 'barrasH', {leyenda: ley, vacio: <?= $js('Sin críticos ni advertencias (o aún no hay healthchecks).') ?>,
    items: <?= $js(array_map(fn($k, $v) => ['label' => I18n::t($k), 'value' => $v['CRIT'] + $v['WARN'], 'partes' => $partes($v['CRIT'], $v['WARN']), 'href' => $qs(['rev' => $k, 'f' => '', 'g' => '']) . '#lista'], array_keys($rv), $rv)) ?>});
  SG.montar(el('gTen'), 'columnas', {foto: true, titulo: <?= $js('Estado por día') ?>, vacio: <?= $js('Cada healthcheck agrega una columna.') ?>, x: <?= $js($tend['x']) ?>,
    series: [<?php foreach ([['Crítico', 'CRIT', 'crit'], ['Advertencia', 'WARN', 'warn'], ['Sin respuesta', 'ERROR', 'neutro'], ['Bien', 'OK', 'ok']] as [$tx, $k, $co]): ?>{nombre: <?= $js($tx) ?>, color: 'var(--sg-<?= $co ?>)', vals: <?= json_encode($tend[$k]) ?>},<?php endforeach ?>]});
  SG.montar(el('gTop'), 'barrasH', {leyenda: ley, vacio: <?= $js('Sin críticos ni advertencias (o aún no hay healthchecks).') ?>, items: <?= $js(array_slice($top, 0, 10)) ?>});
  SG.montar(el('gDis'), 'barrasH', {largo: true, max: 100, sufijo: ' %', serie: <?= $js('En uso') ?>, vacio: <?= $js('Aún no hay healthchecks.') ?>,
    items: <?= $js(array_map(fn($d) => ['label' => "{$d['host']} {$d['fs']}", 'value' => $d['pct'], 'color' => 'var(--sg-' . (['CRIT' => 'crit', 'WARN' => 'warn'][$d['estado']] ?? 'ok') . ')', 'nota' => $d['detalle'], 'href' => "/salud/servidor?id={$d['sid']}"], $discos)) ?>});
  const btn = el('btnSal'); if (!btn) return;
  const dt = window.jQuery && jQuery.fn.dataTable.isDataTable('#tSal') ? jQuery('#tSal').DataTable() : null;
  const SEL = new Map();
  const filtradas = () => dt ? dt.rows({search: 'applied'}).nodes().toArray().map(tr => tr.querySelector('.selS')).filter(Boolean) : [...document.querySelectorAll('.selS')];
  const cuenta = () => { const n = SEL.size; el('selCuenta').textContent = n ? n + ' marcados' : ''; btn.disabled = !n;
    const f = filtradas(), t = el('selTodas'), k = f.filter(c => SEL.has(c.value)).length; t.checked = f.length > 0 && k === f.length; t.indeterminate = k > 0 && k < f.length; };
  const poner = (c, on) => { c.checked = on; on ? SEL.set(c.value, {id: c.value, ...c.dataset}) : SEL.delete(c.value); };
  document.addEventListener('change', e => { if (e.target.classList.contains('selS')) { poner(e.target, e.target.checked); cuenta(); } });
  el('selTodas').addEventListener('change', e => { filtradas().forEach(c => poner(c, e.target.checked)); cuenta(); });
  dt?.on('draw', () => { document.querySelectorAll('.selS').forEach(c => c.checked = SEL.has(c.value)); cuenta(); });
  btn.addEventListener('click', () => salLanzar([...SEL.values()]));
  cuenta();
})();
</script>
<?php $scripts = ($scripts ?? '') . ob_get_clean() ?>
