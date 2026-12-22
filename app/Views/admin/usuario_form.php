<?php
use App\Core\{Auth, Permisos};
$nuevo = empty($d['id']); $sel = Permisos::esPropio($d) ? 'r' . (int) $d['rol_id'] : ($d['rol'] ?? 'consulta');
?>
<form method="post" action="/admin/usuarios/guardar" id="fUsu"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) ($d['id'] ?? 0) ?>">
<div class="row justify-content-center"><div class="col-xl-9">
<div class="atl-card mb-3">
  <div class="paso-t"><b>1</b>Quién es</div>
  <div class="row g-3 p-3 pt-0">
    <div class="col-md-4"><label class="form-label" for="uUsu">Usuario</label>
      <input class="form-control" name="usuario" id="uUsu" value="<?= e($d['usuario'] ?? '') ?>" <?= $nuevo ? 'required autofocus pattern="[a-z][a-z0-9._\-]{2,31}"' : 'disabled' ?> placeholder="ej. jperez">
      <?php if ($nuevo): ?><small class="text-body-secondary">minúsculas, números, punto o guion</small><?php endif ?></div>
    <div class="col-md-4"><label class="form-label" for="uNom">Nombre</label><input class="form-control" name="nombre" id="uNom" value="<?= e($d['nombre'] ?? '') ?>" required></div>
    <div class="col-md-4"><label class="form-label" for="uCor">Correo</label><input class="form-control" type="email" name="correo" id="uCor" value="<?= e($d['correo'] ?? '') ?>"></div>
  </div>
</div>

<div class="atl-card mb-3">
  <div class="paso-t"><b>2</b>Qué puede hacer <a class="ms-auto small fw-normal" href="/admin/roles">Ver y comparar roles</a></div>
  <div class="p-3 pt-0">
    <?php if (($d['origen'] ?? 'local') === 'sso'): ?><div class="alert alert-info small py-2"><i class="bi bi-info-circle me-1"></i>Entra por SSO: si sus grupos le dan Operador o Administrador, mandan los grupos. Un rol propio solo aplica cuando sus grupos le dan Consulta.</div><?php endif ?>
    <div class="row g-3">
      <?php foreach (Auth::ROLES as $k => [$nom, $desc]): ?>
        <div class="col-md-4"><label class="atl-opcion-rol w-100 h-100"><input type="radio" name="rol" value="<?= $k ?>" <?= $sel === $k ? 'checked' : '' ?>>
          <span><i class="bi bi-<?= Permisos::ICONOS[$k] ?>"></i><b><?= e($nom) ?></b><small><?= e($desc) ?></small></span></label></div>
      <?php endforeach ?>
    </div>
    <div class="form-label mt-3 mb-2">Roles propios</div>
    <div class="row g-3">
      <?php foreach (Permisos::propios() as $id => $r): $ej = count(array_filter($r['niveles'], fn($n) => $n === 2)); $cam = count(array_filter($r['niveles'], fn($n) => $n === 3)); ?>
        <div class="col-md-4"><label class="atl-opcion-rol w-100 h-100"><input type="radio" name="rol" value="r<?= $id ?>" <?= $sel === "r$id" ? 'checked' : '' ?>>
          <span><i class="bi bi-person-gear" style="color:<?= e($r['color']) ?>"></i><b><?= e($r['nombre']) ?></b><small><?= e((string) $r['descripcion']) ?></small>
            <span class="rol-mini"><span class="atl-niv n2"><i class="bi bi-play-circle"></i>Ejecuta: <?= $ej + $cam ?></span><?php if ($cam): ?><span class="atl-niv n3"><i class="bi bi-exclamation-triangle"></i>Cambia: <?= $cam ?></span><?php endif ?></span></span></label></div>
      <?php endforeach ?>
      <div class="col-md-4"><a class="rol-nuevo" href="/admin/roles/editar"><i class="bi bi-plus-lg"></i>Crear un rol a la medida</a></div>
    </div>
  </div>
</div>

<div class="atl-card mb-3">
  <div class="paso-t"><b>3</b>En qué cuentas <span class="ms-auto small fw-normal text-body-secondary" id="nCta"></span></div>
  <div class="p-3 pt-0">
    <div class="alert alert-info small py-2 d-none" id="ctaAdmin"><i class="bi bi-info-circle me-1"></i>El administrador entra a todas las cuentas: no hace falta marcarlas.</div>
    <div class="alert alert-warning small py-2 d-none" id="ctaCero"><i class="bi bi-exclamation-triangle me-1"></i>Sin ninguna cuenta marcada podrá entrar a Shikata, pero no verá servidores.</div>
    <input type="hidden" name="con_cuentas" value="1">
    <div class="row g-2" id="listaCta">
      <?php foreach ($cuentas as $c): ?>
      <div class="col-md-6"><label class="marca"><input class="form-check-input" type="checkbox" name="cuentas[]" value="<?= (int) $c['id'] ?>" <?= $c['asignada'] ? 'checked' : '' ?>>
        <?php if (!empty($c['logo'])): ?><img src="<?= e($c['logo']) ?>" alt="" class="atl-cuenta-logo"><?php else: ?><i class="bi bi-buildings fs-5" style="color:<?= e($c['color']) ?>"></i><?php endif ?>
        <span class="marca-t"><b><?= e($c['nombre']) ?></b><small><?= number_format((int) $c['servidores']) ?> servidores</small></span></label></div>
      <?php endforeach ?>
      <?php if (!$cuentas): ?><div class="col-12 small text-body-secondary">Todavía no hay cuentas. <a href="/admin/cuentas/editar">Crear la primera</a></div><?php endif ?>
    </div>
  </div>
</div>
<?php if ($nuevo): ?><div class="alert alert-info py-2 small"><i class="bi bi-info-circle me-1"></i>Al guardar, Shikata genera una <b>contraseña temporal</b> que verás una sola vez. El usuario la cambiará en su primer acceso.</div><?php endif ?>
<div class="d-flex gap-2 mb-4">
  <button class="btn btn-primary"><i class="bi bi-check2 me-1"></i><?= $nuevo ? 'Crear usuario' : 'Guardar cambios' ?></button>
  <a class="btn btn-outline-secondary" href="/admin/usuarios">Cancelar</a>
</div>
</div></div></form>
<?php ob_start() ?>
<script>
(() => {
  const f = document.getElementById('fUsu'), l = document.getElementById('listaCta'), el = i => document.getElementById(i);
  const ver = () => {
    const adm = f.querySelector('[name=rol]:checked')?.value === 'admin', c = [...l.querySelectorAll('input')], n = c.filter(x => x.checked).length;
    el('ctaAdmin').classList.toggle('d-none', !adm); el('ctaCero').classList.toggle('d-none', adm || n > 0 || !c.length);
    l.classList.toggle('opacity-50', adm); el('nCta').textContent = adm || !c.length ? '' : n + ' / ' + c.length;
  };
  f.addEventListener('change', ver); ver();
})();
</script>
<?php $scripts = ($scripts ?? '') . ob_get_clean() ?>
