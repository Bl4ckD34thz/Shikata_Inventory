<?php
use App\Services\Nomenclatura as N;
require __DIR__ . '/_tabs.php';
$segs = $e['def']['segmentos'];
$alc = $e['def']['alcance'] ?? [];
$fila = function (array $s, int $i) use ($alc) { ob_start(); ?>
  <tr class="seg">
    <td class="text-center align-middle"><span class="badge text-bg-light border num"><?= $i + 1 ?></span><div class="btn-group-vertical btn-group-sm mt-1"><button type="button" class="btn btn-outline-secondary py-0 sube" title="Subir">▲</button><button type="button" class="btn btn-outline-secondary py-0 baja" title="Bajar">▼</button></div></td>
    <td><input type="hidden" name="seg_clave[]" value="<?= e($s['clave'] ?? '') ?>">
      <input class="form-control form-control-sm mb-1" name="seg_nombre[]" value="<?= e($s['nombre'] ?? '') ?>" placeholder="p. ej. Ambiente" maxlength="60">
      <select class="form-select form-select-sm mb-1 tipo" name="seg_tipo[]"><?php foreach (N::TIPOS as $k => $t): ?><option value="<?= $k ?>" <?= ($s['tipo'] ?? 'lista') === $k ? 'selected' : '' ?>><?= $t ?></option><?php endforeach ?></select>
      <div class="input-group input-group-sm mb-1 ancho"><span class="input-group-text">Largo</span><input class="form-control" type="number" min="1" max="20" name="seg_ancho[]" value="<?= (int) ($s['ancho'] ?? $s['largo'] ?? 4) ?>"></div>
      <div class="form-check small alc"><input class="form-check-input" type="checkbox" value="1" <?= ($s['tipo'] ?? 'lista') !== 'numero' && (in_array($s['clave'] ?? '', $alc, true) || !($s['clave'] ?? '')) ? 'checked' : '' ?>><input type="hidden" name="seg_alcance[]" value=""><label class="form-check-label" title="Marcado: el consecutivo se cuenta por separado para cada código de esta parte. Desmarcado: esta parte no importa para el consecutivo">Separa el consecutivo</label></div>
    </td>
    <td><textarea class="form-control form-control-sm font-monospace vals" name="seg_valores[]" rows="5" placeholder=""><?= e(($s['tipo'] ?? '') ? N::textoSegmento($s) : '') ?></textarea><div class="form-text ayuda"></div></td>
    <td class="align-middle"><button type="button" class="btn btn-sm btn-outline-danger quita" title="Quitar"><i class="bi bi-x-lg"></i></button></td>
  </tr>
<?php return ob_get_clean(); };
?>
<form method="post" action="/admin/nomenclatura/esquema/guardar" id="fEsq"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $e['id'] ?>">
<div class="atl-card p-3 mb-3">
  <div class="row g-2 small">
    <div class="col-md-4"><label class="form-label mb-1">Nombre del esquema</label><input class="form-control form-control-sm" name="nombre" value="<?= e($e['nombre']) ?>" maxlength="80" required placeholder="p. ej. Formato 2024"></div>
    <div class="col-md-6"><label class="form-label mb-1">Descripción</label><input class="form-control form-control-sm" name="descripcion" value="<?= e($e['descripcion']) ?>" maxlength="500" placeholder="Desde cuándo aplica, quién lo aprobó…"></div>
    <div class="col-md-2 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" name="activo" value="1" id="cAct" <?= $e['activo'] ? 'checked' : '' ?>><label class="form-check-label" for="cAct">Activo</label></div></div>
  </div>
