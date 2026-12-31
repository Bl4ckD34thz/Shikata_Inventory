/* Shikata · centro de mando: quién consume → núcleo (un punto por servidor, color = salud) → de quién se depende. SVG propio, sin librerías. */
(() => {
  const NS = 'http://www.w3.org/2000/svg', esc = t => String(t ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
  const COL = {abap: '#38bdf8', java: '#fb923c', bd: '#34d399', web: '#facc15', arch: '#f472b6', otro: '#94a3b8', ext: '#8b9bb8'};   // las mismas del mapa en modo futuro
  const SERV = ['#2dd4bf', '#38bdf8', '#a78bfa', '#94a3b8'], EST = {crit: '#ff4d5e', warn: '#ffc233', ok: '#2dd4bf', _: '#64748b'};
  const num = n => Number(n || 0).toLocaleString('es-MX'), quieto = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const corta = (t, n) => { t = String(t); return t.length > n ? t.slice(0, n - 1) + '…' : t; };
  let sec = 0;

  window.ShikataMando = (box, d) => {
    const u = 'mn' + (++sec), W = 1240, H = 420, cy = 205, cx = 590; let s = '', n = 0;
    const curva = (x0, y0, x1, y1) => `M${x0} ${y0}C${(x0 + x1) / 2} ${y0} ${(x0 + x1) / 2} ${y1} ${x1} ${y1}`;
    // Línea de luz con puntitos que viajan en el sentido de la conexión
    const linea = (p, c, w, vel, cuantos) => {
      const id = u + 'p' + (++n);
      let r = `<path d="${p}" fill="none" stroke="${c}" stroke-width="${w + 5}" opacity=".1" stroke-linecap="round"/><path id="${id}" d="${p}" fill="none" stroke="${c}" stroke-width="${w}" opacity=".5" stroke-linecap="round"/>`;
      if (!quieto) for (let i = 0; i < cuantos; i++) r += `<circle r="${Math.min(3.2, 1.5 + w / 5)}" fill="#fff" opacity=".9"><animateMotion dur="${vel}s" begin="${(-vel * i / cuantos - n * .37).toFixed(2)}s" repeatCount="indefinite"><mpath href="#${id}"/></animateMotion></circle>`;
      return r;
    };
    const grueso = (v, t) => 1.4 + 6 * Math.sqrt(v / Math.max(1, t));

    // Izquierda: quién consume, por función
    const E = d.entran, paso = Math.min(58, 270 / Math.max(1, E.length)), y0 = cy - paso * (E.length - 1) / 2;
    E.forEach((e, i) => { const y = y0 + i * paso, c = COL[e.f] || COL.otro;
      s += linea(curva(196, y, 322, cy + (i - (E.length - 1) / 2) * 9), c, grueso(e.n, d.nEnt), 3.2, 2);
      s += `<circle cx="190" cy="${y}" r="5" fill="#07111f" stroke="${c}" stroke-width="2"/><text x="176" y="${y - 1}" class="mn-n" text-anchor="end">${num(e.n)}</text><text x="176" y="${y + 14}" class="mn-t" text-anchor="end">${esc(corta(e.l, 25))}</text>`; });
    const grande = (x, v, t) => `<text x="${x}" y="${cy + 6}" class="mn-g" text-anchor="middle">${num(v)}</text><text x="${x}" y="${cy + 28}" class="mn-t2" text-anchor="middle">${esc(t)}</text>`;
    s += grande(390, d.nEnt, d.txtEnt);

    // Núcleo: anillos de puntos. Pocos servidores = puntos grandes; de más de 200, cada punto son varios (en proporción a su estado)
    const RAD = [100, 86, 72, 58, 44], CAP = RAD.map(r => Math.floor(2 * Math.PI * r / 9.5)), TOT = CAP.reduce((a, b) => a + b);
    let P = d.nucleo, junto = false;
    if (d.total > TOT) { junto = true; P = []; ['crit', 'warn', 'ok', '_'].forEach(k => { const v = d.cuantos[k] || 0; if (v) for (let i = 0, m = Math.max(1, Math.floor(v / d.total * TOT)); i < m && P.length < TOT; i++) P.push({e: k}); }); }
    const puntos = (lista, r, tam, giro) => `<g class="mn-gira" style="--dur:${giro}s">` + lista.map((p, i) => { const a = i / lista.length * Math.PI * 2 - Math.PI / 2, x = (cx + r * Math.cos(a)).toFixed(1), y = (cy + r * Math.sin(a)).toFixed(1);
      const c = `<circle cx="${x}" cy="${y}" r="${tam}" fill="${p ? EST[p.e] : '#1f6f78'}" ${p ? '' : 'opacity=".45"'} class="${p && p.e === 'crit' ? 'mn-late' : ''}">${p && p.l ? `<title>${esc(p.l)} · ${esc(d.txt[p.e])}</title>` : ''}</circle>`;
      return p && p.h ? `<a href="${esc(p.h)}" aria-label="${esc(p.l)}">${c}</a>` : c; }).join('') + '</g>';
    s += `<circle cx="${cx}" cy="${cy}" r="135" fill="url(#${u}h)"/>`;
    [[118, 60, -150, -30], [118, 60, 30, 150], [126, 0, -130, -50], [126, 0, 50, 130]].forEach(([r, , a, b]) => { const q = g => [cx + r * Math.cos(g * Math.PI / 180), cy + r * Math.sin(g * Math.PI / 180)], [x1, y1] = q(a), [x2, y2] = q(b);
      s += `<path d="M${x1.toFixed(1)} ${y1.toFixed(1)}A${r} ${r} 0 0 1 ${x2.toFixed(1)} ${y2.toFixed(1)}" fill="none" stroke="#2dd4bf" stroke-width="${r === 118 ? 1.8 : 1}" opacity="${r === 118 ? .85 : .4}"/>`; });
    const deco = (r, k) => puntos(Array(k).fill(null), r, 1.5, 70);
    if (P.length <= 26) s += deco(100, 46) + deco(48, 22) + (P.length ? puntos(P, 74, P.length > 14 ? 5.5 : 7.5, 90) : '');
    else { let i = 0; RAD.forEach((r, k) => { const l = P.slice(i, i + CAP[k]); i += CAP[k]; if (l.length) s += puntos(l, r, 3.1, 80 + k * 15).replace('mn-gira', k % 2 ? 'mn-gira mn-inv' : 'mn-gira'); }); }
    s += `<text x="${cx}" y="${cy + 5}" class="mn-c" text-anchor="middle">${num(d.total)}</text><text x="${cx}" y="${cy + 19}" class="mn-t" text-anchor="middle">${esc(d.txt.srv)}</text>`;

    // Derecha: dos ramas y sus hijos
    s += grande(790, d.nSal, d.txtSal);
    const R = [[935, 98], [935, 312]];
    d.ramas.forEach((r, i) => { const [x, y] = R[i], arriba = i === 0; if (!r.n) { s += `<g opacity=".45">`; }
      s += linea(curva(858, cy, x - 17, y), arriba ? '#2dd4bf' : '#93a9d1', r.n ? grueso(r.n, d.nSal) * 1.3 : 1, 2.6, r.n ? 3 : 0);
      const hy = r.hijos.map((h, k) => y + (k - (r.hijos.length - 1) / 2) * 36);
      r.hijos.forEach((h, k) => { const c = arriba ? COL[h.f] || COL.otro : SERV[k]; s += linea(curva(x + 17, y, 1040, hy[k]), c, grueso(h.n, r.n) * .7, 2.4, 1);
        s += `<path d="M1048 ${hy[k] + 3}l5 -5l5 5M1048 ${hy[k] + 8}l5 -5l5 5" fill="none" stroke="${c}" stroke-width="2"/><text x="1066" y="${hy[k] + 5}"><tspan class="mn-n">${num(h.n)}</tspan><tspan dx="7" class="mn-t">${esc(corta(h.l, 21))}</tspan><title>${esc(h.l)}</title></text>`; });
      s += `<line x1="${x}" x2="${x}" y1="${arriba ? y - 17 : y + 17}" y2="${arriba ? y - 32 : y + 32}" stroke="#475a78"/><circle cx="${x}" cy="${y}" r="17" fill="#0d1b2e" stroke="${arriba ? '#2dd4bf' : '#93a9d1'}" stroke-width="1.6"/><foreignObject x="${x - 9}" y="${y - 12}" width="18" height="24"><i class="bi bi-${esc(r.ico)}" style="color:#dbe7ff;font-size:15px"></i></foreignObject>`
        + `<text x="${x}" y="${arriba ? y - 56 : y + 48}" class="mn-n2" text-anchor="middle">${num(r.n)}</text><text x="${x}" y="${arriba ? y - 40 : y + 64}" class="mn-t" text-anchor="middle">${esc(r.l)}</text>`;
      if (!r.n) s += '</g>'; });

    const ley = ['crit', 'warn', 'ok', '_'].filter(k => d.cuantos[k]).map(k => `<span><i style="background:${EST[k]}"></i><b>${num(d.cuantos[k])}</b> ${esc(d.txt[k])}</span>`).join('') + (junto ? `<span>· ${esc(d.txt.cada)}</span>` : '');
    const chispa = v => { const m = Math.max(...v, 1); return `<svg viewBox="0 0 90 26" class="mn-ch" aria-hidden="true"><polyline points="${v.map((y, i) => `${(i / (v.length - 1) * 88 + 1).toFixed(1)},${(24 - y / m * 21).toFixed(1)}`).join(' ')}" fill="none" stroke="#7dd3fc" stroke-width="1.5"/></svg>`; };
    const franja = d.franja.map(f => `<div class="mn-f"><div class="mn-ft">${esc(f.t)}</div><div class="mn-fv"><b${f.tono ? ` style="color:${EST[f.tono]}"` : ''}>${typeof f.v === 'number' ? num(f.v) : esc(f.v)}</b>${f.suf ? `<small>${esc(f.suf)}</small>` : ''}${f.serie ? chispa(f.serie) : ''}${f.h ? `<a href="${esc(f.h)}">${esc(f.b)}</a>` : ''}</div>${f.sub ? `<div class="mn-fs" title="${esc(f.sub)}">${esc(f.sub)}</div>` : ''}</div>`).join('');
    box.innerHTML = `<div class="mn-lz"><svg viewBox="0 0 ${W} ${H}" role="group" aria-label="${esc(d.txt.titulo)}: ${num(d.nEnt)} ${esc(d.txtEnt)}, ${num(d.total)} ${esc(d.txt.srv)}, ${num(d.nSal)} ${esc(d.txtSal)}"><defs><radialGradient id="${u}h"><stop offset="0" stop-color="#0f766e" stop-opacity=".38"/><stop offset=".7" stop-color="#0f766e" stop-opacity=".1"/><stop offset="1" stop-color="#0f766e" stop-opacity="0"/></radialGradient></defs>${s}</svg></div>`
      + (d.nEnt + d.nSal ? '' : `<div class="mn-vac"><i class="bi bi-camera me-1"></i>${esc(d.txt.vacio)}</div>`) + `<div class="mn-ley">${ley}</div><div class="mn-fr">${franja}</div>`;
  };
})();
