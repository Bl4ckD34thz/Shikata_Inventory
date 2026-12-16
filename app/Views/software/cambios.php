<?php
use App\Services\Software;
$tab = 'cambios'; $conSis = true; $repTipo = 'cambios'; require __DIR__ . '/_tabs.php';
?>
<div class="d-flex flex-wrap gap-1 mb-3"><?php foreach ([7, 30, 90, 365] as $d): ?><a class="btn btn-sm <?= $dias === $d ? 'btn-primary' : 'btn-outline-secondary' ?>" href="/software/cambios?dias=<?= $d ?>"><?= $d ?> días</a><?php endforeach ?></div>
<div class="atl-card"><div class="card-header d-flex"><span><i class="bi bi-arrow-left-right me-2"></i>Lo que se instaló, se quitó o cambió de versión</span><?php if (count($rows) >= 5000): ?><small class="ms-auto text-body-secondary">se muestran los 5000 más recientes</small><?php endif ?></div>
  <table class="table table-sm table-hover align-middle mb-0 small atl-dt atl-izq" data-pagina="50"><thead class="table-light"><tr><th>Detectado</th><th>Servidor</th><th>Sitio</th><th>Cambio</th><th>Software</th><th>Antes</th><th>Después</th><th>Clasificación</th></tr></thead><tbody>
  <?php foreach ($rows as $k): $m = $map[$k['servidor_id']] ?? null; ?>
    <tr><td data-order="<?= e($k['fecha']) ?>"><?= fecha($k['fecha'], true) ?></td><td><a class="fw-semibold text-decoration-none" href="/software/servidor?id=<?= (int) $k['servidor_id'] ?>"><?= e($k['host']) ?></a><?= !empty($m['prod']) ? ' <span class="badge text-bg-danger">PROD</span>' : '' ?></td><td><?= e($m['sitio'] ?? '') ?></td>
      <td><span class="badge text-bg-<?= Software::CAMBIOS[$k['tipo']][1] ?>"><?= Software::CAMBIOS[$k['tipo']][0] ?></span></td><td><?= e($k['nombre']) ?><div class="text-body-secondary"><?= e((string) $k['editor']) ?></div></td><td><?= e((string) $k['antes']) ?></td><td><?= e((string) $k['despues']) ?></td><td><?= $badgeSw($k['estado']) ?></td></tr>
  <?php endforeach ?>
  </tbody></table></div>
<p class="small text-body-secondary mt-2">La fecha es la del escaneo que detectó el cambio. El primer escaneo de un servidor no genera cambios: es la base contra la que se compara.</p>
