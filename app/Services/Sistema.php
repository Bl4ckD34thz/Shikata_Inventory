<?php
namespace App\Services;

use App\Core\Database as DB;

/**
 * Linux y Windows nunca van juntos: cada sección (inventario, CVE, software, healthcheck, cuentas, postcuántico, cumplimiento,
 * dependencias…) muestra un solo sistema a la vez y el selector de arriba cambia de uno a otro.
 * La elección viaja en ?sistema=linux|windows y se recuerda en la sesión, para que al pasar de una sección a otra no cambie.
 * El sistema de un servidor: manda el SO recolectado; si no hay, lo que dice VMware (igual que el inventario).
 */
final class Sistema
{
    public const NOMBRES = ['linux' => ['Linux', 'tux'], 'windows' => ['Windows', 'windows']];

    /** El sistema que se está viendo (linux por omisión) */
    public static function actual(): string
    {
        $g = $_GET['sistema'] ?? null;
        if ($g === 'linux' || $g === 'windows') {
            if (session_status() === PHP_SESSION_ACTIVE) $_SESSION['sistema'] = $g;
            return $g;
        }
        return ($_SESSION['sistema'] ?? 'linux') === 'windows' ? 'windows' : 'linux';
    }

    /** servidor_id => linux|windows de toda la cuenta */
    public static function mapa(int $cuenta): array
    {
        static $cache = [];
        if (isset($cache[$cuenta])) return $cache[$cuenta];
        $m = [];
        foreach (DB::all('SELECT s.id, s.so, v.os_vmware FROM servidores s LEFT JOIN vm_vmware v ON v.id = s.vm_id WHERE s.cuenta_id = ?', [$cuenta]) as $r)
            $m[(int) $r['id']] = Recoleccion::esWindows($r['so'] ?: $r['os_vmware']) ? 'windows' : 'linux';
        return $cache[$cuenta] = $m;
    }

    /** Sistema de un servidor por id */
    public static function de(int $cuenta, int $sid): string { return self::mapa($cuenta)[$sid] ?? 'linux'; }

    /** Deja solo las filas del sistema ($clave = columna con el id del servidor; si la fila no tiene id, cuenta como Linux) */
    public static function filtrar(array $filas, int $cuenta, ?string $sis = null, string $clave = 'id'): array
    {
        $sis ??= self::actual(); $m = self::mapa($cuenta);
        return array_filter($filas, fn($f) => ($m[(int) ($f[$clave] ?? 0)] ?? 'linux') === $sis);
    }

    /** Para arreglos indexados por servidor_id (los «últimos» de cada módulo) */
    public static function filtrarLlaves(array $porId, int $cuenta, ?string $sis = null): array
    {
        $sis ??= self::actual(); $m = self::mapa($cuenta);
        return array_filter($porId, fn($sid) => ($m[(int) $sid] ?? 'linux') === $sis, ARRAY_FILTER_USE_KEY);
    }

    /** ['linux' => n, 'windows' => n] de una lista de filas */
    public static function conteo(array $filas, int $cuenta, string $clave = 'id'): array
    {
        $m = self::mapa($cuenta); $n = ['linux' => 0, 'windows' => 0];
        foreach ($filas as $f) $n[$m[(int) ($f[$clave] ?? 0)] ?? 'linux']++;
        return $n;
    }

    /** La URL actual con otro sistema (conserva los demás filtros) */
    public static function url(string $sis): string
    {
        $q = $_GET; $q['sistema'] = $sis;
        return strtok($_SERVER['REQUEST_URI'] ?? '/', '?') . '?' . http_build_query($q);
    }
}
