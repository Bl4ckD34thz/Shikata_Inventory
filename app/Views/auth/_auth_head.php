<?php $T = App\Services\Tema::class; $corp = !$T::globalPropio(); // acceso corporativo en todos los temas de fábrica; un tema propio conserva el suyo ?>
<!doctype html>
<html lang="<?= App\Core\I18n::idioma() ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($tituloPagina) ?> · Shikata</title>
<?= App\Services\Tema::cabeza(true) ?>
<link rel="preload" href="/vendor/fuentes/inter-latin-400-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="/vendor/fuentes/inter-latin-600-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="/vendor/fuentes/fuentes.css?v=<?= @filemtime(BASE_PATH . '/public/vendor/fuentes/fuentes.css') ?>">
<link rel="stylesheet" href="/vendor/bootstrap-icons/bootstrap-icons.min.css?v=<?= @filemtime(BASE_PATH . '/public/vendor/bootstrap-icons/bootstrap-icons.min.css') ?>">
<link rel="stylesheet" href="/vendor/adminlte/css/adminlte.min.css?v=<?= @filemtime(BASE_PATH . '/public/vendor/adminlte/css/adminlte.min.css') ?>">
<link rel="stylesheet" href="/assets/atalaya.css?v=<?= @filemtime(BASE_PATH . '/public/assets/atalaya.css') ?>">
<link rel="stylesheet" href="/assets/atalaya-login.css?v=<?= @filemtime(BASE_PATH . '/public/assets/atalaya-login.css') ?>">
<?= $T::hojas(true) ?>
</head>
<body class="atl-login">
<div class="atl-login-wrap">
  <section class="atl-hero" aria-hidden="true">
    <canvas id="atlRadar"></canvas>
    <div class="atl-hero-top">
      <?php require BASE_PATH . '/app/Views/layout/_logo.php' ?>
      <div><b>Shikata</b><small class="atl-lema-shikata">Inventario multicuenta</small><small class="atl-lema-empresa">Infrastructure · Security · Compliance</small></div>
    </div>
    <?php if ($T::texto('leyenda') !== ''): ?><div class="atl-leyenda"><?= e($T::texto('leyenda')) ?></div><?php endif ?>
    <div class="atl-hero-main">
      <h1><?= e($T::texto('titulo', $corp ? 'Gestión integral de' : 'Toda tu flota Linux y Windows,')) ?><br><span><?= e($T::texto('titulo2', $corp ? 'infraestructura TI' : 'a la vista.')) ?></span></h1>
      <p><?= e($T::texto('descripcion', $corp ? 'Inventario, seguridad, cumplimiento y automatización en una sola plataforma.' : 'Centraliza tu infraestructura Linux y Windows. Descubre activos en VMware y GCP, consolida el inventario con Ansible y supervisa el cumplimiento desde una sola plataforma.')) ?></p>
      <ul class="atl-feats">
        <li><i class="bi bi-hdd-stack"></i><span><b>Inventario vivo</b>VMware, GCP y Ansible en una sola vista</span></li>
        <li><i class="bi bi-shield-check"></i><span><b>Cumplimiento</b>CIS Benchmark por servidor, sitio y flota</span></li>
        <li><i class="bi bi-heart-pulse"></i><span><b>Healthcheck</b>Estado operativo de servidores y clusters</span></li>
        <?php if ($corp): ?><li><i class="bi bi-gear"></i><span><b>Automatización</b>Playbooks con Ansible</span></li><?php endif ?>
      </ul>
    </div>
    <div class="atl-hero-term"><span class="p">shikata@infra:~$</span> <span id="atlTyping"></span><i class="c"></i></div>
  </section>
  <section class="atl-panel">
