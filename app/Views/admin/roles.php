<?php
use App\Core\{Auth, Permisos};
$tab = 'roles'; require __DIR__ . '/_tabs.php';
// Columnas de la comparación: los 3 incluidos y luego los propios
$cols = [];
foreach (['consulta', 'operador', 'admin'] as $k) $cols[$k] = ['r' => ['rol' => $k], 'id' => null, 'niv' => Permisos::plantilla(['*' => Auth::nivel($k)])];
foreach ($propios as $id => $r) $cols["r$id"] = ['r' => ['rol' => 'consulta', 'rol_id' => $id], 'id' => $id, 'niv' => $r['niveles'], 'd' => $r];
$grupo = '';
?>
<div class="atl-card mb-3">
  <div class="card-header d-flex flex-wrap align-items-center gap-2"><span><i class="bi bi-person-gear me-2"></i>Roles propios <small class="text-body-secondary fw-normal">(<?= count($propios) ?>)</small></span>
    <a class="btn btn-primary btn-sm ms-auto" href="/admin/roles/editar"><i class="bi bi-plus-lg me-1"></i>Nuevo rol</a></div>
  <?php if (!$propios): ?>
    <div class="p-4 text-center text-body-secondary"><i class="bi bi-person-gear d-block fs-1 mb-2"></i>Crea un rol para dar acceso solo a los módulos y playbooks que alguien necesita. Por ejemplo: Healthcheck sí, Parches no.</div>
  <?php else: ?>
  <div class="row g-3 p-3">
    <?php foreach ($propios as $id => $r): $k = "r$id"; $ej = array_keys($r['niveles'], 2); $cam = array_keys($r['niveles'], 3); ?>
    <div class="col-md-6 col-xl-4"><div class="rol-tarj" style="--rc:<?= e($r['color']) ?>">
      <div class="d-flex align-items-start gap-2"><div class="flex-grow-1"><b class="fs-6"><?= e($r['nombre']) ?></b><div class="small text-body-secondary"><?= e((string) $r['descripcion']) ?></div></div>
        <div class="text-nowrap"><a class="btn btn-sm btn-outline-primary" href="/admin/roles/editar?id=<?= $id ?>" title="Editar"><i class="bi bi-pencil"></i></a>
          <a class="btn btn-sm btn-outline-secondary" href="/admin/roles/editar?copia=<?= $id ?>" title="Duplicar"><i class="bi bi-copy"></i></a>
          <form method="post" action="/admin/roles/borrar" class="d-inline" data-confirma="¿Borrar el rol <?= e($r['nombre']) ?>?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn-sm btn-outline-danger" title="Borrar"><i class="bi bi-trash"></i></button></form></div></div>
      <div class="d-flex flex-wrap gap-1 mt-2">
        <?php foreach ($cam as $m): ?><span class="atl-niv n3" title="Cambiar servidores"><i class="bi bi-exclamation-triangle"></i><?= e(Permisos::MODULOS[$m][0]) ?></span><?php endforeach ?>
        <?php foreach ($ej as $m): ?><span class="atl-niv n2" title="Ejecutar"><i class="bi bi-play-circle"></i><?= e(Permisos::MODULOS[$m][0]) ?></span><?php endforeach ?>
        <?php if (!$ej && !$cam): ?><span class="atl-niv n1"><i class="bi bi-eye"></i>Solo consulta</span><?php endif ?>
      </div>
      <div class="small mt-2 pt-2 border-top"><i class="bi bi-people me-1"></i><?php if ($quien[$k] ?? []): ?><?= e(implode(', ', array_slice($quien[$k], 0, 6))) ?><?= count($quien[$k]) > 6 ? ' +' . (count($quien[$k]) - 6) : '' ?><?php else: ?><span class="text-body-secondary">Nadie lo tiene todavía</span><?php endif ?></div>
    </div></div>
    <?php endforeach ?>
  </div>
  <?php endif ?>
</div>

<div class="atl-card">
  <div class="card-header d-flex flex-wrap align-items-center gap-2"><span><i class="bi bi-grid-3x3 me-2"></i>Comparar roles</span>
    <span class="ms-auto d-flex flex-wrap gap-1"><?php foreach (Permisos::NIVELES as $nv => [$nom, $ico, $txt]): ?><span class="atl-niv n<?= $nv ?>" title="<?= e($txt) ?>"><i class="bi bi-<?= $ico ?>"></i><?= e($nom) ?></span><?php endforeach ?></span></div>
  <div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0 rol-matriz">
    <thead><tr><th>Módulo</th><?php foreach ($cols as $k => $c): ?><th class="text-center"><?= rol_badge($c['r']) ?><div class="small fw-normal text-body-secondary mt-1"><?= (int) ($n[$k] ?? 0) ?> usuario(s)</div></th><?php endforeach ?></tr></thead><tbody>
    <?php foreach (Permisos::MODULOS as $mk => $m): if ($m[2] !== $grupo): $grupo = $m[2]; ?>
      <tr class="rol-grupo"><td colspan="<?= count($cols) + 1 ?>"><?= e($grupo) ?></td></tr><?php endif ?>
      <tr><td><i class="bi bi-<?= $m[1] ?> me-2 text-body-secondary"></i><?= e($m[0]) ?></td>
      <?php foreach ($cols as $c): $x = $c['niv'][$mk]; ?><td class="text-center"><span class="atl-niv n<?= $x ?>" title="<?= e(Permisos::NIVELES[$x][0]) ?>"><i class="bi bi-<?= Permisos::NIVELES[$x][1] ?>"></i><?= e(Permisos::NIVELES[$x][0]) ?></span></td><?php endforeach ?></tr>
    <?php endforeach ?>
    <tr class="rol-grupo"><td colspan="<?= count($cols) + 1 ?>">Administración</td></tr>
    <tr><td><i class="bi bi-gear me-2 text-body-secondary"></i>Usuarios, cuentas, ambientes, playbook CSD, políticas y bitácora</td>
      <?php foreach ($cols as $k => $c): ?><td class="text-center"><?= $k === 'admin' ? '<i class="bi bi-check-circle-fill text-success" title="Sí"></i>' : '<i class="bi bi-dash text-body-secondary" title="No"></i>' ?></td><?php endforeach ?></tr>
  </tbody></table></div>
</div>
<p class="small text-body-secondary mt-2"><i class="bi bi-info-circle me-1"></i>El rol dice qué puede hacer; las cuentas asignadas dicen en cuáles servidores. Las dos cosas se escogen al editar al usuario.</p>
