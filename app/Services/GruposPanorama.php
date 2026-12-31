<?php
namespace App\Services;

use App\Core\{Database as DB, I18n, Permisos};

/**
 * Panorama de un grupo de aplicación: con quién se comunica (flujos de Dependencias), qué atender primero,
 * dónde corre y qué le cambió. Todo sale de lo que ya se midió; aquí no se entra a ningún servidor.
 * Lo de un módulo que el rol no puede ver no se muestra.
 */
class GruposPanorama
{
    public static function datos(int $cuenta, int $grupo, array $mi, array $m): array
    {
        $ve = fn(string $mod) => Permisos::puedeEn($mod, Permisos::VER);
        return ['com' => $ve('dependencias') ? self::comunicacion($cuenta, $grupo, $mi) : null, 'atender' => self::atender($cuenta, $mi, $m, $ve), 'corre' => self::donde($cuenta, $mi), 'cambios' => self::cambios($cuenta, $mi)];
    }

    /** Quién consume al grupo, de quién depende, lo interno y los aplicativos del otro lado. Sin SSH, monitoreo ni agentes. */
    public static function comunicacion(int $cuenta, int $grupo, array $mi): array
    {
        $yo = []; foreach ($mi as $s) $yo['s' . $s['id']] = $s['hostname'] ?: '#' . $s['id'];
        $ent = $sal = $int = [];
        foreach (Dependencias::flujos($cuenta, array_column($mi, 'id')) as $x) {
            if ($x['gestion']) continue;
            $a = isset($yo[$x['o']]); $b = isset($yo[$x['d']]);
            if ($a && $b) $int[] = $x; elseif ($b) $ent[] = $x; elseif ($a) $sal[] = $x;
        }
        $fotos = $yo ? array_column(DB::all("SELECT servidor_id, MAX(fecha) f FROM dep_escaneos WHERE cuenta_id = ? AND estado = 'ok' AND servidor_id IN (" . implode(',', array_map(fn($s) => (int) $s['id'], $mi)) . ') GROUP BY servidor_id', [$cuenta]), 'f', 'servidor_id') : [];
        $orig = array_unique(array_column($ent, 'o')); $dest = array_unique(array_column($sal, 'd'));
        $porMi = []; foreach ($ent as $x) $porMi[$x['d']][$x['o']] = 1;
        uasort($porMi, fn($a, $b) => count($b) <=> count($a)); $k = array_key_first($porMi);
        return ['ent' => $ent, 'sal' => $sal, 'int' => $int, 'orig' => $orig, 'dest' => $dest, 'fotos' => $fotos, 'grafica' => self::sankey($cuenta, $yo, $ent, $sal), 'apps' => self::relacionados($cuenta, $grupo, $ent, $sal),
            'fuera' => count(array_filter(array_unique([...$orig, ...$dest]), fn($n) => !str_starts_with($n, 's'))),
            'clave' => $k ? ['id' => (int) substr($k, 1), 'l' => $yo[$k], 'n' => count($porMi[$k])] : null];
    }

    /** Centro de mando del grupo ($atender = lista de «Qué atender primero») */
    public static function mando(int $cuenta, array $mi, array $com, array $atender): array
    {
        $t = fn(string $s) => I18n::t($s); $fl = [...$com['ent'], ...$com['sal'], ...$com['int']]; $nv = Mando::nuevos($fl); $n = count($mi); $nf = count($com['fotos']);
        $crit = count(array_filter($atender, fn($x) => $x['tono'] === 'crit')); $apps = array_filter($com['apps'], fn($a) => $a['nombre'] !== null); $k = $com['clave'];
        return Mando::datos($cuenta, $com['ent'], $com['sal'], array_map(fn($s) => (int) $s['id'], $mi), ['Lo consumen', 'Depende de'], [
            ['t' => $t('Conexiones del grupo'), 'v' => count($fl), 'serie' => $nv, 'sub' => array_sum(array_slice($nv, -7)) . ' ' . $t('nuevas en 7 días')],
            ['t' => $t('Por atender'), 'v' => count($atender), 'tono' => $crit ? 'crit' : null, 'h' => $atender ? '#atender' : null, 'b' => $t('Ver'), 'sub' => $crit . ' ' . $t('críticos')],
            ['t' => $t('Servidor clave'), 'v' => $k['n'] ?? 0, 'h' => $k ? '/dependencias/servidor?id=' . $k['id'] : null, 'b' => $t('Impacto'), 'sub' => $k ? $k['l'] . ' · ' . $t('orígenes lo consumen') : $t('No se vio a nadie consumiéndolo')],
            ['t' => $t('Aplicativos relacionados'), 'v' => count($apps), 'sub' => implode(', ', array_column(array_slice($apps, 0, 3), 'nombre')) ?: '—'],
            ['t' => $t('Con dependencias medidas'), 'v' => $nf, 'suf' => '/ ' . $n, 'tono' => $nf < $n ? 'warn' : null, 'sub' => $t($nf < $n ? 'Falta medir servidores del grupo' : 'Todo el grupo')]]);
    }

