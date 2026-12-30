# Shikata: guarda por host si quedó inalcanzable o falló, en el JSON que indique ATALAYA_RESULTADO.
import json, os, re
from ansible.plugins.callback import CallbackBase

DOCUMENTATION = '''
name: atalaya
type: aggregate
short_description: resultado por host para Shikata
description: Guarda por host si quedó inalcanzable o falló.
'''


class CallbackModule(CallbackBase):
    CALLBACK_VERSION = 2.0
    CALLBACK_TYPE = 'aggregate'
    CALLBACK_NAME = 'atalaya'
    CALLBACK_NEEDS_ENABLED = True

    def __init__(self):
        super().__init__()
        self.r = {}

    @staticmethod
    def _corto(t):
        # Errores de red de pywinrm/requests (larguísimos) en una frase: el puerto y la causa
        pm = re.search(r"port=(\d+)", t)
        pt = pm.group(1) if pm else ''
        if re.search(r'ConnectTimeout|timed out', t, re.I):
            return f"no conecta al puerto {pt} (tiempo agotado: firewall o servicio apagado)"
        if re.search(r'refused|rechaz', t, re.I):
            return f"puerto {pt} cerrado (conexión rechazada)"
        if re.search(r'SOCKS|unreachable', t, re.I) and re.search(r'General SOCKS|Host unreachable|Network unreachable', t, re.I):
            return f"el salto no llega al puerto {pt}"
        if 'RemoteDisconnected' in t:
            return "el servidor cerró la conexión sin responder"
        return t

    def _msg(self, res):
        d = res._result or {}
        m = str(d.get('msg') or d.get('stderr') or d.get('module_stderr') or '')
        # En un bucle el msg es solo «One or more items failed»: se agrega el error de cada pedazo que falló
        det = []
        for i, it in enumerate(d.get('results') or [], 1):
            if isinstance(it, dict) and (it.get('failed') or it.get('unreachable')):
                t = self._corto(' '.join(str(it.get('stderr') or it.get('msg') or it.get('module_stderr') or '').split()))[:240]
                det.append((f"pedazo {i}" + (f" (rc {it.get('rc')})" if it.get('rc') not in (None, 0) else ''), t))
        if det:
            # Si todos los pedazos fallaron igual (p. ej. sin red), una sola vez
            if len(det) > 1 and len({(x[0].split(' (')[1] if ' (' in x[0] else '', x[1]) for x in det}) == 1:
                det = [(f"los {len(det)} pedazos" + (' (' + det[0][0].split(' (')[1] if ' (' in det[0][0] else ''), det[0][1])]
            m = (m + ' · ' if m else '') + ' | '.join(a + (f": {t}" if t else '') for a, t in det)
        # Facts fallidos («The following modules failed to execute: …setup»): el error real viene en failed_modules
        for nom, fm in (d.get('failed_modules') or {}).items():
            if isinstance(fm, dict):
                t = self._corto(' '.join(str(fm.get('module_stderr') or fm.get('msg') or '').split()))[:240]
                if t and t not in m:
                    m = (m + ' · ' if m else '') + f"{nom.split('.')[-1]}: {t}"
        lineas = [l for l in m.splitlines() if l.strip() and not any(c in l for c in '═║╔╚╗╝│─')]
        return '\n'.join(lineas)[-600:]

    def _hecho(self, host, como):
        # Progreso en vivo: una línea por host que termina (ATALAYA_PROGRESO)
        f = os.environ.get('ATALAYA_PROGRESO')
        if f:
            try:
                with open(f, 'a') as fh:
                    fh.write(f'{host} {como}\n')
            except OSError:
                pass

    def v2_runner_on_ok(self, result):
        if result._task.get_name() == 'Entregar a Shikata':
            self._hecho(result._host.get_name(), 'ok')

    def v2_runner_on_unreachable(self, result):
        self.r.setdefault(result._host.get_name(), {'tipo': 'unreachable', 'msg': self._msg(result)})
        self._hecho(result._host.get_name(), 'unreachable')

    def v2_runner_on_failed(self, result, ignore_errors=False):
        if ignore_errors:
            return
        self.r.setdefault(result._host.get_name(), {'tipo': 'failed', 'msg': self._msg(result)})
        self._hecho(result._host.get_name(), 'failed')

    def v2_playbook_on_stats(self, stats):
        f = os.environ.get('ATALAYA_RESULTADO')
        if f:
            with open(os.open(f, os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o600), 'w') as fh:
                json.dump(self.r, fh)
