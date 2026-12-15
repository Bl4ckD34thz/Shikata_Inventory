<?php
namespace App\Services;

use App\Core\Database as DB;

/**
 * Avance en el tiempo: cómo iba la flota al cierre de cada semana y de cada mes, en Cumplimiento y en Cuentas y sudo (SFIT).
 * En cada corte cuenta la última medición válida que tenía cada servidor hasta ese día. Solo los que hoy están en operación,
 * para que una baja no se lea como avance ni como retroceso.
 */
final class Avance
{
    private const SEMANAS = 16;
    private const MESES = 12;

    /** Cortes: [['k' => etiqueta, 'fin' => 'Y-m-d 23:59:59'], …] del más viejo al actual */
    private static function cortes(string $tipo, string $primera): array
    {
        $r = [];
        $n = $tipo === 'mes' ? self::MESES : self::SEMANAS;
        $base = new \DateTimeImmutable($tipo === 'mes' ? 'first day of this month 00:00' : 'monday this week 00:00');
        for ($i = $n - 1; $i >= 0; $i--) {
            $ini = $base->modify("-$i " . ($tipo === 'mes' ? 'month' : 'week'));
            $fin = $ini->modify($tipo === 'mes' ? 'last day of this month' : '+6 days')->format('Y-m-d') . ' 23:59:59';
            if ($fin < $primera) continue;                                  // antes de la primera medición no hay nada que contar
            $r[] = ['k' => $tipo === 'mes' ? $ini->format('m/Y') : $ini->format('d/m'), 'fin' => $fin];
        }
        return $r;
    }

    /**
     * @param array $med [[servidor_id, fecha, clase, valor|null], …] en orden de fecha
     * @param array $flota servidor_id => true (los que deberían estar medidos)
     */
    private static function serie(array $med, array $flota, array $clases): array
    {
        $out = [];
        foreach (['semana', 'mes'] as $tipo) {
            $cortes = $med ? self::cortes($tipo, substr((string) $med[0][1], 0, 10)) : [];
            $ult = []; $i = 0; $vals = array_fill_keys([...array_keys($clases), 'sin'], []); $prom = [];
            foreach ($cortes as $c) {
                for (; $i < count($med) && $med[$i][1] <= $c['fin']; $i++) $ult[$med[$i][0]] = [$med[$i][2], $med[$i][3]];
                $n = array_count_values(array_column($ult, 0));
                foreach ($clases as $k => $_) $vals[$k][] = $n[$k] ?? 0;
                $vals['sin'][] = count(array_diff_key($flota, $ult));
                $v = array_filter(array_column($ult, 1), fn($x) => $x !== null);
                $prom[] = $v ? round(array_sum($v) / count($v), 1) : null;
            }
            $out[$tipo] = ['x' => array_column($cortes, 'k'), 'vals' => $vals, 'prom' => $prom];
        }
        return $out;
    }

    /** Servidores en operación del sistema que se pueden medir con el estándar */
    private static function flota(int $cuenta, array $est): array
    {
        Csd::usar($est); $r = [];
        foreach (Csd::medibles($cuenta) as $s) if (!$s['motivo']) $r[(int) $s['id']] = true;
        return $r;
    }

    /** Cumplimiento: ≥ 90, 75–90, < 75 y sin medir. «Todos» junta el estándar de Linux con el de Windows */
    public static function cumplimiento(int $cuenta, string $sis, ?array $estandar = null): array
    {
        $act = Estandar::actual($cuenta);
        $ests = $estandar ? [$estandar] : array_values(array_filter([
            $sis !== 'windows' ? ($act['motor'] !== 'windows' ? $act : Estandar::defecto($cuenta)) : null,
            $sis !== 'linux' ? DB::one("SELECT * FROM estandares WHERE clave = 'cis-win-l1'") : null]));
        $flota = []; $med = [];
        foreach ($ests as $e) {
            $f = self::flota($cuenta, $e); $flota += $f;
            foreach (DB::all("SELECT servidor_id, fecha, pct FROM csd_mediciones WHERE cuenta_id = ? AND estandar_id = ? AND estado = 'ok' AND pct IS NOT NULL", [$cuenta, $e['id']]) as $m)
                if (isset($f[(int) $m['servidor_id']])) $med[] = [(int) $m['servidor_id'], (string) $m['fecha'], $m['pct'] >= 90 ? 'alto' : ($m['pct'] >= 75 ? 'medio' : 'bajo'), (float) $m['pct']];
        }
        Csd::usar($estandar ?? $act);
        usort($med, fn($a, $b) => strcmp($a[1], $b[1]));
        $clases = ['alto' => ['≥ 90 %', 'var(--sg-ok)'], 'medio' => ['75–90 %', 'var(--sg-warn)'], 'bajo' => ['< 75 %', 'var(--sg-crit)']];
        return self::armar(self::serie($med, $flota, $clases), $clases, 'Sin medir', 'alto', implode(' + ', array_column($ests, 'nombre')), 'llegan a 90 %');
    }

