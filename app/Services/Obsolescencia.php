<?php
namespace App\Services;

use App\Core\{Database as DB, I18n};

/**
 * Obsolescencia del sistema operativo: qué servidores del inventario real (y qué VMs encendidas a las que aún no se entra)
 * corren una versión sin soporte, cuánto les falta a las demás y qué tan urgente es actualizarlas según sus vulnerabilidades.
 * Todo sale de lo que ya hay en Shikata: no entra a ningún servidor. El nivel se calcula contra la fecha de hoy, así que cambia solo.
 */
final class Obsolescencia
{
    /** Cuándo se compararon las fechas contra las páginas de cada fabricante */
    public const REVISADO = '2026-12-15';
    public const FUENTES = [
        ['Red Hat', 'https://access.redhat.com/support/policy/updates/errata'], ['Microsoft', 'https://learn.microsoft.com/lifecycle/products/'],
        ['SUSE', 'https://www.suse.com/lifecycle'], ['Oracle Linux', 'https://www.oracle.com/a/ocom/docs/elsp-lifetime-069338.pdf'], ['endoflife.date', 'https://endoflife.date'],
    ];
    /** «Por vencer»: cuántos meses antes se avisa */
    public const MESES_AVISO = 12;

    /**
     * versión => [fin del soporte estándar, fin del soporte extendido de pago (null = no hay), a qué subir, última versión menor si ya es la final]
     * El soporte extendido (ELS, ESU, LTSS…) se contrata aparte.
     */
    private const CICLO = [
        'RHEL 4' => ['2012-02-29', '2017-03-31', 'RHEL 9', 9], 'RHEL 5' => ['2017-03-31', '2020-11-30', 'RHEL 9', 11], 'RHEL 6' => ['2020-11-30', '2024-06-30', 'RHEL 9', 10],
        'RHEL 7' => ['2024-06-30', '2029-05-31', 'RHEL 9', 9], 'RHEL 8' => ['2029-05-31', '2033-05-31', 'RHEL 9', 10], 'RHEL 9' => ['2032-05-31', '2036-05-31', 'RHEL 10', null], 'RHEL 10' => ['2035-05-31', '2039-05-31', '', null],
        'CentOS 5' => ['2017-03-31', null, 'RHEL 9', null], 'CentOS 6' => ['2020-11-30', null, 'RHEL 9', null], 'CentOS 7' => ['2024-06-30', null, 'RHEL 9', null], 'CentOS 8' => ['2021-12-31', null, 'RHEL 9', null],
        'Oracle Linux 6' => ['2021-03-31', '2024-12-31', 'Oracle Linux 9', null], 'Oracle Linux 7' => ['2024-12-31', '2029-07-31', 'Oracle Linux 9', null], 'Oracle Linux 8' => ['2029-07-31', '2032-07-31', 'Oracle Linux 9', null],
        'Oracle Linux 9' => ['2032-06-30', '2035-06-30', 'Oracle Linux 10', null], 'Oracle Linux 10' => ['2035-06-30', '2038-06-30', '', null],
        'Rocky Linux 8' => ['2029-05-31', null, 'Rocky Linux 9', null], 'Rocky Linux 9' => ['2032-05-31', null, 'Rocky Linux 10', null], 'Rocky Linux 10' => ['2035-05-31', null, '', null],
        'AlmaLinux 8' => ['2029-05-31', null, 'AlmaLinux 9', null], 'AlmaLinux 9' => ['2032-05-31', null, 'AlmaLinux 10', null], 'AlmaLinux 10' => ['2035-05-31', null, '', null],
        'SLES 10' => ['2013-07-31', '2016-07-30', 'SLES 15 SP7', null], 'SLES 11' => ['2019-03-31', '2022-03-31', 'SLES 15 SP7', null], 'SLES 12' => ['2024-10-31', '2027-10-31', 'SLES 15 SP7', null],
        'SLES 15 SP0' => ['2019-12-31', '2022-12-31', 'SLES 15 SP7', null], 'SLES 15 SP1' => ['2021-01-31', '2024-01-31', 'SLES 15 SP7', null], 'SLES 15 SP2' => ['2021-12-31', '2024-12-31', 'SLES 15 SP7', null],
        'SLES 15 SP3' => ['2022-12-31', '2025-12-31', 'SLES 15 SP7', null], 'SLES 15 SP4' => ['2023-12-31', '2026-12-31', 'SLES 15 SP7', null], 'SLES 15 SP5' => ['2024-12-31', '2027-12-31', 'SLES 15 SP7', null],
        'SLES 15 SP6' => ['2025-12-31', '2028-12-31', 'SLES 15 SP7', null], 'SLES 15 SP7' => ['2031-07-31', '2034-07-31', '', null],
        'Ubuntu 14.04' => ['2019-04-02', '2024-04-02', 'Ubuntu 24.04', null], 'Ubuntu 16.04' => ['2021-04-02', '2026-04-02', 'Ubuntu 24.04', null], 'Ubuntu 18.04' => ['2023-05-31', '2028-04-26', 'Ubuntu 24.04', null],
        'Ubuntu 20.04' => ['2025-05-31', '2030-04-23', 'Ubuntu 24.04', null], 'Ubuntu 22.04' => ['2027-06-01', '2032-04-21', 'Ubuntu 24.04', null], 'Ubuntu 24.04' => ['2029-05-31', '2034-04-25', '', null], 'Ubuntu 26.04' => ['2031-05-29', '2036-04-23', '', null],
        'Debian 7' => ['2018-05-31', null, 'Debian 13', null], 'Debian 8' => ['2020-06-30', null, 'Debian 13', null], 'Debian 9' => ['2022-07-01', null, 'Debian 13', null], 'Debian 10' => ['2024-06-30', null, 'Debian 13', null],
        'Debian 11' => ['2026-08-31', null, 'Debian 13', null], 'Debian 12' => ['2028-06-30', null, 'Debian 13', null], 'Debian 13' => ['2030-06-30', null, '', null],
        'Windows Server 2003' => ['2015-07-14', null, 'Windows Server 2022 / 2025', null], 'Windows Server 2008' => ['2020-01-14', '2023-01-10', 'Windows Server 2022 / 2025', null], 'Windows Server 2008 R2' => ['2020-01-14', '2023-01-10', 'Windows Server 2022 / 2025', null],
        'Windows Server 2012' => ['2023-10-10', '2026-10-13', 'Windows Server 2022 / 2025', null], 'Windows Server 2012 R2' => ['2023-10-10', '2026-10-13', 'Windows Server 2022 / 2025', null],
        'Windows Server 2016' => ['2027-01-12', '2030-01-08', 'Windows Server 2022 / 2025', null], 'Windows Server 2019' => ['2029-01-09', null, 'Windows Server 2025', null],
        'Windows Server 2022' => ['2031-10-14', null, 'Windows Server 2025', null], 'Windows Server 2025' => ['2034-11-14', null, '', null],
        'Windows 7' => ['2020-01-14', '2023-01-10', 'Windows 11', null], 'Windows 8.1' => ['2023-01-10', null, 'Windows 11', null], 'Windows 10' => ['2025-10-14', '2028-10-10', 'Windows 11', null],
    ];

