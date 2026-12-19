<?php
use App\Services\Nomenclatura as N;
require __DIR__ . '/_tabs.php';
$sel = $sel && in_array($sel, array_map('intval', array_column($esquemas, 'id')), true) ? $sel : (int) ($esquemas[0]['id'] ?? 0);
?>
<?php if (!$esquemas): ?>
<div class="atl-card p-4 text-center">
  <i class="bi bi-diagram-3 display-6 text-primary"></i>
  <h5 class="mt-2">Primero define tu nomenclatura</h5>
  <p class="text-body-secondary small mx-auto" style="max-width:620px">Un esquema dice de qué partes se arma un hostname (país, sitio, sistema, ambiente, función, consecutivo…) y qué códigos vale cada parte. Con él, aquí escoges los códigos y Shikata te da el siguiente nombre libre.</p>
  <?php if (puede('admin')): ?><a class="btn btn-primary btn-sm" href="/nomenclatura/esquema">Crear esquema</a> <a class="btn btn-outline-primary btn-sm" href="/nomenclatura/esquema?ejemplo=1">Partir del ejemplo</a>
  <?php else: ?><p class="small mb-0">Pídele a un administrador que lo cree.</p><?php endif ?>
</div>
<?php return; endif ?>

<form method="post" action="/nomenclatura/reservar" id="fGen"><?= csrf_field() ?>
<div class="row g-3">
  <div class="col-lg-7">
    <div class="atl-card p-3">
      <div class="d-flex align-items-center gap-2 mb-3">
        <label class="small fw-semibold">Esquema</label>
        <select class="form-select form-select-sm w-auto" name="esquema" id="selEsq">
          <?php foreach ($esquemas as $e): ?><option value="<?= (int) $e['id'] ?>" <?= (int) $e['id'] === $sel ? 'selected' : '' ?>><?= e($e['nombre']) ?></option><?php endforeach ?>
        </select>
      </div>
      <?php foreach ($esquemas as $e): $id = (int) $e['id']; ?>
      <fieldset class="esq row g-2 small" data-esq="<?= $id ?>" <?= $id === $sel ? '' : 'hidden disabled' ?>>
        <?php if ($e['descripcion']): ?><div class="col-12 text-body-secondary"><?= e($e['descripcion']) ?></div><?php endif ?>
        <?php foreach ($e['def']['segmentos'] as $i => $s): ?>
          <div class="col-sm-6 col-xl-4">
            <label class="form-label mb-1"><span class="badge text-bg-light border me-1"><?= $i + 1 ?></span><?= e($s['nombre']) ?></label>
            <?php if ($s['tipo'] === 'lista'): ?>
              <select class="form-select form-select-sm cod" name="v[<?= e($s['clave']) ?>]" required>
                <option value="">— escoge —</option>
                <?php foreach ($s['valores'] as $v): ?><option value="<?= e($v['c']) ?>"><?= e($v['c']) ?><?= $v['d'] !== '' ? ' · ' . e($v['d']) : '' ?></option><?php endforeach ?>
              </select>
            <?php elseif ($s['tipo'] === 'numero'): ?>
              <select class="form-select form-select-sm cod" name="rango">
                <?php if ($s['rangos']): ?><option value="">Según los códigos escogidos</option><?php endif ?>
                <?php foreach ($s['rangos'] as $k => $r): ?><option value="<?= $k ?>"><?= sprintf('%0' . $s['ancho'] . 'd–%0' . $s['ancho'] . 'd', $r['desde'], $r['hasta']) ?><?= $r['d'] !== '' ? ' · ' . e($r['d']) : '' ?></option><?php endforeach ?>
                <?php if (!$s['rangos']): ?><option value="">Siguiente libre (<?= $s['ancho'] ?> dígitos)</option><?php endif ?>
              </select>
            <?php else: ?>
              <input class="form-control form-control-sm font-monospace text-uppercase cod" name="v[<?= e($s['clave']) ?>]" maxlength="<?= (int) $s['largo'] ?>" pattern="[A-Za-z0-9]{<?= (int) $s['largo'] ?>}" placeholder="<?= str_repeat('X', $s['largo']) ?>" required>
            <?php endif ?>
          </div>
        <?php endforeach ?>
        <?php if (N::tieneNumero($e['def'])): ?>
          <div class="col-sm-6 col-xl-4"><label class="form-label mb-1">¿Cuántos?</label><input class="form-control form-control-sm cod" type="number" name="cantidad" min="1" max="50" value="1"></div>
        <?php endif ?>
      </fieldset>
      <?php endforeach ?>
    </div>

    <div class="atl-card p-3 mt-3">
      <h6 class="mb-2">Datos del nombre</h6>
      <div class="row g-2 small">
        <div class="col-md-6"><label class="form-label mb-1">Descripción / para qué es</label><input class="form-control form-control-sm" name="descripcion" maxlength="300" required></div>
        <div class="col-md-3"><label class="form-label mb-1">Folio (CRQ, WO…)</label><input class="form-control form-control-sm" name="ticket" maxlength="60"></div>
        <div class="col-md-3"><label class="form-label mb-1">Grupo</label><input class="form-control form-control-sm" name="grupo" list="lGrupos" maxlength="80"></div>
        <div class="col-md-6"><label class="form-label mb-1">Solicitante</label><input class="form-control form-control-sm" name="solicitante" maxlength="120"></div>
        <div class="col-md-6"><label class="form-label mb-1">Notas</label><input class="form-control form-control-sm" name="notas" maxlength="2000"></div>
      </div>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="atl-card p-3 position-sticky" style="top:1rem">
      <h6 class="mb-2"><i class="bi bi-eye me-1"></i>Vista previa</h6>
      <div id="prev" class="font-monospace fs-4 fw-bold text-primary mb-1">—</div>
      <div id="prevSig" class="small text-body-secondary mb-2"></div>
      <div id="prevInfo" class="small mb-3"></div>
      <?php if (puede('operador')): ?>
      <div class="d-flex gap-2">
        <button class="btn btn-primary btn-sm" name="estado" value="reservado" id="bRes" disabled><i class="bi bi-bookmark me-1"></i>Reservar</button>
        <button class="btn btn-outline-success btn-sm" name="estado" value="asignado" id="bAsig" disabled title="Para cuando el servidor ya se creó con ese nombre"><i class="bi bi-check-circle me-1"></i>Registrar como asignado</button>
      </div>
      <p class="small text-body-secondary mt-2 mb-0">El consecutivo se vuelve a calcular al guardar, así que dos personas no se llevan el mismo. Cuenta como ocupado todo lo del registro (también los dados de baja: un nombre no se recicla) y lo que ya existe en VMware, GCP o el inventario.</p>
      <?php else: ?><p class="small text-body-secondary mb-0">Con rol Consulta solo ves la vista previa.</p><?php endif ?>
    </div>
  </div>
