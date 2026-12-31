<?php
namespace App\Services;

use App\Core\{I18n, Permisos};

/**
 * Centro de mando: la comunicación resumida en una sola imagen. A la izquierda quién consume (por función), en el núcleo un punto por
 * servidor con el color de su salud, a la derecha de quién se depende (dentro y fuera del inventario) y abajo los números clave.
 * Lo usan Dependencias (toda la cuenta) y el Panorama de un grupo. Solo resume flujos ya leídos.
 */
class Mando
{
    /**
     * $ent = flujos que entran, $sal = los que salen (en la cuenta completa son los mismos); $nucleo = ids de servidor del centro;
     * $txt = [etiqueta de la izquierda, etiqueta de la derecha]; $franja = celdas de abajo.
     */
    public static function datos(int $cuenta, array $ent, array $sal, array $nucleo, array $txt, array $franja): array
    {
        $t = fn(string $s) => I18n::t($s); $fn = Dependencias::funciones($cuenta, $ent === $sal ? $ent : [...$ent, ...$sal]);
        $orig = $dest = $serv = [];
        foreach ($ent as $x) $orig[$fn[$x['o']]][$x['o']] = 1;
        foreach ($sal as $x) {
            $dentro = str_starts_with($x['d'], 's'); $k = $dentro ? $fn[$x['d']] : Dependencias::servicioCorto($x['servicio']);
            $dest[$dentro ? 'in' : 'ext'][$x['d']] = 1; $serv[$dentro ? 'in' : 'ext'][$k][$x['d']] = 1;
        }
        $orden = function (array $m, int $n, callable $nom) use ($t) {   // las $n más grandes; lo demás, junto
            uasort($m, fn($a, $b) => count($b) <=> count($a)); $r = [];
            foreach (array_slice($m, 0, count($m) > $n ? $n - 1 : $n, true) as $k => $v) $r[] = ['l' => $nom($k), 'n' => count($v), 'f' => (string) $k];
            if (count($m) > $n) { $o = []; foreach (array_slice($m, $n - 1, null, true) as $v) $o += $v; $r[] = ['l' => $t('Otros'), 'n' => count($o), 'f' => 'otro']; }
            return $r;
        };
        $tipo = fn($k) => $t(Dependencias::TIPOS[$k][0]);
        $ramas = [];
        foreach (['in' => ['En el inventario', 'hdd-stack'], 'ext' => ['Fuera del inventario', 'globe2']] as $k => [$l, $ico])
            $ramas[] = ['l' => $t($l), 'ico' => $ico, 'n' => count($dest[$k] ?? []), 'hijos' => $orden($serv[$k] ?? [], 4, $k === 'in' ? $tipo : fn($s) => (string) $s)];
        $veSalud = Permisos::puedeEn('salud', Permisos::VER); $base = Mapa::servidoresBase($cuenta); $srv = [];
        foreach ($nucleo as $id) if (isset($base[$id])) $srv[] = ['l' => $base[$id]['hostname'], 'e' => !$veSalud ? '_' : (['CRIT' => 'crit', 'WARN' => 'warn', 'OK' => 'ok'][$base[$id]['sal'] ?? ''] ?? '_'), 'h' => '/dependencias/servidor?id=' . $id];
        $peso = ['crit' => 0, 'warn' => 1, 'ok' => 2, '_' => 3]; usort($srv, fn($a, $b) => [$peso[$a['e']], $a['l']] <=> [$peso[$b['e']], $b['l']]);
        $cuantos = array_count_values(array_column($srv, 'e')); $n = count($srv);
        return ['entran' => $orden($orig, 5, $tipo), 'nEnt' => array_sum(array_map('count', $orig)), 'txtEnt' => $t($txt[0]), 'nSal' => count($dest['in'] ?? []) + count($dest['ext'] ?? []), 'txtSal' => $t($txt[1]),
            'nucleo' => $n <= 600 ? $srv : [], 'total' => $n, 'cuantos' => $cuantos, 'ramas' => $ramas, 'franja' => $franja,
            'txt' => ['srv' => $t('servidores'), 'crit' => $t('críticos'), 'warn' => $t('con advertencias'), 'ok' => $t('sanos'), '_' => $t('sin healthcheck'), 'cada' => $t('cada punto son varios servidores'),
                      'titulo' => $t('Centro de mando'), 'vacio' => $t('Todavía no se ve comunicación. Mide las dependencias para llenarlo.')]];
    }

    /** Flujos descubiertos por día, 30 días */
    public static function nuevos(array $fl): array
    {
        $r = array_fill(0, 30, 0); $hoy = strtotime('today');
        foreach ($fl as $x) { $d = (int) floor(($hoy - strtotime(substr($x['primera'], 0, 10))) / 86400); if ($d >= 0 && $d < 30) $r[29 - $d]++; }
        return $r;
    }
}
