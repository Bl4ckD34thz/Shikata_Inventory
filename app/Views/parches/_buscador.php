<?php /* Buscador del inventario (uno por página, dentro del <form>). Antes del require: $ventanaId (0 = ventana nueva). Manda elegidos[] */ ?>
<div id="bq" data-v="<?= (int) $ventanaId ?>">
  <label class="form-label" for="bqQ">Buscar en el inventario</label>
  <div class="input-group input-group-sm mb-2"><span class="input-group-text"><i class="bi bi-search"></i></span><input class="form-control" id="bqQ" autocomplete="off" placeholder="Nombre, IP, aplicación, sitio…"></div>
  <div class="d-flex flex-wrap gap-2 mb-2">
    <select class="form-select form-select-sm w-auto" id="bqV" aria-label="Versión"><option value="">Todas las versiones</option><?php foreach ([7, 8, 9, 10] as $n): ?><option value="<?= $n ?>">RHEL <?= $n ?></option><?php endforeach ?></select>
    <select class="form-select form-select-sm w-auto" id="bqA" aria-label="Ambiente"><option value="">Todos los ambientes</option><option value="noprod">Sin producción</option><option value="prod">Solo producción</option></select>
    <select class="form-select form-select-sm w-auto" id="bqO" aria-label="Orden"><option value="">Por nombre</option><option value="parche">Más tiempo sin parches</option><option value="reinicio">Más tiempo sin reiniciar</option></select>
    <button type="button" class="btn btn-sm btn-outline-secondary ms-auto" id="bqT">Marcar los que se ven</button>
  </div>
  <div class="border rounded" style="height:240px;overflow:auto" id="bqR"></div>
  <div class="small text-body-secondary mt-1"><span id="bqN"></span> <span>encontrados</span><span id="bqL" hidden> · <span>se muestran los primeros 100</span></span></div>
  <div class="mt-2 d-flex flex-wrap align-items-center gap-1" id="bqS" hidden><b class="small"><span id="bqC"></span> <span>elegidos</span></b><button type="button" class="btn btn-sm btn-link py-0" id="bqX">Quitar todos</button><div class="d-flex flex-wrap gap-1 w-100" id="bqE" style="max-height:90px;overflow:auto"></div></div>
  <div hidden><span id="txYa">ya está en esta ventana</span><span id="txOtra">también en</span><span id="txPar">último parche</span><span id="txRei">último reinicio</span><span id="txNada">Ningún servidor coincide.</span><span id="txErr">No se pudo buscar. Intenta de nuevo.</span></div>
</div>
<?php ob_start() ?>
<script>
(() => {
  const $ = x => document.getElementById(x), esc = t => String(t ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
  const el = new Map(), tx = k => esc($('tx' + k).textContent); let filas = [], turno = 0, reloj;
  const pintaEl = () => { $('bqS').hidden = !el.size; $('bqC').textContent = el.size;
    $('bqE').innerHTML = [...el].map(([i, h]) => `<span class="badge text-bg-primary">${esc(h)}<input type="hidden" name="elegidos[]" value="${i}"><button type="button" class="btn-close btn-close-white ms-1" style="font-size:.55rem" data-x="${i}" aria-label="${esc(h)}"></button></span>`).join(''); };
  const pinta = () => { $('bqR').innerHTML = filas.map(f => `<label class="d-flex align-items-start gap-2 px-2 py-1 border-bottom small ${f.ya ? 'opacity-50' : ''}"><input type="checkbox" class="form-check-input flex-shrink-0" data-i="${f.id}" ${f.ya ? 'disabled' : ''} ${f.ya || el.has(f.id) ? 'checked' : ''}>
      <span class="flex-grow-1"><b>${esc(f.host)}</b> ${f.prod ? '<span class="badge text-bg-danger">PROD</span>' : ''} <code>${esc(f.ip)}</code> RHEL ${f.ver}${f.sitio ? ' · ' + esc(f.sitio) : ''}${f.app ? ' · ' + esc(f.app) : ''}
        <span class="d-block text-body-secondary">${tx('Par')} ${esc(f.parche || '—')} · ${tx('Rei')} ${esc(f.reinicio || '—')}${f.ya ? ' · ' + tx('Ya') : ''}${f.otra ? ` · <span class="text-warning-emphasis">${tx('Otra')} «${esc(f.otra)}»</span>` : ''}</span></span></label>`).join('') || `<div class="p-3 text-center text-body-secondary small">${tx('Nada')}</div>`; };
  const busca = async () => { const t = ++turno;
    try { const r = await (await fetch('/parches/buscar?' + new URLSearchParams({q: $('bqQ').value, ver: $('bqV').value, amb: $('bqA').value, orden: $('bqO').value, ventana: $('bq').dataset.v}), {headers: {'X-Requested-With': 'fetch'}})).json();
      if (t !== turno) return;   // ya hay una búsqueda más nueva
      filas = r.filas; $('bqN').textContent = r.total; $('bqL').hidden = r.total <= filas.length; pinta();
    } catch (e) { if (t === turno) $('bqR').innerHTML = `<div class="p-3 text-center text-danger small">${tx('Err')}</div>`; } };
  $('bqQ').addEventListener('input', () => { clearTimeout(reloj); reloj = setTimeout(busca, 250); });
  $('bqQ').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); busca(); } });   // Enter busca, no envía el formulario
  ['bqV', 'bqA', 'bqO'].forEach(k => $(k).addEventListener('change', busca));
  $('bqR').addEventListener('change', e => { const i = +e.target.dataset.i, f = filas.find(x => x.id === i); if (!f) return; e.target.checked ? el.set(i, f.host) : el.delete(i); pintaEl(); });
  $('bqT').addEventListener('click', () => { filas.forEach(f => f.ya || el.set(f.id, f.host)); pinta(); pintaEl(); });
  $('bqX').addEventListener('click', () => { el.clear(); pinta(); pintaEl(); });
  $('bqE').addEventListener('click', e => { if (e.target.dataset.x) { el.delete(+e.target.dataset.x); pinta(); pintaEl(); } });
  $('bq').closest('.modal').addEventListener('shown.bs.modal', () => { busca(); $('bqQ').focus(); }, {once: false});
})();
</script>
<?php $scripts = ($scripts ?? '') . ob_get_clean() ?>