    /** Cuentas y sudo: veredicto de SFIT en Linux; en Windows (sin sudo) por el peor hallazgo de sus cuentas */
    public static function accesos(int $cuenta, string $sis): array
    {
        $win = $sis === 'windows';
        $act = Estandar::actual($cuenta);
        // Quién debería estar revisado: en operación, del sistema y que el módulo alcanza
        $flota = [];
        Csd::usar(DB::one('SELECT * FROM estandares WHERE clave = ?', [$win ? 'cis-win-l1' : 'cis-l1']));
        foreach (Csd::medibles($cuenta) as $s) if ((!$s['motivo'] || preg_match('/^RHEL \d+/', $s['motivo'])) && (bool) $s['windows'] === $win) $flota[(int) $s['id']] = true;
        Csd::usar($act);
        $en = array_fill_keys(Sistema::ids($cuenta, $win ? 'windows' : 'linux'), true); $med = [];
        foreach (DB::all("SELECT servidor_id, fecha, sfit_estado, criticos, altos, revisar FROM acc_escaneos WHERE cuenta_id = ? AND estado = 'ok' ORDER BY fecha, id", [$cuenta]) as $m) {
            $id = (int) $m['servidor_id']; if (!isset($en[$id])) continue;
            $k = $win ? ($m['criticos'] ? 'crit' : ($m['altos'] ? 'alto' : ($m['revisar'] ? 'rev' : 'ok'))) : (string) $m['sfit_estado'];
            if (!$win && !in_array($k, ['cumple', 'warnings', 'no_cumple'], true)) continue;   // SFIT no corrió: vale la revisión anterior
            $med[] = [$id, (string) $m['fecha'], $k, null];
        }
        $clases = $win ? ['ok' => ['Sin hallazgos', 'var(--sg-ok)'], 'rev' => ['Por revisar', 'var(--sg-warn)'], 'alto' => ['Alto', 'var(--sg-serio)'], 'crit' => ['Crítico', 'var(--sg-crit)']]
            : ['cumple' => ['Cumple', 'var(--sg-ok)'], 'warnings' => ['Cumple con avisos', 'var(--sg-warn)'], 'no_cumple' => ['No cumple', 'var(--sg-crit)']];
        return self::armar(self::serie($med, $flota, $clases), $clases, 'Sin revisar', $win ? 'ok' : 'cumple', $win ? 'Hallazgos de cuentas en Windows' : 'SFIT, solo Linux', $win ? 'sin hallazgos' : 'cumplen');
    }

    /** Deja la serie lista para la gráfica de columnas, con el titular (cuántos cumplen hoy y cuánto cambió) */
    private static function armar(array $s, array $clases, string $sin, string $meta, string $nota, string $verbo): array
    {
        $r = ['nota' => $nota, 'verbo' => $verbo];
        foreach ($s as $tipo => $d) {
            $series = [];
            foreach ($clases as $k => [$t, $col]) $series[] = ['nombre' => $t, 'vals' => $d['vals'][$k], 'color' => $col];
            $series[] = ['nombre' => $sin, 'vals' => $d['vals']['sin'], 'color' => 'var(--sg-neutro)'];
            $v = $d['vals'][$meta]; $n = count($v); $tot = $n ? array_sum(array_map(fn($x) => $x['vals'][$n - 1], $series)) : 0;
            $r[$tipo] = ['x' => $d['x'], 'series' => $series, 'hoy' => $n ? $v[$n - 1] : 0, 'total' => $tot,
                'delta' => $n > 1 ? $v[$n - 1] - $v[$n - 2] : null, 'desde' => $n > 1 ? $v[$n - 1] - $v[0] : null,
                'prom' => $n ? $d['prom'][$n - 1] : null, 'prom0' => $n > 1 ? $d['prom'][0] : null];
        }
        return $r;
    }
}
