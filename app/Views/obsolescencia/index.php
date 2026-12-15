<?php
use App\Core\I18n;
use App\Services\{Cve, Obsolescencia as O};
$tr = fn(string $s) => I18n::t($s); $conSis = $sis !== 'todos' ? ['sis' => $sis] : [];
$rep = fn(array $x) => '/reportes/generar?' . http_build_query($conSis + ['que' => 'obsolescencia'] + $x);
$lista = array_values(array_filter($filas, fn($x) => O::obsoleto($x) || $x['nivel'] === 'pronto' || $x['atrasado'] || $x['nivel'] === 'nd'));
$grupo = fn($x) => O::obsoleto($x) ? 'obsoleto' : ($x['nivel'] === 'pronto' ? 'pronto' : ($x['atrasado'] ? 'atrasado' : 'nd'));
$nG = array_count_values(array_map($grupo, $lista)) + ['obsoleto' => 0, 'pronto' => 0, 'atrasado' => 0, 'nd' => 0];
$badge = fn(string $txt, string $c, string $tit = '') => '<span class="badge ' . ($c === 'serio' ? 'obs-serio' : "text-bg-$c") . '"' . ($tit ? ' title="' . e($tit) . '"' : '') . '>' . e($txt) . '</span>';
$num = fn($n, $c) => $n === null ? '<span class="text-body-tertiary">—</span>' : ($n ? '<span class="badge ' . ($c === 'serio' ? 'obs-serio' : "text-bg-$c") . '">' . number_format($n) . '</span>' : '<span class="text-body-tertiary">0</span>');
?>
<style>.obs-serio { background: #ea580c; color: #fff; } .obs-raz { min-width: 360px; max-width: 520px; white-space: normal; } .obs-raz li + li { margin-top: .15rem; }</style>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <?php require __DIR__ . '/../layout/_sistema.php'; ?>
  <small class="text-body-secondary"><?= number_format($res['total']) ?> <span>servidores revisados contra las fechas de soporte del fabricante</span></small>
  <div class="btn-group ms-auto"><button type="button" class="btn btn-sm btn-outline-danger dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-file-earmark-bar-graph me-1"></i>Reporte</button>
    <ul class="dropdown-menu dropdown-menu-end">
      <li><a class="dropdown-item" href="<?= e($rep(['f' => 'xlsx'])) ?>"><i class="bi bi-file-earmark-excel me-2 text-success"></i>Excel</a></li>
      <li><a class="dropdown-item" href="<?= e($rep(['f' => 'pdf'])) ?>"><i class="bi bi-briefcase me-2"></i>PDF ejecutivo</a></li>
      <li><a class="dropdown-item" href="<?= e($rep(['f' => 'pdf', 'nivel' => 'completo'])) ?>"><i class="bi bi-list-columns me-2"></i>PDF completo (todas las filas)</a></li></ul></div>
</div>

<div class="row g-3 mb-3">
  <?php foreach ([['hourglass-bottom', $res['obsoletos'], 'Servidores obsoletos', 'danger'], ['exclamation-octagon', $res['urgentes'], 'Urgentes de actualizar', 'danger'], ['shield-exclamation', $res['con_critico'], 'Obsoletos con avisos críticos', 'danger'],
      ['building-exclamation', $res['prod'], 'Obsoletos de producción', 'danger'], ['calendar-event', $res['niveles']['pronto'], 'Por vencer (12 meses)', 'warning'], ['arrow-up-circle', $res['atrasados'], 'Con soporte, pero versión atrasada', 'primary']] as [$i, $n, $tx, $c]): ?>
    <div class="col-6 col-md-4 col-xl-2"><div class="sg-kpi h-100"><i class="bi bi-<?= $i ?> ico" style="background:var(--bs-<?= $c ?>-bg-subtle);color:var(--bs-<?= $c ?>)"></i><div><div class="v"><?= number_format($n) ?></div><div class="t"><?= $tx ?></div></div></div></div>
  <?php endforeach ?>
</div>

<div class="row g-3 mb-3">
  <div class="col-lg-4"><div class="atl-card h-100"><div class="card-header"><i class="bi bi-pie-chart me-2"></i>Nivel de obsolescencia</div><div class="p-3" id="gNivel"></div></div></div>
  <div class="col-lg-4"><div class="atl-card h-100"><div class="card-header"><i class="bi bi-layers-half me-2"></i>Servidores por versión <small class="text-body-secondary fw-normal ms-1">color = nivel de soporte</small></div><div class="p-3" id="gVer"></div></div></div>
  <div class="col-lg-4"><div class="atl-card h-100"><div class="card-header"><i class="bi bi-graph-up-arrow me-2"></i>Si no se actualiza nada <small class="text-body-secondary fw-normal ms-1">servidores obsoletos por año</small></div><div class="p-3" id="gPro"></div></div></div>
</div>

<div class="row g-3 mb-3">
  <div class="col-lg-7"><div class="atl-card h-100"><div class="card-header"><i class="bi bi-bug me-2"></i>Vulnerabilidades críticas en los obsoletos <small class="text-body-secondary fw-normal ms-1">en cuántos servidores siguen abiertas</small></div><div class="p-3" id="gCve"></div></div></div>
  <div class="col-lg-5"><div class="atl-card h-100"><div class="card-header"><i class="bi bi-exclamation-diamond me-2"></i>Por qué urge actualizar</div>
    <div class="p-3 small"><ul class="ps-3 mb-2">
      <li><b>Sin soporte no hay arreglo.</b> El fabricante ya no publica parches, o solo los da pagando el extendido: cada falla nueva se queda abierta.</li>
      <li><b>Lo que ves es lo mínimo.</b> El escaneo solo cuenta fallas que ya tienen parche publicado; las nuevas de un sistema sin soporte ni siquiera aparecen.</li>
      <li><b>Un solo equipo abre la puerta.</b> Desde un servidor obsoleto se puede llegar a los que sí están al día.</li></ul>
      <?php if ($res['sin_escaneo']): ?><div class="alert alert-warning py-2 mb-2"><i class="bi bi-question-circle me-1"></i><b><?= number_format($res['sin_escaneo']) ?></b> <span>obsoletos no tienen escaneo de vulnerabilidades: su riesgo real no se conoce.</span> <a class="alert-link" href="/cve?sistema=<?= e($sis) ?>">Ir a Vulnerabilidades</a></div><?php endif ?>
      <div class="text-body-secondary"><b>Urgente:</b> <span>obsoleto con avisos críticos, o producción sin ningún soporte.</span> <b>Alta:</b> <span>obsoleto con avisos importantes, sin escanear o sin ningún soporte.</span> <b>Media:</b> <span>los demás obsoletos.</span></div>
    </div></div></div>
</div>

<div class="atl-card">
  <div class="card-header d-flex flex-wrap align-items-center gap-2"><span><i class="bi bi-hourglass-bottom me-2"></i>Servidores a actualizar</span>
    <div class="btn-group btn-group-sm" role="group" aria-label="Ver" id="obsVer">
      <?php foreach (['obsoleto' => 'Obsoletos', 'pronto' => 'Por vencer', 'atrasado' => 'Versión atrasada', 'nd' => 'Sin identificar', '' => 'Todos'] as $g => $tx): ?>
      <button type="button" class="btn <?= $g === 'obsoleto' ? 'btn-primary' : 'btn-outline-secondary' ?> py-0" data-g="<?= $g ?>"><?= $tx ?> <span class="badge rounded-pill text-bg-light"><?= $g === '' ? count($lista) : $nG[$g] ?></span></button><?php endforeach ?></div></div>
  <div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0 small atl-dt atl-izq" data-pagina="50" id="tObs">
    <thead class="table-light text-nowrap"><tr><th>Servidor</th><th>Urgencia</th><th>Sistema operativo</th><th>Soporte</th><th>Por qué es importante actualizar</th><th title="Avisos críticos">Críticos</th><th title="Avisos importantes">Importantes</th><th>CVSS máx</th><th>Subir a</th><th>Sitio</th></tr></thead><tbody>
    <?php foreach ($lista as $x): [$nt, , $nc, $no] = O::NIVELES[$x['nivel']]; [$ut, $uc, $uo] = O::URGENCIAS[$x['urgencia']]; ?>
      <tr data-grupo="<?= $grupo($x) ?>">
        <td class="text-nowrap" data-search="<?= e($x['host'] . ' ' . $x['ip']) ?>"><i class="bi bi-<?= $x['sistema'] === 'windows' ? 'windows srv-win' : 'tux' ?> me-1" title="<?= $x['sistema'] === 'windows' ? 'Windows' : 'Linux' ?>"></i><?php if ($x['id']): ?><a class="fw-semibold text-decoration-none" href="<?= $x['escaneado'] ? '/cve/servidor?id=' : '/servidores/ver?id=' ?><?= (int) $x['id'] ?>"><?= e($x['host']) ?></a><?php else: ?><b><?= e($x['host']) ?></b><?php endif ?><?= $x['prod'] ? ' <span class="badge text-bg-danger">PROD</span>' : '' ?><?= $x['id'] ? '' : ' <a class="badge text-bg-light border text-decoration-none" href="/sin-acceso" title="' . e($tr('VM encendida según VMware a la que Shikata aún no entra')) . '"><span>sin acceso</span></a>' ?>
          <div><?php if ($x['ip']): ?><code class="small"><?= e($x['ip']) ?></code><?php else: ?><span class="text-body-secondary">sin IP</span><?php endif ?></div></td>
        <td data-order="<?= $uo ?>"><?= $badge($ut, $uc) ?></td>
        <td class="text-nowrap" title="<?= e($x['so']) ?>"><b><?= e($x['mostrar'] ?: $tr('Sin dato')) ?></b></td>
        <td class="text-nowrap" data-order="<?= $no . e($x['fin']) ?>"><?= $badge($nt, $nc) ?><?php if ($x['fin']): ?><div class="text-body-secondary mt-1"><span><?= $x['fin'] < date('Y-m-d') ? 'terminó' : 'termina' ?></span> <?= fecha($x['fin']) ?></div><?php endif ?><?= $x['ext'] ? '<div class="text-body-secondary"><span>extendido</span> ' . fecha($x['ext']) . '</div>' : '' ?></td>
        <td class="obs-raz"><?php if ($x['razones']): ?><ul class="ps-3 mb-0"><?php foreach ($x['razones'] as $q): ?><li><?= e($q) ?></li><?php endforeach ?></ul><?php endif ?></td>
        <td data-order="<?= $x['criticos'] ?? -1 ?>"><?= $num($x['criticos'], 'danger') ?></td><td data-order="<?= $x['importantes'] ?? -1 ?>"><?= $num($x['importantes'], 'serio') ?></td><td data-order="<?= $x['cvss'] ?? -1 ?>"><?= $x['cvss'] !== null ? e($x['cvss']) : '—' ?></td>
        <td class="text-nowrap fw-semibold"><?= e(O::obsoleto($x) || $x['nivel'] === 'pronto' ? $x['destino'] : ($x['atrasado'] ? explode(' ', $x['version'])[0] . ' ' . $x['atrasado'] : '')) ?></td>
        <td class="text-nowrap"><?= e($x['sitio']) ?><div class="text-body-secondary"><?= e($x['amb']) ?></div></td></tr>
    <?php endforeach ?></tbody></table></div>
  <p class="small text-body-secondary px-3 py-2 mb-0 border-top"><i class="bi bi-info-circle me-1"></i><span>Fechas de soporte revisadas el</span> <?= fecha(O::REVISADO) ?>: <?php foreach (O::FUENTES as $i => [$n, $u]): ?><?= $i ? ' · ' : '' ?><a href="<?= e($u) ?>" target="_blank" rel="noopener noreferrer"><?= e($n) ?></a><?php endforeach ?>. <span>Incluye las VMs encendidas a las que aún no se entra (según VMware). No cuentan los servidores fuera de operación, los appliances ni las plantillas.</span></p>
</div>
<?php
$sev = $res['niveles'];
$gr = [
  'gNivel' => ['dona', ['titulo' => $tr('Nivel de obsolescencia'), 'vacio' => $tr('Se llena con la recolección del SO o el barrido de VMware.'), 'centro' => ['valor' => $res['pct'] === null ? '—' : $res['pct'] . ' %', 'texto' => $tr('obsoletos')],
    'items' => array_map(fn($n) => ['label' => $tr(O::NIVELES[$n][0]), 'value' => $sev[$n], 'color' => O::NIVELES[$n][1]], array_keys(O::NIVELES))]],
  'gVer' => ['barrasH', ['titulo' => $tr('Servidores por versión'), 'serie' => $tr('Servidores'), 'vacio' => $tr('Se llena con la recolección del SO o el barrido de VMware.'),
    'items' => array_map(fn($v) => ['label' => preg_replace('/^Windows (?=Server)/', '', $v['label']), 'value' => $v['value'], 'color' => O::NIVELES[$v['nivel']][1], 'nota' => $tr(O::NIVELES[$v['nivel']][0]) . ($v['fin'] ? ' · ' . fecha($v['fin']) : '')], array_slice($res['versiones'], 0, 12))]],
  'gPro' => ['columnas', ['titulo' => $tr('Si no se actualiza nada'), 'x' => array_map(fn($x) => preg_replace('/^.* (?=\d{4}$)/', '', $x), $res['proyeccion']['x']), 'alto' => 240, 'vacio' => $tr('Sin versiones identificadas.'),
    'series' => [['nombre' => $tr('Sin ningún soporte'), 'vals' => $res['proyeccion']['sin'], 'color' => 'var(--sg-crit)'], ['nombre' => $tr('Solo soporte extendido de pago'), 'vals' => $res['proyeccion']['ext'], 'color' => 'var(--sg-serio)']], 'sinTotal' => true]],
  'gCve' => ['barrasH', ['titulo' => $tr('Vulnerabilidades críticas en los obsoletos'), 'serie' => $tr('Servidores'), 'vacio' => $tr($res['sin_escaneo'] ? 'Escanea los obsoletos en Vulnerabilidades: aquí salen sus CVE críticas.' : 'Los obsoletos escaneados no tienen CVE críticas pendientes.'),
    'items' => array_map(fn($c) => ['label' => $c['cve'] . ($c['paquete'] ? ' · ' . $c['paquete'] : ''), 'value' => $c['n'], 'color' => 'var(--sg-crit)', 'nota' => 'CVSS ' . ($c['cvss'] ?? '—') . ' · ' . $c['titulo'], 'href' => Cve::urlCve($c['cve'], $c['sistema'] === 'windows')], array_slice($res['cve'], 0, 10))]],
];
ob_start() ?>
<script>
(() => {
  const C = <?= json_encode($gr, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>; for (const id in C) SG.montar(document.getElementById(id), C[id][0], C[id][1]);
  // filtro por grupo sobre la tabla (DataTables) sin recargar
  let g = 'obsoleto'; const tabla = document.getElementById('tObs'), bs = document.querySelectorAll('#obsVer [data-g]');
  const fuera = window.jQuery && jQuery.fn.dataTable;
  if (fuera) jQuery.fn.dataTable.ext.search.push((s, d, i) => s.nTable !== tabla || !g || s.aoData[i].nTr.dataset.grupo === g);
  const ver = () => { if (fuera && jQuery.fn.dataTable.isDataTable(tabla)) jQuery(tabla).DataTable().draw(); else tabla.querySelectorAll('tbody tr').forEach(r => r.hidden = !!g && r.dataset.grupo !== g); };
  bs.forEach(b => b.addEventListener('click', () => { g = b.dataset.g; bs.forEach(x => { x.classList.toggle('btn-primary', x === b); x.classList.toggle('btn-outline-secondary', x !== b); }); ver(); }));
  addEventListener('load', ver); ver();
})();
</script>
<?php $scripts = ($scripts ?? '') . ob_get_clean() ?>
