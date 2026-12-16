<?php
use App\Services\Accesos;
$tab = 'cuentas'; $conSis = true; $repTipo = 'privilegiadas'; require __DIR__ . '/_tabs.php';
$selec = puede('admin') && !$todas;   // marcar cuentas para autorizarlas
$porSev = array_count_values(array_column($rows, 'severidad'));
?>
<div class="atl-card">
  <div class="card-header d-flex flex-wrap align-items-center gap-2">
    <span><i class="bi bi-person-exclamation me-2"></i><?= $todas ? 'Todas las cuentas revisadas' : 'Cuentas que llegan a root o pueden escalar' ?></span>
    <small class="text-body-secondary"><?= count($rows) ?> en <?= count(array_unique(array_column($rows, 'servidor_id'))) ?> de <?= (int) $escaneados ?> servidor(es) · sin contar root<?php if ($nAut && !$todas): ?> · <a href="/accesos/autorizadas"><?= (int) $nAut ?> <span>autorizadas aparte</span></a><?php endif ?></small>
    <?php if ($selec): ?><button type="button" class="btn btn-sm btn-primary" id="btnAut" disabled><i class="bi bi-person-check me-1"></i>Autorizar <span id="nSel"></span></button><?php endif ?>
    <div class="btn-group btn-group-sm ms-auto" id="chips">
      <button type="button" class="btn btn-primary" data-f="">Todas</button>
      <?php foreach (Accesos::SEVERIDADES as $k => [$t]): if (empty($porSev[$k])) continue; ?><button type="button" class="btn btn-outline-secondary" data-f="<?= $k ?>"><?= e($t) ?> (<?= (int) $porSev[$k] ?>)</button><?php endforeach ?>
    </div>
    <a class="btn btn-sm btn-outline-secondary" href="/accesos/cuentas<?= $todas ? '' : '?todas=1' ?>"><?= $todas ? 'Solo privilegiadas' : 'Ver todas' ?></a>
  </div>
  <table class="table table-sm table-hover mb-0 small align-middle atl-dt atl-izq" data-pagina="50" id="tC">
    <thead class="table-light"><tr><?php if ($selec): ?><th class="no-orden"><input type="checkbox" class="form-check-input" id="selTodas" aria-label="Marcar todas"></th><?php endif ?><th>Servidor</th><th>Cuenta</th><th>Severidad</th><th>Nivel real</th><th>Rol esperado</th><th>Vía</th><th>Vigencia</th><th>Comandos a revisar</th></tr></thead>
    <tbody><?php foreach ($rows as $u): if ($u['usuario'] === 'root' && !$todas) continue; [$sn, $sc] = Accesos::SEVERIDADES[$u['severidad']] ?? [$u['severidad'], 'secondary']; [$nn, $nc] = Accesos::NIVELES[$u['nivel']] ?? [$u['nivel'], 'secondary']; [$vn, $vc] = Accesos::VIGENCIAS[$u['vig']]; $m = $map[$u['servidor_id']] ?? []; ?>
      <tr data-sev="<?= e($u['severidad']) ?>">
        <?php if ($selec): ?><td><input type="checkbox" class="form-check-input selC" value="<?= (int) $u['id'] ?>" data-usuario="<?= e($u['usuario']) ?>" data-host="<?= e($u['host']) ?>" aria-label="Marcar <?= e($u['usuario']) ?>"></td><?php endif ?>
        <td><a class="fw-semibold text-decoration-none" href="/accesos/servidor?id=<?= (int) $u['servidor_id'] ?>"><?= e($u['host']) ?></a><?= !empty($m['prod']) ? ' <span class="badge text-bg-danger">PROD</span>' : '' ?><div class="text-body-secondary"><?= e($m['sitio'] ?? '') ?></div></td>
        <td><b><?= e($u['usuario']) ?></b> <span class="text-body-secondary">uid <?= e((string) $u['uid']) ?></span></td>
        <td data-order="<?= Accesos::SEVERIDADES[$u['severidad']][2] ?? 9 ?>"><span class="badge text-bg-<?= $sc ?><?= $sc === 'light' ? ' border' : '' ?>"><?= e($sn) ?></span><?= $u['hallazgo'] ? '<div class="text-body-secondary" style="max-width:240px;white-space:normal">' . e($u['hallazgo']) . '</div>' : '' ?></td>
        <td data-order="<?= -(Accesos::NIVELES[$u['nivel']][2] ?? 0) ?>"><span class="badge text-bg-<?= $nc ?><?= $nc === 'light' ? ' border' : '' ?>"><?= e($nn) ?></span><?= $u['nopasswd'] ? ' <span class="badge text-bg-light border">NOPASSWD</span>' : '' ?></td>
        <td><?= e($u['rol_esperado'] ?: 'Sin definir') ?><?= $u['plantilla'] && $u['plantilla'] !== '-' ? '<div class="text-body-secondary">' . e($u['plantilla']) . '</div>' : '' ?></td>
        <td><?= e($u['via'] === 'no' ? 'shell / UID' : $u['via']) ?></td>
        <td><span class="badge text-bg-<?= $vc ?>"><?= e($vn) ?></span></td>
        <td style="white-space:normal;min-width:220px"><?= $u['nivel'] === 'PARCIAL_REVISAR' ? '<span class="text-warning-emphasis">' . e(implode(', ', json_decode((string) $u['revisar_cmds'], true) ?: [])) . '</span>' : '' ?></td>
      </tr>
    <?php endforeach ?></tbody>
  </table>
