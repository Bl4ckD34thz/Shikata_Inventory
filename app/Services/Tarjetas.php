<?php
namespace App\Services;

use App\Core\{Database as DB, I18n, Permisos};

/**
 * Dependencias en tarjetas: de izquierda (quien consume) a derecha (de quien se depende), una columna por nivel.
 * En un grupo o alrededor de un servidor cada tarjeta es un servidor; en toda la cuenta, un aplicativo.
 */
class Tarjetas
{
    /** Más tarjetas o líneas que esto ya no se leen: se quedan las que más conexiones tienen y se dice cuántas faltan */
    private const MAX_TARJETAS = 80, MAX_LIGAS = 260, MAX_NIVEL = 8, POR_COLUMNA = 11;
    /** Tipo de conexión => [nombre, color] */
    private const LIGAS = ['sap' => ['SAP', 'var(--sg-1)'], 'bd' => ['Base de datos', 'var(--sg-3)'], 'web' => ['Web', 'var(--sg-4)'], 'arch' => ['Archivos (NFS / SMB)', 'var(--sg-5)'], 'otro' => ['Otros', 'var(--sg-tinta2)']];
    private const ICONOS = ['abap' => 'box', 'java' => 'cup-hot', 'bd' => 'database', 'web' => 'window', 'arch' => 'folder2-open', 'otro' => 'hdd', 'ext' => 'globe2', 'app' => 'grid-1x2'];

    private static function tipoLiga(string $serv, int $puerto): string
    {
        return match (true) {
            Dependencias::esArchivos($puerto) => 'arch',
            (bool) preg_match('/oracle|sql|hana|db2|mongo|redis|informix|sybase|maria|listener/i', $serv) => 'bd',
            (bool) preg_match('/\bsap\b|netweaver/i', $serv) => 'sap',
            (bool) preg_match('/https?|web|tomcat|nginx|apache|jboss|wildfly/i', $serv) => 'web',
            default => 'otro',
        };
    }

    /** Una tarjeta por servidor (lo de fuera del inventario, junto por red). $yo = ids que se están viendo: siempre salen primero. */
    public static function servidores(int $cuenta, array $fl, array $yo): array
    {
        $base = Mapa::servidoresBase($cuenta); $fn = Dependencias::funciones($cuenta, $fl); $yo = array_flip(array_map(fn($i) => "s$i", $yo));
        $id = fn(string $n) => $n[0] === 's' ? $n : 'r:' . Dependencias::red(substr($n, 3)); $ips = $nodos = $ligas = [];
        foreach ($fl as $x) foreach (['o', 'd'] as $k) {
            $n = $id($x[$k]); if ($n[0] === 'r') $ips[$n][$x[$k]] = 1;
            if (isset($nodos[$n])) continue;
            if ($n[0] === 's') { $s = $base[(int) substr($n, 1)] ?? null; $nodos[$n] = ['l' => $s['hostname'] ?? $x[$k . '_nombre'], 'tipo' => $fn[$x[$k]], 'e' => self::salud($s['sal'] ?? null), 'prod' => !empty($s['prod']), 'pie' => (string) ($s['aplic'] ?? ''), 'h' => '/dependencias/servidor?id=' . substr($n, 1)] + (isset($yo[$n]) ? ['yo' => 1] : []); }
            else $nodos[$n] = ['l' => substr($n, 2), 'tipo' => 'ext', 'e' => null, 'prod' => false, 'pie' => '', 'h' => null];
        }
        foreach ($ips as $n => $v) $nodos[$n]['pie'] = count($v) . ' IP';
        foreach ($fl as $x) self::liga($ligas, $id($x['o']), $id($x['d']), $x);
        return self::armar($nodos, $ligas, false);
    }

