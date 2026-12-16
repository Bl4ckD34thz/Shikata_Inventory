#!/usr/bin/env python3
"""
Snapshots de VMs para las ventanas de parches de Shikata (solo librería estándar; usa el cliente de vmware_barrido.py).

Entrada (stdin, JSON): la conexión de vmware_barrido.py más
  "accion": "crear" | "borrar", "nombre": "...", "descripcion": "...", "libre_min": 10,
  "vms": [{"id": 1, "moref": "vm-1", "bios_uuid": "...", "snapshot": "snapshot-1"}]
Salida (stdout): una línea JSON por evento: {"id", "ev": "avance", "pct", "texto"} y {"id", "ev": "fin", "ok", "error", "snapshot", "previos"}.
Crear: sin memoria y sin quiesce. No crea si la VM no es la esperada (BIOS UUID), si ya tiene un snapshot con ese nombre (lo reutiliza),
si un respaldo está a medias, si necesita consolidación o si un datastore tiene menos de «libre_min» % libre.
Borrar: solo el snapshot con ese identificador Y ese nombre.
"""
import json, os, re, sys, time
from xml.sax.saxutils import escape
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from vmware_barrido import NS, VC, Tunel, txt   # noqa: E402


def di(**k):
    print(json.dumps(k, ensure_ascii=False), flush=True)


def props(vc, tipo, mo, paths):
    ps = ''.join(f'<pathSet>{p}</pathSet>' for p in paths)
    r = vc.soap(f'<RetrievePropertiesEx><_this type="PropertyCollector">{vc.pc}</_this><specSet><propSet><type>{tipo}</type>{ps}</propSet>'
                f'<objectSet><obj type="{tipo}">{escape(mo)}</obj></objectSet></specSet><options/></RetrievePropertiesEx>')
    return {p.findtext(f'{NS}name'): p.find(f'{NS}val') for p in r.iter(f'{NS}propSet')}


def arbol(val):
    """[(moref, nombre, creado)] de todos los snapshots, incluidos los hijos"""
    out = []
    if val is None: return out
    for tag in ('rootSnapshotList', 'childSnapshotList'):
        for n in val.iter(f'{NS}{tag}'):
            out.append((n.findtext(f'{NS}snapshot'), n.findtext(f'{NS}name') or '', n.findtext(f'{NS}createTime')))
    return out


def esperar(vc, task, vid, texto, limite):
    fin = time.time() + limite
    while time.time() < fin:
        p = props(vc, 'Task', task, ['info.state', 'info.progress', 'info.error', 'info.result'])
        st = txt(p.get('info.state'))
        if st == 'success': return txt(p.get('info.result'))
        if st == 'error':
            e = p.get('info.error')
            raise RuntimeError((e.findtext(f'{NS}localizedMessage') if e is not None else None) or 'el vCenter rechazó la tarea')
        di(id=vid, ev='avance', pct=min(95, 10 + int(int(txt(p.get('info.progress')) or 0) * 0.85)), texto=texto)
        time.sleep(3)
    raise RuntimeError('la tarea sigue en el vCenter después de mucho tiempo: revísala ahí antes de seguir')


def crear(vc, cfg, v):
    p = props(vc, 'VirtualMachine', v['moref'], ['name', 'config.uuid', 'datastore', 'snapshot', 'runtime.consolidationNeeded'])
    u = (txt(p.get('config.uuid')) or '').lower()
    if not u or u != (v.get('bios_uuid') or '').lower():
        raise RuntimeError('la VM del vCenter no es la del inventario (el BIOS UUID no coincide): vuelve a barrer VMware')
    prev = arbol(p.get('snapshot'))
    for mo, n, _ in prev:
        if n == cfg['nombre']: return mo, [x for x in prev if x[0] != mo]
    if any(re.search(r'veeam|backup temporary|consolidate helper', n, re.I) for _, n, _ in prev):
        raise RuntimeError('tiene un snapshot temporal de respaldo: espera a que termine y vuelve a intentarlo')
    if txt(p.get('runtime.consolidationNeeded')) == 'true':
        raise RuntimeError('la VM necesita consolidar discos en el vCenter antes de otro snapshot')
    ds = p.get('datastore')
    for d in ([x.text for x in ds] if ds is not None else []):
        q = props(vc, 'Datastore', d, ['summary.name', 'summary.capacity', 'summary.freeSpace'])
        cap, lib = int(txt(q.get('summary.capacity')) or 0), int(txt(q.get('summary.freeSpace')) or 0)
        if cap and lib * 100 / cap < float(cfg.get('libre_min') or 10):
            raise RuntimeError(f"el datastore {txt(q.get('summary.name'))} solo tiene {lib * 100 / cap:.1f} % libre ({lib / 2**30:.0f} GiB)")
    r = vc.soap(f'<CreateSnapshot_Task><_this type="VirtualMachine">{escape(v["moref"])}</_this><name>{escape(cfg["nombre"])}</name>'
                f'<description>{escape(cfg.get("descripcion") or "")}</description><memory>false</memory><quiesce>false</quiesce></CreateSnapshot_Task>')
    mo = esperar(vc, r.findtext(f'.//{NS}returnval'), v['id'], 'Creando el snapshot…', 1800)
    return mo, prev


def borrar(vc, cfg, v):
    p = props(vc, 'VirtualMachine', v['moref'], ['snapshot', 'config.uuid'])
    if (txt(p.get('config.uuid')) or '').lower() != (v.get('bios_uuid') or '').lower():
        raise RuntimeError('la VM del vCenter no es la del inventario (el BIOS UUID no coincide)')
    hay = {mo: n for mo, n, _ in arbol(p.get('snapshot'))}
    if v['snapshot'] not in hay: return None, []   # ya lo borraron
    if hay[v['snapshot']] != v.get('nombre'): raise RuntimeError('ese identificador es ahora otro snapshot: no se borra')
    r = vc.soap(f'<RemoveSnapshot_Task><_this type="VirtualMachineSnapshot">{escape(v["snapshot"])}</_this><removeChildren>false</removeChildren>'
                '<consolidate>true</consolidate></RemoveSnapshot_Task>')
    esperar(vc, r.findtext(f'.//{NS}returnval'), v['id'], 'Borrando y consolidando…', 4 * 3600)
    return None, []


def main():
    cfg = json.load(sys.stdin); tunel = None
    try:
        host, port = cfg['host'], int(cfg.get('puerto') or 443)
        if cfg.get('bastion'):
            tunel = Tunel(cfg['bastion'], host, port, cfg.get('known_hosts') or os.devnull, cfg.get('tmp') or '/tmp')
            vc = VC('127.0.0.1', tunel.port, False, cfg.get('huella'))
        else:
            vc = VC(host, port, bool(cfg.get('verificar_tls')), cfg.get('huella'))
        vc.iniciar(cfg['usuario'], cfg['password'])
        for v in cfg['vms']:
            di(id=v['id'], ev='avance', pct=5, texto='Revisando la VM…')
            try:
                mo, prev = (crear if cfg['accion'] == 'crear' else borrar)(vc, cfg, v)
                di(id=v['id'], ev='fin', ok=True, snapshot=mo, previos=[{'nombre': n, 'creado': c} for _, n, c in prev])
            except Exception as e:
                di(id=v['id'], ev='fin', ok=False, error=str(e)[:500])
        vc.cerrar()
    except Exception as e:
        di(ev='error', error=str(e)[:500])
    finally:
        if tunel: tunel.cerrar()


if __name__ == '__main__':
    main()
