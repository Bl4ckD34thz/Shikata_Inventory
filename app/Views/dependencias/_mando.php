<?php /** Centro de mando. Antes del require: $mando (App\Services\Mando::datos) */ ?>
<div class="shk-mando mb-3" id="mando"></div>
<?php ob_start() ?>
<script src="/assets/shikata-mando.js?v=<?= @filemtime(BASE_PATH . '/public/assets/shikata-mando.js') ?>"></script>
<script>ShikataMando(document.getElementById('mando'), <?= json_encode($mando, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>);</script>
<?php $scripts = ($scripts ?? '') . ob_get_clean() ?>
