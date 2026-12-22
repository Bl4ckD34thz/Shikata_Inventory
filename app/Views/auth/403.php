<?php use App\Core\{Auth, Permisos};
// $pide = [módulo | lista | null, nivel] si el usuario tiene un rol propio
$pide ??= null; $m = $pide ? (is_array($pide[0]) ? $pide[0][0] : $pide[0]) : null; ?>
<div class="d-flex flex-column align-items-center text-center py-5">
  <div class="display-1 fw-bold" style="color:var(--accent)"><i class="bi bi-shield-lock"></i></div>
  <h2 class="fw-bold mt-2">Tu rol no tiene permiso para esto</h2>
  <?php if ($pide && isset(Permisos::MODULOS[$m])): ?>
    <p class="mb-2"><?= rol_badge(Auth::usuario()) ?></p>
    <p class="text-body-secondary mb-4"><span>Hace falta el permiso</span> <span class="atl-niv n<?= (int) $pide[1] ?>"><?= e(Permisos::NIVELES[$pide[1]][0]) ?></span> <span>en</span> <b><?= e(Permisos::MODULOS[$m][0]) ?></b>. <span>Pídeselo a un administrador.</span></p>
  <?php else: ?>
    <p class="text-body-secondary mb-4">Necesitas el rol <span class="atl-rol <?= e($pide ? 'admin' : $nivel) ?>"><?= e(Auth::ROLES[$pide ? 'admin' : $nivel][0]) ?></span> o superior. Si lo necesitas, pídeselo a un administrador.</p>
  <?php endif ?>
  <a class="btn btn-primary" href="/"><i class="bi bi-house-door me-1"></i> Volver al tablero</a>
</div>
