<?php /** Dependencias en tarjetas. Antes del require: $tarjetas (App\Services\Tarjetas) */ ?>
<div class="shk-tj mb-3 sg-pantalla" id="tarjetas"></div>
<?php ob_start() ?>
<script src="/assets/shikata-hud.js?v=<?= @filemtime(BASE_PATH . '/public/assets/shikata-hud.js') ?>"></script>
<script src="/assets/shikata-tarjetas.js?v=<?= @filemtime(BASE_PATH . '/public/assets/shikata-tarjetas.js') ?>"></script>
<script>ShikataTarjetas(document.getElementById('tarjetas'), <?= json_encode($tarjetas, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>);</script>
<?php $scripts = ($scripts ?? '') . ob_get_clean() ?>