    /** El grupo en tarjetas: quién lo consume, él, de quién depende y de qué otros servidores dependen esos (2 saltos) */
    public static function tarjetas(int $cuenta, array $mi, array $com): array
    {
        $ids = array_map(fn($s) => (int) $s['id'], $mi); $fl = [...$com['ent'], ...$com['sal'], ...$com['int']]; $ya = [];
        foreach ($fl as $x) $ya["{$x['o']}>{$x['d']}:{$x['puerto']}"] = 1;
        $sig = array_values(array_filter($com['dest'], fn($n) => $n[0] === 's')); $es = array_flip($sig);
        if ($sig) foreach (Dependencias::flujos($cuenta, array_map(fn($n) => (int) substr($n, 1), $sig)) as $x)
            if (!$x['gestion'] && isset($es[$x['o']]) && $x['d'][0] === 's' && !isset($ya["{$x['o']}>{$x['d']}:{$x['puerto']}"])) $fl[] = $x;
        return Tarjetas::servidores($cuenta, $fl, $ids);
    }

    /** Los mismos flujos como mapa de puntitos (el de Dependencias; lo de fuera del inventario va junto por red). Los del grupo llevan «yo». */
    public static function puntitos(int $cuenta, array $mi, array $com): array
    {
        $yo = []; foreach ($mi as $s) $yo['s' . $s['id']] = 1;
        $g = Dependencias::grafo($cuenta, ['fl' => [...$com['ent'], ...$com['sal'], ...$com['int']]]);
        foreach ($g['nodos'] as &$n) if (isset($yo[$n['id']])) $n['yo'] = 1; unset($n);
        return $g;
    }

    /** quién lo consume → por dónde entra → servidores del grupo → a dónde sale → de quién depende (lo que no cabe se junta en «Otros») */
    private static function sankey(int $cuenta, array $yo, array $ent, array $sal): array
    {
        $fn = Dependencias::funciones($cuenta, [...$ent, ...$sal]); $nodos = $ligas = [];
        $top = function (array $l, callable $de, int $n) { $c = array_count_values(array_map($de, $l)); arsort($c); return array_flip(array_slice(array_keys($c), 0, $n)); };
        $sv = fn($x) => Dependencias::servicioCorto($x['servicio']);
        $punto = function (string $id, string $l, int $col, string $c, bool $srv = false) use (&$nodos) { $nodos[$id] ??= ['id' => $id, 'l' => $l, 'col' => $col, 'c' => $c] + ($srv ? ['h' => '/dependencias/servidor?id=' . (int) substr($id, 3)] : []); return $id; };
        $liga = function (string $a, string $b) use (&$ligas) { $ligas["$a>$b"] ??= ['s' => $a, 't' => $b, 'v' => 0]; $ligas["$a>$b"]['v']++; };
        $mios = $top([...array_column($ent, 'd'), ...array_column($sal, 'o')], fn($x) => $x, 14);
        foreach ([[$ent, 'o', 'd', 0, 1, 'Otros orígenes'], [$sal, 'd', 'o', 4, 3, 'Otros destinos']] as [$l, $otro, $mio, $cO, $cS, $otros]) {
            $tO = $top($l, fn($x) => $x[$otro], 12); $tS = $top($l, $sv, 9);
            foreach ($l as $x) {
                $esSrv = str_starts_with($x[$otro], 's'); $s = $sv($x);
                $a = isset($tO[$x[$otro]]) ? $punto($cO . ':' . $x[$otro], $x[$otro . '_nombre'], $cO, Dependencias::TIPOS[$fn[$x[$otro]] ?? 'ext'][1], $esSrv) : $punto("$cO:_", $otros, $cO, 'var(--sg-neutro)');
                $b = isset($tS[$s]) ? $punto("$cS:v$s", $s, $cS, 'var(--sg-tinta2)') : $punto("$cS:_", 'Otros servicios', $cS, 'var(--sg-tinta2)');
                $c = isset($mios[$x[$mio]]) ? $punto('2:' . $x[$mio], $yo[$x[$mio]], 2, Dependencias::TIPOS[$fn[$x[$mio]] ?? 'otro'][1], true) : $punto('2:_', 'Otros del grupo', 2, 'var(--sg-neutro)');
                if ($cO === 0) { $liga($a, $b); $liga($b, $c); } else { $liga($c, $b); $liga($b, $a); }
            }
        }
        // Las columnas vacías se quitan (un grupo que nadie consume empieza en sus servidores)
        $usa = array_values(array_unique(array_column($nodos, 'col'))); sort($usa); $pos = array_flip($usa);
        foreach ($nodos as &$n) $n['col'] = $pos[$n['col']]; unset($n);
        // el identificador «0:s12» lleva la columna al frente: el mismo servidor puede consumir al grupo y a la vez atenderlo
        return ['nodos' => array_values($nodos), 'ligas' => array_values($ligas), 'usa' => $usa];
    }