</div>
</form>
<datalist id="lGrupos"><?php foreach ($grupos as $g): if ($g !== '—'): ?><option value="<?= e($g) ?>"><?php endif; endforeach ?></datalist>

<script>
(() => {
  const f = document.getElementById('fGen'), sel = document.getElementById('selEsq');
  const prev = document.getElementById('prev'), sig = document.getElementById('prevSig'), info = document.getElementById('prevInfo');
  const btns = [document.getElementById('bRes'), document.getElementById('bAsig')].filter(Boolean);
  const esc = s => String(s).replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
  let t = null, ultimo = 0;
  const activo = () => f.querySelector(`fieldset.esq[data-esq="${sel.value}"]`);
  const calcular = async () => {
    const fs = activo(); if (!fs) return;
    const faltan = [...fs.querySelectorAll('select[name^="v["],input[name^="v["]')].some(x => !x.value);
    btns.forEach(b => b.disabled = true);
    if (faltan) { prev.textContent = '—'; sig.textContent = ''; info.innerHTML = '<span class="text-body-secondary">Escoge todos los códigos.</span>'; return; }
    const q = new URLSearchParams({ esquema: sel.value });
    fs.querySelectorAll('.cod').forEach(x => { if (x.name && x.value !== '') q.append(x.name, x.value.toUpperCase()); });
    const yo = ++ultimo;
    const r = await fetch('/nomenclatura/siguiente?' + q, { headers: { Accept: 'application/json' } }).then(r => r.json()).catch(() => ({ error: 'No se pudo calcular.' }));
    if (yo !== ultimo) return;
    if (r.error) { prev.textContent = '—'; sig.textContent = ''; info.innerHTML = '<span class="text-danger">' + esc(r.error) + '</span>'; return; }
    prev.innerHTML = r.hostnames.map(esc).join('<br>');
    sig.textContent = r.significado || '';
    if (r.rango) info.innerHTML = `Rango <b>${esc(r.rango.d || 'sin nombre')}</b> (${r.rango.desde}–${r.rango.hasta}): ${r.ocupados} ocupado(s) con estos mismos códigos.`;
    else info.innerHTML = r.registrado ? '<span class="text-danger">Ese nombre ya está registrado.</span>' : 'Nombre libre.';
    btns.forEach(b => b.disabled = !!r.registrado);
  };
  const pedir = () => { clearTimeout(t); t = setTimeout(calcular, 200); };
  sel.addEventListener('change', () => {
    f.querySelectorAll('fieldset.esq').forEach(fs => { const on = fs.dataset.esq === sel.value; fs.hidden = !on; fs.disabled = !on; });
    pedir();
  });
  f.addEventListener('input', ev => { if (ev.target.closest('fieldset.esq')) pedir(); });
  f.addEventListener('change', ev => { if (ev.target.closest('fieldset.esq')) pedir(); });
  calcular();
})();
</script>