    /** nivel => [texto, color de la gráfica, color de la etiqueta, orden] */
    public const NIVELES = [
        'sin'    => ['Sin ningún soporte', 'var(--sg-crit)', 'danger', 0],
        'ext'    => ['Solo soporte extendido de pago', 'var(--sg-serio)', 'serio', 1],
        'pronto' => ['Por vencer (12 meses)', 'var(--sg-warn)', 'warning', 2],
        'ok'     => ['Con soporte', 'var(--sg-ok)', 'success', 3],
        'nd'     => ['Versión sin identificar', 'var(--sg-neutro)', 'secondary', 4],
    ];
    /** urgencia => [texto, color, orden] */
    public const URGENCIAS = ['urgente' => ['Urgente', 'danger', 0], 'alta' => ['Alta', 'serio', 1], 'media' => ['Media', 'warning', 2], 'planear' => ['Planear', 'info', 3], '' => ['—', 'secondary', 4]];

    /** Los reportes salen siempre en español, aunque la pantalla esté en inglés */
    public static bool $traducir = true;
    private static function tx(string $t, ...$a): string { $t = self::$traducir ? I18n::t($t) : $t; return $a ? vsprintf($t, $a) : $t; }
    private static function f(?string $d): string { return $d ? date('d/m/Y', strtotime($d)) : ''; }

