<?php /* Modal: extender vigencia / contraseña nueva de las cuentas marcadas en «Dónde están hoy» (solo administrador). Usa $creds. */
use App\Services\CuentasCambio; ?>
<div class="modal fade" id="mCambio" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered modal-lg"><form class="modal-content" method="post" action="/admin/accesos/cambio/lanzar" id="fCambio" autocomplete="off"><?= csrf_field() ?>
  <input type="hidden" name="accion" id="cAccion"><input type="hidden" name="pares_txt" id="cPares">
  <div class="modal-header"><h5 class="modal-title"><i class="bi bi-person-gear text-primary me-2"></i><span id="cTit"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body"><div class="row g-3">
    <div class="col-12"><div class="small text-body-secondary mb-1"><span id="cCuantas"></span></div>
      <div class="alert alert-warning small py-2 mb-2 d-none" id="cSinEsc"><i class="bi bi-info-circle me-1"></i><b><?= (int) ($sinEscaneo ?? 0) ?></b> servidor(es) Linux todavía no tienen escaneo de cuentas: no se incluyen. Escanéalos en <a href="/accesos?sin=1&amp;sistema=linux">Servidores</a> y vuelve a lanzarlo para cubrirlos.</div><div class="d-flex flex-wrap gap-1" style="max-height:110px;overflow:auto" id="cChips"></div></div>

    <div class="col-12"><div class="btn-group w-100" role="group" aria-label="Modo">
      <input type="radio" class="btn-check" name="modo" value="simular" id="cSim" checked><label class="btn btn-outline-info" for="cSim"><i class="bi bi-eye me-1"></i>Simular (no cambia nada)</label>
      <input type="radio" class="btn-check" name="modo" value="aplicar" id="cApl"><label class="btn btn-outline-danger" for="cApl"><i class="bi bi-lightning-charge me-1"></i>Aplicar</label>
    </div><div class="form-text">Primero simula: revisa que cada cuenta exista, sea local y qué va a cambiar. Para aplicar hace falta una simulación correcta de los últimos <?= CuentasCambio::VIGENCIA_SIM ?> días y, si son varios servidores, haberlo aplicado antes en uno (canario).</div></div>

    <div class="col-12" data-solo="vigencia">
      <div class="row g-3 align-items-end">
        <div class="col-md-3"><label class="form-label" for="cDias">Vence en (días)</label><input class="form-control" type="number" min="1" max="<?= CuentasCambio::DIAS_MAX ?>" name="dias" id="cDias" value="90"></div>
        <div class="col-md-9"><div class="d-flex flex-wrap gap-1 mb-2"><?php foreach ([30, 60, 90, 180, 365] as $d): ?><button type="button" class="btn btn-sm btn-outline-secondary" data-dias="<?= $d ?>"><?= $d ?></button><?php endforeach ?></div>
          <div>A partir de hoy: vence el <b id="cFecha"></b></div></div>
        <div class="col-12">
          <div class="form-check"><input class="form-check-input" type="checkbox" name="cuenta" value="1" id="cCta" checked><label class="form-check-label" for="cCta"><b>La cuenta</b> expira ese día <span class="text-body-secondary">(chage -E; deja de servir desde ese día). Si ya había expirado, vuelve a servir.</span></label></div>
          <div class="form-check"><input class="form-check-input" type="checkbox" name="homologar" value="1" id="cHom"><label class="form-check-label" for="cHom"><b>Homologar</b>: la misma fecha en todos <span class="text-body-secondary">(pone fecha a las que no vencían y <b>acorta</b> las que vencían después; las deshabilitadas a propósito no se tocan)</span></label></div>
          <div class="form-check ms-4" id="cPonBox"><input class="form-check-input" type="checkbox" name="poner" value="1" id="cPon"><label class="form-check-label" for="cPon">Poner fecha también a las cuentas que <b>no vencían</b> <span class="text-body-secondary">(si no, se dejan sin vencimiento: cuentas de servicio)</span></label></div>
          <div class="form-check"><input class="form-check-input" type="checkbox" name="pass" value="1" id="cPas"><label class="form-check-label" for="cPas"><b>La contraseña</b> vence ese mismo día <span class="text-body-secondary">(chage -d: no cambia la contraseña ni el máximo de días del servidor; si ese máximo es menor, vence en ese máximo a partir de hoy)</span></label></div>
          <div class="form-text">Sin «Homologar» nunca se acorta: si la cuenta o la contraseña ya vencen ese día o después, se dejan como están. Mover la fecha del último cambio hace que SFIT y el CSD vean una rotación reciente: queda registrado en el cambio.</div>
        </div>
      </div>
    </div>

    <div class="col-12" data-solo="contrasena">
      <div class="alert alert-info small py-2 mb-2" data-modo="simular">La simulación solo revisa que cada cuenta exista y sea local. La contraseña se escribe al <b>aplicar</b>.</div>
      <div class="row g-3" data-modo="aplicar">
        <div class="col-md-6"><label class="form-label" for="cPw1">Contraseña nueva</label>
          <div class="input-group"><input class="form-control font-monospace" type="password" name="password" id="cPw1" autocomplete="new-password" maxlength="128">
            <button type="button" class="btn btn-outline-secondary" id="cVer" title="Ver" aria-label="Ver la contraseña"><i class="bi bi-eye"></i></button>
            <button type="button" class="btn btn-outline-secondary" id="cGen" title="Generar una al azar" aria-label="Generar una al azar"><i class="bi bi-magic"></i></button></div>
          <div class="form-text">Mínimo <?= CuentasCambio::PASS_MIN ?> caracteres y tres de: minúsculas, mayúsculas, números y símbolos. Sin «:».</div></div>
        <div class="col-md-6"><label class="form-label" for="cPw2">Repítela</label><input class="form-control font-monospace" type="password" name="password2" id="cPw2" autocomplete="new-password" maxlength="128"><div class="form-text" id="cPwMsg"></div></div>
        <div class="col-12 form-text mt-0">Es la misma para todas las cuentas marcadas. Shikata no la guarda: manda al servidor solo el hash SHA-512 y lo borra al terminar. Cópiala antes de cerrar: no tiene reversa.</div>
      </div>
      <div class="mt-2">
        <div class="form-check"><input class="form-check-input" type="checkbox" name="forzar" value="1" id="cFor"><label class="form-check-label" for="cFor">Pedir que la cambie en su siguiente acceso <span class="text-body-secondary">(chage -d 0; no lo uses en cuentas de servicio)</span></label></div>
        <div class="form-check"><input class="form-check-input" type="checkbox" name="desbloquear" value="1" id="cDes"><label class="form-check-label" for="cDes">Poner en cero los intentos fallidos <span class="text-body-secondary">(faillock y pam_tally2, los que existan)</span></label></div>
        <div class="form-check"><input class="form-check-input" type="checkbox" name="bloqueadas" value="1" id="cBlq"><label class="form-check-label" for="cBlq">También las cuentas con la contraseña <b>bloqueada</b> <span class="text-body-secondary">(pudieron bloquearse a propósito o entrar solo con llave; si no lo marcas, se dejan como están)</span></label></div>
      </div>
    </div>

    <div class="col-12" data-modo="aplicar"><div class="border border-danger-subtle rounded p-3"><div class="row g-3 align-items-end">
      <div class="col-md-3"><label class="form-label" for="cBlo">En bloques de</label><input class="form-control" type="number" min="1" max="<?= CuentasCambio::BLOQUE_MAX ?>" name="bloque" id="cBlo" value="5"></div>
      <div class="col-md-4"><label class="form-label" for="cCrq">CRQ / WO <span class="text-body-secondary" id="cCrqReq">(opcional)</span></label><input class="form-control" name="crq" id="cCrq" maxlength="40"></div>
      <div class="col-md-5"><label class="form-label" for="cConf">Escribe <b>APLICAR</b> para confirmar</label><input class="form-control" name="confirmar" id="cConf" autocomplete="off"></div>
    </div></div></div>

    <div class="col-12 d-none" id="cProdBox"><div class="form-check"><input class="form-check-input" type="checkbox" name="prod" value="1" id="cProd"><label class="form-check-label text-danger" for="cProd"><b id="cProdN"></b> servidor(es) de <b>producción</b>: tengo autorización para hacerlo.</label></div></div>
    <?php if (count($creds) > 1): ?>
    <div class="col-md-7"><label class="form-label" for="cCred">Usuario para entrar</label><select class="form-select" name="credencial_id" id="cCred"><option value="">El que ya entró a cada servidor</option>
      <?php foreach ($creds as $cr): ?><option value="<?= (int) $cr['id'] ?>"><?= e($cr['nombre'] . ' (' . $cr['usuario'] . ')') ?></option><?php endforeach ?></select></div>
    <?php endif ?>
  </div></div>
  <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-primary" id="cBtn"></button></div>
