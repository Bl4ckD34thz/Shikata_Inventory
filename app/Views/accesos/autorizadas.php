<?php
use App\Services\Accesos;
$tab = 'autorizadas'; $conSis = true; $repTipo = 'autorizadas'; require __DIR__ . '/_tabs.php';
$admin = puede('admin'); $cambia = puede_en('accesos', 3);   // $admin: el registro de permisos; $cambia: vigencias y contraseñas en los servidores
 $hoy = date('Y-m-d'); $pronto = date('Y-m-d', strtotime('+30 days'));
?>
<div class="atl-card mb-3">
  <div class="card-header d-flex flex-wrap align-items-center gap-2"><span><i class="bi bi-person-check me-2"></i>Permisos para tener root</span>
    <small class="text-body-secondary"><?= count($permisos) ?></small>
    <?php if ($admin): ?><button type="button" class="btn btn-sm btn-primary ms-auto" id="btnNuevo"><i class="bi bi-plus-lg me-1"></i>Agregar</button><?php endif ?></div>
  <div class="px-3 py-2 small text-body-secondary border-bottom">Estas cuentas no salen en Cuentas privilegiadas ni cuentan como hallazgo mientras su permiso esté vigente. Para autorizar varias de una vez, márcalas en <a href="/accesos/cuentas">Cuentas privilegiadas</a>.</div>
  <?php if ($permisos): ?>
  <table class="table table-sm table-hover mb-0 small align-middle atl-dt atl-izq" data-pagina="25">
    <thead class="table-light"><tr><th>Cuenta</th><th>Dueño</th><th>Dónde vale</th><th>Autorizado para</th><th>Motivo</th><th>Vence</th><th title="Servidores donde hoy usa este permiso">En uso</th><th>Autorizó</th><?php if ($admin): ?><th class="no-orden"></th><?php endif ?></tr></thead>
    <tbody><?php foreach ($permisos as $x): $donde = $x['servidor_id'] ? (string) $x['hostname'] : 'Todos los servidores'; $ya = $x['vence'] && $x['vence'] < $hoy; ?>
      <tr><td><b><?= e($x['usuario']) ?></b></td>
        <td style="white-space:normal"><?php if ($x['dueno'] || $x['dueno_correo']): ?><?= e((string) $x['dueno']) ?><?php foreach (\App\Services\AvisoDuenos::correos($x['dueno_correo']) as $c): ?><div class="text-body-secondary"><a class="text-reset" href="mailto:<?= e($c) ?>"><?= e($c) ?></a></div><?php endforeach ?><?php else: ?><span class="text-body-secondary">sin dueño</span><?php endif ?></td>
        <td><?= $x['servidor_id'] ? '<a class="text-decoration-none" href="/accesos/servidor?id=' . (int) $x['servidor_id'] . '">' . e($donde) . '</a>' : '<span class="badge text-bg-primary">Todos los servidores</span>' ?></td>
        <td><?= e(Accesos::AUTORIZA[$x['nivel']] ?? $x['nivel']) ?></td>
        <td style="white-space:normal"><?= e($x['motivo']) ?><?= $x['folio'] ? '<div class="text-body-secondary">' . e($x['folio']) . '</div>' : '' ?></td>
        <td data-order="<?= e($x['vence'] ?: '9999') ?>"><?php if (!$x['vence']): ?><span class="text-body-secondary">sin vencimiento</span><?php else: ?><?= fecha($x['vence']) ?><?php if ($ya): ?> <span class="badge text-bg-danger">Vencido</span><?php elseif ($x['vence'] <= $pronto): ?> <span class="badge text-bg-warning">Por vencer</span><?php endif ?><?php endif ?></td>
        <td><?= (int) ($en[$x['id']] ?? 0) ?></td>
        <td data-order="<?= e((string) $x['creado_en']) ?>"><?= e((string) $x['creado_por']) ?><div class="text-body-secondary"><?= fecha($x['creado_en'], true) ?></div></td>
        <?php if ($admin): $nD = count($dondeCta[$x['usuario']] ?? []); ?><td class="text-end text-nowrap"><?php if ($nD && !$ya): ?><div class="btn-group me-2"><button type="button" class="btn btn-sm btn-outline-primary py-0 dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Extender vigencia o contraseña nueva en todos los servidores donde está dada de alta"><i class="bi bi-hdd-stack me-1"></i><?= $nD ?></button>
            <ul class="dropdown-menu dropdown-menu-end small"><li><h6 class="dropdown-header"><?= e($x['usuario']) ?> · en los <?= $nD ?> servidores donde está dada de alta</h6></li>
              <li><button type="button" class="dropdown-item" data-todos="<?= e($x['usuario']) ?>" data-accion="vigencia" data-homologar="1"><i class="bi bi-calendar-check me-2"></i>Homologar vigencia (misma fecha en todos)</button></li>
              <li><button type="button" class="dropdown-item" data-todos="<?= e($x['usuario']) ?>" data-accion="vigencia"><i class="bi bi-calendar-plus me-2"></i>Extender vigencia (sin acortar)</button></li>
              <li><button type="button" class="dropdown-item" data-todos="<?= e($x['usuario']) ?>" data-accion="contrasena"><i class="bi bi-key me-2"></i>Contraseña nueva</button></li></ul></div><?php endif ?><button type="button" class="btn btn-sm btn-link p-0 me-2" data-editar="<?= e(json_encode(['id' => (int) $x['id'], 'usuario' => $x['usuario'], 'donde' => $donde, 'nivel' => $x['nivel'], 'motivo' => $x['motivo'], 'folio' => $x['folio'], 'vence' => $ya ? null : $x['vence'], 'dueno' => $x['dueno'], 'dueno_correo' => $x['dueno_correo']], JSON_UNESCAPED_UNICODE)) ?>" title="Editar o renovar" aria-label="Editar o renovar"><i class="bi bi-pencil"></i></button>
          <button type="button" class="btn btn-sm btn-link p-0 text-danger" data-quitar="<?= (int) $x['id'] ?>" data-nombre="<?= e($x['usuario'] . ' · ' . $donde) ?>" title="Quitar" aria-label="Quitar"><i class="bi bi-trash"></i></button></td><?php endif ?></tr>
    <?php endforeach ?></tbody>
  </table>
  <?php else: ?><div class="p-4 text-center text-body-secondary">Todavía no hay cuentas autorizadas.</div><?php endif ?>
