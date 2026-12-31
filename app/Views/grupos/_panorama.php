<?php
/** Panorama del grupo: comunicación (como Dependencias), qué atender, dónde corre y qué cambió. @var array $pan @var array $mi @var array $g */
use App\Core\I18n;
use App\Services\{Barrido, Dependencias};
$vis = $com; $com = $pan['com']; $at = $pan['atender']; $t = fn($s) => I18n::t($s); $nMi = count($mi);
$crit = count(array_filter($at, fn($x) => $x['tono'] === 'crit')); $juntos = array_filter($pan['corre'], fn($h) => $h['host'] !== '' && count($h['srv']) > 1);
$ch = [];
if ($com) {
  $nf = count($com['fotos']); $apps = array_filter($com['apps'], fn($a) => $a['nombre'] !== null);
  $mos = [
    'pLo' => ['titulo' => 'Lo consumen', 'icono' => 'box-arrow-in-left', 'valor' => count($com['orig']), 'estado' => 'info', 'sub' => $t('orígenes de fuera del grupo')],
    'pDe' => ['titulo' => 'Depende de', 'icono' => 'box-arrow-right', 'valor' => count($com['dest']), 'estado' => 'info', 'sub' => $t('destinos de fuera del grupo')],
    'pAp' => ['titulo' => 'Aplicativos relacionados', 'icono' => 'grid-1x2', 'valor' => count($apps), 'estado' => 'info', 'sub' => $t('con los que intercambia datos')],
    'pCl' => ['titulo' => 'Servidor clave', 'icono' => 'bullseye', 'valor' => $com['clave']['n'] ?? 0, 'estado' => $com['clave'] ? 'warn' : 'info', 'estadoTxt' => 'Si se cae, les pega',
      'sub' => $com['clave'] ? $com['clave']['l'] . ' · ' . $t('orígenes lo consumen') : $t('No se vio a nadie consumiéndolo')] + ($com['clave'] ? ['href' => '/dependencias/servidor?id=' . $com['clave']['id']] : []),
    'pFo' => ['titulo' => 'Con dependencias medidas', 'icono' => 'camera', 'valor' => $nf, 'suf' => ' / ' . $nMi, 'estado' => $nMi && $nf === $nMi ? 'ok' : 'warn', 'estadoTxt' => $nf === $nMi ? 'Todo el grupo' : 'Falta medir servidores del grupo', 'sub' => $t('servidores del grupo')],
  ];
  foreach ($mos as $k => $d) { foreach (['titulo', 'estadoTxt'] as $c) if (!empty($d[$c])) $d[$c] = $t($d[$c]); $ch[$k] = ['mosaico', $d]; }
  $gr = $com['grafica']; foreach ($gr['nodos'] as &$n) if (str_ends_with($n['id'], ':_')) $n['l'] = $t($n['l']); unset($n);
  $cols = ['Lo consumen', 'Entra por', 'Servidores del grupo', 'Sale a', 'Depende de'];
  $col = array_column($gr['nodos'], 'c');
  $ch['pSk'] = ['sankey', ['nodos' => $gr['nodos'], 'ligas' => $gr['ligas'], 'cols' => array_map(fn($i) => $t($cols[$i]), $gr['usa']), 'unidad' => $t('flujos'), 'titulo' => $t('Con quién se comunica el grupo'),
    'vacio' => $t($nf ? 'No se vio comunicación con nadie de fuera del grupo.' : 'Todavía no se miden las dependencias de este grupo.'),
    'leyenda' => array_values(array_map(fn($x) => ['nombre' => $t($x[0]), 'color' => $x[1]], array_filter(array_diff_key(Dependencias::TIPOS, ['srv' => 1]), fn($x) => in_array($x[1], $col, true) && $x[1] !== 'var(--sg-tinta2)')))]];
}
?>
<div class="sg-tablero">
<?php if ($com): ?>
<?php if ($vis !== 'mando'): ?><div class="row g-3 mb-3"><?php foreach (array_keys($mos) as $k): ?><div class="col-6 col-md-4 col-xl"><div id="<?= $k ?>" class="h-100"></div></div><?php endforeach ?></div><?php endif ?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-2" id="com"><h6 class="mb-0"><i class="bi bi-diagram-2 me-2"></i><span>Con quién se comunica el grupo</span></h6>
  <small class="text-body-secondary">sin SSH, monitoreo ni agentes</small>
  <?php if (puede('operador') && $nf < $nMi): ?><a class="btn btn-sm btn-outline-primary" href="/grupos/ver?id=<?= (int) $g['id'] ?>&amp;tab=servidores&amp;medir=dep"><i class="bi bi-camera me-1"></i>Medir dependencias</a><?php endif ?>
  <div class="btn-group btn-group-sm ms-auto" role="group"><?php foreach (['mando' => ['bullseye', 'Centro de mando'], 'tarjetas' => ['diagram-3', 'Tarjetas'], 'puntitos' => ['share', 'Puntitos'], 'diagrama' => ['bezier2', 'Diagrama']] as $k => [$ic, $tx]): $on = $k === $vis; ?>
    <a class="btn btn-<?= $on ? '' : 'outline-' ?>primary" <?= $on ? 'aria-current="true" ' : '' ?>href="/grupos/ver?id=<?= (int) $g['id'] ?>&amp;tab=panorama&amp;com=<?= $k ?>#com"><i class="bi bi-<?= $ic ?> me-1"></i><span><?= $tx ?></span></a><?php endforeach ?></div></div>
