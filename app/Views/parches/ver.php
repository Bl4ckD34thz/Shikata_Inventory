<?php
use App\Services\Parches;
$tab = 'ventanas'; require __DIR__ . '/_tabs.php';
$ab = $v['estado'] === 'abierta'; $vivo = $c && in_array($c['estado'], ['en_cola', 'corriendo'], true); $firma = Parches::firma($v);
$EST = ['ok' => ['success', 'bien'], 'aviso' => ['warning', 'con avisos'], 'bloqueo' => ['danger', 'bloqueado'], 'error' => ['danger', 'error'], 'manual' => ['info', 'manual'], 'exento' => ['secondary', 'sin snapshot'], 'borrado' => ['secondary', 'borrado'],
    'nada' => ['success', 'al día'], 'corriendo' => ['primary', 'sigue corriendo'], 'diferencias' => ['warning', 'diferencias'], 'no_volvio' => ['danger', 'no regresó'], 'atorado' => ['danger', 'atorado']];
$raros = array_filter($srv, fn($s) => in_array('corriendo', [$s['des_estado'], $s['par_estado']], true) || $s['rei_estado'] === 'no_volvio');
$PRE = ['pendiente' => ['primary', 'programada'], 'validando' => ['primary', 'validando'], 'descargando' => ['primary', 'descargando'], 'lista' => ['success', 'lista'], 'error' => ['danger', 'con problemas']]; $nprod = count(array_filter($srv, fn($s) => !empty($s['inv']['prod'])));
$b = fn($e, $en, $txt = null) => $e ? '<span class="badge text-bg-' . ($EST[$e][0] ?? 'secondary') . '">' . e($txt ?? $EST[$e][1] ?? $e) . '</span><div class="text-body-secondary text-nowrap" style="font-size:.72rem">' . fecha($en, true) . '</div>' : '<span class="text-body-tertiary">—</span>';
$tot = count($srv); $hechos = fn($k, $e) => count(array_filter($srv, fn($s) => in_array($s[$k], $e, true)));
$pasos = [['val_estado', ['ok', 'aviso'], 'Validados', 'clipboard-check'], ['snap_estado', ['ok', 'manual', 'exento', 'borrado'], 'Snapshot', 'camera'], ['des_estado', ['ok', 'nada'], 'Descargados', 'cloud-download'],
    ['par_estado', ['ok', 'nada'], 'Parchados', 'shield-plus'], ['rei_estado', ['ok'], 'Reiniciados', 'power'], ['ver_estado', ['ok'], 'Verificados', 'check2-circle']];
