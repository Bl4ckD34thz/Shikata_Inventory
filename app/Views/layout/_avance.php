<?php
/* Gráfica de avance por semanas o por meses (App\Services\Avance). Antes del require: $av = ['id', 'titulo', 'icono', 'd' => Avance::…, 'href' => opcional] */
$avD = $av['d']; $avI = $av['id']; $avG = [];
$avVacio = \App\Core\I18n::t('Aún no hay mediciones: cada semana que midas agrega una columna.');
foreach (['semana' => 'S', 'mes' => 'M'] as $per => $suf) { $x = $avD[$per];
  $meta = $x['series'][0]['vals'];
  $avG[$avI . $suf] = ['columnas', ['titulo' => $av['titulo'], 'x' => $x['x'], 'series' => array_map(fn($s) => ['nombre' => \App\Core\I18n::t($s['nombre'])] + $s, $x['series']), 'foto' => true, 'vacio' => $avVacio, 'alto' => 230,
    'arriba' => array_map(function ($j) use ($x, $meta) { $t = array_sum(array_map(fn($s) => $s['vals'][$j], $x['series'])); return $t ? round($meta[$j] / $t * 100) . ' %' : ''; }, array_keys($x['x']))]]; }
$sig = fn($n) => ($n > 0 ? '+' : '') . number_format($n);
$col = fn($n) => $n > 0 ? 'success' : ($n < 0 ? 'danger' : 'secondary');
?>
<div class="atl-card h-100" data-sg-avance="<?= $avI ?>">
  <div class="card-header d-flex flex-wrap align-items-center gap-2"><span><i class="bi bi-<?= $av['icono'] ?> me-2"></i><?= e($av['titulo']) ?> <small class="text-body-secondary fw-normal ms-1"><?= e($avD['nota']) ?></small></span>
    <div class="btn-group btn-group-sm ms-auto" role="group" aria-label="Periodo">
      <button type="button" class="btn btn-primary py-0" data-sg-periodo="S" aria-pressed="true">Semanas</button><button type="button" class="btn btn-outline-secondary py-0" data-sg-periodo="M" aria-pressed="false">Meses</button></div>
    <button type="button" class="sg-btn-tabla" data-sg-tabla="<?= $avI ?>S" title="Ver como tabla" aria-label="Ver como tabla"><i class="bi bi-table"></i></button></div>
  <div class="p-3">
    <?php foreach (['semana' => ['S', 'que la semana pasada'], 'mes' => ['M', 'que el mes pasado']] as $per => [$suf, $vs]): $x = $avD[$per]; ?>
    <div data-sg-per="<?= $suf ?>"<?= $suf === 'M' ? ' hidden' : '' ?>>
      <div class="d-flex flex-wrap align-items-baseline gap-2 mb-2">
        <span class="fs-4 fw-bold"><?= number_format($x['hoy']) ?></span><span class="text-body-secondary"><span>de</span> <?= number_format($x['total']) ?> <span><?= e($avD['verbo']) ?></span></span>
        <?php if ($x['delta'] !== null): ?><span class="badge text-bg-<?= $col($x['delta']) ?>"><?= $sig($x['delta']) ?></span><small class="text-body-secondary"><?= $vs ?></small>
        <?php if (count($x['x']) > 2): ?><small class="text-body-secondary">· <b><?= $sig($x['desde']) ?></b> <span>desde que se mide</span></small><?php endif ?><?php endif ?>
        <?php if ($x['prom'] !== null): ?><small class="text-body-secondary ms-auto"><span>promedio</span> <b><?= $x['prom'] ?> %</b><?= $x['prom0'] !== null ? ' (<span>empezó en</span> ' . $x['prom0'] . ' %)' : '' ?></small><?php endif ?>
      </div>
      <div id="<?= $avI . $suf ?>"></div>
    </div>
    <?php endforeach ?>
  </div>
</div>
<?php ob_start() ?>
<script>(() => { const C = <?= json_encode($avG, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>; for (const id in C) SG.montar(document.getElementById(id), C[id][0], C[id][1]); })();</script>
<?php $scripts = ($scripts ?? '') . ob_get_clean() ?>