</div>


<?php $sinDueno = count(array_filter($permisos, fn($x) => !\App\Services\AvisoDuenos::correos($x['dueno_correo']) && !($x['vence'] && $x['vence'] < $hoy))); $smtp = json_decode((string) $aviso['smtp'], true) ?: []; $canalOk = (bool) \App\Services\AvisoDuenos::canal($aviso); ?>
<div class="atl-card mb-3">
  <div class="card-header d-flex flex-wrap align-items-center gap-2"><span><i class="bi bi-envelope-exclamation me-2"></i>Aviso a dueños por correo</span>
    <?= $aviso['activo'] && $canalOk ? '<span class="badge text-bg-success">Activo</span>' : '<span class="badge text-bg-secondary">Apagado</span>' ?>
    <?php if ($aviso['ultima_revision']): ?><small class="text-body-secondary">última revisión <span><?= fecha($aviso['ultima_revision']) ?></span></small><?php endif ?>
    <?php if ($admin): ?><button type="button" class="btn btn-sm btn-outline-primary ms-auto" data-bs-toggle="collapse" data-bs-target="#avisoCfg" aria-expanded="false"><i class="bi bi-gear me-1"></i>Configurar</button><?php endif ?></div>
  <div class="px-3 py-2 small text-body-secondary border-bottom">Una vez al día, a cada dueño le llega un correo cuando la contraseña de su cuenta vence en los días que pongas (o ya venció, o debe cambiarse) para que la rote, cuando la cuenta expira y cuando el permiso de root está por vencer. Cada aviso se manda una sola vez.
    <?php if ($sinDueno): ?><span class="text-warning-emphasis"><?= $sinDueno ?> permiso(s) vigente(s) sin correo de dueño: a esos no les llega nada.</span><?php endif ?></div>
  <?php if ($admin): ?>
  <div class="collapse<?= !$canalOk ? ' show' : '' ?>" id="avisoCfg"><div class="p-3 border-bottom">
    <form method="post" action="/admin/accesos/autorizadas/aviso" class="row g-3 align-items-end" autocomplete="off"><?= csrf_field() ?>
      <div class="col-12"><div class="small fw-semibold"><i class="bi bi-hdd-network me-1"></i>Servidor de correo (SMTP)</div><div class="form-text mt-0">La contraseña se guarda cifrada. Pide a correo o a mensajería el relevo SMTP y un remitente autorizado.</div></div>
      <div class="col-md-5"><label class="form-label small" for="avHost">Servidor SMTP</label><input class="form-control form-control-sm" name="smtp_host" id="avHost" value="<?= e((string) ($smtp['smtp_host'] ?? '')) ?>" placeholder="smtp.empresa.com o IP"></div>
      <div class="col-md-2"><label class="form-label small" for="avPuerto">Puerto</label><input class="form-control form-control-sm" type="number" min="1" max="65535" name="smtp_puerto" id="avPuerto" value="<?= (int) ($smtp['smtp_puerto'] ?? 587) ?>"></div>
      <div class="col-md-5"><label class="form-label small" for="avTls">Cifrado</label><select class="form-select form-select-sm" name="smtp_tls" id="avTls"><?php foreach (['starttls' => 'STARTTLS (587)', 'ssl' => 'TLS directo (465)', 'ninguno' => 'Ninguno (relevo interno, 25)'] as $k => $t): ?><option value="<?= $k ?>"<?= ($smtp['smtp_tls'] ?? 'starttls') === $k ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach ?></select></div>
      <div class="col-md-5"><label class="form-label small" for="avDe">Remitente</label><input class="form-control form-control-sm" type="email" name="remitente" id="avDe" value="<?= e((string) ($smtp['remitente'] ?? '')) ?>" placeholder="shikata@…"></div>
      <div class="col-md-3"><label class="form-label small" for="avUsr">Usuario SMTP (vacío = sin autenticación)</label><input class="form-control form-control-sm" name="smtp_usuario" id="avUsr" value="<?= e((string) ($smtp['smtp_usuario'] ?? '')) ?>" autocomplete="off"></div>
      <div class="col-md-4"><label class="form-label small" for="avPass">Contraseña SMTP</label><input class="form-control form-control-sm" type="password" name="secreto" id="avPass" autocomplete="new-password" placeholder="<?= $aviso['secreto'] ? e(\App\Core\I18n::t('(guardada: vacía = se conserva)')) : '' ?>"></div>
      <div class="col-md-6"><div class="form-check"><input class="form-check-input" type="checkbox" name="smtp_sin_verificar" value="1" id="avNoVer"<?= !empty($smtp['smtp_sin_verificar']) ? ' checked' : '' ?>><label class="form-check-label small" for="avNoVer">No verificar el certificado TLS</label></div></div>
      <div class="col-md-6"><?php if ($aviso['secreto']): ?><div class="form-check"><input class="form-check-input" type="checkbox" name="quitar_secreto" value="1" id="avQuitar"><label class="form-check-label small" for="avQuitar">Borrar la contraseña guardada</label></div><?php endif ?></div>
      <div class="col-12 border-top pt-3"><div class="small fw-semibold"><i class="bi bi-clock me-1"></i>Cuándo y a quién</div></div>
      <div class="col-md-2"><label class="form-label small" for="avDias">Avisar a los días</label><input class="form-control form-control-sm" name="dias" id="avDias" value="<?= e((string) $aviso['dias']) ?>" placeholder="15, 7, 1"></div>
      <div class="col-md-2"><label class="form-label small" for="avHora">A partir de las</label><select class="form-select form-select-sm" name="hora" id="avHora"><?php for ($h = 0; $h < 24; $h++): ?><option value="<?= $h ?>"<?= $h === (int) $aviso['hora'] ? ' selected' : '' ?>><?= sprintf('%02d:00', $h) ?></option><?php endfor ?></select></div>
      <div class="col-md-4"><label class="form-label small" for="avCc">Con copia a (opcional)</label><input class="form-control form-control-sm" name="copia" id="avCc" value="<?= e((string) $aviso['copia']) ?>" placeholder="seguridad@…, mesa@…"></div>
      <div class="col-md-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="activo" value="1" id="avOn"<?= $aviso['activo'] ? ' checked' : '' ?>><label class="form-check-label small" for="avOn">Mandar los avisos todos los días</label></div></div>
      <div class="col-md-6 text-end"><button class="btn btn-sm btn-primary"><i class="bi bi-check-lg me-1"></i>Guardar</button></div>
    </form>
    <?php if ($canalOk): ?>
    <div class="d-flex flex-wrap gap-2 mt-3 pt-3 border-top">
      <form method="post" action="/admin/accesos/autorizadas/aviso/probar" class="d-flex gap-2"><?= csrf_field() ?><input class="form-control form-control-sm" type="email" name="para" placeholder="correo para la prueba" required style="max-width:260px" aria-label="Correo para la prueba"><button class="btn btn-sm btn-outline-secondary text-nowrap"><i class="bi bi-send me-1"></i>Mandar prueba</button></form>
      <form method="post" action="/admin/accesos/autorizadas/aviso/enviar" class="ms-auto" onsubmit="return confirm('¿Mandar ahora los avisos pendientes a sus dueños?')"><?= csrf_field() ?><button class="btn btn-sm btn-outline-primary"<?= $proximos ? '' : ' disabled' ?>><i class="bi bi-envelope-arrow-up me-1"></i>Mandar los pendientes ahora</button></form>
    </div>
    <?php endif ?>
  </div></div>
  <?php endif ?>
  <?php if ($proximos): ?>
  <div class="px-3 pt-2 small fw-semibold">Pendientes de avisar (<?= count($proximos) ?>)</div>
  <table class="table table-sm mb-0 small align-middle"><thead class="table-light"><tr><th>Cuenta</th><th>Qué vence</th><th>Fecha</th><th>Servidores</th><th>Se avisa a</th></tr></thead><tbody>
  <?php foreach (array_slice($proximos, 0, 50) as $p): ?>
    <tr><td><b><?= e($p['usuario']) ?></b></td><td><?= e(\App\Services\AvisoDuenos::TIPOS[$p['tipo']]) ?></td>
      <td><?= $p['objetivo'] === 'debe_cambiar' ? '<span class="badge text-bg-warning">debe cambiarse</span>' : fecha($p['objetivo']) . ($p['umbral'] === 'vencida' ? ' <span class="badge text-bg-danger">Vencida</span>' : ' <span class="text-body-secondary">(' . (int) $p['dias'] . ' d)</span>') ?></td>
      <td style="white-space:normal"><?= $p['hosts'] ? e(implode(', ', array_slice($p['hosts'], 0, 6)) . (count($p['hosts']) > 6 ? ' … (' . count($p['hosts']) . ')' : '')) : '<span class="text-body-secondary">todos</span>' ?></td>
      <td style="white-space:normal"><?= e(trim($p['dueno'] . ' · ' . implode(', ', $p['para']), ' ·')) ?></td></tr>
  <?php endforeach ?></tbody></table>
  <?php else: ?><div class="px-3 py-2 small text-body-secondary">No hay avisos pendientes.</div><?php endif ?>
  <?php if ($avisos): ?>
  <details class="px-3 py-2 border-top small"><summary>Últimos avisos (<?= count($avisos) ?>)</summary>
    <table class="table table-sm mb-0 mt-2 small"><thead><tr><th>Fecha</th><th>Cuenta</th><th>Servidor</th><th>Qué</th><th>Para</th><th>Resultado</th></tr></thead><tbody>
    <?php foreach ($avisos as $v): ?><tr><td><?= fecha($v['fecha'], true) ?></td><td><?= e($v['usuario']) ?></td><td><?= e($v['host'] ?: 'todos') ?></td>
      <td><?= e(\App\Core\I18n::t(\App\Services\AvisoDuenos::TIPOS[$v['tipo']] ?? $v['tipo'])) ?> · <?= e($v['objetivo'] === 'debe_cambiar' ? \App\Core\I18n::t('debe cambiarse') : $v['objetivo']) ?><?= $v['umbral'] !== 'vencida' && $v['umbral'] !== 'ya' ? ' (' . e(\App\Core\I18n::t('aviso a')) . ' ' . e($v['umbral']) . ' d)' : '' ?></td><td><?= e($v['para']) ?></td>
      <td><?= $v['ok'] ? '<span class="text-success"><i class="bi bi-check-circle me-1"></i>enviado</span>' : '<span class="text-danger"><i class="bi bi-x-circle me-1"></i>' . e((string) $v['error']) . '</span>' ?></td></tr><?php endforeach ?>
    </tbody></table></details>
  <?php endif ?>
