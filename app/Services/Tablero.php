<?php
namespace App\Services;

use App\Core\Database as DB;

/**
 * Datos de las gráficas del tablero. Todo se calcula en vivo de la base: conforme se agregan servidores, mediciones,
 * barridos o aplicaciones de CIS, las gráficas crecen solas. Nada de datos fijos.
 */
class Tablero
{
    /** Ids de los servidores del sistema que se está viendo (para IN (...)) y ese sistema: linux, windows o todos. Nunca los que están fuera de operación */
    private static string $in = '0';
    private static string $sis = 'linux';

    /** Ids (separados por coma) de los servidores de un sistema; '0' si no hay ninguno */
    private static function ids(int $c, string $sis): string
    {
        return implode(',', Sistema::ids($c, $sis)) ?: '0';
    }

    public static function datos(int $cuenta, string $sis = 'linux'): array
    {
        self::$sis = $sis = isset(Sistema::NOMBRES[$sis]) ? $sis : 'linux';
        self::$in = self::ids($cuenta, $sis);
        $win = $sis === 'windows'; $conWin = $sis !== 'linux';
        return [
            'sis' => $sis,
            'cumplimiento' => self::cumplimiento($cuenta),
            'evolucion' => self::evolucion($cuenta),
            'so' => self::so($cuenta),
            'sitios' => self::sitios($cuenta),
            'cambios' => self::cambios($cuenta),
            'actividad' => self::actividad($cuenta),
            'peores' => self::peores($cuenta),
            'oscap' => $win ? null : Oscap::resumen($cuenta),   // OpenSCAP y Aplicar CIS son de Linux
            'cis' => $win ? null : self::cis($cuenta),
            'cve' => self::cve($cuenta),
            'acc' => self::accesos($cuenta),
            'parches' => self::antiguedad($cuenta, 'ultimo_parche', $sis),
            'reinicios' => self::antiguedad($cuenta, 'ultimo_reinicio', $sis),
            'avance' => ['csd' => Avance::cumplimiento($cuenta, $sis), 'acc' => Avance::accesos($cuenta, $sis)],
            'win' => $conWin ? self::windows($cuenta) : null,
            'endurecimiento' => $conWin ? self::endurecimientoWin($cuenta) : null,
            'ambientes' => self::ambientes($cuenta),
            'dsc' => self::descubrimiento($cuenta),
            'salud' => self::salud($cuenta),
            'clusters' => $win ? [] : self::clusters($cuenta),   // el healthcheck de Failover Cluster aún no existe
            'pqc' => self::postcuantico($cuenta),
            'vmware' => self::vmware($cuenta),
            'esx' => HostsEsx::tablero($cuenta),
        ];
    }

