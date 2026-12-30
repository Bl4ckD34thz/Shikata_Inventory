<?php
namespace App\Services;

use App\Core\Database as DB;

/**
 * Qué servidores ya se parcharon y cuáles faltan (/servidores/parches).
 * La fecha es servidores.ultimo_parche: la última tanda real de parches (ansible/recolectar.sh) o el hotfix más reciente en Windows.
 * Lo que se instala desde Parches se refleja al terminar, sin esperar la siguiente recolección.
 */
final class Parchado
{
    /** Instalaciones de Shikata que sí cambiaron paquetes («revisar» también puede ser de una descarga: esa no trae cambios) */
    private const HECHO = "r.accion IN ('parchar','revisar') AND r.estado = 'ok' AND COALESCE(r.cambios, '') NOT IN ('', '[]', 'null')";

    /** Pasa al inventario la fecha de lo parchado desde Shikata, si es más nueva y nadie la fijó a mano. Uno o todos */
    public static function sincronizar(?int $sid = null): int
    {
        $n = 0;
        foreach (DB::all('SELECT r.servidor_id, r.fecha, r.cambios, s.manual FROM parches_registro r JOIN servidores s ON s.id = r.servidor_id AND s.cuenta_id = r.cuenta_id
                          WHERE r.id IN (SELECT MAX(r.id) FROM parches_registro r WHERE ' . self::HECHO . ($sid ? ' AND r.servidor_id = ' . $sid : '') . " GROUP BY r.servidor_id)
                          AND r.fecha > COALESCE(s.ultimo_parche, '')") as $x) {
            if (in_array('ultimo_parche', json_decode((string) $x['manual'], true) ?: [], true)) continue;
            DB::update('servidores', (int) $x['servidor_id'], ['ultimo_parche' => $x['fecha'], 'parche_n' => count(json_decode((string) $x['cambios'], true) ?: []) ?: null]);
            $n++;
        }
        return $n;
    }

    /** Servidores en operación del sistema pedido, con su fecha de parche y lo que Shikata sabe de sus ventanas */
    public static function lista(int $cuenta, string $sis): array
    {
        $ult = fn(string $donde) => array_column(DB::all("SELECT r.* FROM parches_registro r WHERE r.id IN (SELECT MAX(r.id) FROM parches_registro r WHERE r.cuenta_id = ? AND $donde GROUP BY r.servidor_id)", [$cuenta]), null, 'servidor_id');
        $par = $ult(self::HECHO); $nada = $ult("r.accion = 'parchar' AND r.estado = 'nada'"); $rei = $ult("r.accion = 'reiniciar' AND r.estado IN ('ok','diferencias')");
        $abiertas = array_column(DB::all("SELECT p.servidor_id, v.id, v.nombre FROM parches_servidores p JOIN parches_ventanas v ON v.id = p.ventana_id WHERE v.cuenta_id = ? AND v.estado = 'abierta' ORDER BY v.id", [$cuenta]), null, 'servidor_id');
        $ids = array_flip(Sistema::ids($cuenta, $sis)); $r = [];
        foreach (Csd::medibles($cuenta) as $s) {
            $id = (int) $s['id']; if (!isset($ids[$id]) || $s['estado'] !== 'activo') continue;
            $win = Recoleccion::esWindows($s['so']); $f = $s['ultimo_parche'] ? (string) $s['ultimo_parche'] : null; $p = $par[$id] ?? null;
            $porShk = $p && $f && $f === $p['fecha']; $arr = max((string) $s['ultimo_reinicio'], (string) ($rei[$id]['fecha'] ?? ''));
            $r[] = ['id' => $id, 'host' => $s['hostname'] ?: $s['ip_acceso'], 'ip' => $s['ip_acceso'], 'win' => $win, 'so' => (string) $s['so'], 'prod' => (bool) $s['prod'], 'sitio' => (string) $s['sitio_ef'], 'app' => (string) $s['aplicativo'],
                'fecha' => $f, 'dias' => $f ? max(0, (int) round((strtotime('today') - strtotime(substr($f, 0, 10))) / 86400)) : null, 'paquetes' => $s['parche_n'] !== null ? (int) $s['parche_n'] : null,
                'ventana' => $porShk ? ['id' => (int) $p['ventana_id'], 'nombre' => (string) $p['ventana'], 'folio' => (string) $p['folio']] : null,
                // Dato de antes de detectar tandas: es la fecha del último paquete, el que sea
                'aprox' => $f && !$win && $s['parche_n'] === null, 'nada' => $nada[$id]['fecha'] ?? null, 'abierta' => $abiertas[$id] ?? null,
                'reinicio' => $f && $arr !== '' && $arr < $f && !$win && $s['parche_n'] !== null, 'arranque' => $arr ?: null, 'recolectado' => $s['ultima_recoleccion']];
        }
        return $r;
    }

    /** si = parchado desde esa fecha · no = falta · sin = no hay dato */
    public static function grupo(array $x, string $desde): string { return $x['fecha'] === null ? 'sin' : (substr($x['fecha'], 0, 10) >= $desde ? 'si' : 'no'); }
}