</form></div></div>
<?php ob_start() ?>
<script>
(() => {
  const el = id => document.getElementById(id), m = new bootstrap.Modal(el('mCambio')), SEL = new Map();
  const T = {vigencia: <?= json_encode(\App\Core\I18n::t('Extender vigencia'), JSON_UNESCAPED_UNICODE) ?>, contrasena: <?= json_encode(\App\Core\I18n::t('Contraseña nueva'), JSON_UNESCAPED_UNICODE) ?>,
    sim: <?= json_encode(\App\Core\I18n::t('Simular'), JSON_UNESCAPED_UNICODE) ?>, apl: <?= json_encode(\App\Core\I18n::t('Aplicar'), JSON_UNESCAPED_UNICODE) ?>,
    cuentas: <?= json_encode(\App\Core\I18n::t('cuenta(s) en'), JSON_UNESCAPED_UNICODE) ?>, servidores: <?= json_encode(\App\Core\I18n::t('servidor(es)'), JSON_UNESCAPED_UNICODE) ?>,
    nocoin: <?= json_encode(\App\Core\I18n::t('No coinciden'), JSON_UNESCAPED_UNICODE) ?>, coin: <?= json_encode(\App\Core\I18n::t('Coinciden'), JSON_UNESCAPED_UNICODE) ?>};
  let accion = 'vigencia';
  const tabla = window.jQuery && jQuery.fn.dataTable.isDataTable('#tDonde') ? jQuery('#tDonde').DataTable() : null;
  const filtradas = () => (tabla ? tabla.rows({search: 'applied'}).nodes().toArray().map(tr => tr.querySelector('.selD')) : [...document.querySelectorAll('.selD')]).filter(c => c && !c.disabled);
  const poner = (c, on) => { c.checked = on; on ? SEL.set(c.value, {...c.dataset}) : SEL.delete(c.value); };
  const contar = () => { const l = filtradas(), k = l.filter(c => SEL.has(c.value)).length, t = el('selTodasD');
    document.querySelectorAll('[data-cambio]').forEach(b => b.disabled = !SEL.size); document.querySelectorAll('.nSel').forEach(s => s.textContent = SEL.size ? `(${SEL.size})` : '');
    if (t) { t.checked = l.length > 0 && k === l.length; t.indeterminate = k > 0 && k < l.length; } };
  document.addEventListener('change', e => { if (e.target.classList.contains('selD')) { poner(e.target, e.target.checked); contar(); } });
  el('selTodasD')?.addEventListener('change', e => { filtradas().forEach(c => poner(c, e.target.checked)); contar(); });
  tabla?.on('draw', contar);

  const fecha = () => { const d = parseInt(el('cDias').value, 10), f = new Date(); if (!(d > 0)) return el('cFecha').textContent = '—';
    f.setDate(f.getDate() + d); el('cFecha').textContent = f.toLocaleDateString(document.documentElement.lang || 'es-MX', {day: '2-digit', month: 'short', year: 'numeric'}); };
  el('cDias').addEventListener('input', fecha);
  document.querySelectorAll('[data-dias]').forEach(b => b.addEventListener('click', () => { el('cDias').value = b.dataset.dias; fecha(); }));
  const ajusta = () => {
    const apl = el('cApl').checked, prod = [...ITEMS.values()].filter(x => x.prod === '1');
    el('cPonBox').classList.toggle('d-none', el('cHom').checked);
    document.querySelectorAll('#mCambio [data-solo]').forEach(x => x.classList.toggle('d-none', x.dataset.solo !== accion));
    document.querySelectorAll('#mCambio [data-modo]').forEach(x => x.classList.toggle('d-none', x.dataset.modo !== (apl ? 'aplicar' : 'simular')));
    el('cConf').required = apl; el('cPw1').required = el('cPw2').required = apl && accion === 'contrasena';
    const hp = new Set(prod.map(x => x.host)).size; el('cProdBox').classList.toggle('d-none', !hp); el('cProdN').textContent = hp; el('cProd').required = hp > 0;
    el('cCrq').required = false;
    el('cBtn').className = 'btn ' + (apl ? 'btn-danger' : 'btn-primary'); el('cBtn').textContent = (apl ? T.apl : T.sim) + ' · ' + T[accion];
  };
  document.querySelectorAll('#mCambio [name=modo]').forEach(r => r.addEventListener('change', ajusta)); el('cHom').addEventListener('change', ajusta);
  const igual = () => { const a = el('cPw1').value, b = el('cPw2').value; el('cPwMsg').textContent = b ? (a === b ? '✔ ' + T.coin : '✖ ' + T.nocoin) : ''; el('cPw2').setCustomValidity(b && a !== b ? T.nocoin : ''); };
  el('cPw1').addEventListener('input', igual); el('cPw2').addEventListener('input', igual);
  el('cVer').addEventListener('click', () => { const t = el('cPw1').type === 'password' ? 'text' : 'password'; el('cPw1').type = el('cPw2').type = t; });
  el('cGen').addEventListener('click', () => {   // 20 caracteres con las cuatro clases, sin ambiguos ni «:»
    const C = ['abcdefghijkmnpqrstuvwxyz', 'ABCDEFGHJKLMNPQRSTUVWXYZ', '23456789', '!#%+-=?@^_.'], r = n => crypto.getRandomValues(new Uint32Array(1))[0] % n;
    const todo = C.join(''); let p = C.map(c => c[r(c.length)]); while (p.length < 20) p.push(todo[r(todo.length)]);
    for (let i = p.length - 1; i > 0; i--) { const j = r(i + 1); [p[i], p[j]] = [p[j], p[i]]; }
    el('cPw1').value = el('cPw2').value = p.join(''); el('cPw1').type = el('cPw2').type = 'text'; igual(); });
  // Las cuentas a cambiar: las marcadas en la tabla o, con «En todos los servidores», todas donde la cuenta está dada de alta
  let ITEMS = new Map();
  const DONDE = <?= json_encode($dondeCta ?? [], JSON_UNESCAPED_UNICODE) ?>;
  const abrir = (acc, items, {homologar = false, todos = false} = {}) => {
    accion = acc; ITEMS = items; el('fCambio').reset(); el('cAccion').value = accion; el('cTit').textContent = T[accion];
    el('cPares').value = [...ITEMS.keys()].join(',');
    const porU = new Map(); ITEMS.forEach(x => porU.set(x.usuario, [...(porU.get(x.usuario) ?? []), x.host]));
    el('cChips').replaceChildren(...[...porU].map(([u, h]) => { const s = document.createElement('span'); s.className = 'badge text-bg-light border fw-normal'; s.textContent = u + ' · ' + (h.length === 1 ? h[0] : h.length); s.title = h.join(', '); return s; }));
    el('cCuantas').textContent = ITEMS.size + ' ' + T.cuentas + ' ' + new Set([...ITEMS.values()].map(x => x.host)).size + ' ' + T.servidores;
    el('cSinEsc').classList.toggle('d-none', !todos || <?= (int) ($sinEscaneo ?? 0) ?> === 0);
    el('cHom').checked = homologar; if (homologar) el('cPas').checked = true;
    el('cPw1').type = el('cPw2').type = 'password'; el('cPwMsg').textContent = '';
    fecha(); ajusta(); m.show();
  };
  document.querySelectorAll('[data-cambio]').forEach(b => b.addEventListener('click', () => abrir(b.dataset.cambio, new Map(SEL))));
  document.addEventListener('click', e => { const b = e.target.closest('[data-todos]'); if (!b) return;
    abrir(b.dataset.accion, new Map((DONDE[b.dataset.todos] ?? []).map(x => [x.k, x])), {homologar: b.dataset.homologar === '1', todos: true}); });
  el('mCambio').addEventListener('hidden.bs.modal', () => { el('cPw1').value = el('cPw2').value = ''; });
  contar();
})();
</script>
<?php $scripts = ($scripts ?? '') . ob_get_clean() ?>