    /** Otros aplicativos con los que habla: por grupo de aplicación; si no tiene, por la columna «Aplicativo» */
    private static function relacionados(int $cuenta, int $grupo, array $ent, array $sal): array
    {
        $gs = []; foreach (DB::all('SELECT x.servidor_id, g.id, g.nombre FROM grupo_app_servidores x JOIN grupos_app g ON g.id = x.grupo_id WHERE g.cuenta_id = ? AND g.id <> ?', [$cuenta, $grupo]) as $r) $gs[$r['servidor_id']][] = $r;
        $ap = array_column(DB::all("SELECT id, TRIM(aplicativo) a FROM servidores WHERE cuenta_id = ? AND TRIM(COALESCE(aplicativo, '')) <> ''", [$cuenta]), 'a', 'id');
        $r = [];
        foreach ([[$ent, 'o', 'consume'], [$sal, 'd', 'usa']] as [$l, $lado, $k]) foreach ($l as $x) {
            $n = $x[$lado]; $sid = str_starts_with($n, 's') ? (int) substr($n, 1) : 0;
            if (!$sid) $de = [['ext', null, null]];
            elseif (isset($gs[$sid])) $de = array_map(fn($g) => ['g' . $g['id'], $g['nombre'], (int) $g['id']], $gs[$sid]);
            elseif (isset($ap[$sid])) $de = [['a' . mb_strtolower($ap[$sid]), $ap[$sid], null]];
            else $de = [['sin', null, null]];
            foreach ($de as [$c, $nom, $gid]) {
                $r[$c] ??= ['clave' => $c, 'nombre' => $nom, 'grupo' => $gid, 'consume' => 0, 'usa' => 0, 'srv' => [], 'serv' => []];
                $r[$c][$k]++; $r[$c]['srv'][$x[$lado . '_nombre']] = 1; $r[$c]['serv'][Dependencias::servicioCorto($x['servicio'])] = 1;
            }
        }
        $fin = fn($x) => in_array($x['clave'], ['ext', 'sin'], true) ? 1 : 0;
        usort($r, fn($a, $b) => [$fin($a), -$a['consume'] - $a['usa']] <=> [$fin($b), -$b['consume'] - $b['usa']]);
        return $r;
    }

