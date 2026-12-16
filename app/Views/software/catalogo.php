<?php
use App\Services\Software;
$tab = 'catalogo'; $conSis = true; $repTipo = ['no_permitido' => 'no_permitido', 'excepcion' => 'no_permitido', 'revisar' => 'revisar'][$est] ?? 'inventario'; require __DIR__ . '/_tabs.php';
$adm = puede('admin');
?>
<div class="d-flex flex-wrap gap-1 mb-3">
  <a class="btn btn-sm <?= $est === '' ? 'btn-primary' : 'btn-outline-secondary' ?>" href="/software/catalogo">Todo (<?= (int) $total ?>)</a>
  <?php foreach (Software::ESTADOS as $k => [$t, , $i]): ?>
    <a class="btn btn-sm <?= $est === $k ? 'btn-primary' : 'btn-outline-secondary' ?>" href="/software/catalogo?estado=<?= $k ?>"><i class="bi bi-<?= $i ?> me-1"></i><?= $t ?> (<?= (int) $n[$k] ?>)</a>
  <?php endforeach ?>
</div>
<?php if ($adm): ?><form method="post" action="/admin/software/marcar" id="fMar"><?= csrf_field() ?><input type="hidden" name="volver" value="/software/catalogo<?= $est ? '?estado=' . $est : '' ?>"><input type="hidden" name="decision" id="dec"><div id="selHid"></div><?php endif ?>
<div class="atl-card">
  <div class="card-header d-flex flex-wrap align-items-center gap-2"><span><i class="bi bi-box-seam me-2"></i>Software distinto</span><small class="text-body-secondary" id="selCuenta"></small>
    <?php if ($adm): ?>
    <div class="ms-auto d-flex flex-wrap gap-1"><input class="form-control form-control-sm" style="width:220px" name="motivo" maxlength="300" placeholder="Motivo (opcional)" aria-label="Motivo">
      <button type="button" class="btn btn-sm btn-success bDec" data-d="permitido" disabled><i class="bi bi-check-circle me-1"></i>Permitir</button>
      <button type="button" class="btn btn-sm btn-danger bDec" data-d="no_permitido" disabled><i class="bi bi-x-octagon me-1"></i>No permitir</button>
      <button type="button" class="btn btn-sm btn-outline-secondary bDec" data-d="revisar" disabled>Quitar decisión</button></div>
    <?php endif ?></div>
  <table class="table table-sm table-hover align-middle mb-0 small atl-dt atl-izq" data-pagina="50" id="tCat">
    <thead class="table-light"><tr><?php if ($adm): ?><th class="no-orden"><input type="checkbox" class="form-check-input" id="selTodas" aria-label="Marcar todos"></th><?php endif ?><th>Clasificación</th><th>Software</th><th>Editor</th><th>Sistema</th><th>Servidores</th><th>Versiones</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $c): $ver = $est === 'excepcion' ? 'excepcion' : ($c['estado'] === 'no_permitido' && $c['exc'] >= $c['srv'] ? 'excepcion' : $c['estado']); ?>
      <tr><?php if ($adm): ?><td><input type="checkbox" class="form-check-input selS" value="<?= (int) $c['id'] ?>" aria-label="Marcar <?= e($c['nombre']) ?>"></td><?php endif ?>
        <td><?= $badgeSw($ver) ?></td>
        <td><a class="fw-semibold text-decoration-none" href="/software/producto?id=<?= (int) $c['id'] ?>"><?= e($c['nombre']) ?></a></td>
        <td><?= e($c['editor']) ?: '<span class="text-body-tertiary">sin editor</span>' ?></td><td><?= $c['sistema'] === 'windows' ? 'Windows' : 'Linux' ?></td>
        <td data-order="<?= (int) $c['srv'] ?>"><?= (int) $c['srv'] ?><?= $c['exc'] ? ' <span class="text-body-secondary">(' . (int) $c['exc'] . ' con excepción)</span>' : '' ?></td>
        <td data-order="<?= (int) $c['nver'] ?>"><?= $c['nver'] > 1 ? (int) $c['nver'] . ' versiones' : e((string) $c['ver1']) ?></td></tr>
    <?php endforeach ?>
    </tbody>
  </table>
</div><?php if ($adm): ?></form><?php endif ?>
<?php if ($adm): ob_start() ?>
<script>
(() => {
  const el = id => document.getElementById(id), SEL = new Set();
  const dt = window.jQuery && jQuery.fn.dataTable.isDataTable('#tCat') ? jQuery('#tCat').DataTable() : null;
  const filtradas = () => dt ? dt.rows({search: 'applied'}).nodes().toArray().map(tr => tr.querySelector('.selS')).filter(Boolean) : [...document.querySelectorAll('.selS')];
  const cuenta = () => { el('selCuenta').textContent = SEL.size ? SEL.size + ' marcados' : ''; document.querySelectorAll('.bDec').forEach(b => b.disabled = !SEL.size);
    const f = filtradas(), k = f.filter(c => SEL.has(c.value)).length, t = el('selTodas'); t.checked = f.length > 0 && k === f.length; t.indeterminate = k > 0 && k < f.length; };
  const poner = (c, on) => { c.checked = on; on ? SEL.add(c.value) : SEL.delete(c.value); };
  document.addEventListener('change', e => { if (e.target.classList.contains('selS')) { poner(e.target, e.target.checked); cuenta(); } });
  el('selTodas').addEventListener('change', e => { filtradas().forEach(c => poner(c, e.target.checked)); cuenta(); });
  dt?.on('draw', () => { document.querySelectorAll('.selS').forEach(c => c.checked = SEL.has(c.value)); cuenta(); });
  document.querySelectorAll('.bDec').forEach(b => b.addEventListener('click', () => {
    if (SEL.size > 900) { alert('Marca hasta 900 por vez, o crea una regla por editor en «Política».'); return; }   // límite de campos de PHP (max_input_vars)
    el('dec').value = b.dataset.d;
    document.querySelectorAll('#fMar .selS').forEach(c => c.removeAttribute('name'));
    el('selHid').innerHTML = [...SEL].map(i => `<input type="hidden" name="cats[]" value="${Number(i)}">`).join('');
    el('fMar').submit();
  }));
  cuenta();
})();
</script>
<?php $scripts = ($scripts ?? '') . ob_get_clean(); endif ?>