?>
<div class="atl-card p-3 mb-3">
  <div class="d-flex flex-wrap align-items-center gap-2">
    <div class="me-auto"><h5 class="mb-0"><?= e($v['nombre']) ?> <?= $v['folio'] ? '<code class="fs-6">' . e($v['folio']) . '</code>' : '' ?> <span class="badge text-bg-<?= $ab ? 'primary' : 'secondary' ?>"><?= e($v['estado']) ?></span></h5>
      <small class="text-body-secondary"><?= $v['inicio'] ? '<i class="bi bi-clock me-1"></i>' . fecha($v['inicio'], true) . ' – ' . fecha($v['fin'], true) : '<span>Sin horario</span>' ?>
        <?= $v['op']['seguridad'] ? ' · <span>solo seguridad</span>' : '' ?><?= $v['op']['saltar'] ? ' · <span>salta conflictos</span>' : '' ?><?= $v['op']['excluir'] ? ' · <span>sin actualizar:</span> <code>' . e(implode(' ', $v['op']['excluir'])) . '</code>' : '' ?></small>
      <?= $v['notas'] ? '<div class="small mt-1">' . nl2br(e($v['notas'])) . '</div>' : '' ?></div>
    <a class="btn btn-sm btn-outline-success" href="/parches/reporte?id=<?= (int) $v['id'] ?>"><i class="bi bi-file-earmark-excel me-1"></i>Excel</a>
    <?php if (puede('operador') && $srv): ?><form method="post" action="/parches/lanzar"><?= csrf_field() ?><input type="hidden" name="ventana" value="<?= (int) $v['id'] ?>"><input type="hidden" name="accion" value="reporte"><button class="btn btn-sm btn-outline-danger" <?= $vivo ? 'disabled' : '' ?>><i class="bi bi-file-earmark-pdf me-1"></i>Generar reporte PDF</button></form><?php endif ?>
    <?php if (puede('operador')): ?>
      <?php if ($ab): ?><button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#mVentana"><i class="bi bi-pencil me-1"></i>Editar</button>
      <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#mPre"><i class="bi bi-cloud-arrow-down me-1"></i>Programar descarga</button>
      <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#mAgregar"><i class="bi bi-plus-lg me-1"></i>Servidores</button><?php endif ?>
      <form method="post" action="/parches/estado"><?= csrf_field() ?><input type="hidden" name="ventana" value="<?= (int) $v['id'] ?>"><button class="btn btn-sm btn-outline-secondary"><?= $ab ? 'Cerrar ventana' : 'Abrir de nuevo' ?></button></form>
    <?php endif ?>
  </div>
  <div class="row g-2 mt-2">
    <?php foreach ($pasos as [$k, $e, $t, $ic]): $n = $hechos($k, $e); ?><div class="col-6 col-md-2"><div class="small"><i class="bi bi-<?= $ic ?> me-1"></i><span><?= $t ?></span> <b><?= $n ?>/<?= $tot ?></b></div>
      <div class="progress" style="height:5px"><div class="progress-bar bg-success" style="width:<?= $tot ? round($n * 100 / $tot) : 0 ?>%"></div></div></div><?php endforeach ?>
  </div>
  <?php if ($v['pred_estado']): ?><div class="small mt-2"><i class="bi bi-cloud-arrow-down me-1"></i><span>Descarga antes de la ventana:</span> <b><?= fecha($v['pred_en'], true) ?></b> <span class="badge text-bg-<?= $PRE[$v['pred_estado']][0] ?? 'secondary' ?>"><?= e($PRE[$v['pred_estado']][1] ?? $v['pred_estado']) ?></span> <span class="text-body-secondary"><?= e($v['pred_nota']) ?></span></div><?php endif ?>
  <?php foreach ($reps as $x): ?><div class="small mt-1"><i class="bi bi-file-earmark-pdf text-danger me-1"></i><a href="/parches/pdf?id=<?= (int) $x['id'] ?>" target="_blank" rel="noopener"><?= e($x['folio']) ?></a> <span class="text-body-secondary"><?= fecha($x['fecha'], true) ?> · <?= e($x['resultado']) ?></span></div><?php endforeach ?>
</div>

<?php if ($raros && $ab): ?><div class="alert alert-warning small"><i class="bi bi-broadcast me-1"></i><b><?= e(implode(', ', array_column($raros, 'host'))) ?></b>: <span>Shikata perdió el contacto y los vuelve a buscar solo cada 10 minutos. Si urge, usa «Diagnóstico» para ver qué está haciendo el servidor.</span></div><?php endif ?>
<?php if ($aux): $ap = json_decode((string) $aux['parametros'], true) ?: []; ?>
<div class="atl-card p-3 mb-3"><b><i class="bi bi-activity me-1"></i><span><?= e(Parches::ACCIONES[$ap['accion']][0]) ?></span> #<?= (int) $aux['id'] ?></b> <span class="badge text-bg-secondary" id="auxE"><?= e($aux['estado']) ?></span>
  <pre id="auxL" class="m-0 mt-2 p-3 small" style="max-height:35vh;overflow:auto;background:#0b1220;color:#cbd5e1"></pre></div>
<?php endif ?>
<?php if ($c): $pc = json_decode((string) $c['parametros'], true) ?: []; ?>
<div class="atl-card p-3 mb-3">
  <div class="d-flex align-items-center mb-2"><b><span><?= e(Parches::ACCIONES[$pc['accion'] ?? ''][0] ?? 'Parches') ?></span> #<?= (int) $c['id'] ?></b><small class="text-body-secondary ms-2"><?= e($pc['por'] ?? '') ?> · <?= fecha($c['inicio'], true) ?></small>
    <span class="badge ms-auto" id="est"><?= e($c['estado']) ?></span><?php include __DIR__ . '/../corridas/_cancelar.php' ?></div>
  <div id="barra"></div>
  <div class="d-flex justify-content-between small text-body-secondary mt-1"><span id="fase"></span><span id="pctTxt"></span></div>
  <div id="hosts" class="mt-2"></div>
  <div class="small mt-1" id="res"><?= e(error_humano($c['resumen'])) ?></div>
  <details class="mt-2"><summary class="small">Bitácora de la corrida</summary><pre id="log" class="m-0 p-3 small" style="max-height:35vh;overflow:auto;background:#0b1220;color:#cbd5e1"></pre></details>
