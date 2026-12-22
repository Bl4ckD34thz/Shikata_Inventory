<?php
use App\Core\Permisos;
$grupos = []; foreach (Permisos::MODULOS as $k => $m) $grupos[$m[2]][$k] = $m;
$plant = array_map(fn($p) => Permisos::plantilla($p[1]), Permisos::PLANTILLAS);
$tab = 'roles'; require __DIR__ . '/_tabs.php';
?>
<form method="post" action="/admin/roles/guardar" id="fRol"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
<div class="row g-3"><div class="col-xl-8">
  <div class="atl-card mb-3"><div class="paso-t"><b>1</b>Cómo se llama</div><div class="p-3 pt-0 row g-3">
    <div class="col-md-5"><label class="form-label" for="rNom">Nombre</label><input class="form-control" name="nombre" id="rNom" value="<?= e($d['nombre']) ?>" required minlength="3" maxlength="40" placeholder="Ej. Monitoreo nocturno"></div>
    <div class="col-md-7"><label class="form-label" for="rDes">Descripción</label><input class="form-control" name="descripcion" id="rDes" value="<?= e((string) $d['descripcion']) ?>" maxlength="200" placeholder="Para quién es"></div>
    <div class="col-12 d-flex align-items-center gap-2"><span class="form-label mb-0 me-1">Color</span><?php foreach (Permisos::COLORES as $c): ?><label class="rol-color" style="--rc:<?= $c ?>"><input type="radio" name="color" value="<?= $c ?>" <?= $d['color'] === $c ? 'checked' : '' ?> aria-label="<?= $c ?>"><span></span></label><?php endforeach ?></div>
  </div></div>

  <div class="atl-card"><div class="paso-t"><b>2</b>Qué puede hacer en cada módulo</div>
    <div class="px-3 pb-3"><div class="small text-body-secondary mb-2">Empieza con un modelo y ajusta lo que haga falta:</div>
      <div class="d-flex flex-wrap gap-2"><?php foreach (Permisos::PLANTILLAS as $nom => $p): ?><button type="button" class="btn btn-sm btn-outline-secondary" data-plantilla="<?= e($nom) ?>" title="<?= e($p[0]) ?>"><?= e($nom) ?></button><?php endforeach ?></div></div>
    <?php foreach ($grupos as $g => $ms): ?>
    <div class="rol-g d-flex align-items-center"><span><?= e($g) ?></span><?php if (count($ms) > 1): ?><span class="ms-auto small fw-normal"><span>Todo el grupo:</span> <?php foreach ([0, 1, 2] as $n): ?><button type="button" class="btn btn-link btn-sm p-0 ms-2" data-grupo="<?= e($g) ?>" data-n="<?= $n ?>"><?= e(Permisos::NIVELES[$n][0]) ?></button><?php endforeach ?></span><?php endif ?></div>
      <?php foreach ($ms as $k => $m): $v = $d['niveles'][$k]; ?>
      <div class="rol-fila" data-mod="<?= $k ?>" data-g="<?= e($g) ?>">
        <div class="rol-fila-t"><i class="bi bi-<?= $m[1] ?>"></i><div><b><?= e($m[0]) ?></b>
          <div class="small text-body-secondary" data-d="0">No sale en su menú.</div>
          <div class="small text-body-secondary" data-d="1">Solo consulta resultados y reportes.</div>
          <div class="small text-body-secondary" data-d="2"><?= e($m[3]) ?>.</div>
          <?php if ($m[4]): ?><div class="small text-danger" data-d="3"><i class="bi bi-exclamation-triangle me-1"></i><?= e($m[4]) ?>.</div><?php endif ?></div></div>
        <div class="rol-seg" role="radiogroup" aria-label="<?= e($m[0]) ?>">
          <?php foreach (Permisos::NIVELES as $n => [$nn, $ico]): if ($n < $m[5] || ($k === 'conexiones' && $n === 1) || ($n === 3 && !$m[4])) continue; ?>
          <input type="radio" class="btn-check" name="n[<?= $k ?>]" value="<?= $n ?>" id="n_<?= $k . $n ?>" <?= $v === $n ? 'checked' : '' ?>><label class="seg n<?= $n ?>" for="n_<?= $k . $n ?>"><i class="bi bi-<?= $ico ?>"></i><?= e($nn) ?></label>
          <?php endforeach ?></div>
      </div>
      <?php endforeach ?>
    <?php endforeach ?>
  </div>
