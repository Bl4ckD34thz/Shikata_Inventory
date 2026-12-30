// Shikata: modo de color (claro / oscuro / sistema / shikata = rojo cyberpunk / empresa = empresarial), atajo "/" para buscar
(function () {
  // La lista de temas, el global y lo que escogió el usuario en esta sesión vienen de SHK_TEMA (App\Services\Tema::cabeza)
  const T = window.SHK_TEMA;
  function aplicar(m) {
    T.pintar(m);   // colores e ícono de la pestaña
    document.querySelectorAll('.atl-modo [data-modo]').forEach(b => b.classList.toggle('active', b.dataset.modo === m));
    const ico = document.getElementById('atlModoIco');
    if (ico) ico.className = 'bi bi-' + T.t[m].i;
    document.dispatchEvent(new Event('tema-cambiado'));
  }
  document.querySelectorAll('.atl-modo [data-modo]').forEach(b => b.addEventListener('click', () => { const otro = T.guardar(b.dataset.modo); aplicar(b.dataset.modo); if (otro) location.reload(); /* cambia el nombre del producto */ }));
  matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => { if (T.actual() === 'auto') aplicar('auto'); });
  aplicar(T.actual());

  document.addEventListener('keydown', e => {
    if (e.key !== '/' || /input|textarea|select/i.test(document.activeElement.tagName)) return;
    const q = document.querySelector('.atl-buscar input'); if (q) { e.preventDefault(); q.focus(); q.select(); }
  });

  // OverlayScrollbars en el menú lateral (como AdminLTE)
  const sb = document.querySelector('.sidebar-wrapper');
  if (sb && window.OverlayScrollbarsGlobal?.OverlayScrollbars && innerWidth > 992)
    OverlayScrollbarsGlobal.OverlayScrollbars(sb, { scrollbars: { theme: 'os-theme-light', autoHide: 'leave', clickScroll: true } });

  // Medidor de contraseña: <input data-medidor="idDelMedidor">
  document.querySelectorAll('input[data-medidor]').forEach(inp => {
    const m = document.getElementById(inp.dataset.medidor); if (!m) return;
    const bar = m.querySelector('span'), txt = m.nextElementSibling;
    inp.addEventListener('input', () => {
      const p = inp.value; let s = 0;
      if (p.length >= 12) s++; if (p.length >= 16) s++;
      s += [/[a-z]/, /[A-Z]/, /\d/, /[^a-zA-Z\d]/].filter(r => r.test(p)).length - 1;
      s = Math.max(0, Math.min(5, s));
      const c = ['#dc2626', '#dc2626', '#d97706', '#d97706', '#16a34a', '#0d9488'][s];
      bar.style.width = (p ? (s + 1) / 6 * 100 : 0) + '%'; bar.style.background = c;
      if (txt) txt.textContent = p ? ['muy débil', 'débil', 'regular', 'buena', 'fuerte', 'excelente'][s] : '';
    });
  });
})();

// Scroll a lo ancho para cualquier tabla: las DataTables ya se envuelven en atalaya-dt.js; aquí las demás
// (también las que llegan después por fetch). No toca las que ya están dentro de algo que se desplaza.
(function () {
  const desplaza = el => { for (let p = el.parentElement; p && p !== document.body; p = p.parentElement) {
    if (p.classList.contains('table-responsive') || p.classList.contains('dt-container')) return true;
    const o = getComputedStyle(p).overflowX; if (o === 'auto' || o === 'scroll') return true;
    if (p.classList.contains('card') || p.classList.contains('app-content')) return false; } return false; };
  const envolver = t => {
    if (t.dataset.envuelta || t.classList.contains('atl-dt') || desplaza(t)) return;
    t.dataset.envuelta = 1; const w = document.createElement('div'); w.className = 'table-responsive';
    t.parentNode.insertBefore(w, t); w.appendChild(t);
  };
  const barrer = raiz => raiz.querySelectorAll('table').forEach(envolver);
  barrer(document);
  const zona = document.querySelector('.app-main') || document.body;
  new MutationObserver(ms => ms.forEach(m => m.addedNodes.forEach(n => {
    if (n.nodeType !== 1) return; if (n.tagName === 'TABLE') envolver(n); else barrer(n);
  }))).observe(zona, { childList: true, subtree: true });
})();

// Casillas en tablas: basta con tocar la celda, no hay que atinarle al cuadrito
document.addEventListener('click', e => {
  if (!e.target.matches('td, th')) return;
  const c = e.target.querySelector(':scope > input[type=checkbox].form-check-input:not(:disabled)');
  if (c) { e.stopPropagation(); c.click(); }
});

// Filas que abren una ficha (tr[data-href]). Va en el documento y no fila por fila: DataTables saca de la página las filas
// de las demás hojas, y las que no estaban a la vista al cargar se quedaban sin responder al clic
document.addEventListener('click', e => {
  const tr = e.target.closest?.('tr[data-href]');
  if (!tr || e.target.closest('a, button, input, select, label')) return;
  if (e.target.closest('td, th')?.querySelector('input[type=checkbox]')) return;   // la celda de la casilla marca, no abre
  if (String(getSelection())) return;                                               // está copiando texto
  if (e.ctrlKey || e.metaKey) open(tr.dataset.href, '_blank', 'noopener'); else location.href = tr.dataset.href;
});

// Botón «Volver arriba»: aparece al bajar más de media pantalla
(function () {
  const b = document.getElementById('atlSubir'); if (!b) return;
  const ver = () => b.classList.toggle('ver', scrollY > innerHeight / 2);
  addEventListener('scroll', ver, { passive: true }); addEventListener('resize', ver); ver();
  b.addEventListener('click', () => { scrollTo({ top: 0, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' }); b.blur(); });
})();