</div>
<?php endif ?>

<form method="post" action="/parches/lanzar" id="fPar"><?= csrf_field() ?><input type="hidden" name="ventana" value="<?= (int) $v['id'] ?>"><input type="hidden" name="accion" id="pAcc">
<div class="atl-card mb-3">
  <div class="card-header d-flex flex-wrap align-items-center gap-1">
    <span class="me-auto"><i class="bi bi-hdd-stack me-2"></i>Servidores <small class="text-body-secondary" id="selN"></small></span>
    <?php $ATO = ['revisar', 'diagnostico', 'detener']; foreach (Parches::ACCIONES as $k => [$t, $ic, $rol]): if ($k === 'reporte' || in_array($k, $ATO, true) || !puede_en('parches', $rol === 'admin' ? 3 : 2) || (!$ab && $k !== 'borrar_snap')) continue; ?>
      <button type="button" class="btn btn-sm btn-outline-<?= in_array($k, ['parchar', 'reiniciar', 'borrar_snap'], true) ? 'danger' : 'primary' ?> bAcc" data-acc="<?= $k ?>" disabled><i class="bi bi-<?= $ic ?> me-1"></i><?= $t ?></button>
    <?php endforeach ?>
    <?php if ($ab && puede('operador')): ?><div class="dropdown"><button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown"><i class="bi bi-life-preserver me-1"></i>Si algo se atora</button><div class="dropdown-menu dropdown-menu-end">
      <?php foreach ($ATO as $k): [$t, $ic, $rol] = Parches::ACCIONES[$k]; if (!puede_en('parches', $rol === 'admin' ? 3 : 2)) continue; ?><button type="button" class="dropdown-item small bAcc" data-acc="<?= $k ?>" disabled><i class="bi bi-<?= $ic ?> me-2"></i><?= $t ?></button><?php endforeach ?></div></div><?php endif ?>
    <?php if ($ab && puede_en('parches', 3)): ?><button type="button" class="btn btn-sm btn-outline-secondary bSel" data-bs-toggle="modal" data-bs-target="#mSnap" disabled>Anotar snapshot</button><?php endif ?>
    <?php if ($ab && puede('operador')): ?><button class="btn btn-sm btn-outline-secondary bSel" formaction="/parches/quitar" disabled>Sacar de la ventana</button><?php endif ?>
  </div>
  <div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0 small">
    <thead class="table-light"><tr><th><input type="checkbox" class="form-check-input" id="selT" aria-label="Marcar todos"></th><th>Servidor</th><th>Validación</th><th>Por actualizar</th><th>Snapshot</th><th>Descarga</th><th>Parche</th><th>Reinicio</th><th>Verificación</th></tr></thead><tbody>
    <?php foreach ($srv as $id => $s): $i = $s['inv']; $d = $s['val']['d'] ?? []; $viejo = $s['val_estado'] && ($s['val']['firma'] ?? $firma) !== $firma; ?>
      <tr><td><input type="checkbox" class="form-check-input selS" name="servidores[]" value="<?= $id ?>" data-prod="<?= !empty($i['prod']) ? 1 : 0 ?>" data-cl="<?= !empty($d['cluster']) && empty($d['cluster_mant']) ? 1 : 0 ?>" data-q="<?= !empty($d['quitar']) ? 1 : 0 ?>" data-fs="<?= !empty($d['fstab']) ? 1 : 0 ?>"></td>
        <td><a class="fw-semibold" href="/parches/log?ventana=<?= (int) $v['id'] ?>&s=<?= $id ?>"><?= e($s['host']) ?></a><?= !empty($i['prod']) ? ' <span class="badge text-bg-danger">PROD</span>' : '' ?>
          <div class="text-body-secondary"><code class="small"><?= e($i['ip_acceso'] ?? '') ?></code> <?= !empty($i['ver']) ? 'RHEL ' . (int) $i['ver'] : '' ?><?= !$i ? '<span class="text-danger">ya no está en el inventario</span>' : ($i['motivo'] ? '<span class="text-danger">' . e($i['motivo']) . '</span>' : '') ?></div></td>
        <td style="max-width:330px"><?= $b($s['val_estado'], $s['val_en']) ?><?= $viejo ? '<div class="text-warning-emphasis">cambiaron las opciones: valida de nuevo</div>' : '' ?>
          <?php foreach ($s['val']['bloqueos'] ?? [] as $x): ?><div class="text-danger"><?= e($x) ?></div><?php endforeach ?>
          <?php if ($s['val']['avisos'] ?? []): ?><details><summary class="text-body-secondary"><?= count($s['val']['avisos']) ?> aviso(s)</summary><?php foreach ($s['val']['avisos'] as $x): ?><div><?= e($x) ?></div><?php endforeach ?></details><?php endif ?></td>
        <td><?= isset($d['actualizar']) ? '<b>' . ((int) $d['actualizar'] + (int) ($d['instalar'] ?? 0)) . '</b>' . (!empty($d['seguridad']) ? '<div class="text-body-secondary">' . (int) $d['seguridad'] . ' de seguridad</div>' : '') . (!empty($d['descarga']) ? '<div class="text-body-secondary">' . e($d['descarga']) . '</div>' : '') : '—' ?></td>
        <td style="max-width:200px"><?= $b($s['snap_estado'], $s['snap_en']) ?><?= $s['snap_nota'] || $s['snap_nombre'] ? '<div class="text-body-secondary text-break" style="font-size:.75rem">' . e($s['snap_estado'] === 'ok' ? $s['snap_nombre'] : ($s['snap_nota'] ?: $s['snap_nombre'])) . '</div>' : (($m = Parches::motivoSinSnapshot($s)) && !$s['snap_estado'] ? '<div class="text-body-secondary" style="font-size:.75rem">' . e($m) . '</div>' : '') ?></td>
        <td><?= $b($s['des_estado'], $s['des_en']) ?></td>
        <td><?= $b($s['par_estado'], $s['par_en'], $s['par_estado'] === 'ok' ? count($s['par']['cambios'] ?? []) . ' paquetes' : null) ?><?= $s['par_estado'] === 'ok' && !empty($s['par']['d']['reinicio']) && (!$s['rei_en'] || $s['rei_en'] < $s['par_en']) ? '<div class="text-warning-emphasis">falta reiniciar</div>' : '' ?><?= !empty($s['par']['error']) ? '<div class="text-danger" style="max-width:220px">' . e(mb_strimwidth($s['par']['error'], 0, 200, '…')) . '</div>' : '' ?></td>
        <td><?= $b($s['rei_estado'], $s['rei_en']) ?><?= !empty($s['rei']['error']) ? '<div class="text-danger" style="max-width:220px">' . e(mb_strimwidth($s['rei']['error'], 0, 200, '…')) . '</div>' : '' ?></td>
        <td style="max-width:260px"><?= $b($s['ver_estado'], $s['ver_en']) ?><?php foreach ($s['ver']['dif'] ?? [] as $x): ?><div class="text-warning-emphasis"><?= e($x) ?></div><?php endforeach ?></td></tr>
    <?php endforeach ?>
    <?php if (!$srv): ?><tr><td colspan="9" class="p-4 text-center text-body-secondary">La ventana no tiene servidores. Agrégalos con el botón «Servidores».</td></tr><?php endif ?>
    </tbody></table></div>
