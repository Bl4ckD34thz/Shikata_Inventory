#!/usr/bin/env python3
"""Shikata · convierte boletines CVRF de Microsoft (MSRC, JSON de api.msrc.microsoft.com/cvrf/v3.0) en el índice de CVE de Windows.

Uso: cve_msrc.py <dir con *.json CVRF>  > windowsmsrc.json

Salida (mismo espíritu que cve_oval.py):
  {"generado": "AAAA-MM-DDTHH:MM:SS", "meses": ["2026-Nov", ...],
   "avisos": {"KB5131090|Windows Server 2022": {"t": título, "s": severidad máx, "f": fecha, "u": url, "kb": "5131090",
              "b": "10.0.20348.xxxx", "p": producto, "c": [[CVE, cvss, impacto, título], ...]}},
   "reglas": {"Windows Server 2022": [["10.0.20348.xxxx", "KB5131090|Windows Server 2022"], ...]}}
Solo se toman los productos de Windows Server y las correcciones del fabricante (Remediation Type 2) que traen FixedBuild:
con eso se compara contra el build del servidor (actualizaciones acumulativas: un build más nuevo ya trae todo lo anterior).
"""
import glob, json, os, re, sys

SEV = {'Critical': 4, 'Important': 3, 'Moderate': 2, 'Low': 1}


def val(x):
    return (x or {}).get('Value') if isinstance(x, dict) else x


def main(d):
    avisos, reglas, meses, generado = {}, {}, [], ''
    veces = {}   # una misma KB sale en varios boletines: su mes es el que trae más CVE de ella
    for f in sorted(glob.glob(os.path.join(d, '*.json'))):
        try:
            doc = json.load(open(f, encoding='utf-8-sig'))
        except Exception as e:
            print('no se pudo leer %s: %s' % (os.path.basename(f), e), file=sys.stderr)
            continue
        dt = doc.get('DocumentTracking') or {}
        mes = val((dt.get('Identification') or {}).get('ID')) or os.path.basename(f)[:-5]
        meses.append(mes)
        fecha = (dt.get('InitialReleaseDate') or '')[:10]
        generado = max(generado, (dt.get('CurrentReleaseDate') or '')[:19])
        prods = {p['ProductID']: p['Value'] for p in (doc.get('ProductTree') or {}).get('FullProductName', [])}
        servidor = {k: v for k, v in prods.items() if v.startswith('Windows Server')}
        for v in doc.get('Vulnerability') or []:
            cve = v.get('CVE'); titulo = val(v.get('Title')) or ''
            sev, imp, cvss = {}, {}, {}
            for t in v.get('Threats') or []:
                for pid in t.get('ProductID') or []:
                    if t.get('Type') == 3: sev[pid] = val(t.get('Description'))
                    elif t.get('Type') == 0: imp[pid] = val(t.get('Description'))
            for c in v.get('CVSSScoreSets') or []:
                for pid in c.get('ProductID') or []: cvss[pid] = c.get('BaseScore')
            for r in v.get('Remediations') or []:
                if r.get('Type') != 2 or not r.get('FixedBuild'): continue
                kb = (val(r.get('Description')) or '').strip()
                if not re.match(r'^\d{6,8}$', kb): continue
                if not re.match(r'^\d+\.\d+\.\d+\.\d+$', r['FixedBuild']): continue   # «1.000» (Internet Explorer): no es un build de Windows
                for pid in r.get('ProductID') or []:
                    p = servidor.get(pid)
                    if not p: continue
                    clave = 'KB%s|%s' % (kb, p)
                    a = avisos.get(clave)
                    if not a:
                        a = avisos[clave] = {'t': '%s · %s' % (r.get('SubType') or 'Actualización de seguridad', p), 's': None, 'f': '',
                                             'u': 'https://support.microsoft.com/help/%s' % kb, 'kb': kb, 'b': r['FixedBuild'], 'p': p, 'c': []}
                        reglas.setdefault(p, []).append([r['FixedBuild'], clave])
                    veces.setdefault(clave, {}).setdefault((fecha, mes), set()).add(cve)
                    s = sev.get(pid)
                    if s in SEV and (a['s'] is None or SEV[s] > SEV[a['s']]): a['s'] = s
                    if not any(x[0] == cve for x in a['c']):
                        a['c'].append([cve, cvss.get(pid), (imp.get(pid) or '').lower(), titulo])
    for k, a in avisos.items():
        a['f'], mes = min(veces[k], key=lambda m: (-len(veces[k][m]), m[0]))
        a['t'] += ' (%s)' % mes
        a['s'] = a['s'] or 'Moderate'
    if not avisos:
        print('ningún boletín CVRF con productos de Windows Server en %s' % d, file=sys.stderr)
        sys.exit(1)
    json.dump({'generado': generado, 'meses': meses, 'avisos': avisos, 'reglas': reglas}, sys.stdout, separators=(',', ':'))


if __name__ == '__main__':
    main(sys.argv[1])
