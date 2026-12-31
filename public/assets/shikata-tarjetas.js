/* Shikata · dependencias en tarjetas: columnas de quien consume (izquierda) a de quien se depende (derecha). Zoom, arrastre y minimapa; sin librerías. */
(() => {
  const esc = t => String(t ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
  const num = n => Number(n || 0).toLocaleString('es-MX'), AN = 196, AL = 66, SX = 96, SY = 16, EST = {crit: 'var(--sg-crit)', warn: 'var(--sg-warn)', ok: 'var(--sg-ok)', _: 'var(--sg-neutro)'};

  window.ShikataTarjetas = (box, d) => {
    const T = d.txt, N = d.nodos, por = new Map(N.map(n => [n.id, n])), L = d.ligas.filter(l => por.has(l.s) && por.has(l.t));
    if (!N.length || (!L.length && !d.sueltas)) { box.innerHTML = `<div class="sg-vacio"><i class="bi bi-diagram-3"></i><div>${esc(T.vacio)}</div></div>`; return; }
    N.forEach(n => { n.ent = []; n.sal = []; }); L.forEach(l => { por.get(l.s).sal.push(l); por.get(l.t).ent.push(l); });

    /* ---------- acomodo: columnas por nivel; dentro, cerca de sus vecinos ---------- */
    const niv = []; N.forEach(n => (niv[n.col] ??= []).push(n)); const cols = niv.filter(Boolean);
    cols.forEach(c => c.forEach((n, i) => { n.o = i / c.length; }));
    const medio = (n, ls, k) => ls.length ? ls.reduce((a, l) => a + por.get(l[k]).o, 0) / ls.length : n.o;
    for (let v = 0; v < 12; v++) (v % 2 ? [...cols].reverse() : cols).forEach(c => { c.forEach(n => { n.b = v % 2 ? medio(n, n.sal, 't') : medio(n, n.ent, 's'); }); c.sort((a, b) => a.b - b.b); c.forEach((n, i) => { n.o = (i + .5) / c.length; }); });
    let x = 0; const alto = Math.max(...cols.map(c => Math.min(c.length, d.porColumna))) * (AL + SY) - SY;
    cols.forEach(c => { const nc = Math.ceil(c.length / d.porColumna), pc = Math.ceil(c.length / nc);   // las columnas muy largas se parten en varias pegadas
      for (let k = 0; k < nc; k++) { const p = c.slice(k * pc, (k + 1) * pc), h = p.length * (AL + SY) - SY; p.forEach((n, i) => { n.x = x; n.y = (alto - h) / 2 + i * (AL + SY); }); x += AN + (k < nc - 1 ? 22 : SX); } });
    const ancho = x - SX;

    const tarjeta = n => { const [tn, c, ic] = d.tipos[n.tipo];
      return `<div class="tj${n.yo ? ' tj-yo' : ''}" tabindex="0" role="button" data-id="${esc(n.id)}" style="left:${n.x}px;top:${n.y}px;--c:${c}" title="${esc(n.l)}"><div class="tj-1"><i class="bi bi-${ic}"></i><span>${esc(tn)}</span>${n.prod ? '<b>PROD</b>' : ''}</div><div class="tj-2">${esc(n.l)}</div>`
        + `<div class="tj-3">${n.e ? `<em><i style="background:${EST[n.e]}"></i>${esc(T[n.e])}${n.ec ? ' · ' + num(n.ec) : ''}</em>` : ''}<span>${esc(n.pie || num(n.g) + ' ' + T.con)}</span></div></div>`; };
    const trazo = l => { const a = por.get(l.s), b = por.get(l.t), x0 = a.x + AN, y0 = a.y + AL / 2, y1 = b.y + AL / 2;
      if (b.x > a.x + AN) { const m = Math.max(40, (b.x - x0) / 2); return `M${x0} ${y0}C${x0 + m} ${y0} ${b.x - m} ${y1} ${b.x - 5} ${y1}`; }
      if (b.x === a.x) return `M${x0} ${y0}C${x0 + 60} ${y0} ${x0 + 60} ${y1} ${x0 + 5} ${y1}`;                       // misma columna: por fuera
      return `M${a.x} ${y0}C${a.x - 60} ${y0} ${b.x + AN + 60} ${y1} ${b.x + AN + 5} ${y1}`; };                         // de regreso
    const gMax = Math.max(...L.map(l => l.n)), marcas = Object.entries(d.tiposLiga).map(([k, [, c]]) => `<marker id="tjm-${k}" viewBox="0 0 8 8" refX="6" refY="4" markerWidth="7" markerHeight="7" markerUnits="userSpaceOnUse" orient="auto"><path d="M0 0L8 4L0 8Z" style="fill:${c}"/></marker>`).join('');
    const lineas = L.map((l, i) => `<path data-i="${i}" d="${trazo(l)}" style="stroke:${d.tiposLiga[l.tp][1]};stroke-width:${(1.1 + 1.9 * Math.log1p(l.n) / Math.log1p(gMax)).toFixed(2)}" marker-end="url(#tjm-${l.tp})"${l.v ? ' class="tj-v"' : ''}/>`).join('');
    const hayV = L.some(l => l.v);
    box.innerHTML = `<div class="tj-lz sg-pantalla-lienzo"><div class="tj-m"><svg width="${ancho}" height="${alto}" aria-hidden="true"><defs>${marcas}</defs>${lineas}</svg>${N.map(tarjeta).join('')}</div>`
      + `<div class="tj-ley"><div>${Object.values(d.tipos).map(([n, c, ic]) => `<span style="--c:${c}"><i class="bi bi-${ic}"></i>${esc(n)}</span>`).join('')}</div><div class="tj-ll">${Object.values(d.tiposLiga).map(([n, c]) => `<span><u style="border-color:${c}"></u>${esc(n)}</span>`).join('')}${hayV ? `<span><u class="tj-dash"></u>${esc(T.vuelta)}</span>` : ''}</div></div>`
      + `<div class="tj-det d-none"></div><div class="tj-z"><button type="button" data-z="1" title="${esc(T.mas)}" aria-label="${esc(T.mas)}"><i class="bi bi-plus-lg"></i></button><button type="button" data-z="-1" title="${esc(T.menos)}" aria-label="${esc(T.menos)}"><i class="bi bi-dash-lg"></i></button><button type="button" data-z="0" title="${esc(T.ajustar)}" aria-label="${esc(T.ajustar)}"><i class="bi bi-aspect-ratio"></i></button><button type="button" id="tPantalla" data-z="p"></button></div>`
      + `<div class="tj-mini" title="${esc(T.mapa)}"><svg viewBox="-30 -30 ${ancho + 60} ${alto + 60}">${N.map(n => `<rect x="${n.x}" y="${n.y}" width="${AN}" height="${AL}" rx="8" style="fill:${d.tipos[n.tipo][1]}"/>`).join('')}<rect class="tj-vp"/></svg></div></div>`
      + (d.faltan > 0 || d.faltanLigas > 0 ? `<div class="tj-pie">+${num(d.faltan)} ${T.faltanTx ? esc(T.faltanTx) : `${esc(T.faltan)} ${num(d.faltanLigas)} ${esc(T.faltanLigas)}`}</div>` : '');

    /* ---------- zoom, arrastre y minimapa ---------- */
    const lz = box.querySelector('.tj-lz'), m = box.querySelector('.tj-m'), vp = box.querySelector('.tj-vp'), mini = box.querySelector('.tj-mini svg'), det = box.querySelector('.tj-det');
    let v = {x: 0, y: 0, k: 1}, auto = true, completa = false;
    const pinta = () => { m.style.transform = `translate(${v.x}px,${v.y}px) scale(${v.k})`; lz.classList.toggle('tj-lejos', v.k < .42); lz.style.backgroundPosition = `${v.x}px ${v.y}px`;
      const q = {x: -v.x / v.k, y: -v.y / v.k, width: lz.clientWidth / v.k, height: lz.clientHeight / v.k}; for (const a in q) vp.setAttribute(a, q[a]); vp.style.strokeWidth = (ancho + 60) / 190 * 1.6; };
    const arriba = 84;   // espacio de la leyenda
    const ajustar = min => { const W = lz.clientWidth, H = lz.clientHeight; if (!W) return; const k = Math.max(min || 0, Math.min(completa ? 1.6 : 1.15, (W - 48) / ancho, (H - arriba - 24) / alto));
      const yo = N.filter(n => n.yo), c = yo.length && k * ancho > W ? yo.reduce((a, n) => a + n.x + AN / 2, 0) / yo.length : ancho / 2; v = {k, x: W / 2 - c * k, y: arriba + (H - arriba - 24) / 2 - alto / 2 * k}; pinta(); };
    const zoom = (f, cx, cy) => { const k = Math.max(.08, Math.min(2.5, v.k * f)); v.x = cx - (cx - v.x) * k / v.k; v.y = cy - (cy - v.y) * k / v.k; v.k = k; auto = false; pinta(); };
    lz.addEventListener('wheel', ev => { if (ev.target.closest('.tj-det')) return; ev.preventDefault(); const r = lz.getBoundingClientRect(); zoom(Math.exp(-ev.deltaY * .0014), ev.clientX - r.left, ev.clientY - r.top); }, {passive: false});
    box.querySelector('.tj-z').addEventListener('click', ev => { const b = ev.target.closest('button'); if (!b) return; if (b.dataset.z === 'p') return; if (b.dataset.z === '0') { auto = true; ajustar(); } else zoom(b.dataset.z === '1' ? 1.3 : 1 / 1.3, lz.clientWidth / 2, lz.clientHeight / 2); });
    let arr = null, movio = false;
    lz.addEventListener('pointerdown', ev => { if (ev.button || ev.target.closest('.tj-det,.tj-z,.tj-mini')) return; arr = {x: ev.clientX - v.x, y: ev.clientY - v.y, x0: ev.clientX, y0: ev.clientY}; movio = false; });
    addEventListener('pointermove', ev => { if (!arr) return; if (!movio && Math.hypot(ev.clientX - arr.x0, ev.clientY - arr.y0) < 4) return; movio = true; auto = false; lz.classList.add('tj-mueve'); v.x = ev.clientX - arr.x; v.y = ev.clientY - arr.y; pinta(); });
    addEventListener('pointerup', () => { arr = null; lz.classList.remove('tj-mueve'); });
    const aMini = ev => { const p = new DOMPoint(ev.clientX, ev.clientY).matrixTransform(mini.getScreenCTM().inverse()); v.x = lz.clientWidth / 2 - p.x * v.k; v.y = lz.clientHeight / 2 - p.y * v.k; auto = false; pinta(); };
    mini.addEventListener('pointerdown', ev => { mini.setPointerCapture(ev.pointerId); aMini(ev); }); mini.addEventListener('pointermove', ev => { if (ev.buttons) aMini(ev); });

    /* ---------- resaltar y detalle ---------- */
    const el = new Map([...m.querySelectorAll('.tj')].map(e => [e.dataset.id, e])), pl = [...m.querySelectorAll('path[data-i]')]; let fijo = null;
    const foco = n => { const on = new Set(n ? [n.id] : []); m.classList.toggle('tj-foco', !!n);
      L.forEach((l, i) => { const s = n && (l.s === n.id || l.t === n.id); pl[i].classList.toggle('on', !!s); if (s) { on.add(l.s); on.add(l.t); } }); el.forEach((e, id) => e.classList.toggle('on', on.has(id))); };
    const lista = (t, ls, k) => !ls.length ? '' : `<div class="fw-semibold mt-2">${esc(t)} <span class="badge text-bg-light border">${ls.length}</span></div>` + [...ls].sort((a, b) => b.n - a.n).map(l => `<div class="mt-1"><a href="#" data-ir="${esc(l[k])}">${esc(por.get(l[k]).l)}</a><div class="text-body-secondary">${esc(l.sv.join(', '))}</div></div>`).join('');
    const elegir = n => { fijo = n && n !== fijo ? n : null; foco(fijo); det.classList.toggle('d-none', !fijo); if (!fijo) return;
      det.innerHTML = `<button type="button" class="btn-close float-end" aria-label="${esc(T.cerrar)}"></button><div class="fw-bold text-break">${esc(n.l)}</div><div class="text-body-secondary">${esc(d.tipos[n.tipo][0])}${n.pie ? ' · ' + esc(n.pie) : ''}</div>` + (n.h ? `<a class="btn btn-sm btn-outline-primary mt-2" href="${esc(n.h)}">${esc(T.abrir)}</a>` : '') + (n.f ? `<a class="btn btn-sm btn-primary mt-2 ms-1" href="${esc(n.f)}">${esc(T.dentro)}</a>` : '') + lista(T.loconsumen, n.ent, 's') + lista(T.consume, n.sal, 't'); };
    m.addEventListener('pointerover', ev => { const e = ev.target.closest('.tj'); if (e && !fijo && !arr) foco(por.get(e.dataset.id)); });
    m.addEventListener('pointerout', ev => { if (!fijo && ev.target.closest('.tj')) foco(null); });
    lz.addEventListener('click', ev => { if (movio || ev.target.closest('.tj-det,.tj-z,.tj-mini,.tj-ley')) return; const e = ev.target.closest('.tj'); elegir(e ? por.get(e.dataset.id) : null); });
    lz.addEventListener('keydown', ev => { const e = ev.target.closest?.('.tj'); if (e && (ev.key === 'Enter' || ev.key === ' ')) { ev.preventDefault(); elegir(por.get(e.dataset.id)); } if (ev.key === 'Escape') elegir(null); });
    det.addEventListener('click', ev => { if (ev.target.closest('.btn-close')) return elegir(null); const a = ev.target.closest('[data-ir]'); if (!a) return; ev.preventDefault(); const n = por.get(a.dataset.ir); v.x = lz.clientWidth / 2 - (n.x + AN / 2) * v.k; v.y = lz.clientHeight / 2 - (n.y + AL / 2) * v.k; auto = false; pinta(); elegir(n); });
    new ResizeObserver(() => { if (auto) ajustar(completa ? 0 : .5); else pinta(); }).observe(lz);
    ajustar(.5);
    /* Pantalla completa: al entrar se ve todo el diagrama; al salir (Esc o el mismo botón) vuelve a su tamaño */
    const bp = box.querySelector('#tPantalla'), rotulo = () => { bp.title = completa ? T.salir : T.pantalla; bp.setAttribute('aria-label', bp.title); };
    ShikataPantalla(box, 'tPantalla', on => { if (on !== completa) { completa = on; auto = true; ajustar(on ? 0 : .5); } rotulo(); }); rotulo();
  };
})();
