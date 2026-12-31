/* Shikata · menú lateral: secciones plegables (recuerda cuáles cerraste), buscador con resaltado
   (Alt+M para enfocarlo, Enter abre la primera coincidencia, Esc limpia) y botón para plegar todo. */
(() => {
  'use strict';
  const LS = 'shk-menu-cerrado';
  const norm = t => t.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
  const esc = t => t.replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));

  function iniciar() {
    const menu = document.getElementById('navigation'); if (!menu) return;
    const grupos = [...menu.querySelectorAll('.mn-grp')];
    const items = [...menu.querySelectorAll('.mn-it')];
    const nada = menu.querySelector('.mn-nada');
    const buscar = document.getElementById('mnBuscar');
    let cerrados = new Set(); try { cerrados = new Set(JSON.parse(localStorage.getItem(LS) || '[]')); } catch (e) {}

    // ---------- menú «consola»: riel de secciones + panel con las opciones de la elegida ----------
    const consola = () => document.documentElement.dataset.menu === 'consola';
    const riel = [...document.querySelectorAll('.mn-riel-b')], lado = document.querySelector('.atl-sidebar');
    const plegado = () => document.body.classList.contains('sidebar-collapse') && innerWidth >= 992;
    let sel = (riel.find(b => b.classList.contains('act')) || riel[0])?.dataset.g;
    function elegir(k) {
      sel = k;
      riel.forEach(b => { const s = b.dataset.g === k; b.classList.toggle('sel', s); b.setAttribute('aria-pressed', String(s)); });
      [...grupos, ...items].forEach(x => x.classList.toggle('mn-fuera', x.dataset.g !== k));
    }
    const abrir = si => lado && lado.classList.toggle('mn-abierto', si && plegado());
    riel.forEach(b => {
      let t; b.addEventListener('click', () => { const igual = sel === b.dataset.g && lado.classList.contains('mn-abierto') && !b.dataset.recien; if (buscar && buscar.value) { buscar.value = ''; filtrar(); } elegir(b.dataset.g); abrir(!igual); });
      b.addEventListener('pointerenter', e => { if (e.pointerType !== 'mouse' || !plegado()) return; t = setTimeout(() => { elegir(b.dataset.g); abrir(true); b.dataset.recien = 1; setTimeout(() => delete b.dataset.recien, 500); }, 110); });
      b.addEventListener('pointerleave', () => clearTimeout(t));
    });
    lado?.addEventListener('pointerleave', e => { if (e.pointerType === 'mouse') { abrir(false); volver(); } });
    const volver = () => { const a = riel.find(b => b.classList.contains('act')); if (a && plegado()) elegir(a.dataset.g); };
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && lado?.classList.contains('mn-abierto')) { abrir(false); volver(); } });
    document.addEventListener('pointerdown', e => { if (lado && !lado.contains(e.target)) abrir(false); });
    document.addEventListener('tema-cambiado', () => grupos.forEach(pintar));
    if (sel) elegir(sel);
    window.ShikataMenu = { mostrar(el) { const i = el?.closest?.('.mn-it'); if (i && consola()) { elegir(i.dataset.g); abrir(true); } } };

    // ---------- plegar / desplegar ----------
    const de = g => items.filter(i => i.dataset.g === g.dataset.g);
    function pintar(g) {
      const c = !consola() && cerrados.has(g.dataset.g) && !g.classList.contains('mn-act');
      g.classList.toggle('mn-cerrado', c);
      g.querySelector('.mn-grp-b').setAttribute('aria-expanded', String(!c));
      de(g).forEach(i => { i.classList.toggle('mn-oculto', c); const a = i.querySelector('a'); if (a) a.tabIndex = c ? -1 : 0; });
    }
    const guardar = () => { try { localStorage.setItem(LS, JSON.stringify([...cerrados])); } catch (e) {} };
    grupos.forEach(g => {
      pintar(g);
      g.querySelector('.mn-grp-b').addEventListener('click', e => {
        e.preventDefault(); e.stopPropagation();
        if (consola() || (buscar && buscar.value)) return;            // mientras se busca, todo queda abierto
        const k = g.dataset.g;
        if (g.classList.contains('mn-act')) { cerrados.delete(k); pintar(g); return; }   // la sección de la página actual no se pliega
        cerrados.has(k) ? cerrados.delete(k) : cerrados.add(k);
        pintar(g); guardar();
      });
    });
    // Ya con sus clases puestas y medidas, sobra el estilo que las cerró antes de pintar (ver layout/main.php)
    const pre = document.getElementById('mnPre'); if (pre) { void menu.offsetHeight; pre.remove(); }
    const plegar = document.getElementById('mnPlegar');
    if (plegar) plegar.addEventListener('click', () => {
      const otros = grupos.filter(g => !g.classList.contains('mn-act'));
      const todoCerrado = otros.every(g => cerrados.has(g.dataset.g));
      otros.forEach(g => todoCerrado ? cerrados.delete(g.dataset.g) : cerrados.add(g.dataset.g));
      grupos.forEach(pintar); guardar();
      plegar.querySelector('i').className = 'bi bi-' + (todoCerrado ? 'arrows-collapse' : 'arrows-expand');
    });

    // ---------- buscador ----------
    items.forEach(i => { const p = i.querySelector('p'); if (p) p.dataset.t = p.textContent; });
    function filtrar() {
      const q = norm(buscar.value.trim());
      menu.classList.toggle('mn-busca', !!q);
      let primero = null;
      items.forEach(i => {
        const p = i.querySelector('p'), t = p.dataset.t, n = norm(t), at = n.indexOf(q);
        const ok = !q || at >= 0;
        i.classList.toggle('mn-filtro', !ok);
        i.classList.remove('mn-primero');
        if (q && ok) { i.classList.remove('mn-oculto'); p.innerHTML = esc(t.slice(0, at)) + '<mark>' + esc(t.slice(at, at + q.length)) + '</mark>' + esc(t.slice(at + q.length)); primero = primero || i; }
        else p.textContent = t;
      });
      if (primero) primero.classList.add('mn-primero');
      grupos.forEach(g => {
        const vis = de(g).some(i => !i.classList.contains('mn-filtro'));
        g.style.display = q && !vis ? 'none' : '';
        if (!q) pintar(g);
      });
      if (nada) nada.hidden = !(q && !primero);
      return primero;
    }
    if (buscar) {
      buscar.addEventListener('input', filtrar);
      buscar.addEventListener('keydown', e => {
        if (e.key === 'Enter') { const p = filtrar(); if (p) { e.preventDefault(); location.href = p.querySelector('a').href; } }
        if (e.key === 'Escape') { buscar.value = ''; filtrar(); buscar.blur(); }
        if (e.key === 'ArrowDown') { const p = items.find(i => !i.classList.contains('mn-filtro') && !i.classList.contains('mn-oculto') && i.offsetParent); if (p) { e.preventDefault(); p.querySelector('a').focus(); } }
      });
      document.addEventListener('keydown', e => {
        if (e.altKey && !e.ctrlKey && !e.metaKey && (e.key === 'm' || e.key === 'M' || e.code === 'KeyM')) {
          e.preventDefault();
          if (document.body.classList.contains('sidebar-collapse')) document.querySelector('[data-lte-toggle="sidebar"]')?.click();
          buscar.focus(); buscar.select();
        }
      });
    }

    // ---------- la página actual siempre a la vista ----------
    const act = menu.querySelector('.nav-link.active');
    if (act) setTimeout(() => {
      const caja = act.closest('[data-overlayscrollbars-viewport]') || document.querySelector('.sidebar-wrapper');
      if (!caja) return;
      const r = act.getBoundingClientRect(), c = caja.getBoundingClientRect();
      if (r.bottom > c.bottom - 8 || r.top < c.top) caja.scrollTop += r.top - c.top - c.height / 3;
    }, 60);
  }
  document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', iniciar) : iniciar();
})();
