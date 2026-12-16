# Shikata: progreso de la medición CSD. Una línea por tarea terminada en cada host (ATALAYA_CSD_PROG):
#   host<TAB>estado<TAB>nombre de la tarea      y al final   host<TAB>fin<TAB>
import os
from ansible.plugins.callback import CallbackBase

DOCUMENTATION = '''
name: atalaya_csd
type: aggregate
short_description: progreso por host de la medición CSD de Shikata
description: Escribe una línea por tarea terminada en cada host.
'''


class CallbackModule(CallbackBase):
    CALLBACK_VERSION = 2.0
    CALLBACK_TYPE = 'aggregate'
    CALLBACK_NAME = 'atalaya_csd'
    CALLBACK_NEEDS_ENABLED = True

    # Parches (ansible/parches/site.yml): además, el inicio de cada tarea y el avance real de yum/dnf, que llega en los reintentos
    parches = False

    def v2_playbook_on_start(self, playbook):
        self.parches = os.path.basename(os.path.dirname(os.path.abspath(playbook._file_name))) == 'parches'

    def v2_runner_on_start(self, host, task):
        if self.parches:
            self._w(host.get_name(), 'inicia', task.get_name())

    def v2_runner_retry(self, result):
        if not self.parches:
            return
        for ln in str(result._result.get('stdout', '')).splitlines():
            if ln.startswith('SHK_AV|'):
                self._w(result._host.get_name(), 'avance', ln[7:])

    def _w(self, host, estado, tarea=''):
        f = os.environ.get('ATALAYA_CSD_PROG')
        if not f:
            return
        try:
            with open(f, 'a') as fh:
                fh.write('%s\t%s\t%s\n' % (host, estado, str(tarea).replace('\t', ' ').replace('\n', ' ')[:120]))
        except OSError:
            pass

    def _r(self, result, estado):
        # Las tareas delegadas a localhost (armar el reporte) cuentan para el host original
        self._w(result._host.get_name(), estado, result._task.get_name())

    def v2_runner_on_ok(self, result):
        self._r(result, 'ok')

    def v2_runner_on_failed(self, result, ignore_errors=False):
        self._r(result, 'failed')

    def v2_runner_on_skipped(self, result):
        self._r(result, 'skipped')

    def v2_runner_on_unreachable(self, result):
        self._r(result, 'unreachable')

    def v2_playbook_on_stats(self, stats):
        for h in sorted(stats.processed.keys()):
            self._w(h, 'fin')
