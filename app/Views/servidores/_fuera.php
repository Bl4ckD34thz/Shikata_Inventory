<?php
/* Pestaña «Fuera de operación» de Servidores. Usa $fuera (Operacion::lista) */
use App\Services\{Accesos, Operacion};
$opPor = array_count_values(array_column($fuera, 'estado')); $opera = puede('operador');
?>
<div class="atl-card rounded-top-0">
  <div class="card-header d-flex flex-wrap gap-2 align-items-center">
    <span><i class="bi bi-power me-2"></i>Fuera de operación <small class="text-body-secondary">no se escanean ni cuentan en tableros, módulos y reportes; sus resultados se conservan</small></span>
    <?php foreach (Operacion::ESTADOS as $k => [$t, $c, $i]): if (empty($opPor[$k])) continue; ?><span class="badge text-bg-<?= $c ?>"><i class="bi bi-<?= $i ?>"></i> <?= $opPor[$k] ?> <span><?= e($t) ?></span></span><?php endforeach ?>
    <a class="btn btn-sm btn-outline-success ms-auto" href="/servidores?exportar=fuera"><i class="bi bi-filetype-csv me-1"></i>CSV</a>
  </div>
  <div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0 small atl-dt text-nowrap" data-pagina="50">
    <thead class="table-light"><tr><th>Servidor</th><th>Estado</th><th>Motivo</th><th>Desde</th><th>Quién</th><th>Sitio</th><th>Sistema</th><th>Último cumplimiento</th><th>Último SFIT</th><th>Número de cambio</th><?= $opera ? '<th class="no-orden"></th>' : '' ?></tr></thead><tbody>
    <?php foreach ($fuera as $s): [$t, $c, $i] = Operacion::ESTADOS[$s['estado']]; $dias = $s['estado_desde'] ? (int) floor((time() - strtotime($s['estado_desde'])) / 86400) : null; ?>
      <tr<?= $s['prod'] && $s['estado'] !== 'baja' ? ' class="table-danger"' : '' ?>>
        <td data-search="<?= e($s['hostname'] . ' ' . $s['maquina'] . ' ' . $s['ip_acceso']) ?>"><a class="fw-semibold text-decoration-none" href="/servidores/ver?id=<?= (int) $s['id'] ?>"><?= e($s['hostname'] ?: $s['maquina']) ?></a><?= $s['prod'] ? ' <span class="badge text-bg-danger">PROD</span>' : '' ?>
          <?= $s['encendida'] ? ' <span class="badge text-bg-warning" title="' . e(\App\Core\I18n::t('Alguien lo puso fuera de operación a mano, pero la máquina sigue encendida')) . '"><i class="bi bi-lightning-charge-fill"></i> <span>sigue encendida</span></span>' : '' ?>
          <div class="text-body-secondary"><code class="small"><?= e($s['ip_acceso']) ?></code><?= $s['maquina'] && strcasecmp($s['maquina'], (string) $s['hostname']) ? ' · VM ' . e($s['maquina']) : '' ?></div></td>
        <td><span class="badge text-bg-<?= $c ?>"><i class="bi bi-<?= $i ?> me-1"></i><span><?= e($t) ?></span></span></td>
        <td class="text-wrap" style="min-width:180px"><?= e($s['estado_motivo'] ?: \App\Core\I18n::t('Puesto a mano')) ?></td>
        <td data-order="<?= e($s['estado_desde']) ?>"><?= fecha($s['estado_desde'], true) ?><?= $dias !== null ? ' <span class="text-body-secondary">(' . $dias . ' d)</span>' : '' ?></td>
        <td><?= e($s['estado_por']) ?></td><td><?= e($s['sitio_ef']) ?></td><td><?= $s['windows'] ? '<i class="bi bi-windows srv-win me-1"></i>Windows' : '<i class="bi bi-tux me-1"></i>Linux' ?></td>
        <td data-order="<?= $s['csd']['pct'] ?? -1 ?>"><?= $s['csd'] ? '<b>' . (float) $s['csd']['pct'] . ' %</b> <span class="text-body-secondary">' . fecha($s['csd']['fecha'], true) . '</span>' : '—' ?></td>
        <td><?php if ($s['acc'] && !$s['windows']): [$st, $sc] = Accesos::SFIT[$s['acc']['sfit_estado'] ?: 'no_corrido']; ?><span class="badge text-bg-<?= $sc ?><?= $sc === 'light' ? ' border' : '' ?>"><?= e($st) ?></span> <span class="text-body-secondary"><?= fecha($s['acc']['fecha'], true) ?></span><?php else: ?>—<?php endif ?></td>
        <td><?= $s['estado_crq'] ? '<code>' . e($s['estado_crq']) . '</code>' : '' ?></td>
        <?php if ($opera): ?><td><?php if ($s['estado'] !== 'baja'): ?><button type="button" class="btn btn-sm btn-outline-danger py-0" data-bs-toggle="modal" data-bs-target="#mBaja" data-id="<?= (int) $s['id'] ?>" data-nombre="<?= e($s['hostname']) ?>"><i class="bi bi-archive me-1"></i>Confirmar baja</button><?php endif ?>
          <?php if (!$s['estado_auto'] || $s['encendida']): ?><form method="post" action="/servidores/operacion" class="d-inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $s['id'] ?>"><input type="hidden" name="estado" value="activo"><button class="btn btn-sm btn-outline-secondary py-0"><i class="bi bi-arrow-counterclockwise me-1"></i>Regresar a operación</button></form><?php endif ?></td><?php endif ?></tr>
    <?php endforeach ?>
  </tbody></table></div>
  <?php if (!$fuera): ?><div class="p-4 text-body-secondary">Todos los servidores del inventario están en operación.</div><?php endif ?>
  <p class="small text-body-secondary px-3 py-2 mb-0 border-top"><i class="bi bi-info-circle me-1"></i>Lo decide cada barrido: una máquina apagada sale de operación; si además la renombran como baja, pasa de <?= Operacion::DIAS_BAJA ?> días apagada o ya no existe, queda «Por dar de baja». Si la vuelven a encender regresa sola y se marca para volver a medir. La baja definitiva la confirma una persona con su número de cambio.</p>
</div>
<?php if ($opera): ?>
<div class="modal fade" id="mBaja" tabindex="-1" aria-labelledby="mBajaT" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
  <form method="post" action="/servidores/operacion" class="m-0"><?= csrf_field() ?><input type="hidden" name="id" id="mBajaId"><input type="hidden" name="estado" value="baja">
  <div class="modal-header"><h5 class="modal-title" id="mBajaT"><i class="bi bi-archive text-danger me-2"></i><span>Baja definitiva de</span> <span id="mBajaNom"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body small"><p>Queda registrada como baja y ya no regresa sola aunque la máquina se encienda. Su historial y sus resultados no se borran. Shikata no toca la máquina: solo cambia el inventario.</p>
    <label class="form-label fw-semibold" for="mBajaCrq">Número de cambio que la autoriza</label><input class="form-control" name="crq" id="mBajaCrq" required maxlength="20" pattern="[A-Za-z]{0,6}[0-9]{3,}" placeholder="CRQ000000000000" autocomplete="off"></div>
  <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-danger"><i class="bi bi-archive me-1"></i>Confirmar baja</button></div>
  </form></div></div></div>
<?php endif ?>
