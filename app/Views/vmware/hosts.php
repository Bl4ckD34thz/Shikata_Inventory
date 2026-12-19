<?php use App\Services\HostsEsx;
/** @var array $reinicios @var array $hosts @var int $dias @var string $q @var bool $sinBarrido */
$qs = fn(array $x) => e(http_build_query(array_merge(['dias' => $dias, 'q' => $q], $x)));
$tramo = ['24h' => ['menos de 24 h', 'danger'], '7d' => ['menos de 7 días', 'warning'], 'ok' => ['', 'success'], '_' => ['sin dato', 'secondary']];
$porCausa = array_count_values(array_column($reinicios, 'causa'));
?>
<div class="text-body-secondary small mb-3"><i class="bi bi-info-circle me-1"></i>En cada barrido de VMware Shikata lee el <b>arranque</b> de cada host ESXi (solo lectura). Si cambia, el host se reinició:
  con los eventos del host y los de vSphere HA de su cluster se sabe <b>por qué</b> (PSOD/crash, reinicio pedido por alguien o se perdió sin aviso), cuánto estuvo fuera y qué VMs reinició HA en otros hosts.
  Llega como cambio «Host ESXi se reinició» a Vigilancia, a la campanita y a las alertas (Teams/correo).</div>
<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
  <a class="btn btn-sm btn-outline-secondary" href="/cambios"><i class="bi bi-arrow-left me-1"></i>Cambios</a>
  <div class="btn-group btn-group-sm">
    <?php foreach ([1 => '24 h', 7 => '7 días', 30 => '30 días', 365 => 'Todo'] as $k => $t): ?>
      <a class="btn btn-outline-secondary <?= $dias === $k ? 'active' : '' ?>" href="/cambios/hosts?<?= $qs(['dias' => $k]) ?>"><?= $t ?></a>
    <?php endforeach ?>
  </div>
  <?php foreach ($porCausa as $c => $n): [$t, $i, $col] = HostsEsx::CAUSAS[$c] ?? [$c, 'dot', 'secondary']; ?>
    <span class="badge text-bg-<?= $col ?>"><i class="bi bi-<?= $i ?> me-1"></i><?= $n ?> <?= e($t) ?></span>
  <?php endforeach ?>
  <form class="d-flex gap-2 ms-auto"><input type="hidden" name="dias" value="<?= $dias ?>">
    <input class="form-control form-control-sm" name="q" value="<?= e($q) ?>" placeholder="Host, cluster o VM…" style="width:230px"><button class="btn btn-sm btn-outline-primary"><i class="bi bi-search"></i></button>
    <a class="btn btn-sm btn-outline-success" href="/cambios/hosts?<?= $qs(['exportar' => 1]) ?>"><i class="bi bi-filetype-csv me-1"></i>CSV</a></form>
</div>

<?php if ($sinBarrido): ?>
  <div class="alert alert-info small"><i class="bi bi-hourglass-split me-1"></i>Todavía no hay hosts: se llenan con el próximo barrido de VMware (Conexiones → Barrer, o la programación de barrido).
    La primera vez se registran los arranques de los últimos 7 días, sin avisar.</div>
<?php endif ?>

