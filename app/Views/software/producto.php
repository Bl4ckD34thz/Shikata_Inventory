<?php
use App\Services\Software;
$tab = 'catalogo'; $repTipo = 'inventario'; require __DIR__ . '/_tabs.php';
$ver = array_count_values(array_map(fn($r) => (string) $r['version'] ?: 'sin versión', $rows)); arsort($ver);
?>
<div class="atl-card p-3 mb-3"><div class="d-flex flex-wrap align-items-start gap-3">
  <div><h5 class="mb-1"><i class="bi bi-box-seam me-2"></i><?= e($c['nombre']) ?> <?= $badgeSw($c['estado']) ?></h5>
    <div class="small text-body-secondary"><?= e($c['editor']) ?: 'sin editor' ?> · <?= $c['sistema'] === 'windows' ? 'Windows' : 'Linux' ?></div>
    <div class="small mt-1"><?php if ($c['regla_id']): ?>Lo decide la regla: nombre <code><?= e($c['patron'] ?: 'cualquiera') ?></code>, editor <code><?= e($c['r_editor'] ?: 'cualquiera') ?></code><?= $c['motivo'] ? ' · ' . e($c['motivo']) : '' ?><?php else: ?>Ninguna regla lo cubre todavía.<?php endif ?></div></div>
  <?php if (puede('admin')): ?><form method="post" action="/admin/software/marcar" class="ms-auto d-flex gap-1"><?= csrf_field() ?><input type="hidden" name="cats[]" value="<?= (int) $c['id'] ?>"><input type="hidden" name="volver" value="/software/producto?id=<?= (int) $c['id'] ?>">
    <input class="form-control form-control-sm" style="width:200px" name="motivo" maxlength="300" placeholder="Motivo (opcional)" aria-label="Motivo">
    <button class="btn btn-sm btn-success" name="decision" value="permitido">Permitir</button><button class="btn btn-sm btn-danger" name="decision" value="no_permitido">No permitir</button><button class="btn btn-sm btn-outline-secondary text-nowrap" name="decision" value="revisar">Quitar decisión</button></form><?php endif ?>
</div>
<div class="mt-2"><?php foreach (array_slice($ver, 0, 30, true) as $v => $k): ?><span class="badge text-bg-light border fw-normal me-1"><?= e((string) $v) ?> <b><?= $k ?></b></span><?php endforeach ?></div></div>
<div class="atl-card"><div class="card-header"><i class="bi bi-hdd-stack me-2"></i>Dónde está instalado</div>
  <table class="table table-sm table-hover align-middle mb-0 small atl-dt atl-izq" data-pagina="50"><thead class="table-light"><tr><th>Servidor</th><th>Sitio</th><th>Versión</th><th>Instalado el</th><th>Origen</th><th>Clasificación</th></tr></thead><tbody>
  <?php foreach ($rows as $r): $m = $map[$r['servidor_id']] ?? null; ?>
    <tr><td><a class="fw-semibold text-decoration-none" href="/software/servidor?id=<?= (int) $r['servidor_id'] ?>"><?= e($r['host']) ?></a><?= !empty($m['prod']) ? ' <span class="badge text-bg-danger">PROD</span>' : '' ?></td><td><?= e($m['sitio'] ?? '') ?></td>
      <td><?= e((string) $r['version']) ?></td><td data-order="<?= e((string) $r['instalado_en']) ?>"><?= fecha($r['instalado_en']) ?></td><td><?= e(Software::origen($r['origen'])) ?></td>
      <td><?= $badgeSw($r['estado']) ?><?= $r['estado'] === 'excepcion' ? '<div class="text-body-secondary">vence ' . fecha($r['exc_vence']) . '</div>' : '' ?></td></tr>
  <?php endforeach ?>
  </tbody></table></div>
