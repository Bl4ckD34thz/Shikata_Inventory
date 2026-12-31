    <p class="atl-legal"><i class="bi bi-lock-fill"></i> Acceso restringido. Toda sesión queda registrada.</p>
    <?php $lng = App\Core\I18n::idioma(); $aqui = $_SERVER['REQUEST_URI'] ?? '/login'; ?>
    <p class="atl-legal"><i class="bi bi-translate"></i>
      <?php foreach (App\Core\I18n::IDIOMAS as $cl => $nom): ?><?= $cl !== 'es' ? ' · ' : ' ' ?><a href="/idioma?l=<?= $cl ?>&amp;volver=<?= e(urlencode($aqui)) ?>" class="<?= $cl === $lng ? 'fw-bold' : '' ?>" style="color:inherit"><?= e($nom) ?></a><?php endforeach ?></p>
    <p class="atl-legal atl-autor">by <?= autor_html() ?></p>
  </section>
</div>
<script>
// Mostrar / ocultar contraseña y aviso de Bloq Mayús
document.querySelectorAll('[data-ver]').forEach(b => b.addEventListener('click', () => {
  const i = document.getElementById(b.dataset.ver); const v = i.type === 'password'; i.type = v ? 'text' : 'password';
  b.querySelector('i').className = 'bi ' + (v ? 'bi-eye-slash' : 'bi-eye'); i.focus();
}));
document.querySelectorAll('input[type=password]').forEach(i => i.addEventListener('keyup', e => {
  const a = document.getElementById('atlCaps'); if (a && e.getModifierState) a.hidden = !e.getModifierState('CapsLock');
}));
document.querySelectorAll('form[data-cargando]').forEach(f => f.addEventListener('submit', () => {
  const b = f.querySelector('button[type=submit]'); b.disabled = true; b.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>' + f.dataset.cargando;
}));
</script>
<script src="/assets/atalaya.js?v=<?= @filemtime(BASE_PATH . '/public/assets/atalaya.js') ?>"></script>
</body>
</html>
