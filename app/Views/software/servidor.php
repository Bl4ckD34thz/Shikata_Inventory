<?php
use App\Services\Software;
$tab = 'servidor'; $repTipo = 'inventario'; $repQs = '&id=' . (int) $s['id']; require __DIR__ . '/_tabs.php';
$u = $hist[0] ?? null; $adm = puede('admin');
$n = array_fill_keys(array_keys(Software::ESTADOS), 0); foreach ($rows as $r) $n[$r['estado']]++;
$ord = array_flip(array_keys(Software::ESTADOS));
usort($rows, fn($a, $b) => [$ord[$a['estado']], mb_strtolower($a['nombre'])] <=> [$ord[$b['estado']], mb_strtolower($b['nombre'])]);
?>
<div class="atl-card p-3 mb-3"><div class="d-flex flex-wrap align-items-center gap-3">
  <div><h5 class="mb-0"><i class="bi bi-hdd me-2"></i><?= e($s['hostname']) ?><?= !empty($amb['prod']) ? ' <span class="badge text-bg-danger fs-6 align-middle">PROD</span>' : '' ?></h5>
    <small class="text-body-secondary"><code><?= e((string) $s['ip_acceso']) ?></code><?= $amb ? ' · ' . e($amb['sitio']) : '' ?> · <?= e((string) $s['so']) ?><?= $u ? ' · último escaneo ' . fecha($u['fecha'], true) : '' ?></small></div>
  <div class="ms-auto d-flex flex-wrap gap-2"><?php foreach ($n as $k => $v): ?><span><?= $badgeSw($k) ?> <b><?= $v ?></b></span><?php endforeach ?></div>
  <a class="btn btn-sm btn-outline-secondary" href="/descubrimiento/servidor?id=<?= (int) $s['id'] ?>"><i class="bi bi-radar me-1"></i>Qué corre</a>
</div></div>
<?php if (!$u): ?><div class="alert alert-info">Este servidor no tiene escaneos de software. Márcalo en <a href="/software">Software instalado</a> y dale <b>Escanear software</b>.</div><?php endif ?>
<?php if ($u && $u['estado'] !== 'ok'): ?><div class="alert alert-danger"><i class="bi bi-x-circle me-1"></i>El último escaneo falló: <?= e((string) $u['error']) ?><?= $rows ? '<div>Abajo está lo del último escaneo bueno.</div>' : '' ?></div><?php endif ?>
<?php if ($rows): ?>
<div class="atl-card mb-3"><div class="card-header"><i class="bi bi-box-seam me-2"></i>Todo lo instalado</div>
  <table class="table table-sm table-hover align-middle mb-0 small atl-dt atl-izq" data-pagina="50"><thead class="table-light"><tr><th>Clasificación</th><th>Software</th><th>Versión</th><th>Editor</th><th>Instalado el</th><th>Origen</th><th>Motivo</th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?>
    <tr><td data-order="<?= $ord[$r['estado']] ?>"><?= $badgeSw($r['estado']) ?></td>
      <td><a class="fw-semibold text-decoration-none" href="/software/producto?id=<?= (int) $r['catalogo_id'] ?>"><?= e($r['nombre']) ?></a><?= $r['ruta'] ? '<div><code class="small" style="word-break:break-all">' . e($r['ruta']) . '</code></div>' : '' ?></td>
      <td><?= e((string) $r['version']) ?><?= $r['arch'] ? ' <span class="text-body-secondary" style="font-feature-settings:\'calt\' 0">' . e($r['arch']) . '</span>' : '' ?></td><td><?= e($r['editor']) ?></td>
      <td data-order="<?= e((string) $r['instalado_en']) ?>"><?= fecha($r['instalado_en']) ?></td><td><?= e(Software::origen($r['origen'])) ?></td>
      <td style="white-space:normal"><?php if ($r['estado'] === 'excepcion'): ?><?= e((string) $r['exc_motivo']) ?> <span class="text-body-secondary"><?= e((string) $r['exc_folio']) ?> · vence <?= fecha($r['exc_vence']) ?></span><?php else: ?><?= e((string) $r['motivo']) ?><?php endif ?>
        <?php if ($adm && $r['estado'] === 'no_permitido'): ?> <button type="button" class="btn btn-sm btn-outline-primary py-0 bExc" data-cat="<?= (int) $r['catalogo_id'] ?>" data-nombre="<?= e($r['nombre']) ?>">Excepción</button><?php endif ?></td></tr>
  <?php endforeach ?>
  </tbody></table></div>
<?php endif ?>
<?php if ($cambios): ?>
<div class="atl-card mb-3"><div class="card-header"><i class="bi bi-arrow-left-right me-2"></i>Cambios detectados (último año)</div>
  <table class="table table-sm align-middle mb-0 small atl-dt atl-izq" data-pagina="25"><thead class="table-light"><tr><th>Detectado</th><th>Cambio</th><th>Software</th><th>Antes</th><th>Después</th></tr></thead><tbody>
  <?php foreach ($cambios as $k): ?><tr><td data-order="<?= e($k['fecha']) ?>"><?= fecha($k['fecha'], true) ?></td><td><span class="badge text-bg-<?= Software::CAMBIOS[$k['tipo']][1] ?>"><?= Software::CAMBIOS[$k['tipo']][0] ?></span></td><td><?= e($k['nombre']) ?></td><td><?= e((string) $k['antes']) ?></td><td><?= e((string) $k['despues']) ?></td></tr><?php endforeach ?>
  </tbody></table></div>
<?php endif ?>
<?php if ($adm): ?>
<div class="modal fade" id="mExc" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><form method="post" action="/admin/software/excepcion"><?= csrf_field() ?>
  <input type="hidden" name="servidor" value="<?= (int) $s['id'] ?>"><input type="hidden" name="cat" id="xCat"><input type="hidden" name="volver" value="/software/servidor?id=<?= (int) $s['id'] ?>">
  <div class="modal-header"><h5 class="modal-title">Excepción</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body"><p class="small"><b id="xNom"></b> seguirá siendo no permitido en los demás servidores. En <b><?= e($s['hostname']) ?></b> se acepta hasta la fecha que pongas.</p>
    <label class="form-label" for="xMot">Motivo</label><textarea class="form-control mb-2" id="xMot" name="motivo" maxlength="500" rows="2" required></textarea>
    <div class="row g-2"><div class="col"><label class="form-label" for="xFol">Folio (opcional)</label><input class="form-control" id="xFol" name="folio" maxlength="60"></div>
      <div class="col"><label class="form-label" for="xVen">Vence</label><input type="date" class="form-control" id="xVen" name="vence" required min="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d', strtotime('+1 year')) ?>" value="<?= date('Y-m-d', strtotime('+90 days')) ?>"></div></div></div>
  <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-primary">Guardar excepción</button></div>
</form></div></div></div>
<?php ob_start() ?>
<script>
document.addEventListener('click', e => { const b = e.target.closest('.bExc'); if (!b) return;
  document.getElementById('xCat').value = b.dataset.cat; document.getElementById('xNom').textContent = b.dataset.nombre; bootstrap.Modal.getOrCreateInstance(document.getElementById('mExc')).show(); });
</script>
<?php $scripts = ($scripts ?? '') . ob_get_clean(); endif ?>
