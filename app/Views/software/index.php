<?php
use App\Services\Software;
$tab = 'servidores'; $conSis = true; require __DIR__ . '/_tabs.php';
$n = array_fill_keys(array_keys(Software::ESTADOS), 0);
foreach ($cat as $c) { if ($c['estado'] !== 'no_permitido' || $c['srv'] > $c['exc']) $n[$c['estado']]++; if ($c['exc']) $n['excepcion']++; }
$malos = count(array_filter($por, fn($p) => !empty($p['no_permitido'])));
$prohib = array_slice(array_values(array_filter($cat, fn($c) => $c['estado'] === 'no_permitido' && $c['srv'] > $c['exc'])), 0, 12);
$porRev = array_slice(array_values(array_filter($cat, fn($c) => $c['estado'] === 'revisar')), 0, 12);
$barra = fn($l, $col) => json_encode(array_map(fn($c) => ['label' => $c['nombre'], 'value' => (int) $c['srv'] - ($c['estado'] === 'no_permitido' ? (int) $c['exc'] : 0), 'color' => $col, 'nota' => $c['editor'], 'href' => '/software/producto?id=' . (int) $c['id']], $l), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
?>
<?php if ($enCurso): ?>
<div class="alert alert-primary d-flex align-items-center gap-2"><span class="spinner-border spinner-border-sm"></span>
  <div>Hay un escaneo de software en curso (#<?= (int) $enCurso['id'] ?>).</div><a class="btn btn-sm btn-primary ms-auto" href="/software/corrida?id=<?= (int) $enCurso['id'] ?>">Ver avance</a></div>
<?php endif ?>
<?php if (!$nReglas): ?>
<div class="alert alert-info d-flex align-items-center gap-2"><i class="bi bi-list-check"></i><div>Todavía no hay política: todo el software sale «Por revisar». Define qué se permite y qué no.</div><a class="btn btn-sm btn-primary ms-auto text-nowrap" href="/software/politica">Definir la política</a></div>
<?php endif ?>

<div class="row g-3 mb-3">
  <?php foreach ([['hdd-stack', count($por), 'Servidores con inventario', 'primary', ''], ['box-seam', count($cat), 'Software distinto', 'info', '/software/catalogo'],
                 ['x-octagon', $malos, 'Servidores con software no permitido', $malos ? 'danger' : 'success', '/software/catalogo?estado=no_permitido'],
                 ['question-circle', $n['revisar'], 'Software por revisar', $n['revisar'] ? 'warning' : 'success', '/software/catalogo?estado=revisar']] as [$i, $v, $t, $c, $h]): ?>
    <div class="col-6 col-lg-3"><<?= $h ? 'a href="' . $h . '"' : 'div' ?> class="text-decoration-none text-reset"><div class="sg-kpi"><i class="bi bi-<?= $i ?> ico" style="background:var(--bs-<?= $c ?>-bg-subtle);color:var(--bs-<?= $c ?>)"></i><div><div class="v"><?= number_format($v) ?></div><div class="t"><?= $t ?></div></div></div></<?= $h ? 'a' : 'div' ?>></div>
  <?php endforeach ?>
</div>

<?php if ($cat): ?>
<div class="row g-3 mb-3">
  <div class="col-xl-4"><div class="atl-card h-100"><div class="card-header"><i class="bi bi-pie-chart me-2"></i>Software por clasificación</div><div class="p-3"><div id="gEst"></div></div></div></div>
  <div class="col-xl-4"><div class="atl-card h-100"><div class="card-header"><i class="bi bi-x-octagon me-2"></i>No permitido en más servidores</div><div class="p-3"><div id="gNo"></div></div></div></div>
  <div class="col-xl-4"><div class="atl-card h-100"><div class="card-header"><i class="bi bi-question-circle me-2"></i>Por revisar en más servidores</div><div class="p-3"><div id="gRev"></div></div></div></div>
</div>
<?php endif ?>

<div class="atl-card">
  <div class="card-header d-flex flex-wrap align-items-center gap-2">
    <span><i class="bi bi-hdd-stack me-2"></i>Servidores</span><small class="text-body-secondary" id="selCuenta"></small>
    <?php if (puede('operador')): ?><button type="button" class="btn btn-sm btn-primary ms-auto" id="btnEsc" disabled><i class="bi bi-box-seam me-1"></i>Escanear software</button><?php else: ?><span class="ms-auto" id="btnEsc"></span><?php endif ?>
  </div>
  <table class="table table-sm table-hover align-middle mb-0 small atl-dt atl-izq" data-pagina="50" id="tSw">
    <thead class="table-light"><tr><th class="no-orden"><input type="checkbox" class="form-check-input" id="selTodas" aria-label="Marcar todos"></th>
      <th>Servidor</th><th>Sitio</th><th>SO</th><th>Último escaneo</th><th>Instalados</th><th>No permitidos</th><th>Excepciones</th><th>Por revisar</th></tr></thead>
    <tbody>
    <?php foreach ($srv as $s): $u = $ult[$s['id']] ?? null; $p = $por[$s['id']] ?? null; ?>
      <tr>
        <td><?php if (!$s['motivo']): ?><input type="checkbox" class="form-check-input selS" value="<?= (int) $s['id'] ?>" data-nombre="<?= e($s['hostname']) ?>" data-prod="<?= $s['prod'] ? 1 : 0 ?>" aria-label="Marcar <?= e($s['hostname']) ?>"><?php endif ?></td>
        <td><a class="fw-semibold text-decoration-none" href="/software/servidor?id=<?= (int) $s['id'] ?>"><?= e($s['hostname']) ?></a><?= $s['prod'] ? ' <span class="badge text-bg-danger">PROD</span>' : '' ?>
          <div class="text-body-secondary"><code class="small"><?= e($s['g_id'] ? $s['g_nombre'] : $s['ip_acceso']) ?></code></div></td>
        <td><?= e($s['sitio_n']) ?></td>
        <td><span class="badge text-bg-light border fw-normal"><?= e(mb_strimwidth((string) ($s['ver'] ? 'RHEL ' . $s['ver'] : $s['so']), 0, 34, '…')) ?></span></td>
        <td data-order="<?= e($u['fecha'] ?? '') ?>"><?php if (!$u): ?><span class="text-body-tertiary">nunca</span>
          <?php elseif ($u['estado'] !== 'ok'): ?><span class="text-danger" title="<?= e((string) $u['error']) ?>"><i class="bi bi-x-circle me-1"></i>error</span> <span class="text-body-secondary"><?= fecha($u['fecha'], true) ?></span>
          <?php else: ?><?= fecha($u['fecha'], true) ?><?php endif ?><?= $s['motivo'] ? '<div class="text-body-secondary">' . e($s['motivo']) . '</div>' : '' ?></td>
        <?php if ($p): ?>
        <td><?= array_sum($p) ?></td>
        <td data-order="<?= (int) ($p['no_permitido'] ?? 0) ?>"><?= !empty($p['no_permitido']) ? '<span class="badge text-bg-danger">' . (int) $p['no_permitido'] . '</span>' : '<span class="text-success">0</span>' ?></td>
        <td><?= (int) ($p['excepcion'] ?? 0) ?></td><td><?= (int) ($p['revisar'] ?? 0) ?></td>
        <?php else: ?><td data-order="-1"></td><td data-order="-1"></td><td data-order="-1"></td><td data-order="-1"></td><?php endif ?>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
</div>

<?php if ($corridas): ?>
<div class="atl-card mt-3"><div class="card-header"><i class="bi bi-clock-history me-2"></i>Escaneos recientes</div>
  <table class="table table-sm mb-0 small align-middle"><tbody>
  <?php foreach ($corridas as $c): ?>
    <tr><td><a href="/software/corrida?id=<?= (int) $c['id'] ?>">#<?= (int) $c['id'] ?></a></td><td><?= fecha($c['inicio'], true) ?></td><td><?= e($c['usuario']) ?></td><td><?= e($c['estado']) ?></td><td class="text-body-secondary"><?= e(error_humano($c['resumen'])) ?></td></tr>
  <?php endforeach ?>
  </tbody></table></div>
<?php endif ?>

<?php if (puede('operador')): ?>
<div class="modal fade" id="mEsc" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content">
<form method="post" action="/software/lanzar" id="fEsc"><?= csrf_field() ?><div id="selHid"></div>
  <div class="modal-header"><h5 class="modal-title"><i class="bi bi-box-seam text-primary me-2"></i>Escanear software en <span id="mN"></span> servidor(es)</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body">
    <div class="d-flex flex-wrap gap-1 mb-3" id="mLista" style="max-height:120px;overflow:auto"></div>
    <label class="form-label fw-semibold" for="mCred"><i class="bi bi-person-badge me-1"></i>Usuario para entrar</label>
    <select class="form-select" name="credencial_id" id="mCred">
      <option value="">La que ya entró a cada servidor (automático)</option>
      <?php foreach ($creds as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['nombre']) ?> — <?= e($c['usuario']) ?></option><?php endforeach ?>
    </select>
    <div class="alert alert-info small mt-3 mb-0"><b>Solo lectura.</b> Se lee la lista de paquetes (Linux) o el registro de programas (Windows). No usa sudo, no deja archivos y no instala ni desinstala nada.</div>
    <div id="mProd" class="alert alert-danger small mt-3 mb-0 d-none">
      <div class="mb-2"><i class="bi bi-shield-exclamation me-1"></i><b><span id="mProdN"></span> de producción.</b> Es de solo lectura, pero entra al servidor.</div>
      <div class="form-check"><input class="form-check-input" type="checkbox" name="prod" value="1" id="mProdOk"><label class="form-check-label" for="mProdOk">Tengo autorización para entrar a estos servidores de producción</label></div>
    </div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-primary" id="mGo"><i class="bi bi-box-seam me-1"></i>Escanear</button></div>
</form></div></div></div>
<?php endif ?>

<?php ob_start() ?>
<script>
(() => {
  const el = id => document.getElementById(id), esc = t => String(t ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
  if (el('gEst')) {
    SG.montar(el('gEst'), 'tramos', {titulo: 'Software por clasificación', segs: <?= json_encode(array_map(fn($k) => ['label' => Software::ESTADOS[$k][0], 'value' => $n[$k], 'color' => Software::ESTADOS[$k][3]], array_keys($n)), JSON_UNESCAPED_UNICODE) ?>});
    SG.montar(el('gNo'), 'barrasH', {titulo: 'No permitido en más servidores', serie: 'Servidores', vacio: 'No hay software no permitido.', items: <?= $barra($prohib, 'var(--sg-crit)') ?>});
    SG.montar(el('gRev'), 'barrasH', {titulo: 'Por revisar en más servidores', serie: 'Servidores', vacio: 'No queda nada por revisar.', items: <?= $barra($porRev, 'var(--sg-warn)') ?>});
  }
  if (!el('mEsc')) return;
  const dt = window.jQuery && jQuery.fn.dataTable.isDataTable('#tSw') ? jQuery('#tSw').DataTable() : null;
  const SEL = new Map();
  const filtradas = () => dt ? dt.rows({search: 'applied'}).nodes().toArray().map(tr => tr.querySelector('.selS')).filter(Boolean) : [...document.querySelectorAll('.selS')];
  const cuenta = () => { const n = SEL.size; el('selCuenta').textContent = n ? n + ' marcados' : ''; el('btnEsc').disabled = !n;
    const f = filtradas(), t = el('selTodas'), k = f.filter(c => SEL.has(c.value)).length; t.checked = f.length > 0 && k === f.length; t.indeterminate = k > 0 && k < f.length; };
  const poner = (c, on) => { c.checked = on; on ? SEL.set(c.value, {...c.dataset}) : SEL.delete(c.value); };
  document.addEventListener('change', e => { if (e.target.classList.contains('selS')) { poner(e.target, e.target.checked); cuenta(); } });
  el('selTodas').addEventListener('change', e => { filtradas().forEach(c => poner(c, e.target.checked)); cuenta(); });
  dt?.on('draw', () => { document.querySelectorAll('.selS').forEach(c => c.checked = SEL.has(c.value)); cuenta(); });
  const mod = new bootstrap.Modal(el('mEsc'));
  el('btnEsc').addEventListener('click', () => {
    const v = [...SEL.values()], prod = v.filter(x => x.prod === '1');
    el('mN').textContent = v.length;
    el('mLista').innerHTML = v.map(x => `<span class="badge ${x.prod === '1' ? 'text-bg-danger' : 'text-bg-light border'} fw-normal">${esc(x.nombre)}</span>`).join('');
    el('mProd').classList.toggle('d-none', !prod.length); el('mProdN').textContent = prod.length + ' servidor(es)'; el('mProdOk').checked = false; mod.show();
  });
  el('fEsc').addEventListener('submit', e => {
    if (!el('mProd').classList.contains('d-none') && !el('mProdOk').checked) { e.preventDefault(); el('mProdOk').focus(); return; }
    el('selHid').innerHTML = [...SEL.keys()].map(id => `<input type="hidden" name="servidores[]" value="${Number(id)}">`).join('');
    el('mGo').disabled = true;
  });
  cuenta();
})();
</script>
<?php $scripts = ($scripts ?? '') . ob_get_clean() ?>