</div>
<?php if ($selec) { $de = 'cuentas'; require __DIR__ . '/_autorizar.php'; } ?>
<?php ob_start() ?>
<script>
(() => {
  const dt = window.jQuery && jQuery.fn.dataTable.isDataTable('#tC') ? jQuery('#tC').DataTable() : null; let f = '';
  if (dt) jQuery.fn.dataTable.ext.search.push((s, d, i) => s.nTable.id !== 'tC' || !f || dt.row(i).node().dataset.sev === f);
  document.querySelectorAll('#chips [data-f]').forEach(b => b.addEventListener('click', () => { f = b.dataset.f;
    document.querySelectorAll('#chips [data-f]').forEach(x => x.className = 'btn ' + (x === b ? 'btn-primary' : 'btn-outline-secondary')); dt?.draw(); }));
  if (!window.abrirAutorizar) return;
  // Marcar cuentas (también las de otras páginas de la tabla; «todas» = las que se ven con el filtro)
  const el = id => document.getElementById(id), SEL = new Map();
  const filtradas = () => dt ? dt.rows({search: 'applied'}).nodes().toArray().map(tr => tr.querySelector('.selC')).filter(Boolean) : [...document.querySelectorAll('.selC')];
  const poner = (c, on) => { c.checked = on; on ? SEL.set(c.value, {...c.dataset}) : SEL.delete(c.value); };
  const cuenta = () => { const l = filtradas(), k = l.filter(c => SEL.has(c.value)).length, t = el('selTodas'); el('btnAut').disabled = !SEL.size; el('nSel').textContent = SEL.size ? `(${SEL.size})` : ''; t.checked = l.length > 0 && k === l.length; t.indeterminate = k > 0 && k < l.length; };
  document.addEventListener('change', e => { if (e.target.classList.contains('selC')) { poner(e.target, e.target.checked); cuenta(); } });
  el('selTodas').addEventListener('change', e => { filtradas().forEach(c => poner(c, e.target.checked)); cuenta(); });
  dt?.on('draw', cuenta);
  el('btnAut').addEventListener('click', () => abrirAutorizar({sel: [...SEL].map(([id, d]) => ({id, ...d}))}));
  cuenta();
})();
</script>
<?php $scripts = ($scripts ?? '') . ob_get_clean() ?>
