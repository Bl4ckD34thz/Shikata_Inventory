<?php
/* Pestaña «Apagados y sin tarjeta» de Servidores. Usa $apagados (Operacion::apagadosSinTarjeta) */
$redB = ['sin' => ['Sin tarjeta', 'danger', 'x-octagon'], 'desc' => ['Desconectada', 'warning', 'plug'], 'ok' => ['Se conecta al encender', 'light', 'ethernet']];
$nOn = count(array_filter($apagados, fn($x) => $x['encendida'])); $nOff = count($apagados) - $nOn;
?>
<div class="atl-card rounded-top-0">
  <div class="card-header d-flex flex-wrap gap-2 align-items-center">
    <span><i class="bi bi-plug me-2"></i><span>Apagados y sin tarjeta</span> <small class="text-body-secondary">existen, pero no dan servicio; estén o no en el inventario</small></span>
    <?php if ($nOff): ?><span class="badge text-bg-secondary"><?= $nOff ?> <span>apagadas</span></span><?php endif ?>
    <?php if ($nOn): ?><span class="badge text-bg-warning"><?= $nOn ?> <span>encendidas sin red</span></span><?php endif ?>
    <a class="btn btn-sm btn-outline-success ms-auto" href="/servidores?exportar=apagados"><i class="bi bi-filetype-csv me-1"></i>CSV</a>
  </div>
  <table class="table table-sm table-hover align-middle mb-0 small atl-dt text-nowrap" data-pagina="50">
    <thead class="table-light"><tr><th>VM</th><th>Power</th><th>Tarjeta de red</th><th>Apagada desde</th><th>Quién</th><th>En el inventario</th><th>DNS Name</th><th>IP</th><th>Sistema operativo</th><th>Datacenter</th><th>vCenter / proyecto</th></tr></thead><tbody>
    <?php foreach ($apagados as $x): [$rt, $rc, $ri] = $redB[$x['red']] ?? ['Sin revisar', 'light', 'question-circle']; ?>
      <tr<?= $x['sid'] ? ' data-href="/servidores/ver?id=' . (int) $x['sid'] . '"' : '' ?>>
        <td><b><?= e($x['nombre']) ?></b></td>
        <td><?= $x['encendida'] ? '<span class="badge text-bg-success">On</span>' : ($x['suspendida'] ? '<span class="badge text-bg-warning">Suspendida</span>' : '<span class="badge text-bg-secondary">Off</span>') ?></td>
        <td><?php if ($x['plataforma'] === 'GCP'): ?>—<?php else: ?><span class="badge text-bg-<?= $rc ?><?= $rc === 'light' ? ' border fw-normal' : '' ?>"><i class="bi bi-<?= $ri ?> me-1"></i><span><?= $rt ?></span></span><?= $x['nics'] ? ' <span class="text-body-secondary">(' . (int) $x['nics'] . ')</span>' : '' ?><?php endif ?></td>
        <td data-order="<?= e((string) $x['desde']) ?>"><?php if ($x['desde']): ?><?= fecha($x['desde'], true) ?><?php elseif (!$x['encendida']): ?><span class="text-body-secondary">antes del primer barrido</span><?php endif ?></td>
        <td><?= e((string) $x['quien']) ?></td>
        <td><?php if ($x['sid']): $f = App\Services\Operacion::ESTADOS[$x['estado']] ?? null; ?><a href="/servidores/ver?id=<?= (int) $x['sid'] ?>"><?= e($x['hostname'] ?: $x['nombre']) ?></a><?= $f ? ' <span class="badge text-bg-' . $f[1] . '">' . e($f[0]) . '</span>' : '' ?><?php else: ?><span class="text-body-secondary">No inventariada</span><?php endif ?></td>
        <td><?= e((string) $x['dns_name']) ?></td><td><code><?= e((string) $x['ip']) ?></code></td><td><?= e((string) ($x['so'] ?: $x['os_vmware'])) ?></td>
        <td><?= e((string) $x['datacenter']) ?></td><td><?= e((string) $x['origen']) ?></td></tr>
    <?php endforeach ?>
  </tbody></table>
  <?php if (!$apagados): ?><div class="p-4 text-body-secondary">Ninguna máquina apagada ni sin tarjeta de red.</div><?php endif ?>
  <p class="small text-body-secondary px-3 py-2 mb-0 border-top"><i class="bi bi-info-circle me-1"></i><span>Solo consulta. «Fuera de operación» son los servidores del inventario que ya no cuentan; aquí salen todas las máquinas, también las que nunca se inventariaron. La tarjeta se revisa en cada barrido de VMware.</span></p>
</div>