</div>

<?php if ($rows): ?>
<div class="atl-card">
  <div class="card-header d-flex flex-wrap align-items-center gap-2"><span><i class="bi bi-list-check me-2"></i>Dónde están hoy</span><small class="text-body-secondary"><?= count($rows) ?> en <?= count(array_unique(array_column($rows, 'servidor_id'))) ?> servidor(es)</small>
    <?php if ($cambia): ?><div class="ms-auto d-flex gap-2"><button type="button" class="btn btn-sm btn-outline-primary" data-cambio="vigencia" disabled><i class="bi bi-calendar-plus me-1"></i>Extender vigencia <span class="nSel"></span></button>
      <button type="button" class="btn btn-sm btn-outline-primary" data-cambio="contrasena" disabled><i class="bi bi-key me-1"></i>Contraseña nueva <span class="nSel"></span></button></div><?php endif ?></div>
  <table class="table table-sm table-hover mb-0 small align-middle atl-dt atl-izq" data-pagina="50" id="tDonde">
    <thead class="table-light"><tr><?php if ($cambia): ?><th class="no-orden"><input type="checkbox" class="form-check-input" id="selTodasD" aria-label="Marcar todas"></th><?php endif ?><th>Servidor</th><th>Cuenta</th><th>Dueño</th><th>Nivel real</th><th>Motivo</th><th>Permiso hasta</th><th>Vigencia</th><th>Cuenta expira</th><th>Contraseña vence</th><?php if ($cambia): ?><th>Último cambio</th><?php endif ?><th>Último acceso</th></tr></thead>
    <tbody><?php foreach ($rows as $u): [$nn, $nc] = Accesos::NIVELES[$u['nivel']] ?? [$u['nivel'], 'secondary']; [$vn, $vc] = Accesos::VIGENCIAS[$u['vig']]; $m = $map[$u['servidor_id']] ?? []; ?>
      <?php $k = $u['servidor_id'] . '|' . $u['usuario']; $esWin = isset($win[(int) $u['servidor_id']]); $noCambia = $esWin || $u['usuario'] === 'root' || (string) $u['uid'] === '0'; ?>
      <tr><?php if ($cambia): ?><td><input type="checkbox" class="form-check-input selD" value="<?= e($k) ?>" data-usuario="<?= e($u['usuario']) ?>" data-host="<?= e($u['host']) ?>" data-prod="<?= !empty($m['prod']) ? 1 : 0 ?>"<?= $noCambia ? ' disabled title="' . e($esWin ? 'Windows: por ahora solo Linux' : 'root y UID 0 no se cambian aquí') . '"' : '' ?> aria-label="Marcar <?= e($u['usuario'] . ' en ' . $u['host']) ?>"></td><?php endif ?>
        <td><a class="fw-semibold text-decoration-none" href="/accesos/servidor?id=<?= (int) $u['servidor_id'] ?>"><?= e($u['host']) ?></a><?= !empty($m['prod']) ? ' <span class="badge text-bg-danger">PROD</span>' : '' ?><div class="text-body-secondary"><?= e($m['sitio'] ?? '') ?></div></td>
        <td><b><?= e($u['usuario']) ?></b> <span class="text-body-secondary">uid <?= e((string) $u['uid']) ?></span></td>
        <td style="white-space:normal"><?= ($u['exc']['dueno'] ?? '') !== '' || ($u['exc']['dueno_correo'] ?? '') !== '' ? e((string) ($u['exc']['dueno'] ?: $u['exc']['dueno_correo'])) : '<span class="text-body-secondary">sin dueño</span>' ?></td>
        <td><span class="badge text-bg-<?= $nc ?>"><?= e($nn) ?></span><?= $u['nopasswd'] ? ' <span class="badge text-bg-light border">NOPASSWD</span>' : '' ?></td>
        <td style="white-space:normal"><?= e($u['hallazgo']) ?></td>
        <td data-order="<?= e($u['exc']['vence'] ?? '9999') ?>"><?= !empty($u['exc']['vence']) ? fecha($u['exc']['vence']) : '<span class="text-body-secondary">sin vencimiento</span>' ?></td>
        <td><span class="badge text-bg-<?= $vc ?>"><?= e($vn) ?></span></td>
        <td data-order="<?= e((string) ($u['cuenta_vence'] ?: '9999')) ?>"><?= $u['cuenta_vence'] ? fecha($u['cuenta_vence']) : '<span class="text-body-secondary">nunca</span>' ?></td>
        <td data-order="<?= e((string) ($u['pass_vence'] ?: '9999')) ?>"><?= $u['pass_vence'] ? fecha($u['pass_vence']) : '<span class="text-body-secondary">' . ($u['vig'] === 'debe_cambiar' ? 'debe cambiarse' : 'nunca') . '</span>' ?></td>
        <?php if ($cambia): $uc = $cambiosUlt[$k] ?? []; $ap = array_filter([$uc['vigencia']['aplicar'] ?? null, $uc['contrasena']['aplicar'] ?? null]); usort($ap, fn($a, $b) => $b['id'] <=> $a['id']); $ap = $ap[0] ?? null; ?>
        <td class="text-nowrap"><?php if ($ap): [$en0, $ec0] = \App\Services\CuentasCambio::ESTADOS[$ap['estado']] ?? [$ap['estado'], 'secondary']; ?><a class="text-decoration-none" href="/accesos/cambio?id=<?= (int) $ap['corrida_id'] ?>"><?= e(\App\Services\CuentasCambio::ACCIONES[$ap['accion']]) ?></a> <span class="badge text-bg-<?= $ec0 ?>"><?= e($en0) ?></span><div class="text-body-secondary"><?= fecha($ap['fecha'], true) ?></div><?php else: ?><span class="text-body-secondary">—</span><?php endif ?></td>
        <?php endif ?>
        <td class="text-body-secondary" style="max-width:200px;white-space:normal"><?= e(str_contains((string) $u['ultimo_login'], 'Never') ? 'nunca' : (string) $u['ultimo_login']) ?></td></tr>
    <?php endforeach ?></tbody>
  </table>