    /** Versión según el texto del SO (recolectado o de VMware): [clave de CICLO o nombre legible, versión menor o null] */
    public static function version(string $so, ?string $ver = null): array
    {
        $t = trim(preg_replace('/\((32|64)-bit\)/i', '', $so));
        if ($t === '') return ['', null];
        if (preg_match('/Windows Server (\d{4})( R2)?( or later)?/i', $t, $m)) return ['Windows Server ' . $m[1] . (!empty($m[2]) ? ' R2' : '') . (!empty($m[3]) ? ' o posterior' : ''), null];
        if (preg_match('/Windows (7|8\.1|8|10|11)\b/i', $t, $m)) return ['Windows ' . $m[1], null];
        $num = function (string $resto) use ($ver): array {   // «CentOS 4/5/6/7»: VMware no dice cuál; cuenta como la más nueva de la lista
            if (preg_match('~(\d+(?:/\d+)+)~', $resto, $m)) { $x = array_map('intval', explode('/', $m[1])); return [max($x), null]; }
            if (preg_match('/(\d+)(?:\.(\d+))?/', $resto, $m)) return [(int) $m[1], isset($m[2]) ? (int) $m[2] : null];
            return $ver && preg_match('/^(\d+)(?:\.(\d+))?/', $ver, $m) ? [(int) $m[1], isset($m[2]) ? (int) $m[2] : null] : [null, null];
        };
        foreach (['/red hat enterprise linux|\brhel\b/i' => 'RHEL', '/centos stream/i' => 'CentOS Stream', '/centos/i' => 'CentOS', '/oracle linux/i' => 'Oracle Linux', '/rocky/i' => 'Rocky Linux', '/alma/i' => 'AlmaLinux', '/debian/i' => 'Debian'] as $re => $n)
            if (preg_match($re, $t)) { [$v, $men] = $num(preg_replace($re, '', $t, 1)); return [$v ? "$n $v" : $n, $n === 'RHEL' ? $men : null]; }
        if (preg_match('/ubuntu/i', $t)) return [preg_match('/(\d{2}\.\d{2})/', $t . ' ' . $ver, $m) ? 'Ubuntu ' . $m[1] : 'Ubuntu', null];
        if (preg_match('/suse|sles/i', $t)) {
            if (!preg_match('/\b(1[0-6])(?:\.(\d))?\b/', $t . ' ' . $ver, $m)) return ['SLES', null];
            $sp = preg_match('/SP ?(\d)/i', $t, $x) ? $x[1] : ($m[2] ?? (preg_match('/^1\d\.(\d)/', (string) $ver, $x) ? $x[1] : null));
            return [$m[1] === '15' ? ($sp === null ? 'SLES 15' : "SLES 15 SP$sp") : 'SLES ' . $m[1], null];
        }
        return [mb_strimwidth($t, 0, 40, '…'), null];
    }

    /** Nivel de soporte de una versión en una fecha (hoy por omisión) */
    public static function nivel(string $v, ?string $fecha = null): string
    {
        if (!$c = self::CICLO[$v] ?? null) return 'nd';
        $hoy = $fecha ?? date('Y-m-d');
        if ($c[0] < $hoy) return $c[1] && $c[1] >= $hoy ? 'ext' : 'sin';
        return $c[0] <= date('Y-m-d', strtotime("$hoy +" . self::MESES_AVISO . ' months')) ? 'pronto' : 'ok';
    }

    public static function obsoleto(array $x): bool { return $x['nivel'] === 'sin' || $x['nivel'] === 'ext'; }

    private static function fabricante(string $v): string
    {
        return match (true) { str_starts_with($v, 'RHEL') => 'Red Hat', str_starts_with($v, 'Windows') => 'Microsoft', str_starts_with($v, 'SLES') => 'SUSE', str_starts_with($v, 'Oracle') => 'Oracle',
            str_starts_with($v, 'Ubuntu') => 'Canonical', default => preg_replace('/ \d.*$/', '', $v) };
    }

