<form method="post" action="/admin/cuentas/guardar" class="atl-card p-4" style="max-width:960px">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
  <div class="row g-3">
    <div class="col-md-6"><label class="form-label">Nombre</label><input class="form-control" name="nombre" value="<?= e($c['nombre']) ?>" required maxlength="60" autofocus></div>
    <div class="col-md-2"><label class="form-label">Color</label><input type="color" class="form-control form-control-color w-100" name="color" value="<?= e($c['color']) ?>"></div>
    <div class="col-md-4 d-flex align-items-end"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="activa" id="activa" <?= $c['activa'] ? 'checked' : '' ?>><label class="form-check-label" for="activa">Activa</label></div></div>
    <div class="col-12"><label class="form-label">Imagen de la cuenta <span class="text-body-secondary small">(opcional: logo o ícono del cliente/proyecto)</span></label>
      <div class="d-flex align-items-center gap-3">
        <div id="logoVista" class="atl-logo-vista"><?php if (!empty($c['logo'])): ?><img src="<?= e($c['logo']) ?>" alt=""><?php else: ?><i class="bi bi-buildings" style="color:<?= e($c['color']) ?>"></i><?php endif ?></div>
        <div class="flex-grow-1">
          <input type="file" class="form-control" id="logoArchivo" accept="image/png,image/jpeg,image/webp,image/gif">
          <input type="hidden" name="logo" id="logoDato"><input type="hidden" name="logo_quitar" id="logoQuitar" value="">
          <div class="form-text">PNG, JPG, WebP o GIF. Se reduce sola a 128 px al elegirla. Sale como ícono chiquito arriba, junto al nombre de la cuenta.
            <a href="#" id="logoBorrar" class="ms-1 <?= empty($c['logo']) ? 'd-none' : '' ?>"><i class="bi bi-x-circle me-1"></i>Quitar imagen</a></div>
          <div class="text-danger small d-none" id="logoError"></div>
        </div>
      </div>
    </div>
    <div class="col-12"><label class="form-label">Descripción</label><input class="form-control" name="descripcion" value="<?= e($c['descripcion']) ?>" maxlength="300"></div>
    <div class="col-12"><label class="form-label"><i class="bi bi-shield-exclamation text-danger me-1"></i>Sitios de producción</label>
      <input class="form-control" name="sitios_prod" value="<?= e($c['sitios_prod'] ?? '') ?>" maxlength="1000" placeholder="Ej. DC-Principal, Sitio-Norte">
      <div class="form-text">Datacenters de VMware (o el «sitio» del servidor) que son producción, separados por coma. Sus servidores salen con la marca <span class="badge text-bg-danger">PROD</span> y medirlos pide autorización. También cuentan como producción los servidores con entorno «Producción» y las VMs de GCP con ambiente de producción.</div></div>
    <?php $adm = array_filter($usuarios, fn($u) => $u['rol'] === 'admin' && $u['activo']); $act = array_filter($usuarios, fn($u) => $u['rol'] !== 'admin' && $u['activo']); $ina = array_filter($usuarios, fn($u) => !$u['activo'] && $u['asignado']); ?>
    <div class="col-12" data-tour="usuarios">
      <div class="paso-t px-0"><i class="bi bi-people"></i>Quién entra a esta cuenta <span class="badge text-bg-primary ms-1" id="nUsu"></span></div>
      <?php if ($act): ?>
      <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
        <input type="search" class="form-control form-control-sm" id="buscaUsu" placeholder="Buscar usuario, nombre o rol" style="max-width:260px" autocomplete="off">
        <div class="form-check mb-0"><input class="form-check-input" type="checkbox" id="soloMarc"><label class="form-check-label small" for="soloMarc">Ver solo los marcados</label></div>
        <span class="ms-auto"><button type="button" class="btn btn-sm btn-outline-secondary" data-todos="1">Marcar los que se ven</button> <button type="button" class="btn btn-sm btn-outline-secondary" data-todos="0">Quitar los que se ven</button></span>
      </div>
      <div class="row g-2" id="listaUsu">
      <?php foreach ($act as $u): ?>
        <div class="col-md-6" data-b="<?= e(mb_strtolower($u['usuario'] . ' ' . $u['nombre'] . ' ' . App\Core\Permisos::rolDe($u)['nombre'])) ?>"><label class="marca"><input class="form-check-input" type="checkbox" name="usuarios[]" value="<?= (int) $u['id'] ?>" <?= $u['asignado'] ? 'checked' : '' ?>>
          <?= avatar($u) ?><span class="marca-t"><b><?= e($u['nombre']) ?></b><small><?= e($u['usuario']) ?></small></span><?= rol_badge($u) ?></label></div>
      <?php endforeach ?>
      <div class="col-12 small text-body-secondary d-none" id="usuNada">Nadie coincide.</div>
      </div>
      <?php else: ?><div class="small text-body-secondary">Solo hay administradores. <a href="/admin/usuarios/nuevo">Crear un usuario</a></div><?php endif ?>
      <?php if ($adm): ?><div class="small text-body-secondary mt-3"><i class="bi bi-shield-fill-check me-1"></i><span>Entran siempre, por ser administradores:</span> <b><?= e(implode(', ', array_column($adm, 'usuario'))) ?></b></div><?php endif ?>
      <?php if ($ina): ?><div class="small text-body-secondary mt-1"><i class="bi bi-person-x me-1"></i><span>Desactivados que conservan la cuenta si regresan:</span> <?= e(implode(', ', array_column($ina, 'usuario'))) ?></div><?php endif ?>
    </div>
  </div>
  <div class="mt-4"><button class="btn btn-primary"><i class="bi bi-check2 me-1"></i>Guardar</button> <a class="btn btn-link" href="/admin/cuentas">Cancelar</a></div>