    /** Última medición ok por servidor y estándar → tramos ≥90 / 75–90 / <75 y promedio */
    private static function cumplimiento(int $c): array
    {
        $r = [];
        foreach (DB::all("SELECT e.id, e.nombre, m.pct FROM csd_mediciones m JOIN estandares e ON e.id = m.estandar_id
                JOIN (SELECT servidor_id, estandar_id, MAX(id) id FROM csd_mediciones WHERE cuenta_id = ? AND estado = 'ok' AND servidor_id IN (" . self::$in . ") GROUP BY servidor_id, estandar_id) u ON u.id = m.id
                ORDER BY e.motor DESC, e.nombre", [$c]) as $x) {
            $e = &$r[$x['id']]; $e ??= ['nombre' => $x['nombre'], 'alto' => 0, 'medio' => 0, 'bajo' => 0, 'suma' => 0, 'n' => 0];
            $p = (float) $x['pct']; $e['n']++; $e['suma'] += $p; $e[$p >= 90 ? 'alto' : ($p >= 75 ? 'medio' : 'bajo')]++;
            unset($e);
        }
        foreach ($r as &$e) $e['prom'] = round($e['suma'] / $e['n'], 1);
        unset($e);
        if (self::$sis === 'todos') usort($r, fn($a, $b) => $b['n'] <=> $a['n']);   // primero el que cubre más servidores
        return array_values($r);
    }

    /** Promedio diario de las mediciones ok de los 3 estándares con más mediciones (últimos 120 días) */
    private static function evolucion(int $c): array
    {
        $top = DB::all("SELECT e.id, e.nombre FROM csd_mediciones m JOIN estandares e ON e.id = m.estandar_id WHERE m.cuenta_id = ? AND m.estado = 'ok' AND m.servidor_id IN (" . self::$in . ")
                        GROUP BY e.id ORDER BY COUNT(*) DESC LIMIT 3", [$c]);
        $s = [];
        foreach ($top as $t) $s[] = ['nombre' => $t['nombre'], 'pts' => array_map(fn($x) => [$x['d'], round((float) $x['p'], 1), (int) $x['n']],
            DB::all("SELECT substr(fecha,1,10) d, AVG(pct) p, COUNT(*) n FROM csd_mediciones WHERE cuenta_id = ? AND estandar_id = ? AND estado = 'ok' AND servidor_id IN (" . self::$in . ")
                     AND fecha >= date('now','localtime','-120 days') GROUP BY d ORDER BY d", [$c, $t['id']]))];
        return $s;
    }

    private static function so(int $c): array
    {
        $r = [];
        foreach (DB::all("SELECT so, so_version, COUNT(*) n FROM servidores WHERE cuenta_id = ? AND estado = 'activo' AND id IN (" . self::$in . ") GROUP BY so, so_version", [$c]) as $x) {
            $k = preg_match('/Windows Server \d{4}( R2)?/i', (string) $x['so'], $w) ? $w[0]                                  // Windows: versión sin edición
               : (preg_match('/windows/i', (string) $x['so']) ? trim(preg_replace('/^Microsoft\s+|\s+(Standard|Datacenter|Enterprise|Pro)\b.*$/i', '', (string) $x['so']))
               : (preg_match('/red hat|rhel/i', (string) $x['so']) && preg_match('/^(\d+)/', (string) $x['so_version'], $m) ? 'RHEL ' . $m[1]
               : (trim((string) $x['so']) !== '' ? trim(preg_replace('/\s+release.*$/i', '', (string) $x['so'])) : 'Sin dato')));
            $r[$k] = ($r[$k] ?? 0) + (int) $x['n'];
        }
        arsort($r);
        return array_map(fn($k, $v) => ['label' => $k, 'value' => $v], array_keys($r), $r);
    }

    private static function sitios(int $c): array
    {
        Csd::usar(DB::one("SELECT * FROM estandares WHERE clave = ?", [self::$sis === 'windows' ? 'cis-win-l1' : 'cis-l1']));
        $sp = Csd::sitiosProd($c); $r = []; $en = array_fill_keys(Sistema::ids($c, self::$sis), true);
        foreach (Csd::medibles($c) as $s) {
            if (!isset($en[(int) $s['id']])) continue;
            $k = Csd::sitioClave($s);
            $r[$k] ??= ['label' => Csd::sitioNombre($k, $s), 'value' => 0, 'prod' => $k !== 'gcp' && $k !== 'fisicos' && in_array(Csd::normal($s['sitio_ef']), $sp, true)];
            $r[$k]['value']++;
        }
        usort($r, fn($a, $b) => $b['value'] <=> $a['value']);
        return $r;
    }

    /** Cambios de VMware y GCP por semana (últimas 12), agrupados en 5 familias */
    private static function cambios(int $c): array
    {
        $fam = ['alta' => ['Nuevas', ['nueva', 'reaparecio']], 'baja' => ['Borradas', ['desaparecio']], 'power' => ['Apagadas / encendidas', ['apagada', 'encendida', 'suspendida']],
                'recursos' => ['CPU / RAM / máquina', ['cpu', 'ram', 'maquina']], 'otros' => ['Nombre, IP, SO y otros', []]];
        $de = []; foreach ($fam as $k => [, $ts]) foreach ($ts as $t) $de[$t] = $k;
        $semanas = []; for ($i = 11; $i >= 0; $i--) $semanas[date('o-\SW', strtotime("-$i week"))] = date('d/m', strtotime('monday this week', strtotime("-$i week")));
        $val = array_fill_keys(array_keys($fam), array_fill_keys(array_keys($semanas), 0));
        foreach (DB::all("SELECT substr(fecha,1,10) d, tipo, COUNT(*) n FROM (SELECT fecha, tipo FROM cambios_vmware WHERE cuenta_id = ? UNION ALL SELECT fecha, tipo FROM cambios_gcp WHERE cuenta_id = ?)
                          WHERE fecha >= date('now','localtime','-84 days') GROUP BY d, tipo", [$c, $c]) as $x) {
            $w = date('o-\SW', strtotime($x['d'])); if (!isset($semanas[$w])) continue;
            $val[$de[$x['tipo']] ?? 'otros'][$w] += (int) $x['n'];
        }
        return ['x' => array_values($semanas), 'series' => array_map(fn($k) => ['nombre' => $fam[$k][0], 'vals' => array_values($val[$k])], array_keys($fam))];
    }

    /** Corridas por día (últimos 30) y tipo: lo que hace la app */
    private static function actividad(int $c): array
    {
        $tipos = ['recoleccion' => 'Recolección SO', 'vmware' => 'Barrido VMware', 'gcp' => 'Barrido GCP', 'csd' => 'Mediciones', 'cis' => 'Aplicar CIS'];
        $dias = []; for ($i = 29; $i >= 0; $i--) $dias[date('Y-m-d', strtotime("-$i day"))] = date('d/m', strtotime("-$i day"));
        $val = array_fill_keys(array_keys($tipos), array_fill_keys(array_keys($dias), 0));
        foreach (DB::all("SELECT substr(inicio,1,10) d, tipo, COUNT(*) n FROM corridas WHERE cuenta_id = ? AND inicio >= date('now','localtime','-30 days') GROUP BY d, tipo", [$c]) as $x) {
            $t = in_array($x['tipo'], ['completo', 'barrido'], true) ? 'vmware' : $x['tipo'];
            if (isset($val[$t][$x['d']])) $val[$t][$x['d']] += (int) $x['n'];
        }
        return ['x' => array_values($dias), 'series' => array_map(fn($k) => ['nombre' => $tipos[$k], 'vals' => array_values($val[$k])], array_keys($tipos))];
    }

    /** Los 10 servidores con el % más bajo en el estándar escogido en Cumplimiento */
    private static function peores(int $c): array
    {
        $e = Estandar::actual($c);
        // el estándar escogido en Cumplimiento, si es del sistema que se ve; si no, el de ese sistema. «Todos»: cada servidor con el de su sistema
        $est = [];
        if (self::$sis !== 'windows') $est[] = $e['motor'] !== 'windows' ? $e : Estandar::defecto($c);
        if (self::$sis !== 'linux') $est[] = $e['motor'] === 'windows' ? $e : DB::one("SELECT * FROM estandares WHERE clave = 'cis-win-l1'");
        $est = array_filter($est);
        if (!$est) return ['estandar' => '', 'rows' => []];
        $eIn = implode(',', array_map(fn($x) => (int) $x['id'], $est));
        // nombre actual del servidor (el de la medición puede ser viejo); el de la medición solo si ya no existe
        $rows = DB::all("SELECT m.servidor_id id, COALESCE(NULLIF(s.hostname, ''), m.host) label, m.pct value FROM csd_mediciones m
                JOIN (SELECT servidor_id, MAX(id) id FROM csd_mediciones WHERE cuenta_id = ? AND estandar_id IN ($eIn) AND estado = 'ok' AND servidor_id IN (" . self::$in . ") GROUP BY servidor_id) u ON u.id = m.id
                LEFT JOIN servidores s ON s.id = m.servidor_id
                ORDER BY m.pct, label LIMIT 10", [$c]);
        return ['estandar' => implode(' + ', array_column($est, 'nombre')), 'rows' => array_map(fn($r) => ['label' => $r['label'], 'value' => (float) $r['value'], 'href' => '/csd/servidor?id=' . $r['id']], $rows)];
    }

    /** Último escaneo de CVE por servidor: cada uno por su aviso más grave + los avisos que más servidores tienen */
    private static function cve(int $c): array
    {
        $ult = array_filter(Sistema::filtrarLlaves(Cve::ultimos($c), $c, self::$sis), fn($e) => $e['estado'] === 'ok');
        $r = ['escaneados' => count($ult), 'crit' => 0, 'imp' => 0, 'mod' => 0, 'limpio' => 0, 'reinicio' => 0, 'top' => []];
        foreach ($ult as $e) { $r[$e['criticos'] ? 'crit' : ($e['importantes'] ? 'imp' : ($e['moderados'] || $e['bajos'] ? 'mod' : 'limpio'))]++; $r['reinicio'] += $e['reinicio'] ? 1 : 0; }
        if ($ult) $r['top'] = DB::all('SELECT aviso, severidad, titulo, COUNT(*) n FROM cve_hallazgos WHERE escaneo_id IN (' . implode(',', array_map('intval', array_column($ult, 'id'))) . ")
                AND severidad IN ('Critical','Important') GROUP BY aviso ORDER BY CASE severidad WHEN 'Critical' THEN 0 ELSE 1 END, n DESC, aviso DESC LIMIT 6");
        return $r;
    }

    private static function accesos(int $c): array
    {
        $ult = array_filter(Sistema::filtrarLlaves(\App\Services\Accesos::ultimos($c), $c, self::$sis), fn($e) => $e['estado'] === 'ok');
        // SFIT es de sudo: en «Todos» solo cuentan los Linux
        $sfU = self::$sis === 'todos' ? Sistema::filtrarLlaves($ult, $c, 'linux') : $ult;
        $sf = array_count_values(array_map(fn($e) => $e['sfit_estado'] ?: 'no_corrido', $sfU));
        // Por su peor hallazgo (en Windows no hay SFIT: es lo que se grafica)
        $sev = ['crit' => 0, 'alto' => 0, 'revisar' => 0, 'ok' => 0];
        foreach ($ult as $e) $sev[$e['criticos'] ? 'crit' : ($e['altos'] ? 'alto' : ($e['revisar'] ? 'revisar' : 'ok'))]++;
        // fuera la cuenta integrada: root en Linux; en Windows el Administrador local (RID 500, aunque esté renombrado)
        $sinIntegrada = "c.usuario <> 'root' AND NOT (COALESCE(c.origen, '') = 'local' AND COALESCE(c.uid, '') LIKE 'S-1-5-21-%-500')";
        $top = [];
        if ($ult) $top = DB::all("SELECT c.usuario, COUNT(DISTINCT e.servidor_id) n, MIN(CASE c.severidad WHEN 'CRITICO' THEN 0 WHEN 'ALTO' THEN 1 WHEN 'MEDIO' THEN 2 WHEN 'REVISAR' THEN 3 ELSE 4 END) peor
                FROM acc_cuentas c JOIN acc_escaneos e ON e.id = c.escaneo_id WHERE e.id IN (" . implode(',', array_map('intval', array_column($ult, 'id'))) . ")
                AND $sinIntegrada AND c.nivel IN ('TOTAL','UID0') AND COALESCE(c.severidad, '') <> 'AUTORIZADA' GROUP BY c.usuario ORDER BY peor, n DESC, c.usuario LIMIT 8");
        return ['revisados' => count($ult), 'sfitN' => count($sfU), 'cumple' => $sf['cumple'] ?? 0, 'warnings' => $sf['warnings'] ?? 0, 'no_cumple' => $sf['no_cumple'] ?? 0,
            'sin' => ($sf['error'] ?? 0) + ($sf['no_corrido'] ?? 0), 'vencidas' => array_sum(array_column($ult, 'vencidas')), 'por_vencer' => array_sum(array_column($ult, 'por_vencer')),
            'criticos' => array_sum(array_column($ult, 'criticos')), 'sev' => $sev, 'top' => $top];
    }

    private static function cis(int $c): array
    {
        $a = DB::one("SELECT SUM(modo = 'simular') sims, SUM(modo = 'aplicar' AND estado <> 'error') apl, COUNT(DISTINCT CASE WHEN modo = 'aplicar' AND estado <> 'error' THEN servidor_id END) srv
                      FROM cis_aplicaciones WHERE cuenta_id = ?", [$c]);
        $reglas = 0; foreach (DB::all("SELECT corregidas FROM cis_aplicaciones WHERE cuenta_id = ? AND modo = 'aplicar'", [$c]) as $x) $reglas += count(json_decode((string) $x['corregidas'], true) ?: []);
        return ['sims' => (int) $a['sims'], 'apl' => (int) $a['apl'], 'srv' => (int) $a['srv'], 'reglas' => $reglas];
    }
    /** Servidores activos por días desde una fecha (último parche o último reinicio): ≤30 / 31–90 / 91–180 / >180 / sin dato */
    private static function antiguedad(int $c, string $col, string $sistema = 'linux'): array
    {
        $col = in_array($col, ['ultimo_parche', 'ultimo_reinicio'], true) ? $col : 'ultimo_parche';
        $r = ['d30' => 0, 'd90' => 0, 'd180' => 0, 'viejo' => 0, 'sin' => 0, 'total' => 0];
        // Linux y Windows por separado: «último parche» no significa lo mismo (paquete RPM/DEB vs. hotfix de Windows)
        $in = self::ids($c, $sistema);
        foreach (DB::all("SELECT CAST(julianday(date('now','localtime')) - julianday(date($col)) AS INTEGER) d FROM servidores WHERE cuenta_id = ? AND estado = 'activo' AND id IN ($in)", [$c]) as $x) {
            $d = $x['d']; $r['total']++;
            $r[$d === null || $d < 0 ? 'sin' : ($d <= 30 ? 'd30' : ($d <= 90 ? 'd90' : ($d <= 180 ? 'd180' : 'viejo')))]++;
        }
        return $r;
    }

    /**
     * Windows: cobertura (VMs Windows encendidas de VMware vs. en inventario vs. sin acceso), versiones según VMware
     * (todas, aunque no se hayan recolectado), por datacenter y antigüedad de hotfix y de reinicio de las recolectadas.
     */
    private static function windows(int $c): array
    {
        $cand = array_values(array_filter(Recoleccion::candidatas($c), fn($v) => Recoleccion::sistemaVm($v) === 'windows'));
        $con = array_flip(array_column(DB::all('SELECT vm_id FROM servidores WHERE cuenta_id = ? AND vm_id IS NOT NULL', [$c]), 'vm_id'));
        $ver = []; $dc = [];
        foreach ($cand as $v) {
            $t = (string) $v['os_vmware'] ?: (string) $v['os_config'];
            $k = preg_match('/20(0[38]|1[269]|2[25])( R2)?/', $t, $m) ? 'Windows Server ' . $m[0] : (preg_match('/Windows (1[01]|[78])/', $t, $m) ? 'Windows ' . $m[1] . ' (escritorio)' : 'Otra versión');
            $ver[$k] = ($ver[$k] ?? 0) + 1;
            $d = $v['datacenter'] ?: 'Sin datacenter'; $dc[$d] ??= ['inv' => 0, 'sin' => 0];
            $dc[$d][isset($con[$v['id']]) ? 'inv' : 'sin']++;
        }
        // Ordena las versiones de la más nueva a la más vieja; las que ya no tienen soporte de Microsoft se marcan
        uksort($ver, fn($a, $b) => strnatcmp($b, $a));
        $sinSoporte = fn($k) => (bool) preg_match('/200[38]|2012|Windows [78] /', $k);
        ksort($dc);
        $inv = (int) DB::val("SELECT COUNT(*) FROM servidores WHERE cuenta_id = ? AND estado = 'activo' AND id IN (" . self::ids($c, 'windows') . ")", [$c]);
        $pend = count(array_filter($cand, fn($v) => !isset($con[$v['id']])));
        return ['candidatas' => count($cand), 'inventario' => $inv, 'pendientes' => $pend,
            'creds' => (int) DB::val("SELECT COUNT(*) FROM credenciales WHERE cuenta_id = ? AND activo = 1 AND sistema = 'windows'", [$c]),
            'versiones' => array_map(fn($k, $n) => ['label' => $k, 'value' => $n, 'viejo' => $sinSoporte($k)], array_keys($ver), $ver),
            'sinSoporte' => array_sum(array_map(fn($k, $n) => $sinSoporte($k) ? $n : 0, array_keys($ver), $ver)),
            'dc' => ['x' => array_keys($dc), 'inv' => array_column($dc, 'inv'), 'sin' => array_column($dc, 'sin')]];
    }

    /**
     * Windows: endurecimiento del acceso, del último escaneo de Cuentas de cada servidor (lo que la vista del servidor marca en rojo):
     * UAC apagado, RDP sin NLA, sin LAPS, WDigest guarda la contraseña en texto claro y administrador local remoto con token completo.
     */
    private static function endurecimientoWin(int $c): array
    {
        $ult = array_filter(Sistema::filtrarLlaves(\App\Services\Accesos::ultimos($c), $c, 'windows'), fn($e) => $e['estado'] === 'ok');
        $r = ['revisados' => 0, 'uac' => 0, 'nla' => 0, 'laps' => 0, 'wdigest' => 0, 'token' => 0, 'limpios' => 0];
        if (!$ult) return $r;
        foreach (DB::all('SELECT info FROM acc_escaneos WHERE id IN (' . implode(',', array_map('intval', array_column($ult, 'id'))) . ')') as $x) {
            $i = json_decode((string) $x['info'], true) ?: [];
            if (($i['sistema'] ?? '') !== 'windows') continue;
            $r['revisados']++;
            $f = ['uac' => isset($i['uac']) && $i['uac'] !== 'encendido', 'nla' => ($i['rdp'] ?? '') === 'habilitado' && ($i['rdp_nla'] ?? '') !== 'si',
                  'laps' => ($i['laps'] ?? '') === 'no', 'wdigest' => ($i['wdigest_texto_claro'] ?? '') === 'si', 'token' => ($i['admin_remoto_token_completo'] ?? '') === 'si'];
            foreach ($f as $k => $mal) $r[$k] += $mal ? 1 : 0;
            if (!in_array(true, $f, true)) $r['limpios']++;
        }
        return $r;
    }

    /** Servidores activos por ambiente (Producción, Desarrollo…; los nombres los define cada cuenta) */
    private static function ambientes(int $c): array
    {
        $nom = array_column(DB::all('SELECT clave, nombre FROM ambientes WHERE cuenta_id = ? ORDER BY orden, nombre', [$c]), 'nombre', 'clave');
        $r = [];
        foreach (DB::all("SELECT COALESCE(NULLIF(ambiente,''),'') a, COUNT(*) n FROM servidores WHERE cuenta_id = ? AND estado = 'activo' AND id IN (" . self::$in . ") GROUP BY a ORDER BY n DESC", [$c]) as $x)
            $r[] = ['label' => $x['a'] === '' ? 'Sin ambiente' : ($nom[$x['a']] ?? $x['a']), 'value' => (int) $x['n'], 'sin' => $x['a'] === ''];
        return $r;
    }

    /** Software descubierto (último escaneo ok de cada servidor): servidores por categoría y los productos en más servidores.
     *  Se dejan fuera agentes que están en casi todos (monitoreo, seguridad, gestión) y lo no clasificado. */
    private static function descubrimiento(int $c): array
    {
        $ids = DB::all("SELECT MAX(id) id FROM dsc_escaneos WHERE cuenta_id = ? AND estado = 'ok' AND servidor_id IN (" . self::$in . ") GROUP BY servidor_id", [$c]);
        $r = ['escaneados' => count($ids), 'cat' => [], 'prod' => []];
        if (!$ids) return $r;
        $in = implode(',', array_map(fn($x) => (int) $x['id'], $ids));
        $fuera = "('Sin clasificar','Monitoreo','Seguridad','Gestión','Runtime')";
        $r['cat'] = DB::all("SELECT categoria label, COUNT(DISTINCT servidor_id) value FROM dsc_componentes WHERE escaneo_id IN ($in) AND categoria NOT IN $fuera
                             GROUP BY categoria ORDER BY value DESC, categoria LIMIT 10");
        $r['prod'] = DB::all("SELECT producto label, categoria, COUNT(DISTINCT servidor_id) value FROM dsc_componentes WHERE escaneo_id IN ($in) AND categoria NOT IN $fuera
                              GROUP BY producto ORDER BY value DESC, producto LIMIT 10");
        return $r;
    }

    /** Healthcheck: último escaneo general de cada servidor por su peor resultado */
    private static function salud(int $c): array
    {
        $r = ['CRIT' => 0, 'WARN' => 0, 'OK' => 0, 'ERROR' => 0];
        foreach (Sistema::filtrarLlaves(Salud::ultimos($c), $c, self::$sis) as $e) { $k = $e['estado'] !== 'ok' ? 'ERROR' : (in_array($e['peor'], ['CRIT', 'WARN'], true) ? $e['peor'] : 'OK'); $r[$k]++; }
        return $r;
    }

    /** Clusters (Pacemaker, RAC…) por estado */
    private static function clusters(int $c): array
    {
        $r = [];
        foreach (DB::all('SELECT estado, COUNT(*) n FROM clusters WHERE cuenta_id = ? GROUP BY estado', [$c]) as $x) $r[(string) $x['estado']] = (int) $x['n'];
        return $r;
    }

    /** Preparación postcuántica de SSH: último escaneo de cada servidor por nivel */
    private static function postcuantico(int $c): array
    {
        $r = ['hibrido' => 0, 'clasico' => 0, 'error' => 0, 'debiles' => 0];
        foreach (Sistema::filtrarLlaves(Postcuantico::ultimos($c), $c, self::$sis) as $e) {
            $r[isset($r[$e['nivel']]) && $e['estado'] === 'ok' ? $e['nivel'] : 'error']++;
            if ($e['estado'] === 'ok' && json_decode((string) $e['debiles'], true)) $r['debiles']++;
        }
        return $r;
    }

    /** VMware: VMs vigentes por datacenter (encendidas / apagadas) y capacidad asignada */
    private static function vmware(int $c): array
    {
        $dc = []; $k = ['vms' => 0, 'on' => 0, 'vcpu' => 0, 'ram_gb' => 0, 'sin_tools' => 0, 'templates' => 0];
        foreach (DB::all("SELECT COALESCE(NULLIF(datacenter,''),'Sin datacenter') dc, power, es_template, tools, cpu, ram_mb FROM vm_vmware WHERE cuenta_id = ? AND desaparecida_en IS NULL", [$c]) as $v) {
            if ($v['es_template']) { $k['templates']++; continue; }
            $on = $v['power'] === 'poweredOn';
            $dc[$v['dc']] ??= ['on' => 0, 'off' => 0];
            $dc[$v['dc']][$on ? 'on' : 'off']++;
            $k['vms']++;
            if ($on) { $k['on']++; $k['vcpu'] += (int) $v['cpu']; $k['ram_gb'] += (int) $v['ram_mb'] / 1024; if ($v['tools'] !== 'guestToolsRunning') $k['sin_tools']++; }
        }
        uasort($dc, fn($a, $b) => ($b['on'] + $b['off']) <=> ($a['on'] + $a['off']));
        $dc = array_slice($dc, 0, 12, true);
        $k['ram_gb'] = (int) round($k['ram_gb']);
        return ['x' => array_keys($dc), 'series' => [['nombre' => 'Encendidas', 'vals' => array_column($dc, 'on')], ['nombre' => 'Apagadas', 'vals' => array_column($dc, 'off')]], 'kpi' => $k];
    }
}
