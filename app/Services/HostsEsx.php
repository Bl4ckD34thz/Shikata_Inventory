<?php
namespace App\Services;

use App\Core\Database as DB;

/**
 * Hosts ESXi y sus reinicios. Con cada barrido de VMware se guarda el arranque (runtime.bootTime) de cada host;
 * si cambia, el host se reinició. Los eventos del host y los de vSphere HA de su cluster dicen por qué
 * (PSOD, reinicio ordenado, se perdió sin aviso) y qué VMs reinició HA en otros hosts. Solo lectura del vCenter.
 */
class HostsEsx
{
    public const CAUSAS = [
        'psod'      => ['Caída del host (PSOD / crash)', 'exclamation-octagon-fill', 'danger'],
        'sin_aviso' => ['Se perdió sin aviso', 'wifi-off', 'danger'],
        'ordenado'  => ['Reinicio ordenado', 'arrow-repeat', 'primary'],
        'sin_dato'  => ['Sin eventos que lo expliquen', 'question-circle', 'secondary'],
    ];
    private const DIAS_PRIMERA = 7;   // la primera vez se registran los arranques de los últimos 7 días

    /** Desde cuándo pedir eventos de arranque al script: el último barrido bueno (con traslape) o 7 días la primera vez */
    public static function desde(int $vcId): string
    {
        $u = DB::val('SELECT MAX(visto_en) FROM hosts_esx WHERE vcenter_id = ?', [$vcId]);
        $t = $u ? strtotime($u) - 900 : time() - self::DIAS_PRIMERA * 86400;
        return gmdate('Y-m-d\TH:i:s\Z', max($t, time() - self::DIAS_PRIMERA * 86400));
    }

    private static function local(?string $iso): ?string
    {
        $t = $iso ? strtotime($iso) : false;
        return $t ? date('Y-m-d H:i:s', $t) : null;
    }

