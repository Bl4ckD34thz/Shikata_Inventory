<?php /* Permisos por módulo de un usuario ($u) */ use App\Core\Permisos; ?>
<ul class="list-unstyled mb-0 mt-2">
<?php foreach (Permisos::MODULOS as $k => $m): $n = Permisos::nivel($k, $u); if ($n === 3 && $m[4] === null) $n = 2; ?>
  <li class="d-flex align-items-center gap-2 py-1 border-bottom"><i class="bi bi-<?= $m[1] ?> text-body-secondary"></i><span class="flex-grow-1"><?= e($m[0]) ?></span><span class="atl-niv n<?= $n ?>"><i class="bi bi-<?= Permisos::NIVELES[$n][1] ?>"></i><?= e(Permisos::NIVELES[$n][0]) ?></span></li>
<?php endforeach ?>
</ul>