    /** Una tarjeta por aplicativo: su grupo de aplicación o, si no tiene, la columna «Aplicativo». Lo que no tiene ninguno y lo de fuera no se dibuja. */
    public static function aplicativos(int $cuenta, array $fl): array
    {
        $base = Mapa::servidoresBase($cuenta); $de = $info = [];
        foreach (DB::all('SELECT x.servidor_id s, g.id, g.nombre FROM grupo_app_servidores x JOIN grupos_app g ON g.id = x.grupo_id WHERE g.cuenta_id = ? ORDER BY g.id DESC', [$cuenta]) as $r) { $de['s' . $r['s']] = 'g' . $r['id']; $info['g' . $r['id']] = [$r['nombre'], '/grupos/ver?id=' . $r['id']]; }
        foreach ($base as $i => $s) if ($s['aplic'] !== '' && !isset($de["s$i"])) { $k = 'a' . mb_strtolower($s['aplic']); $de["s$i"] = $k; $info[$k] ??= [$s['aplic'], null]; }
        $nodos = $ligas = $srv = []; $peso = ['crit' => 3, 'warn' => 2, 'ok' => 1, '_' => 0];
        foreach ($fl as $x) {
            $a = $de[$x['o']] ?? null; $b = $de[$x['d']] ?? null; if ($a === null || $b === null || $a === $b) continue;
            foreach ([[$a, $x['o']], [$b, $x['d']]] as [$n, $s]) {
                $nodos[$n] ??= ['l' => $info[$n][0], 'tipo' => 'app', 'e' => '_', 'prod' => false, 'pie' => '', 'h' => $info[$n][1]];
                if (isset($srv[$n][$s])) continue;
                $srv[$n][$s] = 1; $z = $base[(int) substr($s, 1)] ?? []; $e = self::salud($z['sal'] ?? null);
                if ($peso[$e] > $peso[$nodos[$n]['e']]) $nodos[$n]['e'] = $e;
                if (!empty($z['prod'])) $nodos[$n]['prod'] = true;
            }
            self::liga($ligas, $a, $b, $x);
        }
        foreach ($srv as $n => $v) $nodos[$n]['pie'] = count($v) . ' ' . I18n::t('servidor(es)');
        return self::armar($nodos, $ligas, true);
    }

    private static function salud(?string $s): string
    {
        static $ve = null; $ve ??= Permisos::puedeEn('salud', Permisos::VER);
        return !$ve ? '_' : (['CRIT' => 'crit', 'WARN' => 'warn', 'OK' => 'ok'][$s ?? ''] ?? '_');
    }

    private static function liga(array &$ligas, string $a, string $b, array $x): void
    {
        if ($a === $b) return;
        $l = &$ligas["$a>$b"]; $l ??= ['s' => $a, 't' => $b, 'n' => 0, 'tp' => [], 'sv' => []];
        $l['n']++; $t = self::tipoLiga((string) $x['servicio'], (int) $x['puerto']); $l['tp'][$t] = ($l['tp'][$t] ?? 0) + 1; $s = Dependencias::servicioCorto((string) $x['servicio']); $p = (int) $x['puerto']; $l['sv'][preg_match("/\\b$p\\b/", $s) ? $s : "$s · $p"] = 1;
    }

