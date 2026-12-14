<?php
namespace App\Services;

use App\Core\Database as DB;

/**
 * Corre el PowerShell de SOLO LECTURA de un módulo (descubrimiento, salud, accesos…) en servidores Windows, con la misma
 * conexión de la recolección: OpenSSH y, si no hay red, WinRM (Recoleccion::correrLote). Sin sudo y sin dejar archivos.
 * Cada credencial va en su propio lote; la IP es la que ya entró (servidores.ip_acceso).
 */
final class WinModulo
{
    /** ¿Este servidor es Windows? (lo que dice el SO recolectado) */
    public static function es(array $s): bool { return Recoleccion::esWindows($s['so'] ?? ''); }

    /** Para los módulos que ya soportan Windows: quita el motivo «solo Linux» que pone Csd::medibles */
    public static function habilitar(array $s): array
    {
        if (!empty($s['windows']) && str_starts_with((string) $s['motivo'], 'Windows:')) $s['motivo'] = null;
        return $s;
    }

    /**
     * $sel: [id => fila de servidor con ip_acceso, credencial_id, hostname, so, g_id]. Devuelve ['salida' => [id => texto], 'fallos' => [id => motivo]].
     * La salida ya viene sin los códigos de terminal que antepone conhost.
     */
    public static function correr(array $sel, int $cuenta, ?int $credForzada, string $ps1, string $dir, callable $log): array
    {
        $r = ['salida' => [], 'fallos' => []];
        // Una credencial escogida para toda la corrida solo aplica a los Windows si es de Windows (si es de Linux, cada uno usa la suya)
        if ($credForzada && Recoleccion::sistema(DB::one('SELECT sistema FROM credenciales WHERE id = ?', [$credForzada])['sistema'] ?? null) !== 'windows') $credForzada = null;
        $grupos = [];
        foreach ($sel as $id => $s) {
            if (!empty($s['g_id'])) { $r['fallos'][$id] = 'Windows en GCP: todavía no se escanea (solo VMware y equipos por IP).'; continue; }
            if (empty($s['ip_acceso'])) { $r['fallos'][$id] = 'No tiene IP de acceso: recolecta el servidor primero.'; continue; }
            $grupos[$credForzada ?: (int) $s['credencial_id']][$id] = $s;
        }
        @mkdir($dir, 0700, true);
        foreach ($grupos as $credId => $lista) {
            $c = DB::one('SELECT * FROM credenciales WHERE id = ? AND cuenta_id = ?', [$credId, $cuenta]);
            $motivo = !$c ? 'La credencial ya no existe.' : (Recoleccion::sistema($c['sistema'] ?? null) !== 'windows'
                ? "«{$c['nombre']}» es una credencial de Linux: escoge una de Windows." : Recoleccion::incompleta($c));
            if ($motivo) { foreach ($lista as $id => $_) $r['fallos'][$id] = $motivo; continue; }
            $log("Credencial «{$c['nombre']}» ({$c['usuario']}): " . count($lista) . ' Windows…');
            $lote = []; foreach ($lista as $id => $s) $lote[$id] = ['ips' => [$s['ip_acceso']]];
            try { $res = Recoleccion::correrLote($dir, "w$credId", $lote, 0, $c, $log, 's', $ps1); }
            catch (\RuntimeException $e) { foreach ($lista as $id => $_) $r['fallos'][$id] = $e->getMessage(); continue; }
            foreach ($lista as $id => $s) {
                if (isset($res['ok'][$id])) {
                    $r['salida'][$id] = preg_replace('/\e\[[0-9;?]*[A-Za-z]|\e\][^\a\e]*(\a|\e\\\\)/', '', (string) ($res['ok'][$id]['salida'] ?? ''));
                    continue;
                }
                $t = $res['tipo'][$id] ?? 'error';
                $r['fallos'][$id] = ($t === 'red' ? 'Sin conexión (ni OpenSSH ni WinRM): ' : ($t === 'auth' ? 'Credencial rechazada: ' : 'Falló: '))
                    . mb_substr(trim(preg_replace('/\s+/', ' ', (string) ($res['msg'][$id] ?? ''))), 0, 300);
            }
        }
        return $r;
    }
}