    /**
     * Una fila por servidor en operación del sistema pedido y, con $vms, por cada VM encendida que aún no está en el inventario.
     * Primero lo más urgente. $solo = ids de servidores a considerar (null = todos).
     */
    public static function lista(int $cuenta, string $sis, ?array $solo = null, bool $vms = true): array
    {
        $ids = Sistema::ids($cuenta, $sis); if ($solo !== null) $ids = array_values(array_intersect($ids, $solo));
        $mapa = Alcance::mapa($cuenta); $tipo = Sistema::mapa($cuenta); $r = [];
        foreach ($ids ? DB::all('SELECT s.id, s.hostname, s.ip_acceso, s.so, s.so_version, s.aplicativo, s.responsable, v.os_vmware, v.nombre vm FROM servidores s LEFT JOIN vm_vmware v ON v.id = s.vm_id WHERE s.id IN (' . implode(',', array_map('intval', $ids)) . ')') : [] as $s) {
            $m = $mapa[(int) $s['id']] ?? ['s' => 'Sin sitio', 'a' => 'Sin ambiente', 'pr' => 0];
            $r[] = self::fila($s['hostname'] ?: (string) $s['vm'], (string) $s['ip_acceso'], trim((string) $s['so']) ?: (string) $s['os_vmware'], $s['so_version'], $tipo[(int) $s['id']] ?? 'linux', $m['s'], $m['a'], (bool) $m['pr'])
                + ['id' => (int) $s['id'], 'vm_id' => null, 'aplicativo' => (string) $s['aplicativo'], 'responsable' => (string) $s['responsable']];
        }
        if ($vms) {
            $con = array_flip(array_map('intval', array_column(DB::all('SELECT COALESCE(vm_id, vm_previa) v FROM servidores WHERE cuenta_id = ? AND COALESCE(vm_id, vm_previa) IS NOT NULL', [$cuenta]), 'v')));
            $ctx = Ambientes::contexto($cuenta);
            // También las que no reportan IP (sin VMware Tools suelen ser las más viejas); los appliances y demás marcadas a mano no
            foreach (DB::all("SELECT * FROM vm_vmware WHERE cuenta_id = ? AND desaparecida_en IS NULL AND es_template = 0 AND power = 'poweredOn' AND marca IS NULL ORDER BY nombre", [$cuenta]) as $v) {
                if (!$t = Recoleccion::sistemaVm($v)) continue;
                if (isset($con[(int) $v['id']]) || ($sis !== 'todos' && $t !== $sis)) continue;
                $sitio = Plataforma::sitio($v['datacenter'], null, 'VMware') ?: 'Sin sitio';
                $amb = Ambientes::resolver(['hostname' => $v['nombre'], 'vcenter_id' => $v['vcenter_id'], 'datacenter' => $v['datacenter'], 'cluster' => $v['cluster'], 'sitio_ef' => $sitio], $ctx);
                $r[] = self::fila((string) $v['nombre'], str_starts_with((string) $v['ip_primaria'], 'fe80') ? '' : (string) $v['ip_primaria'], (string) ($v['os_vmware'] ?: $v['os_config']), null, $t, $sitio, $amb['clave'] ? (string) ($ctx['cat'][$amb['clave']]['nombre'] ?? $amb['clave']) : 'Sin ambiente', $amb['protegido'])
                    + ['id' => null, 'vm_id' => (int) $v['id'], 'aplicativo' => '', 'responsable' => ''];
            }
        }
        // Vulnerabilidades: último escaneo de cada servidor y sus avisos críticos (solo de los obsoletos o por vencer)
        $ult = Cve::ultimos($cuenta); $esc = [];
        foreach ($r as $x) if ($x['id'] && ($u = $ult[$x['id']] ?? null) && $u['estado'] === 'ok' && (int) $u['criticos'] && in_array($x['nivel'], ['sin', 'ext', 'pronto'], true)) $esc[(int) $u['id']] = $x['id'];
        $crit = [];
        foreach (array_chunk(array_keys($esc), 400) as $lote) foreach (DB::all("SELECT escaneo_id, aviso, titulo, cvss_max, cves, paquetes FROM cve_hallazgos WHERE severidad = 'Critical' AND escaneo_id IN (" . implode(',', $lote) . ') ORDER BY cvss_max DESC, fecha_aviso DESC') as $h) {
            $pk = json_decode((string) $h['paquetes'], true)[0][0] ?? '';
            foreach (json_decode((string) $h['cves'], true) ?: [] as $c) {
                $k = $esc[(int) $h['escaneo_id']];
                if (strcasecmp((string) ($c[2] ?? 'critical'), 'critical') && (float) ($c[1] ?? 0) < 9) continue;   // un aviso crítico también trae CVE menores
                $crit[$k][$c[0]] ??= ['cve' => $c[0], 'cvss' => $c[1] !== null ? (float) $c[1] : null, 'paquete' => $pk, 'titulo' => (string) $h['titulo'], 'aviso' => (string) $h['aviso']];
            }
        }
        foreach ($r as &$x) {
            $u = $x['id'] ? ($ult[$x['id']] ?? null) : null; $ok = $u && $u['estado'] === 'ok';
            $cv = $x['id'] ? array_values($crit[$x['id']] ?? []) : []; usort($cv, fn($a, $b) => [$b['cvss'] ?? 0, $b['cve']] <=> [$a['cvss'] ?? 0, $a['cve']]);
            $x += ['escaneado' => $ok, 'criticos' => $ok ? (int) $u['criticos'] : null, 'importantes' => $ok ? (int) $u['importantes'] : null, 'cves' => $ok ? (int) $u['cves'] : null,
                   'cvss' => $ok && $u['cvss_max'] !== null ? (float) $u['cvss_max'] : null, 'cve_fecha' => $ok ? $u['fecha'] : null, 'peores' => $cv];
            $x['urgencia'] = self::urgencia($x); $x['razones'] = self::razones($x);
        } unset($x);
        usort($r, fn($a, $b) => [self::URGENCIAS[$a['urgencia']][2], !$a['prod'], -(int) $a['criticos'], self::NIVELES[$a['nivel']][3], -(int) $a['importantes'], strtolower($a['host'])]
            <=> [self::URGENCIAS[$b['urgencia']][2], !$b['prod'], -(int) $b['criticos'], self::NIVELES[$b['nivel']][3], -(int) $b['importantes'], strtolower($b['host'])]);
        return $r;
    }

