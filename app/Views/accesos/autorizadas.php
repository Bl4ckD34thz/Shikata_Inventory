<?php
use App\Services\Accesos;
$tab = 'autorizadas'; $conSis = true; $repTipo = 'autorizadas'; require __DIR__ . '/_tabs.php';
$admin = puede('admin'); $hoy = date('Y-m-d'); $pronto = date('Y-m-d', strtotime('+30 days'));
?>
<div class="atl-card mb-3">
  <div class="card-header d-flex flex-wrap align-items-center gap-2"><span><i class="bi bi-person-check me-2"></i>Permisos para tener root</span>
    <small class="text-body-secondary"><?= count($permisos) ?></small>
    <?php if ($admin): ?><button type="button" class="btn btn-sm btn-primary ms-auto" id="btnNuevo"><i class="bi bi-plus-lg me-1"></i>Agregar</button><?php endif ?></div>
  <div class="px-3 py-2 small text-body-secondary border-bottom">Estas cuentas no salen en Cuentas privilegiadas ni cuentan como hallazgo mientras su permiso esté vigente. Para autorizar varias de una vez, márcalas en <a href="/accesos/cuentas">Cuentas privilegiadas</a>.</div>
  <?php if ($permisos): ?>
  <table class="table table-sm table-hover mb-0 small align-middle atl-dt atl-izq" data-pagina="25">
    <thead class="table-light"><tr><th>Cuenta</th><th>Dónde vale</th><th>Autorizado para</th><th>Motivo</th><th>Vence</th><th title="Servidores donde hoy usa este permiso">En uso</th><th>Autorizó</th><?php if ($admin): ?><th class="no-orden"></th><?php endif ?></tr></thead>
    <tbody><?php foreach ($permisos as $x): $donde = $x['servidor_id'] ? (string) $x['hostname'] : 'Todos los servidores'; $ya = $x['vence'] && $x['vence'] < $hoy; ?>
      <tr><td><b><?= e($x['usuario']) ?></b></td>
        <td><?= $x['servidor_id'] ? '<a class="text-decoration-none" href="/accesos/servidor?id=' . (int) $x['servidor_id'] . '">' . e($donde) . '</a>' : '<span class="badge text-bg-primary">Todos los servidores</span>' ?></td>
        <td><?= e(Accesos::AUTORIZA[$x['nivel']] ?? $x['nivel']) ?></td>
        <td style="white-space:normal"><?= e($x['motivo']) ?><?= $x['folio'] ? '<div class="text-body-secondary">' . e($x['folio']) . '</div>' : '' ?></td>
        <td data-order="<?= e($x['vence'] ?: '9999') ?>"><?php if (!$x['vence']): ?><span class="text-body-secondary">sin vencimiento</span><?php else: ?><?= fecha($x['vence']) ?><?php if ($ya): ?> <span class="badge text-bg-danger">Vencido</span><?php elseif ($x['vence'] <= $pronto): ?> <span class="badge text-bg-warning">Por vencer</span><?php endif ?><?php endif ?></td>
        <td><?= (int) ($en[$x['id']] ?? 0) ?></td>
        <td data-order="<?= e((string) $x['creado_en']) ?>"><?= e((string) $x['creado_por']) ?><div class="text-body-secondary"><?= fecha($x['creado_en'], true) ?></div></td>
        <?php if ($admin): ?><td class="text-end text-nowrap"><button type="button" class="btn btn-sm btn-link p-0 me-2" data-editar="<?= e(json_encode(['id' => (int) $x['id'], 'usuario' => $x['usuario'], 'donde' => $donde, 'nivel' => $x['nivel'], 'motivo' => $x['motivo'], 'folio' => $x['folio'], 'vence' => $ya ? null : $x['vence']], JSON_UNESCAPED_UNICODE)) ?>" title="Editar o renovar" aria-label="Editar o renovar"><i class="bi bi-pencil"></i></button>
          <button type="button" class="btn btn-sm btn-link p-0 text-danger" data-quitar="<?= (int) $x['id'] ?>" data-nombre="<?= e($x['usuario'] . ' · ' . $donde) ?>" title="Quitar" aria-label="Quitar"><i class="bi bi-trash"></i></button></td><?php endif ?></tr>
    <?php endforeach ?></tbody>
  </table>
  <?php else: ?><div class="p-4 text-center text-body-secondary">Todavía no hay cuentas autorizadas.</div><?php endif ?>
</div>

<?php if ($rows): ?>
<div class="atl-card">
  <div class="card-header d-flex align-items-center gap-2"><span><i class="bi bi-list-check me-2"></i>Dónde están hoy</span><small class="text-body-secondary"><?= count($rows) ?> en <?= count(array_unique(array_column($rows, 'servidor_id'))) ?> servidor(es)</small></div>
  <table class="table table-sm table-hover mb-0 small align-middle atl-dt atl-izq" data-pagina="50">
    <thead class="table-light"><tr><th>Servidor</th><th>Cuenta</th><th>Nivel real</th><th>Motivo</th><th>Permiso hasta</th><th>Vigencia</th><th>Último acceso</th></tr></thead>
    <tbody><?php foreach ($rows as $u): [$nn, $nc] = Accesos::NIVELES[$u['nivel']] ?? [$u['nivel'], 'secondary']; [$vn, $vc] = Accesos::VIGENCIAS[$u['vig']]; $m = $map[$u['servidor_id']] ?? []; ?>
      <tr><td><a class="fw-semibold text-decoration-none" href="/accesos/servidor?id=<?= (int) $u['servidor_id'] ?>"><?= e($u['host']) ?></a><?= !empty($m['prod']) ? ' <span class="badge text-bg-danger">PROD</span>' : '' ?><div class="text-body-secondary"><?= e($m['sitio'] ?? '') ?></div></td>
        <td><b><?= e($u['usuario']) ?></b> <span class="text-body-secondary">uid <?= e((string) $u['uid']) ?></span></td>
        <td><span class="badge text-bg-<?= $nc ?>"><?= e($nn) ?></span><?= $u['nopasswd'] ? ' <span class="badge text-bg-light border">NOPASSWD</span>' : '' ?></td>
        <td style="white-space:normal"><?= e($u['hallazgo']) ?></td>
        <td data-order="<?= e($u['exc']['vence'] ?? '9999') ?>"><?= !empty($u['exc']['vence']) ? fecha($u['exc']['vence']) : '<span class="text-body-secondary">sin vencimiento</span>' ?></td>
        <td><span class="badge text-bg-<?= $vc ?>"><?= e($vn) ?></span></td>
        <td class="text-body-secondary" style="max-width:200px;white-space:normal"><?= e(str_contains((string) $u['ultimo_login'], 'Never') ? 'nunca' : (string) $u['ultimo_login']) ?></td></tr>
    <?php endforeach ?></tbody>
  </table>
</div>
<?php endif ?>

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
