<?php use App\Services\Tema;
$ed = fn(?string $c) => $c === null ? ['clave' => '', 'nombre' => '', 'colores' => array_map(fn($x) => $x[1], Tema::COLORES), 'textos' => array_map(fn($x) => '', Tema::TEXTOS), 'menu' => 'clasico'] : ['clave' => $c] + $propios[$c];
$forma = function (?string $c) use ($ed) { $t = $ed($c); $id = $c ?? 'nuevo'; ?>
  <form method="post" action="/admin/ajustes/tema" enctype="multipart/form-data" class="p-3"><?= csrf_field() ?><input type="hidden" name="nuevo" value="<?= $c === null ? 1 : 0 ?>">
    <div class="row g-3">
      <div class="col-md-4"><label class="form-label" for="n_<?= e($id) ?>">Nombre</label><input class="form-control" id="n_<?= e($id) ?>" name="nombre" maxlength="40" required value="<?= e($t['nombre']) ?>"></div>
      <div class="col-md-3"><label class="form-label" for="k_<?= e($id) ?>">Clave</label><input class="form-control" id="k_<?= e($id) ?>" name="clave" required pattern="[a-z][a-z0-9\-]{1,30}" value="<?= e($t['clave']) ?>" <?= $c === null ? '' : 'readonly' ?>></div>
      <?php foreach (Tema::COLORES as $k => [$n, ]): ?><div class="col-6 col-md"><label class="form-label" for="c_<?= e("{$id}_$k") ?>"><?= e($n) ?></label><input type="color" class="form-control form-control-color w-100" id="c_<?= e("{$id}_$k") ?>" name="color_<?= $k ?>" value="<?= e($t['colores'][$k]) ?>"></div><?php endforeach ?>
      <?php foreach (Tema::TEXTOS as $k => [$n, $max]): ?><div class="<?= $k === 'descripcion' ? 'col-12' : 'col-md-4' ?>"><label class="form-label" for="t_<?= e("{$id}_$k") ?>"><?= e($n) ?></label><input class="form-control" id="t_<?= e("{$id}_$k") ?>" name="texto_<?= $k ?>" maxlength="<?= $max ?>" value="<?= e($t['textos'][$k]) ?>" placeholder="Vacío: el texto de fábrica"></div><?php endforeach ?>
      <div class="col-md-4"><label class="form-label" for="m_<?= e($id) ?>">Menú lateral</label><select class="form-select" id="m_<?= e($id) ?>" name="menu"><?php foreach (Tema::MENUS as $k => $n): ?><option value="<?= $k ?>" <?= $t['menu'] === $k ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach ?></select></div>
      <?php foreach (Tema::IMAGENES as $k => [$n, $que]): $u = $c === null ? null : Tema::url($c, $k); ?>
        <div class="col-md-6 col-xl-4"><label class="form-label mb-1" for="i_<?= e("{$id}_$k") ?>"><?= e($n) ?></label>
          <div class="d-flex gap-2 align-items-center"><span class="aj-mini"<?= $u ? " style=\"background-image:url('" . e($u) . "')\"" : '' ?>></span>
            <div class="flex-grow-1 min-w-0"><input type="file" class="form-control form-control-sm" id="i_<?= e("{$id}_$k") ?>" name="img_<?= $k ?>" accept=".png,.jpg,.jpeg,.webp<?= $k === 'favicon' ? ',.ico' : '' ?>">
              <div class="small text-body-secondary"><?= e($que) ?></div>
              <?php if ($u): ?><label class="small"><input type="checkbox" name="quitar_<?= $k ?>" value="1"> <span>Quitar</span></label><?php endif ?></div></div></div>
      <?php endforeach ?>
    </div>
    <button class="btn btn-primary btn-sm mt-3"><i class="bi bi-check-lg me-1"></i><span>Guardar tema</span></button>
  </form>
<?php }; ?>
<style>.aj-mini{flex:none;width:84px;height:56px;border-radius:.5rem;border:1px solid var(--bs-border-color);background:#6b7280 center/contain no-repeat}.min-w-0{min-width:0}</style>
<form method="post" action="/admin/ajustes/guardar" class="atl-card mb-3"><?= csrf_field() ?>
  <div class="card-header"><i class="bi bi-palette me-2"></i>Tema global y reportes</div>
  <div class="p-3">
    <p class="small text-body-secondary">El tema global se usa en la pantalla de acceso, en la aplicación y en los reportes. Cada usuario puede escoger otro desde la barra superior, pero solo dura su sesión: al volver a entrar regresa el global.</p>
    <div class="table-responsive"><table class="table table-sm align-middle">
      <thead><tr><th>Tema</th><th class="text-center">Global</th><th class="text-center">Se puede escoger</th></tr></thead><tbody>
      <?php foreach ($temas as $c => [$n, , $ico, $propio]): ?><tr>
        <td><i class="bi bi-<?= e($ico) ?> me-2"></i><span><?= e($n) ?></span><?= $propio ? ' <span class="badge text-bg-light border fw-normal">propio</span>' : '' ?></td>
        <td class="text-center"><input class="form-check-input" type="radio" name="tema_global" value="<?= e($c) ?>" aria-label="Global" <?= $c === $global ? 'checked' : '' ?>></td>
        <td class="text-center"><input class="form-check-input" type="checkbox" name="ver[]" value="<?= e($c) ?>" aria-label="Se puede escoger" <?= isset($permitidos[$c]) ? 'checked' : '' ?>></td></tr><?php endforeach ?>
      </tbody></table></div>
    <label class="form-label" for="ajPie">Pie de los reportes</label>
    <input class="form-control" id="ajPie" name="reporte_pie" maxlength="120" value="<?= e(Tema::ajustes()['reporte_pie'] ?? '') ?>" placeholder="<?= e(Tema::PIE) ?>">
    <div class="small text-body-secondary mt-1">El reporte de parches tiene su propio formato por cuenta en <a href="/parches/reportes">Reportes de parches</a>.</div>
    <button class="btn btn-primary btn-sm mt-3"><i class="bi bi-check-lg me-1"></i><span>Guardar ajustes</span></button>
  </div>
</form>
<div class="atl-card">
  <div class="card-header"><i class="bi bi-brush me-2"></i>Temas propios</div>
  <p class="small text-body-secondary px-3 pt-3 mb-2">Los colores, logos y textos de tu empresa. Se guardan en los datos de Shikata, no en el código. El color principal se oscurece solo donde lleva texto blanco, para que se lea.</p>
  <?php foreach ($propios as $c => $t): ?>
    <details class="border-top"<?= count($propios) === 1 ? ' open' : '' ?>><summary class="px-3 py-2 fw-semibold"><?= e($t['nombre']) ?></summary><?php $forma($c) ?>
      <?php if ($c !== $global): ?><form method="post" action="/admin/ajustes/tema/borrar" class="px-3 pb-3" onsubmit="return confirm('¿Borrar el tema y sus imágenes?')"><?= csrf_field() ?><input type="hidden" name="clave" value="<?= e($c) ?>"><button class="btn btn-outline-danger btn-sm"><i class="bi bi-trash me-1"></i><span>Borrar tema</span></button></form><?php endif ?>
    </details>
  <?php endforeach ?>
  <details class="border-top"<?= $propios ? '' : ' open' ?>><summary class="px-3 py-2 fw-semibold">Nuevo tema</summary><?php $forma(null) ?></details>
</div>