</form>

<style>
.atl-logo-vista{width:64px;height:64px;border-radius:.5rem;border:1px solid var(--bs-border-color);display:flex;align-items:center;justify-content:center;background:var(--bs-tertiary-bg);flex:none;overflow:hidden}
.atl-logo-vista img{width:100%;height:100%;object-fit:contain}
.atl-logo-vista i{font-size:1.8rem}
</style>
<script>
(() => {
  const arch = document.getElementById('logoArchivo'), dato = document.getElementById('logoDato'), quitar = document.getElementById('logoQuitar'),
        vista = document.getElementById('logoVista'), borrar = document.getElementById('logoBorrar'), err = document.getElementById('logoError'),
        original = vista.innerHTML;
  const fallo = t => { err.textContent = t; err.classList.remove('d-none'); arch.value = ''; dato.value = ''; };
  arch.addEventListener('change', () => {
    err.classList.add('d-none');
    const f = arch.files[0]; if (!f) { dato.value = ''; vista.innerHTML = original; return; }
    if (!/^image\/(png|jpeg|webp|gif)$/.test(f.type)) return fallo('Formato no soportado: usa PNG, JPG, WebP o GIF.');
    if (f.size > 10 * 1024 * 1024) return fallo('La imagen pesa más de 10 MB.');
    const url = URL.createObjectURL(f), img = new Image();
    img.onload = () => {
      // Se reduce en el navegador a 128 px (lado mayor) y se guarda como PNG: el servidor no necesita GD
      const lado = 128, k = Math.min(1, lado / Math.max(img.width, img.height)),
            w = Math.max(1, Math.round(img.width * k)), h = Math.max(1, Math.round(img.height * k)),
            cv = Object.assign(document.createElement('canvas'), {width: w, height: h});
      const cx = cv.getContext('2d'); cx.imageSmoothingQuality = 'high'; cx.drawImage(img, 0, 0, w, h);
      URL.revokeObjectURL(url);
      dato.value = cv.toDataURL('image/png'); quitar.value = '';
      vista.innerHTML = ''; vista.appendChild(Object.assign(new Image(), {src: dato.value, alt: ''}));
      borrar.classList.remove('d-none');
    };
    img.onerror = () => { URL.revokeObjectURL(url); fallo('No se pudo leer la imagen.'); };
    img.src = url;
  });
  borrar.addEventListener('click', ev => {
    ev.preventDefault(); arch.value = ''; dato.value = ''; quitar.value = '1'; err.classList.add('d-none');
    vista.innerHTML = '<i class="bi bi-buildings" style="color:' + document.querySelector('[name=color]').value + '"></i>';
    borrar.classList.add('d-none');
  });
})();
</script>
<?php ob_start() ?>
<script>
(() => {   // quién entra: buscar, ver solo los marcados y contar
  const l = document.getElementById('listaUsu'); if (!l) { document.getElementById('nUsu').remove(); return; }
  const f = [...l.querySelectorAll('[data-b]')], q = document.getElementById('buscaUsu'), solo = document.getElementById('soloMarc');
  const cb = x => x.querySelector('input');
  const ver = () => { const t = q.value.trim().toLowerCase(); let n = 0;
    f.forEach(x => { const s = x.dataset.b.includes(t) && (!solo.checked || cb(x).checked); x.classList.toggle('d-none', !s); n += s; });
    document.getElementById('usuNada').classList.toggle('d-none', n > 0); };
  const contar = () => document.getElementById('nUsu').textContent = f.filter(x => cb(x).checked).length + ' / ' + f.length;
  q.addEventListener('input', ver); q.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
  solo.addEventListener('change', ver); l.addEventListener('change', contar);
  document.querySelectorAll('[data-todos]').forEach(b => b.addEventListener('click', () => { f.filter(x => !x.classList.contains('d-none')).forEach(x => cb(x).checked = b.dataset.todos === '1'); contar(); ver(); }));
  contar();
})();
</script>
<?php $scripts = ($scripts ?? '') . ob_get_clean() ?>
