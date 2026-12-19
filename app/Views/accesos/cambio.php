<?php
use App\Services\CuentasCambio;
$tab = 'autorizadas'; require __DIR__ . '/_tabs.php';
$vivo = in_array($c['estado'], ['en_cola', 'corriendo'], true);
$apl = ($par['modo'] ?? '') === 'aplicar'; $acc = $par['accion'] ?? '';
$nObj = array_sum(array_map('count', (array) ($par['objetivos'] ?? [])));
$f = fn($a, $k) => ($a[$k] ?? null) ? fecha($a[$k]) : '<span class="text-body-secondary">' . ($k === 'pass_vence' && ($a['ult_cambio'] ?? null) === 0 ? 'debe cambiarse' : 'nunca') . '</span>';
?>
<div class="atl-card p-4 mb-3">
  <div class="d-flex align-items-center mb-3">
    <div><h5 class="mb-0"><i class="bi bi-<?= $acc === 'vigencia' ? 'calendar-plus' : 'key' ?> text-primary me-2"></i><?= e(CuentasCambio::ACCIONES[$acc] ?? 'Cambio de cuentas') ?> #<?= (int) $c['id'] ?>
      <?= $apl ? '<span class="badge text-bg-danger ms-1">Aplicar</span>' : '<span class="badge text-bg-info ms-1">Simular</span>' ?></h5>
      <small class="text-body-secondary">lanzó <?= e((string) $c['usuario']) ?> · <?= fecha($c['inicio'], true) ?> · <?= (int) $nObj ?> cuenta(s) en <?= count((array) ($par['objetivos'] ?? [])) ?> servidor(es)
        <?php if ($acc === 'vigencia'): ?> · <?= (int) ($par['dias'] ?? 0) ?> días → <b><?= fecha((string) ($par['fecha'] ?? '')) ?></b> (<?= e(implode(' y ', array_filter([!empty($par['cuenta']) ? 'cuenta' : null, !empty($par['pass']) ? 'contraseña' : null]))) ?>)<?php endif ?>
        <?php if ($acc === 'contrasena'): ?><?= !empty($par['forzar']) ? ' · deberá cambiarla al entrar' : '' ?><?= !empty($par['desbloquear']) ? ' · intentos fallidos en cero' : '' ?><?php endif ?>
        <?= $apl ? ' · bloques de ' . (int) ($par['bloque'] ?? 5) : ' · solo lectura' ?><?= !empty($par['crq']) ? ' · CRQ ' . e($par['crq']) : '' ?></small></div>
    <span class="badge ms-auto fs-6" id="est"><?= e($c['estado']) ?></span><?php include __DIR__ . '/../corridas/_cancelar.php' ?>
  </div>
  <div id="barra"></div>
  <div class="d-flex justify-content-between small text-body-secondary mt-1"><span id="fase"></span><span id="pctTxt"></span></div>
</div>

<?php if ($vivo): ?>
<div class="atl-card mb-3">
  <div class="card-header"><i class="bi bi-hdd-stack me-2"></i>Servidores</div>
  <div class="list-group list-group-flush" id="hosts"><div class="list-group-item small text-body-secondary"><span class="spinner-border spinner-border-sm me-2"></span>Preparando…</div></div>
</div>
<?php else: ?>
<div class="atl-card mb-3">
  <div class="card-header d-flex align-items-center"><span><i class="bi bi-list-check me-2"></i>Resultado por cuenta</span>
    <?php if (!$apl && array_filter($filas, fn($x) => $x['estado'] === 'ok')): ?><small class="ms-auto text-body-secondary">Para aplicar: regresa a <a href="/accesos/autorizadas">Autorizadas</a>, marca las mismas cuentas y escoge «Aplicar» (vale <?= CuentasCambio::VIGENCIA_SIM ?> días).</small><?php endif ?></div>
  <table class="table table-sm align-middle mb-0 small">
    <thead class="table-light"><tr><th>Servidor</th><th>Cuenta</th><th>Resultado</th><th>Contraseña</th><th>Cuenta expira<?= $apl ? '' : ' <span class="fw-normal text-body-secondary">(hoy → quedaría)</span>' ?></th><th>Contraseña vence<?= $apl ? '' : ' <span class="fw-normal text-body-secondary">(hoy → quedaría)</span>' ?></th><th>Detalle</th></tr></thead>
    <tbody>
    <?php foreach ($filas as $x): [$en, $ec] = CuentasCambio::ESTADOS[$x['estado']] ?? [$x['estado'], 'secondary']; if (!$apl && $x['estado'] === 'ok') [$en, $ec] = ['Se puede aplicar', 'info'];
      $an = json_decode((string) $x['antes'], true) ?: []; $de = json_decode((string) $x['despues'], true) ?: []; $hay = $an || $de; ?>
      <tr><td><a class="fw-semibold text-decoration-none" href="/accesos/servidor?id=<?= (int) $x['servidor_id'] ?>"><?= e($x['host']) ?></a></td><td><b><?= e($x['usuario']) ?></b></td>
        <td><span class="badge text-bg-<?= $ec ?>"><?= e($en) ?></span></td>
        <?php if ($hay): ?>
        <td><?= e($an['contrasena'] ?? '') ?><?= $de && ($de['contrasena'] ?? '') !== ($an['contrasena'] ?? '') ? ' → <b>' . e($de['contrasena']) . '</b>' : '' ?></td>
        <td><?= $f($an, 'cuenta_vence') ?><?= $de ? ' → <b>' . $f($de, 'cuenta_vence') . '</b>' : '' ?></td>
        <td><?= $f($an, 'pass_vence') ?><?= $de ? ' → <b>' . $f($de, 'pass_vence') . '</b>' : '' ?></td>
        <?php else: ?><td colspan="3"></td><?php endif ?>
        <td style="white-space:normal;max-width:420px" class="<?= $x['estado'] === 'error' ? 'text-danger' : 'text-body-secondary' ?>"><?= e((string) $x['detalle']) ?></td></tr>
    <?php endforeach ?>
    <?php if (!$filas): ?><tr><td colspan="7" class="text-body-secondary">Sin resultados (revisa la bitácora).</td></tr><?php endif ?>
    </tbody>
  </table>
  <?php if ($apl && $acc === 'vigencia'): ?><div class="card-footer small text-body-secondary">Reversa: vuelve a lanzar «Extender vigencia» con la fecha de antes (columna izquierda), o en el servidor <code>chage -E &lt;fecha o -1&gt; -d &lt;último cambio&gt; &lt;cuenta&gt;</code>.</div><?php endif ?>
  <?php if ($apl && $acc === 'contrasena'): ?><div class="card-footer small text-body-secondary">Shikata no guarda la contraseña ni el hash: no tiene reversa. Para regresar, lanza «Contraseña nueva» otra vez con la que corresponda.</div><?php endif ?>