    /**
     * Guarda los hosts del barrido y devuelve los cambios a anotar en cambios_vmware
     * (host_reinicio, host_desconectado). Se llama dentro de la transacción del barrido.
     */
    public static function guardar(array $vc, array $hosts, ?int $corrida, string $ahora): array
    {
        $cuenta = (int) $vc['cuenta_id']; $vcId = (int) $vc['id'];
        $primera = !DB::val('SELECT 1 FROM hosts_esx WHERE vcenter_id = ? LIMIT 1', [$vcId]);
        $cambios = []; $vistos = [];
        $anota = function (string $host, string $tipo, $antes, $despues) use (&$cambios, $cuenta, $vcId, $corrida, $ahora) {
            $cambios[] = ['cuenta_id' => $cuenta, 'vcenter_id' => $vcId, 'corrida_id' => $corrida, 'vm_id' => null, 'vm_nombre' => $host,
                          'tipo' => $tipo, 'antes' => $antes, 'despues' => $despues, 'fecha' => $ahora, 'usuario_vc' => null];
        };
        foreach ($hosts as $h) {
            $boot = self::local($h['boot'] ?? null);
            $a = DB::one('SELECT * FROM hosts_esx WHERE vcenter_id = ? AND moref = ?', [$vcId, $h['moref']]);
            // Un host que no contesta no reporta (o reporta viejo) su arranque: se conserva el último conocido
            $d = ['nombre' => $h['nombre'], 'cluster' => $h['cluster'], 'conexion' => $h['conexion'], 'power' => $h['power'],
                  'mantenimiento' => (int) $h['mantenimiento'], 'estado' => $h['estado'], 'fabricante' => $h['fabricante'], 'modelo' => $h['modelo'],
                  'version' => $h['version'], 'visto_en' => $ahora, 'desaparecido_en' => null,
                  'arranque' => $h['conexion'] === 'connected' && $boot ? $boot : ($a['arranque'] ?? $boot)];
            if ($a) { $id = (int) $a['id']; DB::update('hosts_esx', $id, $d); }
            else $id = DB::insert('hosts_esx', $d + ['cuenta_id' => $cuenta, 'vcenter_id' => $vcId, 'moref' => $h['moref']]);
            $vistos[$id] = true;
            $nom = (string) $h['nombre'];

            // Dejó de contestar al vCenter (el arranque nuevo se verá cuando regrese)
            if ($a && $a['conexion'] === 'connected' && in_array($h['conexion'], ['notResponding', 'disconnected'], true))
                $anota($nom, 'host_desconectado', 'connected', $h['conexion'] . ($h['cluster'] ? " · {$h['cluster']}" : ''));

            $nuevo = $h['conexion'] === 'connected' && $boot && (
                ($a && $a['arranque'] && strtotime($boot) - strtotime($a['arranque']) > 120)
                || ($primera && strtotime($boot) >= time() - self::DIAS_PRIMERA * 86400));
            if (!$nuevo) continue;
            $r = self::explicar($h, $boot);
            DB::run('INSERT OR IGNORE INTO reinicios_esx (cuenta_id, vcenter_id, host_id, host_nombre, cluster, arranque_antes, arranque, caida_en, causa, usuario, vms_ha, vms_ha_lista, eventos, corrida_id, detectado_en)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [$cuenta, $vcId, $id, $nom, $h['cluster'], $a['arranque'] ?? null, $boot, $r['caida'], $r['causa'], $r['usuario'],
                     count($r['ha']), json_encode($r['ha'], JSON_UNESCAPED_UNICODE), json_encode($r['eventos'], JSON_UNESCAPED_UNICODE), $corrida, $ahora]);
            // La primera vez solo se llena el historial: no se avisa de lo que ya pasó
            if (!$primera) $anota($nom, 'host_reinicio', $a['arranque'] ? 'arranque ' . date('d/m/Y H:i', strtotime($a['arranque'])) : null, self::resumen($boot, $r));
        }
        foreach (DB::all('SELECT id FROM hosts_esx WHERE vcenter_id = ? AND desaparecido_en IS NULL', [$vcId]) as $x)
            if (!isset($vistos[$x['id']])) DB::update('hosts_esx', (int) $x['id'], ['desaparecido_en' => $ahora]);
        return $cambios;
    }

    /** Texto corto del reinicio: «arrancó 19/12 05:04 · Caída del host (PSOD) · fuera 3 min · HA reinició 20 VMs» */
    public static function resumen(string $boot, array $r): string
    {
        $t = 'arrancó ' . date('d/m/Y H:i', strtotime($boot)) . ' · ' . self::CAUSAS[$r['causa']][0];
        if ($r['caida']) $t .= ' · fuera ' . max(1, (int) round((strtotime($boot) - strtotime($r['caida'])) / 60)) . ' min';
        if ($r['usuario']) $t .= ' · por ' . $r['usuario'];
        if ($r['ha']) $t .= ' · HA reinició ' . count($r['ha']) . ' VM' . (count($r['ha']) > 1 ? 's' : '');
        return $t;
    }

    /** Por qué arrancó: crash/PSOD, reinicio pedido por alguien, o se perdió sin aviso. Y qué VMs reinició HA. */
    public static function explicar(array $h, string $boot): array
    {
        $b = strtotime($boot);
        $ev = array_map(fn($e) => $e + ['t' => strtotime((string) $e['fecha']) ?: 0], $h['eventos_host'] ?? []);
        usort($ev, fn($x, $y) => $x['t'] <=> $y['t']);
        $crash = $orden = $perdido = null; $usuario = null;
        foreach ($ev as $e) {
            $m = $e['mensaje'] . ' ' . $e['tipo'];
            if (preg_match('/crash|zdump|core ?dump has been found|PSOD|purple/i', $m) && $e['t'] >= $b - 600 && !preg_match('/coredump target has been configured/i', $m)) $crash ??= $e;
            if ($e['t'] <= $b + 60) {
                if (preg_match('/HostShutdownEvent|stop\.(reboot|shutdown)|is (rebooting|shutting down)|shut ?down|reboot/i', $m) && !preg_match('/crash/i', $m)) { $orden = $e; $usuario = $e['usuario'] ?: $usuario; }
                if (preg_match('/HostConnectionLostEvent|not responding|HostDisconnectedEvent/i', $m)) $perdido = $e;
            }
        }
        $causa = $crash ? 'psod' : ($orden ? 'ordenado' : ($perdido ? 'sin_aviso' : 'sin_dato'));
        $c0 = $orden ?? $perdido;
        $caida = $c0 ? date('Y-m-d H:i:s', $c0['t']) : null;
        $ha = [];
        foreach ($h['eventos_ha'] ?? [] as $e) {
            $t = strtotime((string) $e['fecha']) ?: 0;
            if ($t < ($c0['t'] ?? $b - 3 * 3600) - 300) continue;
            if (preg_match('/vSphere HA restarted virtual machine (\S+)/i', $e['mensaje'], $x)) $ha[$e['vm'] ?: $x[1]] = true;
        }
        // Se guardan los eventos que explican el reinicio (sin alarmas de uso ni el ruido de firewall)
        $guardar = array_values(array_map(fn($e) => ['fecha' => date('Y-m-d H:i:s', $e['t']), 'tipo' => $e['tipo'], 'usuario' => $e['usuario'], 'mensaje' => $e['mensaje']],
            array_filter($ev, fn($e) => preg_match('/crash|dump has been found|not responding|disconnected|has booted|reboot|shut ?down|maintenance mode|vSphere HA (detected|initiated|completed)|isolat|Hardware Sensor|Secure Boot|power/i', $e['mensaje'] . ' ' . $e['tipo'])
                                        && !preg_match('/usage|Firewall configuration|coredump target has been configured|File system \[|triggered an action|SNMP trap|changed from Gray/i', $e['mensaje']))));
        $haEv = array_map(fn($e) => ['fecha' => self::local($e['fecha']), 'tipo' => 'HA', 'usuario' => null, 'mensaje' => $e['mensaje']],
            array_filter($h['eventos_ha'] ?? [], fn($e) => preg_match('/initiated a failover|completed a virtual machine failover|detected a possible host failure|isolat|failed to restart|could not/i', $e['mensaje'])));
        $todos = []; $visto = [];
        foreach (array_merge($guardar, $haEv) as $e) { $k = substr((string) $e['fecha'], 0, 16) . '|' . $e['mensaje']; if (!isset($visto[$k])) { $visto[$k] = true; $todos[] = $e; } }
        usort($todos, fn($x, $y) => strcmp((string) $x['fecha'], (string) $y['fecha']));
        if (!empty($h['eventos_error'])) $todos[] = ['fecha' => null, 'tipo' => 'error', 'usuario' => null, 'mensaje' => 'No se pudieron leer los eventos: ' . $h['eventos_error']];
        return ['causa' => $causa, 'caida' => $caida, 'usuario' => $causa === 'ordenado' ? $usuario : null, 'ha' => array_keys($ha), 'eventos' => array_slice($todos, 0, 200)];
    }

    /** Hosts por nombre: arranque, estado y su último reinicio registrado (para el mapa y la lista) */
    public static function porNombre(int $cuenta): array
    {
        $r = [];
        foreach (DB::all('SELECT h.*, (SELECT causa FROM reinicios_esx x WHERE x.host_id = h.id ORDER BY x.arranque DESC LIMIT 1) ult_causa
                          FROM hosts_esx h WHERE h.cuenta_id = ? AND h.desaparecido_en IS NULL', [$cuenta]) as $h) $r[(string) $h['nombre']] = $h;
        return $r;
    }

    /**
     * Para el tablero: hosts por cluster (con su tramo de arranque), reinicios por semana y causa (12 semanas),
     * reinicios y VMs de HA en 30 días (con serie semanal) y días desde la última caída no planeada.
     */
    public static function tablero(int $c): array
    {
        $hosts = DB::all('SELECT h.id, h.nombre, h.cluster, h.arranque, h.conexion, h.mantenimiento, h.estado, vc.nombre vcenter,
                                 (SELECT causa FROM reinicios_esx x WHERE x.host_id = h.id ORDER BY x.arranque DESC LIMIT 1) ult_causa
                          FROM hosts_esx h LEFT JOIN vcenters vc ON vc.id = h.vcenter_id WHERE h.cuenta_id = ? AND h.desaparecido_en IS NULL ORDER BY vc.nombre, h.cluster, h.nombre', [$c]);
        $grupos = [];
        foreach ($hosts as $h) {
            $t = $h['conexion'] !== 'connected' ? 'caido' : self::tramo($h['arranque']);
            $grupos[trim(($h['vcenter'] ?? '') . ' · ' . ($h['cluster'] ?: 'sin cluster'), ' ·')][] = [
                'n' => strtok((string) $h['nombre'], '.'), 't' => $t, 'arranque' => $h['arranque'], 'conexion' => $h['conexion'], 'mant' => (int) $h['mantenimiento'],
                'causa' => $t === '24h' || $t === '7d' ? ($h['ult_causa'] ? self::CAUSAS[$h['ult_causa']][0] : null) : null];
        }
        $semanas = []; for ($i = 11; $i >= 0; $i--) $semanas[date('o-\\WW', strtotime("-$i week"))] = date('d/m', strtotime('monday this week', strtotime("-$i week")));
        $val = array_fill_keys(array_keys(self::CAUSAS), array_fill_keys(array_keys($semanas), 0)); $ha = array_fill_keys(array_keys($semanas), 0);
        foreach (DB::all("SELECT arranque, causa, vms_ha FROM reinicios_esx WHERE cuenta_id = ? AND arranque >= date('now','localtime','-84 days')", [$c]) as $r) {
            $w = date('o-\\WW', strtotime($r['arranque'])); if (!isset($semanas[$w])) continue;
            $val[$r['causa']][$w] = ($val[$r['causa']][$w] ?? 0) + 1; $ha[$w] += (int) $r['vms_ha'];
        }
        $color = ['psod' => 'var(--sg-crit)', 'sin_aviso' => 'var(--sg-serio)', 'ordenado' => 'var(--sg-1)', 'sin_dato' => 'var(--sg-neutro)'];
        $r30 = DB::one("SELECT COUNT(*) n, COALESCE(SUM(vms_ha),0) ha, SUM(causa IN ('psod','sin_aviso')) malas FROM reinicios_esx WHERE cuenta_id = ? AND arranque >= datetime('now','localtime','-30 days')", [$c]);
        $ultMala = DB::val("SELECT MAX(arranque) FROM reinicios_esx WHERE cuenta_id = ? AND causa IN ('psod','sin_aviso')", [$c]);
        $desde = DB::val('SELECT MIN(visto_en) FROM hosts_esx WHERE cuenta_id = ?', [$c]);
        $semVals = fn(array $v) => array_values($v);
        return ['total' => count($hosts), 'conectados' => count(array_filter($hosts, fn($h) => $h['conexion'] === 'connected')),
            'mantenimiento' => count(array_filter($hosts, fn($h) => (int) $h['mantenimiento'])), 'grupos' => $grupos,
            'semanas' => ['x' => array_values($semanas), 'series' => array_values(array_map(fn($k) => ['nombre' => self::CAUSAS[$k][0], 'color' => $color[$k], 'vals' => array_values($val[$k])], array_keys(self::CAUSAS)))],
            'r30' => (int) $r30['n'], 'ha30' => (int) $r30['ha'], 'malas30' => (int) $r30['malas'],
            'serieReb' => $semVals(array_map(fn(...$x) => array_sum($x), ...array_values(array_map('array_values', $val)))), 'serieHa' => $semVals($ha),
            'ult_mala' => $ultMala, 'dias_sin_caida' => $ultMala ? intdiv(time() - strtotime($ultMala), 86400) : ($desde ? intdiv(time() - strtotime($desde), 86400) : null)];
    }

    /** Tramo de antigüedad de un arranque para colorear: 24h | 7d | ok | _ */
    public static function tramo(?string $arranque): string
    {
        if (!$arranque || !($t = strtotime($arranque))) return '_';
        $d = time() - $t;
        return $d < 86400 ? '24h' : ($d < 7 * 86400 ? '7d' : 'ok');
    }
}