<?php if ($mando): require __DIR__ . '/../dependencias/_mando.php'; ?>
<?php elseif ($tarjetas): require __DIR__ . '/../dependencias/_tarjetas.php'; ?>
<?php elseif ($puntitos !== null):
  // El mismo mapa de Dependencias. En función aparte porque usa $g para el grafo y aquí $g es el grupo
  $scripts = (function (array $g, string $scripts, string $vacioGrafo) {
    $tituloGrafo = I18n::t('Comunicación'); $alto = '560px';
    $infoGrafo = '<p class="mb-2"><i class="bi bi-record-circle me-1"></i><span>Con anillo y nombre: servidores de este grupo. Las IP de fuera del inventario van juntas por red.</span></p>';
    require __DIR__ . '/../dependencias/_grafo.php'; return $scripts;
  })($puntitos, $scripts ?? '', $ch['pSk'][1]['vacio']); ?><div class="mb-3"></div>
<?php else: ?>
<div class="atl-card mb-3"><div class="card-header d-flex align-items-center gap-2"><span><i class="bi bi-bezier2 me-2"></i><span>Diagrama</span> <small class="text-body-secondary fw-normal ms-1">clic en un servidor para ver su detalle</small></span>
  <button type="button" class="sg-btn-tabla ms-auto" data-sg-tabla="pSk" title="Ver como tabla" aria-label="Ver como tabla"><i class="bi bi-table"></i></button></div>
  <div class="p-3"><div id="pSk"></div></div></div>
<?php endif ?>
<?php endif ?>