<div class="atl-card mb-3"><div class="card-header"><i class="bi bi-hdd-rack-fill me-2"></i>Reinicios de hosts ESXi <small class="text-body-secondary ms-1"><?= count($reinicios) ?></small></div>
  <div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0 small">
  <thead class="table-light"><tr><th>Arranque</th><th>Host</th><th>Causa</th><th>Sin servicio</th><th>VMs que reinició HA</th><th></th></tr></thead><tbody>
  <?php foreach ($reinicios as $r): [$ct, $ci, $cc] = HostsEsx::CAUSAS[$r['causa']] ?? [$r['causa'], 'dot', 'secondary'];
    $ha = json_decode((string) $r['vms_ha_lista'], true) ?: []; $ev = json_decode((string) $r['eventos'], true) ?: []; ?>
    <tr><td class="text-nowrap"><?= fecha($r['arranque'], true) ?></td>
      <td><b><?= e(strtok((string) $r['host_nombre'], '.')) ?></b><div class="text-body-secondary"><?= e(trim($r['vcenter'] . ' · ' . $r['cluster'], ' ·')) ?></div></td>
      <td><span class="badge text-bg-<?= $cc ?>"><i class="bi bi-<?= $ci ?> me-1"></i><?= e($ct) ?></span><?= $r['usuario'] ? '<div class="text-body-secondary">por ' . e($r['usuario']) . '</div>' : '' ?></td>
      <td class="text-nowrap"><?= $r['caida_en'] ? 'desde ' . e(date('d/m H:i', strtotime($r['caida_en']))) . ' · ' . max(1, (int) round((strtotime($r['arranque']) - strtotime($r['caida_en'])) / 60)) . ' min' : '<span class="text-body-secondary">—</span>' ?></td>
      <td style="max-width:420px"><?= $ha ? '<b>' . count($ha) . '</b> <span class="text-body-secondary">' . e(implode(', ', $ha)) . '</span>' : '<span class="text-body-secondary">ninguna</span>' ?></td>
      <td><?php if ($ev): ?><button class="btn btn-sm btn-outline-secondary py-0" type="button" data-bs-toggle="collapse" data-bs-target="#ev<?= (int) $r['id'] ?>"><i class="bi bi-list-ul me-1"></i>Eventos</button><?php endif ?></td></tr>
    <?php if ($ev): ?><tr class="collapse" id="ev<?= (int) $r['id'] ?>"><td colspan="6" class="bg-body-tertiary"><ul class="list-unstyled mb-0 font-monospace" style="font-size:.78rem">
      <?php foreach ($ev as $x): ?><li><span class="text-body-secondary"><?= e($x['fecha'] ? date('d/m H:i:s', strtotime($x['fecha'])) : '') ?></span> <?= e($x['mensaje']) ?><?= $x['usuario'] ? ' <span class="text-body-secondary">(' . e($x['usuario']) . ')</span>' : '' ?></li><?php endforeach ?>
    </ul></td></tr><?php endif ?>
  <?php endforeach ?>
  <?php if (!$reinicios): ?><tr><td colspan="6" class="p-4 text-body-secondary">Ningún host ESXi se reinició en ese periodo.</td></tr><?php endif ?>
  </tbody></table></div></div>

<div class="atl-card"><div class="card-header"><i class="bi bi-hdd-rack me-2"></i>Hosts ESXi <small class="text-body-secondary ms-1"><?= count($hosts) ?></small></div>
  <div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0 small">
  <thead class="table-light"><tr><th>Host</th><th>Cluster</th><th>Último arranque</th><th>Conexión</th><th>Estado</th><th class="text-end">VMs encendidas</th><th>Equipo</th><th>Versión</th></tr></thead><tbody>
  <?php foreach ($hosts as $h): [$tt, $tc] = $tramo[HostsEsx::tramo($h['arranque'])]; ?>
    <tr><td><b><?= e(strtok((string) $h['nombre'], '.')) ?></b><div class="text-body-secondary"><?= e($h['vcenter']) ?></div></td><td><?= e($h['cluster']) ?></td>
      <td class="text-nowrap" data-order="<?= e($h['arranque']) ?>"><?= fecha($h['arranque'], true) ?><?= $tt ? ' <span class="badge text-bg-' . $tc . '">' . e($tt) . '</span>' : '' ?></td>
      <td><?= $h['conexion'] === 'connected' ? '<span class="text-success">conectado</span>' : '<span class="badge text-bg-danger">' . e($h['conexion']) . '</span>' ?><?= $h['mantenimiento'] ? ' <span class="badge text-bg-warning">mantenimiento</span>' : '' ?></td>
      <td><?= e($h['estado']) ?></td><td class="text-end"><?= (int) $h['vms'] ?></td>
      <td class="text-body-secondary"><?= e(trim($h['fabricante'] . ' ' . $h['modelo'])) ?></td><td class="text-body-secondary"><?= e($h['version']) ?></td></tr>
  <?php endforeach ?>
  </tbody></table></div></div>