</div>
<?php endif ?>

<?php if ($cambia && $cambios): ?>
<div class="atl-card mt-3">
  <div class="card-header"><i class="bi bi-clock-history me-2"></i>Cambios recientes en cuentas</div>
  <table class="table table-sm mb-0 small align-middle"><thead class="table-light"><tr><th>#</th><th>Qué</th><th>Modo</th><th>Lanzó</th><th>Inicio</th><th>Estado</th><th>Resumen</th></tr></thead><tbody>
  <?php foreach ($cambios as $cc): $pc = json_decode((string) $cc['parametros'], true) ?: []; ?>
    <tr style="cursor:pointer" onclick="location='/accesos/cambio?id=<?= (int) $cc['id'] ?>'"><td><a href="/accesos/cambio?id=<?= (int) $cc['id'] ?>"><?= (int) $cc['id'] ?></a></td>
      <td><?= e(\App\Services\CuentasCambio::ACCIONES[$pc['accion'] ?? ''] ?? '') ?><?= ($pc['accion'] ?? '') === 'vigencia' ? ' <span class="text-body-secondary">(' . (int) ($pc['dias'] ?? 0) . ' d)</span>' : '' ?></td>
      <td><?= ($pc['modo'] ?? '') === 'aplicar' ? '<span class="badge text-bg-danger">Aplicar</span>' : '<span class="badge text-bg-info">Simular</span>' ?><?= !empty($pc['crq']) ? ' <span class="text-body-secondary">' . e($pc['crq']) . '</span>' : '' ?></td>
      <td><?= e((string) $cc['usuario']) ?></td><td><?= fecha($cc['inicio'], true) ?></td><td><?= e($cc['estado']) ?></td><td style="white-space:normal"><?= e(error_humano($cc['resumen'])) ?></td></tr>
  <?php endforeach ?></tbody></table>