</div>
<div class="col-xl-4"><div class="atl-card p-3 rol-res">
  <b class="d-block mb-2"><i class="bi bi-card-checklist me-1"></i>Resumen</b>
  <?php foreach ([3, 2, 1, 0] as $n): ?><div class="mb-3" data-res="<?= $n ?>"><span class="atl-niv n<?= $n ?>"><i class="bi bi-<?= Permisos::NIVELES[$n][1] ?>"></i><?= e(Permisos::NIVELES[$n][0]) ?></span> <b class="small" data-res-n></b><div class="small mt-1" data-res-l></div></div><?php endforeach ?>
  <div class="alert alert-danger small py-2" id="rAviso"><i class="bi bi-exclamation-triangle me-1"></i>Este rol modifica servidores. Los candados siguen: simulación, canario, confirmación y autorización en producción.</div>
  <div class="small text-body-secondary mb-3">«Oculto» quita las pantallas y los reportes del módulo. El tablero y la ficha del servidor siguen mostrando su resumen.</div>
  <?php if ($usuarios): ?><div class="small mb-3"><b>Usuarios con este rol: <?= count($usuarios) ?></b><div><?= e(implode(', ', array_column($usuarios, 'usuario'))) ?></div><span class="text-body-secondary">Al guardar les aplica de inmediato.</span></div><?php endif ?>
  <div class="d-flex gap-2"><button class="btn btn-primary flex-grow-1"><i class="bi bi-check2 me-1"></i>Guardar rol</button><a class="btn btn-outline-secondary" href="/admin/roles">Cancelar</a></div>
</div></div></div>
</form>
<?php ob_start() ?>
<script>
(() => {
  const f = document.getElementById('fRol'), P = <?= json_encode($plant, JSON_UNESCAPED_UNICODE) ?>, filas = [...f.querySelectorAll('.rol-fila')];
  // Si el módulo no tiene ese nivel (mínimo o máximo), toma el más cercano
  const poner = (fila, n) => { const r = [...fila.querySelectorAll('input')]; r.reduce((a, b) => Math.abs(b.value - n) < Math.abs(a.value - n) ? b : a).checked = true; };
  const pintar = () => {
    const por = {0: [], 1: [], 2: [], 3: []};
    filas.forEach(x => { const n = x.querySelector('input:checked').value; x.dataset.n = n; por[n].push(x.querySelector('b').textContent); });
    f.querySelectorAll('[data-res]').forEach(b => { const l = por[b.dataset.res]; b.classList.toggle('d-none', !l.length); b.querySelector('[data-res-n]').textContent = l.length; b.querySelector('[data-res-l]').textContent = l.join(', '); });
    document.getElementById('rAviso').classList.toggle('d-none', !por[3].length);
  };
  f.addEventListener('change', pintar);
  f.querySelectorAll('[data-plantilla]').forEach(b => b.addEventListener('click', () => { filas.forEach(x => poner(x, P[b.dataset.plantilla][x.dataset.mod])); pintar(); }));
  f.querySelectorAll('[data-grupo]').forEach(b => b.addEventListener('click', () => { filas.filter(x => x.dataset.g === b.dataset.grupo).forEach(x => poner(x, +b.dataset.n)); pintar(); }));
  pintar();
})();
</script>
<?php $scripts = ($scripts ?? '') . ob_get_clean() ?>
