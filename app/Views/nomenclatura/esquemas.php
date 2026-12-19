<?php
use App\Services\Nomenclatura as N;
require __DIR__ . '/_tabs.php';
?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <p class="small text-body-secondary mb-0 me-auto" style="max-width:780px">Un <b>esquema</b> es la regla con la que se arman los nombres: qué partes lleva, en qué orden y qué códigos vale cada una. Puedes tener varios a la vez (por ejemplo el formato viejo y el nuevo); uno <b>inactivo</b> sirve para leer los nombres que ya existen, pero el generador ya no lo ofrece.</p>
  <?php if (puede('admin')): ?>
    <form method="post" action="/admin/nomenclatura/esquema/importar" enctype="multipart/form-data" class="d-flex gap-1"><?= csrf_field() ?>
      <input class="form-control form-control-sm" type="file" name="archivo" accept=".json" required style="max-width:220px"><button class="btn btn-sm btn-outline-secondary" title="Un .json exportado de otra instancia de Shikata">Importar JSON</button></form>
    <a class="btn btn-sm btn-outline-primary" href="/nomenclatura/esquema?ejemplo=1">Partir del ejemplo</a>
    <a class="btn btn-sm btn-primary" href="/nomenclatura/esquema"><i class="bi bi-plus-lg me-1"></i>Nuevo esquema</a>
  <?php endif ?>
</div>
<?php foreach ($esquemas as $e): ?>
<div class="atl-card p-3 mb-3">
  <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
    <h6 class="mb-0"><?= e($e['nombre']) ?></h6>
    <span class="badge text-bg-<?= $e['activo'] ? 'success' : 'secondary' ?>"><?= $e['activo'] ? 'activo' : 'inactivo (solo lectura de nombres)' ?></span>
    <span class="small text-body-secondary"><?= number_format($uso[$e['id']] ?? 0) ?> nombre(s) del registro lo siguen</span>
    <span class="ms-auto"></span>
    <a class="btn btn-sm btn-outline-secondary" href="/nomenclatura/esquema/exportar?id=<?= (int) $e['id'] ?>"><i class="bi bi-download me-1"></i>JSON</a>
    <?php if (puede('admin')): ?>
      <a class="btn btn-sm btn-outline-primary" href="/nomenclatura/esquema?id=<?= (int) $e['id'] ?>"><i class="bi bi-pencil me-1"></i>Editar</a>
      <form method="post" action="/admin/nomenclatura/esquema/borrar" onsubmit="return confirm('¿Borrar el esquema? Los nombres del registro no se tocan, pero los que lo seguían quedan como «no sigue ningún esquema».')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $e['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
    <?php endif ?>
  </div>
  <?php if ($e['descripcion']): ?><div class="small text-body-secondary mb-2"><?= e($e['descripcion']) ?></div><?php endif ?>
  <div class="d-flex flex-wrap gap-2 align-items-stretch">
    <?php foreach ($e['def']['segmentos'] as $i => $s): ?>
    <div class="border rounded p-2 small" style="min-width:150px;max-width:260px">
      <div class="fw-semibold"><span class="badge text-bg-light border me-1"><?= $i + 1 ?></span><?= e($s['nombre']) ?></div>
      <div class="text-body-secondary mb-1" style="font-size:.75rem"><?= e(N::TIPOS[$s['tipo']]) ?><?= $s['tipo'] === 'numero' ? ' · ' . $s['ancho'] . ' dígitos' : ($s['tipo'] === 'texto' ? ' · ' . $s['largo'] . ' caracteres' : '') ?><?= $s['tipo'] !== 'numero' && in_array($s['clave'], $e['def']['alcance'], true) ? ' · <span title="El consecutivo se cuenta aparte por cada valor de esta parte">separa consecutivo</span>' : '' ?></div>
      <?php if ($s['tipo'] === 'lista'): foreach ($s['valores'] as $v): ?><div><code><?= e($v['c']) ?></code> <?= e($v['d']) ?></div><?php endforeach;
      elseif ($s['tipo'] === 'numero'): foreach ($s['rangos'] as $r): ?><div><code><?= sprintf('%0' . $s['ancho'] . 'd–%0' . $s['ancho'] . 'd', $r['desde'], $r['hasta']) ?></code> <?= e($r['d']) ?></div><?php endforeach; if (!$s['rangos']): ?><div class="text-body-secondary">sin rangos</div><?php endif;
      endif ?>
    </div>
    <?php endforeach ?>
  </div>
  <div class="small text-body-secondary mt-2">Ejemplo: <code><?php try { $ej = []; foreach ($e['def']['segmentos'] as $s) $ej[$s['clave']] = $s['tipo'] === 'lista' ? $s['valores'][0]['c'] : str_repeat('X', $s['largo'] ?? 1); echo e(N::componer($e['def'], $ej, N::tieneNumero($e['def']) ? ($e['def']['segmentos'][array_key_last(array_filter($e['def']['segmentos'], fn($s) => $s['tipo'] === 'numero'))]['rangos'][0]['desde'] ?? 1) : null)); } catch (\Throwable) { echo '—'; } ?></code></div>
</div>
<?php endforeach ?>
<?php if (!$esquemas): ?><div class="atl-card p-4 text-center small text-body-secondary">Sin esquemas todavía.</div><?php endif ?>