    private static function armar(array $nodos, array $ligas, bool $app): array
    {
        $grado = array_fill_keys(array_keys($nodos), 0); foreach ($ligas as $l) { $grado[$l['s']] += $l['n']; $grado[$l['t']] += $l['n']; }
        $total = count($nodos); $tl = count($ligas);
        uksort($nodos, fn($a, $b) => [!empty($nodos[$b]['yo']), $grado[$b], $a] <=> [!empty($nodos[$a]['yo']), $grado[$a], $b]);
        $nodos = array_slice($nodos, 0, self::MAX_TARJETAS, true);
        $ligas = array_filter($ligas, fn($l) => isset($nodos[$l['s']], $nodos[$l['t']])); uasort($ligas, fn($a, $b) => $b['n'] <=> $a['n']); $ligas = array_slice($ligas, 0, self::MAX_LIGAS, true);
        $toca = []; foreach ($ligas as $l) $toca[$l['s']] = $toca[$l['t']] = 1;
        $nodos = array_filter($nodos, fn($n, $k) => isset($toca[$k]) || !empty($n['yo']), ARRAY_FILTER_USE_BOTH);
        self::niveles($nodos, $ligas);
        $t = fn(string $s) => I18n::t($s); $tn = $tt = []; $r = [];
        foreach ($nodos as $k => $n) { $tn[$n['tipo']] = 1; $r[] = ['id' => (string) $k, 'g' => $grado[$k]] + $n; }
        $ls = []; foreach ($ligas as $l) { arsort($l['tp']); $tp = array_key_first($l['tp']); $tt[$tp] = 1; $ls[] = ['s' => $l['s'], 't' => $l['t'], 'n' => $l['n'], 'tp' => $tp, 'sv' => array_slice(array_keys($l['sv']), 0, 6)] + (isset($l['v']) ? ['v' => 1] : []); }
        $tipos = []; foreach (Dependencias::TIPOS + ['app' => ['Aplicativo', 'var(--sg-1)']] as $k => [$nom, $c]) if (isset($tn[$k])) $tipos[$k] = [$t($nom), $c, self::ICONOS[$k]];
        $tls = []; foreach (self::LIGAS as $k => [$nom, $c]) if (isset($tt[$k])) $tls[$k] = [$t($nom), $c];
        return ['nodos' => $r, 'ligas' => $ls, 'tipos' => $tipos, 'tiposLiga' => $tls, 'porColumna' => self::POR_COLUMNA, 'faltan' => $total - count($r), 'faltanLigas' => $tl - count($ls),
            'txt' => ['crit' => $t('Crítico'), 'warn' => $t('Advertencia'), 'ok' => $t('Sano'), '_' => $t('sin healthcheck'), 'con' => $t('conexiones'), 'consume' => $t('Depende de'), 'loconsumen' => $t('Lo consumen'), 'abrir' => $t($app ? 'Abrir el grupo' : 'Ver su impacto'),
                'vuelta' => $t('de regreso'), 'mas' => $t('Acercar'), 'menos' => $t('Alejar'), 'ajustar' => $t('Ver todo'), 'pantalla' => $t('Pantalla completa'), 'salir' => $t('Salir de pantalla completa (Esc)'), 'cerrar' => $t('Cerrar'), 'mapa' => $t('Vista general'),
                'faltan' => $t('tarjetas y'), 'faltanLigas' => $t('líneas con menos tráfico no se dibujan'), 'vacio' => $t($app ? 'No se ve comunicación entre aplicativos. Captura el aplicativo de los servidores o arma grupos.' : 'Todavía no se ve comunicación. Mide las dependencias para llenarlo.')]];
    }

    /** Nivel de cada tarjeta: el camino más largo desde quien consume. Las ligas que cierran un ciclo se marcan «v» y no cuentan. */
    private static function niveles(array &$nodos, array &$ligas): void
    {
        $sal = $ent = []; foreach ($ligas as $k => $l) { $sal[$l['s']][$k] = $l['t']; $ent[$l['t']][$k] = $l['s']; }
        // empezar por quien más consume y menos lo consumen: así quedan menos líneas de regreso
        $orden = array_keys($nodos); $dif = fn($n) => count($ent[$n] ?? []) - count($sal[$n] ?? []); usort($orden, fn($a, $b) => $dif($a) <=> $dif($b));
        $est = []; $fin = []; $vuelta = [];
        foreach ($orden as $r) {
            if (isset($est[$r])) continue;
            $est[$r] = 1; $pila = [[$r, $sal[$r] ?? []]];
            while ($pila) {
                $i = count($pila) - 1; $n = $pila[$i][0]; $k = array_key_first($pila[$i][1]);
                if ($k === null) { $est[$n] = 2; $fin[] = $n; array_pop($pila); continue; }
                $d = $pila[$i][1][$k]; unset($pila[$i][1][$k]);
                if (($est[$d] ?? 0) === 1) $vuelta[$k] = 1; elseif (!isset($est[$d])) { $est[$d] = 1; $pila[] = [$d, $sal[$d] ?? []]; }
            }
        }
        $niv = array_fill_keys(array_keys($nodos), 0); $topo = array_reverse($fin);
        foreach ($topo as $n) foreach ($sal[$n] ?? [] as $k => $d) if (!isset($vuelta[$k])) $niv[$d] = max($niv[$d], min(self::MAX_NIVEL, $niv[$n] + 1));
        // quien solo consume se pega a lo primero que consume, no a la orilla izquierda
        foreach ($nodos as $n => $_) if (empty($ent[$n]) && !empty($sal[$n])) $niv[$n] = max(0, min(array_map(fn($d) => $niv[$d], $sal[$n])) - 1);
        foreach ($nodos as $n => &$x) $x['col'] = $niv[$n]; unset($x);
        foreach ($vuelta as $k => $_) $ligas[$k]['v'] = 1;
        foreach ($ligas as $k => &$l) if ($niv[$l['s']] >= $niv[$l['t']]) $l['v'] = 1; unset($l);
    }
}