    private static function fila(string $host, string $ip, string $so, ?string $ver, ?string $sistema, string $sitio, string $amb, bool $prod): array
    {
        [$v, $men] = self::version($so, $ver); $c = self::CICLO[$v] ?? null;
        return ['host' => $host, 'ip' => $ip, 'so' => $so, 'version' => $v, 'menor' => $men, 'mostrar' => $men !== null ? explode(' ', $v)[0] . ' ' . substr($v, strpos($v, ' ') + 1) . '.' . $men : $v, 'sistema' => $sistema ?: 'linux',
            'sitio' => $sitio, 'amb' => $amb, 'prod' => $prod, 'nivel' => self::nivel($v), 'fin' => $c[0] ?? null, 'ext' => $c[1] ?? null, 'destino' => $c[2] ?? '',
            'atrasado' => $c && $c[3] !== null && $men !== null && $men < $c[3] ? explode(' ', $v)[1] . '.' . $c[3] : null];   // última versión menor: la única que recibe parches normales
    }

    /** Urgente: obsoleto con vulnerabilidades críticas, o producción sin ningún soporte. Alta: obsoleto con importantes, sin escanear o sin ningún soporte */
    private static function urgencia(array $x): string
    {
        if (!self::obsoleto($x)) return $x['nivel'] === 'pronto' ? 'planear' : '';
        if ($x['criticos'] || ($x['nivel'] === 'sin' && $x['prod'])) return 'urgente';
        return $x['importantes'] || !$x['escaneado'] || $x['nivel'] === 'sin' ? 'alta' : 'media';
    }

    /** Por qué hay que actualizarlo, en frases cortas y con sus datos */
    private static function razones(array $x): array
    {
        $fab = self::fabricante($x['version']); $q = [];
        if ($x['nivel'] === 'sin') $q[] = $x['ext'] ? self::tx('%s dejó de publicar parches de %s: el soporte normal terminó el %s y el extendido el %s.', $fab, $x['version'], self::f($x['fin']), self::f($x['ext']))
            : self::tx('%s dejó de publicar parches de %s el %s.', $fab, $x['version'], self::f($x['fin']));
        if ($x['nivel'] === 'ext') {
            $q[] = self::tx('El soporte normal de %s terminó el %s. Solo hay parches con el soporte extendido, que se paga aparte, hasta el %s.', $x['version'], self::f($x['fin']), self::f($x['ext']));
            if ($x['atrasado']) $q[] = self::tx('Está en la %s y el extendido solo cubre la %s: hoy no le llega ningún parche, aunque se pague.', substr($x['mostrar'], strrpos($x['mostrar'], ' ') + 1), $x['atrasado']);
        }
        if ($x['nivel'] === 'pronto') $q[] = self::tx('El soporte termina el %s: faltan %s días.', self::f($x['fin']), (string) max(0, (int) ceil((strtotime($x['fin']) - time()) / 86400)));
        if (in_array($x['nivel'], ['ok', 'pronto'], true) && $x['atrasado']) $q[] = self::tx('Está en la %s; los parches normales ya solo salen para la %s.', substr($x['mostrar'], strrpos($x['mostrar'], ' ') + 1), $x['atrasado']);
        if (in_array($x['nivel'], ['sin', 'ext', 'pronto'], true)) {
            $sop = $q; $q = [];
            if (!$x['id']) $q[] = self::tx('Shikata aún no entra a esta VM: no se sabe qué vulnerabilidades tiene.');
            elseif (!$x['escaneado']) $q[] = self::tx('Sin escaneo de vulnerabilidades: no se sabe cuántas tiene.');
            elseif ($x['criticos'] || $x['importantes']) {
                $q[] = self::tx('Tiene %s avisos críticos y %s importantes sin corregir (CVSS hasta %s).', number_format($x['criticos']), number_format($x['importantes']), (string) ($x['cvss'] ?? '—'));
                if ($x['peores']) $q[] = self::tx('Los más graves: %s.', implode(', ', array_map(fn($c) => $c['cve'] . ($c['paquete'] ? " ({$c['paquete']})" : ''), array_slice($x['peores'], 0, 3))));
            } else $q[] = self::tx('Sin avisos críticos ni importantes pendientes en su último escaneo.');
            $q = $x['criticos'] || $x['importantes'] ? [...$q, ...$sop] : [...$sop, ...$q];   // primero lo que ya está abierto
        }
        return $q;
    }

