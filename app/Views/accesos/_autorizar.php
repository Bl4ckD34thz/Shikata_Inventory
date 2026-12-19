<?php /* Modal para autorizar cuentas (solo administrador). Antes del require: $de = 'cuentas' | 'autorizadas'; opcional $usuarios (sugerencias). JS: abrirAutorizar({sel} | {permiso} | {}) */
use App\Services\Accesos; ?>
<div class="modal fade" id="mAut" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="post" action="/admin/accesos/autorizadas/guardar" id="fAut"><?= csrf_field() ?>
  <input type="hidden" name="de" value="<?= e($de) ?>"><input type="hidden" name="id" id="aId"><input type="hidden" name="cuentas" id="aCtas">
  <div class="modal-header"><h5 class="modal-title"><i class="bi bi-person-check text-success me-2"></i><span id="aTit">Autorizar cuentas con root</span></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body"><div class="row g-3">
    <div class="col-12" id="aLista"><div class="d-flex flex-wrap gap-1" style="max-height:120px;overflow:auto" id="aChips"></div></div>
    <div class="col-12" id="aNueva"><label class="form-label" for="aUsu">Cuenta</label><input class="form-control" name="usuario" id="aUsu" maxlength="200" list="aDl" autocomplete="off">
      <datalist id="aDl"><?php foreach ($usuarios ?? [] as $u): ?><option value="<?= e($u) ?>"><?php endforeach ?></datalist></div>
    <div class="col-12" id="aAlc"><div class="form-label">Dónde vale</div>
      <div class="form-check"><input class="form-check-input" type="radio" name="alcance" value="servidores" id="aS" checked><label class="form-check-label" for="aS" id="aSt">Solo en los servidores marcados</label></div>
      <div class="form-check"><input class="form-check-input" type="radio" name="alcance" value="todos" id="aT"><label class="form-check-label" for="aT">En todos los servidores, también los que se agreguen</label></div>
      <textarea class="form-control font-monospace mt-2" name="servidores" id="aSrv" rows="2" placeholder="Pega hostnames o IPs" aria-label="Servidores"></textarea></div>
    <div class="col-md-7"><label class="form-label" for="aNiv">Qué se autoriza</label><select class="form-select" name="nivel" id="aNiv"><?php foreach (Accesos::AUTORIZA as $k => $t): ?><option value="<?= $k ?>"><?= e($t) ?></option><?php endforeach ?></select></div>
    <div class="col-md-5"><label class="form-label" for="aVen">Vence</label><input class="form-control" type="date" name="vence" id="aVen" min="<?= date('Y-m-d') ?>"><div class="form-text">Vacío: sin vencimiento.</div></div>
    <div class="col-12"><label class="form-label" for="aMot">Motivo</label><input class="form-control" name="motivo" id="aMot" required maxlength="500"></div>
    <div class="col-12"><label class="form-label" for="aFol">Folio (opcional)</label><input class="form-control" name="folio" id="aFol" maxlength="60" placeholder="CRQ, WO o ticket"></div>
    <div class="col-md-5"><label class="form-label" for="aDue">Dueño responsable</label><input class="form-control" name="dueno" id="aDue" maxlength="120" placeholder="Nombre o área"></div>
    <div class="col-md-7"><label class="form-label" for="aDuc">Correo del dueño</label><input class="form-control" name="dueno_correo" id="aDuc" maxlength="400" placeholder="uno o varios, separados por coma" autocomplete="off">
      <div class="form-text">Le llega el aviso cuando la contraseña o el permiso están por vencer.</div></div>
    <div class="col-12 form-text mt-2">No cambia nada en los servidores. Una cuenta sin contraseña u otra con UID 0 sigue saliendo como crítica aunque esté autorizada.</div>
  </div></div>
  <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-primary">Guardar</button></div>
</form></div></div>
<?php ob_start() ?>
<script>
(() => {
  const el = id => document.getElementById(id), ver = (id, on) => el(id).classList.toggle('d-none', !on), UNANIO = '<?= date('Y-m-d', strtotime('+1 year')) ?>';
  const m = new bootstrap.Modal(el('mAut')); let modo = 'nueva';
  const ajusta = () => { const pega = modo === 'nueva' && el('aS').checked; ver('aSrv', pega); el('aSrv').required = pega; };
  document.querySelectorAll('#aAlc [name=alcance]').forEach(r => r.addEventListener('change', ajusta));
  window.abrirAutorizar = ({sel = null, permiso = null}) => {
    modo = permiso ? 'editar' : sel ? 'sel' : 'nueva'; el('fAut').reset();
    el('aId').value = permiso?.id ?? ''; el('aCtas').value = (sel ?? []).map(x => x.id).join(',');
    ver('aLista', modo !== 'nueva'); ver('aNueva', modo === 'nueva'); ver('aAlc', modo !== 'editar'); el('aUsu').required = modo === 'nueva';
    const porU = new Map(); (sel ?? []).forEach(x => porU.set(x.usuario, [...(porU.get(x.usuario) ?? []), x.host]));
    el('aChips').replaceChildren(...(permiso ? [[permiso.usuario, [permiso.donde]]] : [...porU]).map(([u, h]) => { const s = document.createElement('span'); s.className = 'badge text-bg-light border fw-normal'; s.textContent = u + ' · ' + (h.length === 1 ? h[0] : h.length); s.title = h.join(', '); return s; }));
    el('aVen').value = permiso ? (permiso.vence ?? '') : UNANIO;
    if (permiso) { el('aNiv').value = permiso.nivel; el('aMot').value = permiso.motivo; el('aFol').value = permiso.folio ?? ''; el('aDue').value = permiso.dueno ?? ''; el('aDuc').value = permiso.dueno_correo ?? ''; }
    ajusta(); m.show();
  };
})();
</script>
<?php $scripts = ($scripts ?? '') . ob_get_clean() ?>