<div class="row g-3 mb-3">
  <div class="col-xl-6" id="atender"><div class="atl-card h-100"><div class="card-header d-flex"><span><i class="bi bi-exclamation-octagon me-2"></i><span>Qué atender primero</span> <span class="badge text-bg-<?= $crit ? 'danger' : 'light border fw-normal' ?>"><?= count($at) ?></span></span><small class="ms-auto text-body-secondary">según la última revisión de cada servidor</small></div>
    <?php if (!$at): ?><div class="p-3 small text-body-secondary">Nada pendiente en lo que ya se midió. Lo que no se ha escaneado no sale aquí.</div><?php else: ?>
    <div class="table-responsive" style="max-height:340px"><table class="table table-sm table-hover align-middle mb-0 small"><tbody>
    <?php foreach (array_slice($at, 0, 60) as $x): ?><tr data-href="<?= e($x['url']) ?>"><td class="ps-3" style="width:1.5rem"><i class="bi bi-<?= $x['tono'] === 'crit' ? 'x-octagon-fill' : 'exclamation-triangle-fill' ?>" style="color:var(--sg-<?= $x['tono'] ?>)" title="<?= $x['tono'] === 'crit' ? 'Crítico' : 'Advertencia' ?>"></i></td>
      <td><a class="fw-semibold text-decoration-none" href="<?= e($x['url']) ?>"><?= e($x['host']) ?></a></td><td><?= e($x['que']) ?></td><td class="text-body-secondary text-break"><?= e(mb_strimwidth($x['det'], 0, 90, '…')) ?></td></tr><?php endforeach ?>
    </tbody></table></div><?php if (count($at) > 60): ?><div class="px-3 py-2 small text-body-secondary border-top">+<?= count($at) - 60 ?></div><?php endif ?><?php endif ?></div></div>
  <?php if ($com): ?>
  <div class="col-xl-6"><div class="atl-card h-100"><div class="card-header"><i class="bi bi-grid-1x2 me-2"></i><span>Aplicativos relacionados</span></div>
    <?php if (!$com['apps']): ?><div class="p-3 small text-body-secondary">No se vio comunicación con nadie de fuera del grupo.</div><?php else: ?>
    <div class="table-responsive" style="max-height:340px"><table class="table table-sm align-middle mb-0 small"><thead class="table-light"><tr><th class="ps-3">Aplicativo</th><th>Relación</th><th>Servidores</th><th>Servicios</th></tr></thead><tbody>
    <?php foreach ($com['apps'] as $a): $sv = array_keys($a['srv']); ?><tr>
      <td class="ps-3"><?php if ($a['grupo']): ?><a class="fw-semibold text-decoration-none" href="/grupos/ver?id=<?= $a['grupo'] ?>"><?= e($a['nombre']) ?></a><?php elseif ($a['nombre'] !== null): ?><b><?= e($a['nombre']) ?></b><?php else: ?><span class="text-body-secondary"><?= $a['clave'] === 'ext' ? 'Fuera del inventario' : 'Sin aplicativo capturado' ?></span><?php endif ?></td>
      <td class="text-nowrap"><?php if ($a['consume']): ?><span class="badge text-bg-light border fw-normal"><i class="bi bi-box-arrow-in-left me-1"></i><span>lo consume</span></span> <?php endif ?><?php if ($a['usa']): ?><span class="badge text-bg-light border fw-normal"><i class="bi bi-box-arrow-right me-1"></i><span>depende de él</span></span><?php endif ?></td>
      <td title="<?= e(implode(', ', $sv)) ?>"><b><?= count($sv) ?></b> <span class="text-body-secondary"><?= e(mb_strimwidth(implode(', ', $sv), 0, 38, '…')) ?></span></td>
      <td class="text-body-secondary" title="<?= e(implode(', ', array_keys($a['serv']))) ?>"><?= e(mb_strimwidth(implode(', ', array_keys($a['serv'])), 0, 60, '…')) ?></td></tr><?php endforeach ?>
    </tbody></table></div><?php endif ?></div></div>
  <?php endif ?>
  <div class="col-xl-6"><div class="atl-card h-100"><div class="card-header"><i class="bi bi-hdd-rack me-2"></i><span>Dónde corre</span></div>
    <?php if ($juntos): ?><div class="px-3 pt-2 small"><i class="bi bi-exclamation-triangle-fill me-1" style="color:var(--sg-warn)"></i><span>Hay servidores del grupo en el mismo host ESXi: si ese host falla, se caen juntos.</span></div><?php endif ?>
    <div class="table-responsive" style="max-height:300px"><table class="table table-sm align-middle mb-0 small"><thead class="table-light"><tr><th class="ps-3">Host ESXi</th><th>Sitio</th><th>Servidores</th></tr></thead><tbody>
    <?php foreach ($pan['corre'] as $h): ?><tr><td class="ps-3 text-nowrap"><?= $h['host'] !== '' ? '<a class="text-decoration-none" href="/cambios/hosts?q=' . rawurlencode(explode('.', $h['host'])[0]) . '">' . e(explode('.', $h['host'])[0]) . '</a>' : '<span class="text-body-secondary">fuera de VMware</span>' ?><div class="text-body-secondary"><?= e($h['cluster']) ?></div></td>
      <td><?= e((string) $h['sitio']) ?></td><td><?= count($h['srv']) > 1 && $h['host'] !== '' ? '<span class="badge text-bg-warning me-1">' . count($h['srv']) . '</span>' : '' ?><?= e(implode(', ', $h['srv'])) ?></td></tr><?php endforeach ?>
    </tbody></table></div></div></div>
  <div class="col-xl-6"><div class="atl-card h-100"><div class="card-header d-flex"><span><i class="bi bi-activity me-2"></i><span>Cambios recientes</span></span><small class="ms-auto text-body-secondary">VMware · 90 días</small></div>
    <?php if (!$pan['cambios']): ?><div class="p-3 small text-body-secondary">Sin cambios en estos servidores.</div><?php else: ?>
    <div class="table-responsive" style="max-height:300px"><table class="table table-sm align-middle mb-0 small"><tbody>
    <?php foreach ($pan['cambios'] as $c): [$tx, $ic, $co] = Barrido::TIPOS[$c['tipo']] ?? [$c['tipo'], 'dot', 'secondary']; ?><tr><td class="ps-3 text-nowrap text-body-secondary"><?= fecha($c['fecha'], true) ?></td>
      <td><a class="fw-semibold text-decoration-none" href="/servidores/ver?id=<?= (int) $c['sid'] ?>"><?= e($c['hostname']) ?></a></td><td><i class="bi bi-<?= $ic ?> text-<?= $co ?> me-1"></i><span><?= e($tx) ?></span></td>
      <td class="text-body-secondary text-break"><?= e(mb_strimwidth(implode(' → ', array_filter([$c['antes'], $c['despues']], fn($v) => (string) $v !== '')), 0, 80, '…')) ?></td></tr><?php endforeach ?>
    </tbody></table></div><?php endif ?></div></div>
  <?php if ($com && $com['int']): ?>
  <div class="col-12"><div class="atl-card"><div class="card-header"><i class="bi bi-arrow-left-right me-2"></i><span>Comunicación dentro del grupo</span> <span class="badge text-bg-light border fw-normal"><?= count($com['int']) ?></span></div>
    <div class="table-responsive" style="max-height:300px"><table class="table table-sm align-middle mb-0 small"><thead class="table-light"><tr><th class="ps-3">Origen</th><th>Destino</th><th>Puerto</th><th>Servicio</th><th>Última vez</th></tr></thead><tbody>
    <?php foreach ($com['int'] as $x): ?><tr><td class="ps-3"><?= e($x['o_nombre']) ?></td><td><?= e($x['d_nombre']) ?></td><td><code><?= (int) $x['puerto'] ?></code></td><td><?= e($x['servicio']) ?></td><td><?= fecha($x['ultima'], true) ?></td></tr><?php endforeach ?>
    </tbody></table></div></div></div>
  <?php endif ?>
</div>
</div>
<?php ob_start() ?>
<script>
(() => { const C = <?= json_encode($ch ?: new stdClass, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  for (const id in C) { const b = document.getElementById(id); if (b) SG.montar(b, C[id][0], C[id][1]); } })();
</script>
<?php $scripts = ($scripts ?? '') . ob_get_clean() ?>
