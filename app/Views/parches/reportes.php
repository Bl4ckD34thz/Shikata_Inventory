<?php $tab = 'reportes'; require __DIR__ . '/_tabs.php'; $gb = fn($b) => $b >= 1073741824 ? round($b / 1073741824, 1) . ' GB' : ($b >= 1048576 ? round($b / 1048576, 1) . ' MB' : ceil($b / 1024) . ' KB'); ?>
<?php if ($problema): ?><div class="alert alert-danger small"><i class="bi bi-exclamation-triangle me-1"></i><?= e($problema) ?></div><?php endif ?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <form class="d-flex gap-2"><input class="form-control form-control-sm" style="width:300px" name="q" value="<?= e($q) ?>" placeholder="Folio, CRQ, ventana, persona o SHA-256…"><button class="btn btn-sm btn-outline-primary" aria-label="Buscar"><i class="bi bi-search"></i></button></form>
  <?php if ($disco): $u = $disco[0] ? round(100 * (1 - $disco[1] / $disco[0])) : 0; ?><span class="small text-body-secondary"><i class="bi bi-device-hdd me-1"></i><span>Reportes:</span> <b><?= $gb($bytes) ?></b> · <span>libres en el disco:</span> <b><?= $gb($disco[1]) ?></b> / <?= $gb($disco[0]) ?> (<?= $u ?> %)</span><?php endif ?>
  <a class="btn btn-sm btn-outline-secondary ms-auto" href="/verificar"><i class="bi bi-patch-check me-1"></i>Verificar un PDF</a>
  <?php if (puede('admin')): ?><button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#mAj"><i class="bi bi-palette me-1"></i>Formato</button><?php endif ?>
</div>
<div class="atl-card"><div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0 small">
  <thead class="table-light"><tr><th>Reporte</th><th>Ventana</th><th>CRQ o WO</th><th>Resultado</th><th>Emitido</th><th>SHA-256</th><th></th></tr></thead><tbody>
  <?php foreach ($filas as $r): ?><tr>
    <td><a class="fw-semibold text-nowrap" href="/parches/pdf?id=<?= (int) $r['id'] ?>" target="_blank" rel="noopener"><i class="bi bi-file-earmark-pdf text-danger me-1"></i><?= e($r['folio']) ?></a><div class="text-body-secondary"><?= $gb($r['bytes']) ?></div></td>
    <td><a href="/parches/ver?id=<?= (int) $r['ventana_id'] ?>"><?= e($r['ventana']) ?></a></td><td><?= $r['cambio'] ? '<code>' . e($r['cambio']) . '</code>' : '—' ?></td><td><?= e($r['resultado']) ?></td>
    <td class="text-nowrap"><?= fecha($r['fecha'], true) ?><div class="text-body-secondary"><?= e($r['por']) ?></div></td><td><code class="small text-break" style="font-size:.7rem"><?= e($r['sha256']) ?></code></td>
    <td class="text-nowrap text-end"><a class="btn btn-sm btn-outline-primary" href="/parches/pdf?id=<?= (int) $r['id'] ?>&bajar=1" title="Descargar" aria-label="Descargar"><i class="bi bi-download"></i></a>
      <a class="btn btn-sm btn-outline-secondary" href="/parches/firma?id=<?= (int) $r['id'] ?>" title="Descargar la firma" aria-label="Descargar la firma"><i class="bi bi-key"></i></a>
      <form class="d-inline" method="post" action="/parches/comprobar"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm btn-outline-success"><i class="bi bi-patch-check me-1"></i>Comprobar</button></form></td></tr><?php endforeach ?>
  <?php if (!$filas): ?><tr><td colspan="7" class="p-4 text-center text-body-secondary">Todavía no hay reportes. Se generan solos al cerrar una ventana, o con «Generar reporte PDF» dentro de ella.</td></tr><?php endif ?>
  </tbody></table></div></div>
<p class="small text-body-secondary mt-2">Cada reporte se guarda cifrado y de solo lectura, con su huella SHA-256 y la firma de Shikata. Todos se comprueban una vez al día; si uno cambia, se avisa.</p>
<?php if (puede('admin')): ?>
<div class="modal fade" id="mAj" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="post" action="/parches/ajustes"><?= csrf_field() ?>
  <div class="modal-header"><h5 class="modal-title">Formato del reporte</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body"><div class="row g-3">
    <div class="col-8"><label class="form-label" for="jE">Empresa</label><input class="form-control" id="jE" name="empresa" maxlength="60" required value="<?= e($aj['empresa']) ?>"></div>
    <div class="col-4"><label class="form-label" for="jC">Color</label><input class="form-control form-control-color w-100" type="color" id="jC" name="color" value="<?= e($aj['color']) ?>"></div>
    <div class="col-6"><label class="form-label" for="jA">Área</label><input class="form-control" id="jA" name="area" maxlength="80" value="<?= e($aj['area']) ?>"></div>
    <div class="col-6"><label class="form-label" for="jL">Cliente</label><input class="form-control" id="jL" name="cliente" maxlength="80" value="<?= e($aj['cliente']) ?>"></div>
    <div class="col-12"><label class="form-label" for="jP">Pie de página</label><input class="form-control" id="jP" name="pie" maxlength="120" value="<?= e($aj['pie']) ?>"></div>
    <div class="col-12"><label class="form-label" for="jO">No imprimir renglones que contengan</label><input class="form-control font-monospace" id="jO" name="ocultar" maxlength="500" value="<?= e(implode(' ', (array) $aj['ocultar'])) ?>"><div class="form-text">Cuentas o equipos de administración, separados por espacio. El reporte dice cuántos renglones se omitieron.</div></div>
  </div></div>
  <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-primary">Guardar</button></div>
</form></div></div>
<?php endif ?>