</div>
<?php endif ?>

<?php if ($cambia && ($rows || $dondeCta)) require __DIR__ . '/_cambio.php'; ?>
<?php if ($admin): $de = 'autorizadas'; require __DIR__ . '/_autorizar.php'; ?>
<div class="modal fade" id="mQuitar" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="post" action="/admin/accesos/autorizadas/borrar"><?= csrf_field() ?><input type="hidden" name="id" id="qId">
  <div class="modal-header"><h5 class="modal-title">Quitar permiso</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body"><b id="qNom"></b><div class="mt-2">Vuelve a salir en Cuentas privilegiadas. No cambia nada en los servidores.</div></div>
  <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-danger">Quitar permiso</button></div>
</form></div></div>
<?php ob_start() ?>
<script>
(() => {
  const el = id => document.getElementById(id), q = new bootstrap.Modal(el('mQuitar'));
  el('btnNuevo').addEventListener('click', () => abrirAutorizar({}));
  el('aSt').textContent = <?= json_encode(\App\Core\I18n::t('Solo en estos servidores'), JSON_UNESCAPED_UNICODE) ?>;
  document.addEventListener('click', e => {   // delegado: la tabla cambia de página
    const b = e.target.closest('[data-editar],[data-quitar]'); if (!b) return;
    if (b.dataset.editar) abrirAutorizar({permiso: JSON.parse(b.dataset.editar)});
    else { el('qId').value = b.dataset.quitar; el('qNom').textContent = b.dataset.nombre; q.show(); }
  });
})();
</script>
<?php $scripts = ($scripts ?? '') . ob_get_clean() ?>
<?php endif ?>
