<?php
use App\Services\Software;
$tab = 'politica'; require __DIR__ . '/_tabs.php'; $adm = puede('admin');
$sisT = ['todos' => 'Linux y Windows', 'linux' => 'Linux', 'windows' => 'Windows'];
$quitar = fn(string $u, int $id, string $q) => '<form method="post" action="' . $u . '" onsubmit="return confirm(this.dataset.q)" data-q="' . e($q) . '">' . csrf_field() . '<input type="hidden" name="id" value="' . $id . '"><button class="btn btn-sm btn-outline-danger py-0" aria-label="Quitar"><i class="bi bi-trash"></i></button></form>';
?>
<div class="row g-3">
<?php if ($adm): ?>
<div class="col-xl-4"><div class="atl-card"><div class="card-header"><i class="bi bi-plus-circle me-2"></i>Agregar reglas</div>
  <form method="post" action="/admin/software/regla" class="p-3"><?= csrf_field() ?>
    <div class="row g-2 mb-2"><div class="col"><label class="form-label" for="rDec">Decisión</label><select class="form-select form-select-sm" id="rDec" name="decision"><option value="permitido">Permitido</option><option value="no_permitido">No permitido</option></select></div>
      <div class="col"><label class="form-label" for="rSis">Aplica a</label><select class="form-select form-select-sm" id="rSis" name="sis"><?php foreach ($sisT as $k => $t): ?><option value="<?= $k ?>"><?= $t ?></option><?php endforeach ?></select></div></div>
    <label class="form-label" for="rPat">Nombre del software</label><textarea class="form-control form-control-sm font-monospace" id="rPat" name="patrones" rows="5" placeholder="TeamViewer*&#10;nmap"></textarea>
    <div class="form-text mb-2">Uno por línea; puedes pegar tu lista autorizada. <code>*</code> abarca cualquier texto y no importan las mayúsculas. Vacío = cualquier software del editor.</div>
    <label class="form-label" for="rEd">Editor (opcional)</label><input class="form-control form-control-sm mb-2" id="rEd" name="editor" maxlength="200" placeholder="Red Hat*">
    <label class="form-label" for="rMot">Motivo (opcional)</label><input class="form-control form-control-sm mb-3" id="rMot" name="motivo" maxlength="300">
    <button class="btn btn-sm btn-primary">Agregar</button>
  </form></div>
  <div class="atl-card mt-3 p-3"><div class="fw-semibold mb-1"><i class="bi bi-magic me-1"></i>Reglas sugeridas</div>
    <p class="small text-body-secondary mb-2">Permite los paquetes del fabricante del sistema operativo y prohíbe control remoto, escaneo, P2P, minería y protocolos sin cifrar. Es un punto de partida: después quita las que no apliquen.</p>
    <form method="post" action="/admin/software/sugeridas"><?= csrf_field() ?><button class="btn btn-sm btn-outline-primary">Cargar <?= count(Software::SUGERIDAS) ?> reglas sugeridas</button></form></div></div>
<?php endif ?>
<div class="<?= $adm ? 'col-xl-8' : 'col-12' ?>">
  <div class="alert alert-info small">Si dos reglas chocan, gana <b>No permitido</b>. Lo que ninguna regla cubre sale <b>Por revisar</b>. La política solo clasifica y reporta: Shikata no bloquea ni desinstala nada.</div>
  <div class="atl-card mb-3"><div class="card-header"><i class="bi bi-list-check me-2"></i>Reglas</div>
  <table class="table table-sm table-hover align-middle mb-0 small atl-dt atl-izq" data-pagina="50"><thead class="table-light"><tr><?php if ($adm): ?><th class="no-orden"></th><?php endif ?><th>Decisión</th><th>Nombre</th><th>Editor</th><th>Aplica a</th><th>Motivo</th><th title="Software distinto que cubre esta regla">Abarca</th><th>Creada por</th></tr></thead><tbody>
  <?php foreach ($reglas as $r): ?>
    <tr><?php if ($adm): ?><td><?= $quitar('/admin/software/regla/borrar', (int) $r['id'], '¿Quitar esta regla?') ?></td><?php endif ?><td><?= $badgeSw($r['decision']) ?></td><td><?= $r['patron'] !== '' ? '<code>' . e($r['patron']) . '</code>' : 'Cualquiera' ?></td><td><?= $r['editor'] !== '' ? '<code>' . e($r['editor']) . '</code>' : 'Cualquiera' ?></td><td><?= $sisT[$r['sistema']] ?></td><td style="white-space:normal"><?= e((string) $r['motivo']) ?></td><td><?= (int) $r['n'] ?></td>
      <td data-order="<?= e($r['creado_en']) ?>"><?= e((string) $r['creado_por']) ?><div class="text-body-secondary"><?= fecha($r['creado_en']) ?></div></td></tr>
  <?php endforeach ?>
  </tbody></table></div>
  <div class="atl-card"><div class="card-header d-flex"><span><i class="bi bi-calendar-check me-2"></i>Excepciones por servidor</span><small class="ms-auto text-body-secondary">se dan de alta desde la página del servidor</small></div>
  <table class="table table-sm table-hover align-middle mb-0 small atl-dt atl-izq" data-pagina="25"><thead class="table-light"><tr><?php if ($adm): ?><th class="no-orden"></th><?php endif ?><th>Servidor</th><th>Software</th><th>Motivo</th><th>Folio</th><th>Vence</th><th>Autorizó</th></tr></thead><tbody>
  <?php foreach ($exc as $x): ?>
    <tr><?php if ($adm): ?><td><?= $quitar('/admin/software/excepcion/borrar', (int) $x['id'], '¿Quitar esta excepción?') ?></td><?php endif ?><td><a class="fw-semibold text-decoration-none" href="/software/servidor?id=<?= (int) $x['servidor_id'] ?>"><?= e($x['hostname']) ?></a></td><td><?= e($x['nombre']) ?></td><td style="white-space:normal"><?= e($x['motivo']) ?></td><td><?= e((string) $x['folio']) ?></td>
      <td data-order="<?= e($x['vence']) ?>"><?= fecha($x['vence']) ?><?= $x['vigente'] ? '' : ' <span class="badge text-bg-secondary">vencida</span>' ?></td><td><?= e((string) $x['creado_por']) ?></td></tr>
  <?php endforeach ?>
  </tbody></table></div>
</div></div>