</div>
<div class="atl-card p-0 mb-3">
  <div class="p-3 pb-2 small text-body-secondary">Las partes del nombre <b>en orden</b>. <b>Lista de códigos:</b> un código por línea, <code>PR = Producción</code>. <b>Consecutivo:</b> el largo en dígitos y, si quieres, rangos por línea, <code>0001-1999 = Producción</code> (si el texto del rango es igual al de un código escogido, el generador usa ese rango solo). <b>Texto libre:</b> letras o números de largo fijo. Solo puede haber un consecutivo.</div>
  <table class="table table-sm align-top mb-0 small" id="tSeg">
    <thead><tr><th style="width:60px">#</th><th style="width:260px">Parte</th><th>Códigos o rangos</th><th style="width:50px"></th></tr></thead>
    <tbody><?php foreach ($segs as $i => $s) echo $fila($s, $i); ?></tbody>
  </table>
  <div class="p-2"><button type="button" class="btn btn-sm btn-outline-primary" id="bMas"><i class="bi bi-plus-lg me-1"></i>Agregar parte</button></div>
</div>
<div class="atl-card p-3 mb-3 small"><b>Vista previa:</b> <code id="ejEsq" class="fs-6">—</code></div>
<div class="d-flex gap-2"><button class="btn btn-primary btn-sm">Guardar esquema</button><a class="btn btn-outline-secondary btn-sm" href="/nomenclatura/esquemas">Cancelar</a>
  <span class="small text-body-secondary align-self-center">Al guardar, los nombres del registro se vuelven a leer con los esquemas nuevos.</span></div>
</form>
<template id="tplSeg"><?= $fila(['clave' => '', 'nombre' => '', 'tipo' => 'lista', 'valores' => []], 0) ?></template>

<script>
(() => {
  const tb = document.querySelector('#tSeg tbody'), tpl = document.getElementById('tplSeg');
  const AY = { lista: 'Un código por línea: CÓDIGO = significado', numero: 'Rangos opcionales por línea: 0001-1999 = Producción', texto: 'Letras o números del largo indicado' };
  const arreglar = () => {
    [...tb.rows].forEach((tr, i) => {
      tr.querySelector('.num').textContent = i + 1;
      const t = tr.querySelector('.tipo').value;
      tr.querySelector('.ancho').hidden = t === 'lista';
      tr.querySelector('.ancho .input-group-text').textContent = t === 'numero' ? 'Dígitos' : 'Largo';
      tr.querySelector('.alc').hidden = t === 'numero';
      tr.querySelector('.vals').hidden = t === 'texto';
      tr.querySelector('.ayuda').textContent = AY[t];
      tr.querySelector('.alc input[type=hidden]').value = tr.querySelector('.alc input[type=checkbox]').checked ? '1' : '';
    });
    // Vista previa con el primer código de cada lista
    let ej = '';
    [...tb.rows].forEach(tr => {
      const t = tr.querySelector('.tipo').value, n = Number(tr.querySelector('.ancho input').value || 1);
      if (t === 'lista') ej += (tr.querySelector('.vals').value.split('\n').map(l => l.split(/[=:]/)[0].trim()).find(Boolean) || '?').toUpperCase();
      else if (t === 'numero') { const m = tr.querySelector('.vals').value.match(/(\d+)\s*[-–]/); ej += String(m ? Number(m[1]) : 1).padStart(n, '0'); }
      else ej += 'X'.repeat(n);
    });
    document.getElementById('ejEsq').textContent = ej || '—';
  };
  tb.addEventListener('click', ev => {
    const tr = ev.target.closest('tr'); if (!tr) return;
    if (ev.target.closest('.quita')) { if (tb.rows.length > 1) tr.remove(); }
    else if (ev.target.closest('.sube') && tr.previousElementSibling) tb.insertBefore(tr, tr.previousElementSibling);
    else if (ev.target.closest('.baja') && tr.nextElementSibling) tb.insertBefore(tr.nextElementSibling, tr);
    arreglar();
  });
  tb.addEventListener('input', arreglar); tb.addEventListener('change', arreglar);
  document.getElementById('bMas').addEventListener('click', () => { tb.appendChild(tpl.content.cloneNode(true)); arreglar(); });
  document.getElementById('fEsq').addEventListener('submit', arreglar);
  arreglar();
})();
</script>