</div>

<div class="modal fade" id="mAcc" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="aTit"></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body">
    <p data-para="validar">Solo lectura: suscripción y repositorios, espacio, conflictos de paquetes, cluster, fstab y kernel. No instala nada.</p>
    <p data-para="snapshot">Un snapshot por VM, sin memoria. Se revisa que la VM sea la correcta y que el datastore tenga espacio.</p>
    <p data-para="descargar">Baja los paquetes al caché de cada servidor, sin instalar. Así la ventana dura menos y no depende de la red.</p>
    <p data-para="parchar"><b>Instala los parches.</b> Si se corta la conexión, el servidor termina solo. No reinicia.</p>
    <p data-para="revisar">Se vuelve a enganchar a una instalación o descarga que se quedó sin conexión.</p>
    <p data-para="diagnostico">Solo lectura, y se puede usar con la corrida andando: en qué va la tarea, hace cuánto no avanza, sus procesos, disco, carga y errores del kernel.</p>
    <p data-para="detener"><b>Corta la descarga o la instalación, solo si todavía no empieza a instalar.</b> A media instalación no se corta, porque dañaría la base de paquetes: se deja terminar.</p>
    <p data-para="reiniciar"><b>Reinicia los servidores</b> y al volver compara la configuración (montajes, red, servicios, puertos, usuarios…) contra la foto de antes.</p>
    <p data-para="verificar">Solo lectura: compara la configuración contra la foto de antes de parchar.</p>
    <p data-para="borrar_snap"><b>Borra el snapshot</b> que tomó esta ventana. Después ya no se puede regresar la VM a ese punto.</p>
    <div data-para="parchar reiniciar">
      <div class="row g-2 align-items-center mb-2"><label class="col-auto" for="aBl">Servidores a la vez</label><div class="col-auto"><input class="form-control form-control-sm" style="width:80px" type="number" id="aBl" name="bloque" min="1" max="10" value="5"></div></div>
      <div class="form-check"><input class="form-check-input" type="checkbox" id="aCa" name="canario" value="1" checked><label class="form-check-label" for="aCa">Primero uno solo</label></div>
      <div class="form-check"><input class="form-check-input" type="checkbox" id="aDe" name="detener" value="1" checked><label class="form-check-label" for="aDe">Si uno falla, no seguir con los demás</label></div>
    </div>
    <div data-para="reiniciar">
      <div class="form-check"><input class="form-check-input" type="checkbox" id="aKe" name="kernels" value="1"><label class="form-check-label" for="aKe">Quitar kernels viejos (deja 2)</label></div>
      <div class="form-check"><input class="form-check-input" type="checkbox" id="aTe" name="texto" value="1"><label class="form-check-label" for="aTe">Dejar el arranque en modo texto (multi-user.target)</label></div>
    </div>
    <div class="form-check text-danger" data-si="cl" data-para="parchar reiniciar"><input class="form-check-input" type="checkbox" id="aCl" name="cluster" value="1"><label class="form-check-label" for="aCl">Hay nodos de cluster sin mantenimiento: ya está coordinado, continuar</label></div>
    <div class="form-check text-danger" data-si="q" data-para="parchar"><input class="form-check-input" type="checkbox" id="aQu" name="quitar" value="1"><label class="form-check-label" for="aQu">Ya revisé los paquetes que se quitarían</label></div>
    <div class="form-check text-danger" data-si="fs" data-para="reiniciar"><input class="form-check-input" type="checkbox" id="aFs" name="fstab" value="1"><label class="form-check-label" for="aFs">Reiniciar aunque el fstab tenga errores</label></div>
    <div class="form-check text-danger" data-si="prod"><input class="form-check-input" type="checkbox" id="aPr" name="prod" value="1"><label class="form-check-label" for="aPr">Incluye producción y está autorizado</label></div>
    <div class="mt-2" data-para="validar descargar parchar revisar reiniciar verificar diagnostico detener"><label class="form-label small" for="aCr">Credencial</label><select class="form-select form-select-sm" id="aCr" name="credencial_id"><option value="">La que ya entró a cada servidor</option><?php foreach ($creds as $x): ?><option value="<?= (int) $x['id'] ?>"><?= e($x['nombre']) ?> (<?= e($x['usuario']) ?>)</option><?php endforeach ?></select></div>
    <div class="mt-3" id="aConf"><label class="form-label" for="aCo"><span>Escribe</span> <code id="aPal"></code> <span>para continuar</span></label><input class="form-control" id="aCo" name="confirmar" autocomplete="off"></div>
  </div>
  <div class="modal-footer"><span class="me-auto small text-body-secondary" id="aN"></span><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-primary" id="aGo">Continuar</button></div>
