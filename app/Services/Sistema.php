<?php
namespace App\Services;

use App\Core\Database as DB;

/**
 * Qué sistema se está viendo en cada sección (inventario, CVE, software, healthcheck, cuentas, postcuántico, cumplimiento,
 * dependencias…): Linux, Windows o todos juntos. El selector de arriba cambia de uno a otro.
 * La elección viaja en ?sistema=linux|windows|todos y se recuerda en la sesión, para que al pasar de una sección a otra no cambie.
 * El sistema de un servidor: manda el SO recolectado; si no hay, lo que dice VMware (igual que el inventario).
 * Los servidores fuera de operación (ver Operacion) no salen ni cuentan en ninguna opción.
 */
final class Sistema
{
    public const NOMBRES = ['linux' => ['Linux', 'tux'], 'windows' => ['Windows', 'windows'], 'todos' => ['Todos', 'collection']];

    private static array $mapas = [];
    private static array $fuera = [];

    /** Lo que se está viendo: linux (por omisión), windows o todos */
    public static function actual(): string
    {
        $g = $_GET['sistema'] ?? null;
        if (is_string($g) && isset(self::NOMBRES[$g])) {
            if (session_status() === PHP_SESSION_ACTIVE) $_SESSION['sistema'] = $g;
            return $g;
        }
        $s = $_SESSION['sistema'] ?? 'linux';
        return is_string($s) && isset(self::NOMBRES[$s]) ? $s : 'linux';
    }

    /** servidor_id => linux|windows de toda la cuenta (también los que están fuera de operación) */
    public static function mapa(int $cuenta): array
    {
        if (!isset(self::$mapas[$cuenta])) {
            $m = []; $f = [];
            foreach (DB::all('SELECT s.id, s.so, s.estado, v.os_vmware FROM servidores s LEFT JOIN vm_vmware v ON v.id = COALESCE(s.vm_id, s.vm_previa) WHERE s.cuenta_id = ?', [$cuenta]) as $r) {
                $m[(int) $r['id']] = Recoleccion::esWindows($r['so'] ?: $r['os_vmware']) ? 'windows' : 'linux';
                if (Operacion::esFuera($r['estado'])) $f[(int) $r['id']] = true;
            }
            self::$mapas[$cuenta] = $m; self::$fuera[$cuenta] = $f;
        }
        return self::$mapas[$cuenta];
    }

    /** servidor_id => true de los que están fuera de operación */
    public static function fuera(int $cuenta): array { self::mapa($cuenta); return self::$fuera[$cuenta]; }

    /** Ids en operación del sistema pedido (el actual si no se dice) */
    public static function ids(int $cuenta, ?string $sis = null): array
    {
        $sis ??= self::actual();
        return array_keys(array_filter(array_diff_key(self::mapa($cuenta), self::fuera($cuenta)), fn($x) => $sis === 'todos' || $x === $sis));
    }

    /** Sistema de un servidor por id */
    public static function de(int $cuenta, int $sid): string { return self::mapa($cuenta)[$sid] ?? 'linux'; }

    private static function toca(int $cuenta, int $sid, string $sis): bool
    {
        return !isset(self::fuera($cuenta)[$sid]) && ($sis === 'todos' || (self::mapa($cuenta)[$sid] ?? 'linux') === $sis);
    }

    /** Deja solo las filas del sistema ($clave = columna con el id del servidor; si la fila no tiene id, cuenta como Linux) */
    public static function filtrar(array $filas, int $cuenta, ?string $sis = null, string $clave = 'id'): array
    {
        $sis ??= self::actual();
        return array_filter($filas, fn($f) => self::toca($cuenta, (int) ($f[$clave] ?? 0), $sis));
    }

    /** Para arreglos indexados por servidor_id (los «últimos» de cada módulo) */
    public static function filtrarLlaves(array $porId, int $cuenta, ?string $sis = null): array
    {
        $sis ??= self::actual();
        return array_filter($porId, fn($sid) => self::toca($cuenta, (int) $sid, $sis), ARRAY_FILTER_USE_KEY);
    }

    /** ['linux' => n, 'windows' => n, 'todos' => n] de una lista de filas */
    public static function conteo(array $filas, int $cuenta, string $clave = 'id'): array
    {
        $m = self::mapa($cuenta); $n = ['linux' => 0, 'windows' => 0];
        foreach ($filas as $f) { $id = (int) ($f[$clave] ?? 0); if (!isset(self::$fuera[$cuenta][$id])) $n[$m[$id] ?? 'linux']++; }
        return $n + ['todos' => $n['linux'] + $n['windows']];
    }

    /** La URL actual con otro sistema (conserva los demás filtros) */
    public static function url(string $sis): string
    {
        $q = $_GET; $q['sistema'] = $sis;
        return strtok($_SERVER['REQUEST_URI'] ?? '/', '?') . '?' . http_build_query($q);
    }
}