    /** Números y gráficas a partir de la lista */
    public static function resumen(array $r): array
    {
        $ob = array_values(array_filter($r, fn($x) => self::obsoleto($x)));
        $k = ['total' => count($r), 'identificados' => count(array_filter($r, fn($x) => $x['nivel'] !== 'nd')), 'obsoletos' => count($ob), 'prod' => count(array_filter($ob, fn($x) => $x['prod'])),
            'con_critico' => count(array_filter($ob, fn($x) => $x['criticos'])), 'sin_escaneo' => count(array_filter($ob, fn($x) => !$x['escaneado'])), 'urgentes' => count(array_filter($r, fn($x) => $x['urgencia'] === 'urgente')),
            'atrasados' => count(array_filter($r, fn($x) => $x['atrasado'] && !self::obsoleto($x))), 'sin_acceso' => count(array_filter($ob, fn($x) => !$x['id'])), 'niveles' => array_fill_keys(array_keys(self::NIVELES), 0)];
        $k['pct'] = $k['identificados'] ? round($k['obsoletos'] / $k['identificados'] * 100, 1) : null;
        $ver = []; $cve = [];
        foreach ($r as $x) {
            $k['niveles'][$x['nivel']]++;
            $n = $x['version'] ?: self::tx('Sin dato'); $ver[$n] ??= ['label' => $n, 'value' => 0, 'nivel' => $x['nivel'], 'fin' => $x['fin'], 'ext' => $x['ext']]; $ver[$n]['value']++;
            if (self::obsoleto($x)) foreach ($x['peores'] as $c) { $cve[$c['cve']] ??= $c + ['n' => 0, 'sistema' => $x['sistema']]; $cve[$c['cve']]['n']++; }
        }
        usort($ver, fn($a, $b) => [self::NIVELES[$a['nivel']][3], -$a['value']] <=> [self::NIVELES[$b['nivel']][3], -$b['value']]);
        uasort($cve, fn($a, $b) => [$b['n'], $b['cvss'] ?? 0] <=> [$a['n'], $a['cvss'] ?? 0]);
        // Cómo crece si nadie actualiza: las mismas máquinas contra las fechas que vienen
        $fechas = [date('Y-m-d') => self::tx('Hoy')]; for ($a = (int) date('Y') + 1, $i = 0; $i < 6; $i++) $fechas[($a + $i) . '-12-31'] = self::tx('Fin de %s', (string) ($a + $i));
        $pro = ['x' => array_values($fechas), 'sin' => [], 'ext' => [], 'resto' => []];
        foreach (array_keys($fechas) as $f) { $n = ['sin' => 0, 'ext' => 0, 'resto' => 0]; foreach ($r as $x) if ($x['nivel'] !== 'nd') { $z = self::nivel($x['version'], $f); $n[isset($n[$z]) ? $z : 'resto']++; } foreach ($n as $q => $v) $pro[$q][] = $v; }
        return $k + ['versiones' => $ver, 'cve' => array_values($cve), 'proyeccion' => $pro];
    }
}