</div></div></div>

<div class="modal fade" id="mSnap" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title">Anotar snapshot de los marcados</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body">
    <div class="form-check"><input class="form-check-input" type="radio" name="tipo" id="sM" value="manual" checked><label class="form-check-label" for="sM">Ya se tomó por fuera (vCenter o Google Cloud)</label></div>
    <div class="form-check mb-2"><input class="form-check-input" type="radio" name="tipo" id="sE" value="exento"><label class="form-check-label" for="sE">Va sin snapshot</label></div>
    <label class="form-label" for="sN">Nombre del snapshot, quién lo tomó o por qué va sin él</label><input class="form-control" id="sN" name="nota" maxlength="300">
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-primary" formaction="/parches/snapshot">Guardar</button></div>
</div></div></div>
</form>

<div class="atl-card"><div class="card-header"><i class="bi bi-journal-check me-2"></i>Registro de la ventana</div>
  <div class="table-responsive" style="max-height:45vh"><?php $filas = $reg; $corto = true; require __DIR__ . '/_registro.php' ?></div></div>

<?php if ($ab && puede('operador')): require __DIR__ . '/_form.php'; ?>
<div class="modal fade" id="mPre" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="post" action="/parches/programar"><?= csrf_field() ?><input type="hidden" name="ventana" value="<?= (int) $v['id'] ?>">
  <div class="modal-header"><h5 class="modal-title"><i class="bi bi-cloud-arrow-down text-primary me-2"></i>Descargar antes de la ventana</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body"><p>A esa hora Shikata valida lo que falte y baja los paquetes a cada servidor, <b>sin instalar nada</b>. En la ventana ya solo se instala.</p>
    <label class="form-label" for="prC">Fecha y hora</label><input class="form-control mb-3" type="datetime-local" id="prC" name="cuando" value="<?= date('Y-m-d\TH:i', $v['pred_en'] && $v['pred_estado'] === 'pendiente' ? strtotime($v['pred_en']) : ($v['inicio'] && strtotime($v['inicio']) - 86400 > time() ? strtotime($v['inicio']) - 86400 : time() + 3600)) ?>">
    <label class="form-label" for="prR">Credencial</label><select class="form-select mb-3" id="prR" name="credencial_id"><option value="">La que ya entró a cada servidor</option><?php foreach ($creds as $x): ?><option value="<?= (int) $x['id'] ?>" <?= (int) $v['pred_cred'] === (int) $x['id'] ? 'selected' : '' ?>><?= e($x['nombre']) ?> (<?= e($x['usuario']) ?>)</option><?php endforeach ?></select>
    <?php if ($nprod): ?><div class="form-check text-danger"><input class="form-check-input" type="checkbox" id="prP" name="prod" value="1"><label class="form-check-label" for="prP"><span>Incluir producción, ya está autorizado:</span> <?= $nprod ?></label></div><?php endif ?></div>
  <div class="modal-footer"><?php if ($v['pred_estado']): ?><button class="btn btn-outline-danger me-auto" name="cancelar" value="1">Quitar la programación</button><?php endif ?><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-primary">Programar</button></div>