</div>
<?php endif ?>

<div class="atl-card">
  <div class="card-header d-flex"><span><i class="bi bi-terminal me-2"></i>Bitácora</span><a class="ms-auto small" href="/accesos/autorizadas">← Cuentas autorizadas</a></div>
  <pre id="log" class="m-0 p-3 small" style="max-height:40vh;overflow:auto;background:#0b1220;color:#cbd5e1"><?= e((string) @file_get_contents(BASE_PATH . "/storage/corridas/{$c['id']}.log")) ?: 'Esperando…' ?></pre>
  <div class="card-footer small" id="res"><?= e(error_humano($c['resumen'])) ?></div>
</div>
<?php ob_start() ?>
<script>
(() => {
  const id = <?= (int) $c['id'] ?>, $ = x => document.getElementById(x), esc = t => String(t ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
  const colores = {en_cola: 'secondary', corriendo: 'primary', terminada: 'success', fallida: 'danger', cancelada: 'warning'};
  const ESTH = {'en espera': ['secondary', 'hourglass', 'En espera'], revisando: ['primary', 'arrow-repeat', 'Revisando'], listo: ['success', 'check-circle-fill', 'Listo'], error: ['danger', 'x-circle-fill', 'Sin conexión']};
  let vivoAntes = <?= $vivo ? 'true' : 'false' ?>;
  async function tick() {
    let r; try { r = await (await fetch('/accesos/cambio/progreso?id=' + id, {headers: {'X-Requested-With': 'fetch'}})).json(); } catch (e) { return setTimeout(tick, 4000); }
    if (!r.ok) return;
    const p = r.p, est = r.estado, vivo = est === 'corriendo' || est === 'en_cola';
    $('est').className = 'badge ms-auto fs-6 text-bg-' + (colores[est] || 'secondary'); $('est').textContent = est;
    $('barra').innerHTML = atlBarra(p, est, 22);
    $('fase').textContent = vivo ? (p.fase || 'Preparando…') : '';
    $('pctTxt').textContent = p.total ? p.procesadas + ' de ' + p.total + ' servidores' + (p.eta ? ' · faltan ~' + Math.ceil(p.eta / 60) + ' min' : '') : '';
    if ($('hosts') && (p.hosts || []).length) $('hosts').innerHTML = p.hosts.map(h => {
      const [col, ico, txt] = ESTH[h.estado] || ESTH['en espera'];
      return `<div class="list-group-item"><div class="d-flex align-items-center gap-2 small mb-1"><i class="bi bi-${ico} text-${col}"></i><b>${esc(h.nombre)}</b><code class="small">${esc(h.ip)}</code>
        <span class="badge text-bg-${col} bg-opacity-75">${txt}</span><span class="ms-auto text-body-secondary">${h.pct} %</span></div>${atlBarra({pct: h.pct}, h.estado === 'error' ? 'fallida' : (vivo ? 'corriendo' : 'terminada'), 8)}
        <div class="small text-body-secondary mt-1 text-truncate">${h.tarea ? '<i class="bi bi-caret-right-fill me-1"></i>' + esc(h.tarea) : '&nbsp;'}</div></div>`;
    }).join('');
    const lg = $('log'), abajo = lg.scrollTop + lg.clientHeight >= lg.scrollHeight - 20;
    lg.textContent = r.log || 'Esperando…'; if (abajo) lg.scrollTop = lg.scrollHeight;
    $('res').textContent = r.resumen || '';
    if (vivo) setTimeout(tick, 2000); else if (vivoAntes) location.reload();
  }
  tick();
})();
</script>
<?php $scripts = ($scripts ?? '') . ob_get_clean() ?>