    /** Lo peor del grupo en una sola lista: [peso, tono, servidor, qué, detalle, enlace] */
    private static function atender(int $cuenta, array $mi, array $m, callable $ve): array
    {
        $l = []; $host = array_column($mi, 'hostname', 'id'); if (!$mi) return [];
        $pon = function (int $peso, string $tono, int $sid, string $que, string $det, string $url) use (&$l, $host) { $l[] = compact('peso', 'tono', 'sid', 'que', 'det', 'url') + ['host' => $host[$sid]]; };
        $in = implode(',', array_map('intval', array_keys($host)));
        foreach (DB::all("SELECT s.id, v.power FROM servidores s JOIN vm_vmware v ON v.id = s.vm_id WHERE s.id IN ($in) AND v.power <> 'poweredOn'") as $r) $pon(100, 'crit', (int) $r['id'], 'Apagado en VMware', '', '/servidores/ver?id=' . $r['id']);
        if ($ve('salud')) {
            $esc = []; foreach ($m as $sid => $x) if ($x['sal'] && $x['sal']['crit']) $esc[(int) $x['sal']['id']] = $sid;
            foreach (Salud::resultados(array_keys($esc)) as $eid => $rs) foreach ($rs as $r) if ($r['estado'] === 'CRIT') $pon(90, 'crit', $esc[$eid], (string) $r['revision'], (string) $r['valor'], '/salud/servidor?id=' . $esc[$eid]);
            foreach (DB::all("SELECT DISTINCT n.servidor_id sid, k.nombre, k.alertas FROM cluster_nodos n JOIN clusters k ON k.id = n.cluster_id WHERE k.cuenta_id = ? AND k.estado = 'alerta' AND n.servidor_id IN ($in)", [$cuenta]) as $r)
                $pon(70, 'warn', (int) $r['sid'], 'Cluster con alertas', trim($r['nombre'] . ' · ' . implode('; ', json_decode((string) $r['alertas'], true) ?: []), ' ·'), '/salud/clusters');
        }
        foreach ($m as $sid => $x) {
            if ($ve('cve') && ($c = $x['cve']) && $c['criticos']) $pon(80, 'crit', $sid, 'Vulnerabilidades críticas', (int) $c['criticos'] . ($c['cvss_max'] ? ' · CVSS ' . $c['cvss_max'] : ''), '/cve/servidor?id=' . $sid);
            if ($ve('accesos') && ($a = $x['acc'])) {
                if ($a['criticos']) $pon(60, 'crit', $sid, 'Cuentas y sudo en crítico', (string) (int) $a['criticos'], '/accesos/servidor?id=' . $sid);
                if ($a['vencidas']) $pon(40, 'warn', $sid, 'Cuentas vencidas', (string) (int) $a['vencidas'], '/accesos/servidor?id=' . $sid);
            }
            if ($ve('csd')) foreach ($x['csd'] as $c) if ((float) $c['pct'] < 80) { $pon(50, 'warn', $sid, 'Cumplimiento bajo', round((float) $c['pct'], 1) . ' %', '/csd/servidor?id=' . $sid); break; }
        }
        usort($l, fn($a, $b) => [-$a['peso'], $a['host']] <=> [-$b['peso'], $b['host']]);
        return $l;
    }

    /** Dónde corren: por host ESX (dos o más del grupo en el mismo host caen juntos). Las que no son de VMware van por su sitio. */
    private static function donde(int $cuenta, array $mi): array
    {
        if (!$mi) return [];
        $vm = array_column(DB::all('SELECT s.id, v.host_esx, v.cluster, v.datacenter FROM servidores s JOIN vm_vmware v ON v.id = s.vm_id WHERE s.cuenta_id = ? AND s.id IN (' . implode(',', array_map(fn($s) => (int) $s['id'], $mi)) . ')', [$cuenta]), null, 'id');
        $r = [];
        foreach ($mi as $s) {
            $v = $vm[$s['id']] ?? null; $esx = (string) ($v['host_esx'] ?? '');
            $k = $esx ?: 'x:' . $s['sitio_ef'];
            $r[$k] ??= ['host' => $esx, 'cluster' => $v['cluster'] ?? '', 'sitio' => $v['datacenter'] ?? $s['sitio_ef'], 'srv' => []];
            $r[$k]['srv'][(int) $s['id']] = $s['hostname'];
        }
        usort($r, fn($a, $b) => [$b['host'] !== '', count($b['srv']), $a['host']] <=> [$a['host'] !== '', count($a['srv']), $b['host']]);
        return $r;
    }

    /** Cambios de VMware en los servidores del grupo, 90 días */
    private static function cambios(int $cuenta, array $mi): array
    {
        if (!$mi) return [];
        return DB::all('SELECT c.tipo, c.antes, c.despues, c.fecha, s.id sid, s.hostname FROM cambios_vmware c JOIN servidores s ON s.vm_id = c.vm_id AND s.cuenta_id = c.cuenta_id
            WHERE c.cuenta_id = ? AND s.id IN (' . implode(',', array_map(fn($s) => (int) $s['id'], $mi)) . ") AND c.fecha >= datetime('now', 'localtime', '-90 days') ORDER BY c.id DESC LIMIT 30", [$cuenta]);
    }
}