</form></div></div>
<div class="modal fade" id="mAgregar" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-scrollable modal-lg"><form class="modal-content" method="post" action="/parches/agregar"><?= csrf_field() ?><input type="hidden" name="ventana" value="<?= (int) $v['id'] ?>">
  <div class="modal-header"><h5 class="modal-title">Agregar servidores</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body"><?php $ventanaId = (int) $v['id']; require __DIR__ . '/_buscador.php' ?>
    <label class="form-label mt-3" for="gL">O pega una lista</label><textarea class="form-control font-monospace mb-3" id="gL" name="lista" rows="2" placeholder="Pega hostnames o IPs"></textarea>
    <label class="form-label" for="gG">O un grupo de aplicación</label><select class="form-select" id="gG" name="grupo"><option value="">—</option><?php foreach ($grupos as $g): ?><option value="<?= (int) $g['id'] ?>"><?= e($g['nombre']) ?></option><?php endforeach ?></select></div>
  <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-primary">Agregar</button></div>
</form></div></div>
<?php endif ?>
<?php ob_start() ?>
<script>
(() => {
  const $ = x => document.getElementById(x), todos = s => [...document.querySelectorAll(s)], esc = t => String(t ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
  const vivo0 = <?= $vivo ? 'true' : 'false' ?>, PAL = <?= json_encode(array_map(fn($a) => $a[4], Parches::ACCIONES)) ?>;
  const sel = () => todos('.selS:checked');
  const cuenta = () => { const n = sel().length; $('selN').textContent = n ? '(' + n + ')' : ''; todos('.bAcc').forEach(b => b.disabled = !n || (vivo0 && !['diagnostico', 'detener'].includes(b.dataset.acc))); todos('.bSel').forEach(b => b.disabled = !n || vivo0); };
  $('selT').addEventListener('change', e => { todos('.selS').forEach(c => c.checked = e.target.checked); cuenta(); });
  todos('.selS').forEach(c => c.addEventListener('change', cuenta)); cuenta();
  todos('.bAcc').forEach(b => b.addEventListener('click', () => {
    const a = b.dataset.acc, s = sel(); $('pAcc').value = a; $('aTit').textContent = b.textContent.trim(); $('aN').textContent = s.length + ' · ' + $('aTit').textContent;
    todos('#mAcc [data-para]').forEach(x => x.hidden = !x.dataset.para.split(' ').includes(a));
    todos('#mAcc [data-si]').forEach(x => { x.hidden = x.hidden && !!x.dataset.para || !s.some(c => c.dataset[x.dataset.si] === '1'); x.querySelector('input').checked = false; });
    $('aConf').hidden = !PAL[a]; $('aPal').textContent = PAL[a] || ''; $('aCo').value = ''; $('aGo').disabled = !!PAL[a];
    $('aGo').className = 'btn btn-' + (PAL[a] ? 'danger' : 'primary');
    bootstrap.Modal.getOrCreateInstance($('mAcc')).show();
  }));
  $('aCo').addEventListener('input', () => { $('aGo').disabled = $('aCo').value.trim().toUpperCase() !== PAL[$('pAcc').value]; });
  // Enter en un campo no debe disparar el primer botón de envío del formulario («Sacar de la ventana»)
  $('fPar').addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.tagName === 'INPUT') e.preventDefault(); });
  <?php if ($aux): ?>
  (async function ta() {
    let r; try { r = await (await fetch('/parches/progreso?id=<?= (int) $aux['id'] ?>', {headers: {'X-Requested-With': 'fetch'}})).json(); } catch (e) { return setTimeout(ta, 5000); }
    $('auxE').textContent = r.estado; $('auxL').textContent = r.log || ''; if (['corriendo', 'en_cola'].includes(r.estado)) setTimeout(ta, 2500);
  })();
  <?php endif ?>
  <?php if ($c): ?>
  const id = <?= (int) $c['id'] ?>, col = {en_cola: 'secondary', corriendo: 'primary', terminada: 'success', fallida: 'danger', cancelada: 'warning'};
  const ICO = {'en espera': ['secondary', 'hourglass'], revisando: ['primary', 'arrow-repeat'], listo: ['success', 'check-circle-fill'], error: ['danger', 'x-circle-fill']};
  (async function tick() {
    let r; try { r = await (await fetch('/parches/progreso?id=' + id, {headers: {'X-Requested-With': 'fetch'}})).json(); } catch (e) { return setTimeout(tick, 5000); }
    const p = r.p || {}, vivo = ['corriendo', 'en_cola'].includes(r.estado);
    $('est').className = 'badge ms-auto text-bg-' + (col[r.estado] || 'secondary'); $('est').textContent = r.estado; $('log').textContent = r.log || ''; $('res').textContent = r.resumen || '';
    if (vivo) {
      $('barra').innerHTML = atlBarra(p, r.estado, 22); $('fase').textContent = p.fase || 'Preparando…'; $('pctTxt').textContent = p.total ? p.procesadas + ' / ' + p.total : '';
      $('hosts').innerHTML = (p.hosts || []).map(h => { const [k, i] = ICO[h.estado] || ICO['en espera'];
        return `<div class="py-1 border-top"><div class="d-flex align-items-center gap-2 small"><i class="bi bi-${i} text-${k}"></i><b>${esc(h.nombre)}</b><span class="text-body-secondary text-truncate">${esc(h.tarea)}</span><span class="ms-auto">${h.pct} %</span></div>${atlBarra({pct: h.pct}, h.estado === 'error' ? 'fallida' : h.estado === 'listo' ? 'terminada' : 'corriendo', 6)}</div>`; }).join('');
      setTimeout(tick, 2500);
    } else if (vivo0) (function rec() { document.querySelector('.modal.show') ? setTimeout(rec, 2000) : location.reload(); })();
  })();
  <?php endif ?>
})();
</script>
<?php $scripts = ($scripts ?? '') . ob_get_clean() ?>
