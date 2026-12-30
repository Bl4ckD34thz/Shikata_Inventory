<?php
namespace App\Services;

use App\Core\{Auth, Config, Database as DB};

/**
 * Servidores fuera de operación. Después de cada barrido (VMware o GCP) que sí terminó bien:
 *  - la máquina se apagó o se suspendió                        → «apagado»
 *  - apagada y renombrada como baja, o apagada más de DIAS_BAJA → «en baja» (por dar de baja)
 *  - la máquina ya no existe                                    → «en baja»
 *  - la vuelven a prender                                       → regresa sola a «activo» y queda marcada para volver a medir
 * Fuera de operación = no se escanea y no cuenta en tableros, módulos ni reportes; sus resultados no se borran.
 * La baja definitiva («baja») siempre la confirma una persona, con su número de cambio.
 *
 * Solo se tocan los estados que puso Shikata (estado_auto = 1) o los «activo»: lo que alguien escogió a mano se respeta.
 * Candado: si de un solo barrido saldrían demasiados servidores (más de TOPE_MIN y de TOPE_PCT %), no cambia ninguno y avisa:
 * casi siempre es un permiso que se perdió o un barrido incompleto, no un apagón.
 */
final class Operacion
{
    public const FUERA = ['apagado', 'en baja', 'baja'];
    /** estado => [texto, color, ícono] */
    public const ESTADOS = ['apagado' => ['Apagado', 'secondary', 'power'], 'en baja' => ['Por dar de baja', 'warning', 'hourglass-split'], 'baja' => ['Baja definitiva', 'dark', 'archive']];
    public const DIAS_BAJA = 15;
    private const TOPE_MIN = 20;
    private const TOPE_PCT = 10;
    /** Nombre de la máquina que indica que ya la van a retirar. Se puede cambiar en config («patron_baja») */
    private const PATRON_BAJA = '(^|[_\-. ])(TBD|BAJA|DECOM\w*|RETIR\w*|DELETE|BORRAR|ELIMINAR|OLD)([_\-. ]|$)';

    /** Condición SQL de «en operación» para una columna de estado */
    public static function sqlEnOperacion(string $col = 'estado'): string
    {
        return "COALESCE($col, 'activo') NOT IN ('" . implode("','", self::FUERA) . "')";
    }

    public static function esFuera(?string $estado): bool { return in_array((string) $estado, self::FUERA, true); }

    /** ¿El nombre de la máquina dice que ya es una baja? */
    public static function nombreDeBaja(string $nombre): bool
    {
        $p = (string) (Config::get('patron_baja') ?: self::PATRON_BAJA);
        return $nombre !== '' && @preg_match('~' . str_replace('~', '\~', $p) . '~i', $nombre) === 1;
    }

    /**
     * Pone al día el estado de los servidores ligados a un origen que se acaba de barrer bien.
     * @param string $origen 'vmware' | 'gcp'
     * @param int $id vCenter o conexión de GCP
     * @param bool $existencia si se puede confiar en «ya no existe» (todos los orígenes se barrieron bien: la máquina no está en otro lado)
     */
    public static function sincronizar(int $cuenta, string $origen, int $id, bool $existencia, callable $log, ?int $corrida = null, bool $forzar = false): array
    {
        $tabla = $origen === 'gcp' ? 'gcp_conexiones' : 'vcenters';
        $o = DB::one("SELECT * FROM $tabla WHERE id = ? AND cuenta_id = ?", [$id, $cuenta]);
        if (!$o || $o['ultimo_estado'] !== 'ok') return ['salen' => 0, 'regresan' => 0, 'retenidos' => 0];
        $ctx = Ambientes::contexto($cuenta);
        $salen = []; $regresan = []; $total = 0;
        foreach ($origen === 'gcp' ? self::filasGcp($cuenta, $id) : self::filasVmware($cuenta, $id) as $s) {
            $act = (string) ($s['estado'] ?: 'activo'); $auto = (int) $s['estado_auto'] === 1;
            if ($act !== 'activo' && !$auto) continue;                       // lo puso una persona
            if (!self::esFuera($act)) $total++;
            [$nuevo, $motivo, $desde, $por] = self::deseado($s, $existencia, $act);
            if ($nuevo === null || ($nuevo === $act && $motivo === (string) $s['estado_motivo'])) continue;
            if ($nuevo === 'activo' && $act === 'activo') continue;
            $s['sitio_ef'] = Plataforma::sitio($s['datacenter'] ?? null, $s['sitio'], $origen === 'gcp' ? 'GCP' : 'VMware');
            $x = ['s' => $s, 'de' => $act, 'a' => $nuevo, 'motivo' => $motivo, 'desde' => $desde, 'por' => $por, 'prod' => (bool) Ambientes::resolver($s, $ctx)['protegido']];
            if ($nuevo === 'activo') $regresan[] = $x; else $salen[] = $x;
        }
        // Candado: solo cuenta a los que están en operación y saldrían ahora (pasar de apagado a «por dar de baja» no infla el número)
        $nuevos = array_filter($salen, fn($x) => !self::esFuera($x['de']));
        $tope = max(self::TOPE_MIN, (int) ceil($total * self::TOPE_PCT / 100));
        $ret = 0;
        if (count($nuevos) > $tope && !$forzar) {
            $ret = count($nuevos);
            $salen = array_filter($salen, fn($x) => self::esFuera($x['de']));
            $log("⚠ $ret servidores de «{$o['nombre']}» saldrían de operación de un jalón (tope $tope): no se cambió ninguno. Revísalo en Servidores › Fuera de operación.");
            $antes = json_decode((string) $o['op_retenido'], true);
            DB::update($tabla, $id, ['op_retenido' => json_encode(['n' => $ret, 'desde' => $antes['desde'] ?? date('Y-m-d H:i:s'),
                'nombres' => array_slice(array_values(array_map(fn($x) => $x['s']['hostname'], $nuevos)), 0, 15)], JSON_UNESCAPED_UNICODE)]);
        } elseif ($o['op_retenido']) DB::update($tabla, $id, ['op_retenido' => null]);
        if ($salen || $regresan) DB::transaccion(function () use ($salen, $regresan, $cuenta, $corrida) {
            foreach ([...$salen, ...$regresan] as $x) self::aplicar($cuenta, $x, $corrida);
        });
        foreach ($salen as $x) $log('  · ' . ($x['prod'] ? '[PRODUCCIÓN] ' : '') . "{$x['s']['hostname']}: " . self::ESTADOS[$x['a']][0] . " ({$x['motivo']})");
        foreach ($regresan as $x) $log("  · {$x['s']['hostname']}: regresó a operación; hay que volver a medirlo");
        return ['salen' => count($salen), 'regresan' => count($regresan), 'retenidos' => $ret];
    }

    /** Servidores de un vCenter con lo que su VM dice ahora (o la que tenían, si ya no existe) */
    private static function filasVmware(int $cuenta, int $vc): array
    {
        $r = DB::all("SELECT s.*, v.id mid, v.nombre maq, v.power, v.desaparecida_en fuera, v.vcenter_id, v.datacenter, v.cluster, c.nombre vcenter_nombre
                FROM servidores s JOIN vm_vmware v ON v.id = COALESCE(s.vm_id, s.vm_previa) JOIN vcenters c ON c.id = v.vcenter_id
                WHERE s.cuenta_id = ? AND v.vcenter_id = ? AND NOT EXISTS (SELECT 1 FROM vm_gcp g WHERE g.servidor_id = s.id AND g.desaparecida_en IS NULL)
                  AND NOT EXISTS (SELECT 1 FROM equipos_ip q WHERE q.servidor_id = s.id)", [$cuenta, $vc]);
        foreach ($r as &$s) $s += ['tipo' => 'vmware', 'existe' => !$s['fuera'], 'prendida' => $s['power'] === 'poweredOn', 'suspendida' => $s['power'] === 'suspended'];
        return $r;
    }

    private static function filasGcp(int $cuenta, int $con): array
    {
        // Una instancia puede verse desde dos conexiones: si alguna todavía la ve, existe
        $r = DB::all("SELECT s.*, g.id mid, g.nombre maq, g.estado power, g.desaparecida_en fuera, g.id g_id, g.proyecto g_proyecto, g.ambiente g_ambiente
                FROM servidores s JOIN vm_gcp g ON g.id = (SELECT x.id FROM vm_gcp x WHERE x.servidor_id = s.id ORDER BY x.desaparecida_en IS NOT NULL, x.visto_en DESC LIMIT 1)
                WHERE s.cuenta_id = ? AND g.conexion_id = ?", [$cuenta, $con]);
        foreach ($r as &$s) $s += ['tipo' => 'gcp', 'existe' => !$s['fuera'], 'prendida' => !in_array($s['power'], ['TERMINATED', 'STOPPED', 'SUSPENDED'], true), 'suspendida' => $s['power'] === 'SUSPENDED'];
        return $r;
    }

    /** @return array{0:?string,1:string,2:?string,3:?string} estado que le toca, motivo, desde cuándo y quién (null = no tocar) */
    private static function deseado(array $s, bool $existencia, string $act): array
    {
        $donde = $s['tipo'] === 'gcp' ? 'GCP' : 'VMware';
        if (!$s['existe']) {
            if (!$existencia) return [null, '', null, null];
            [$f, $u] = self::quien($s, ['desaparecio']);
            return ['en baja', "Ya no existe en $donde", $f ?: $s['fuera'], $u];
        }
        if ($s['prendida']) return ['activo', '', null, null];
        [$f, $u] = self::quien($s, ['apagada', 'suspendida']);
        // Sin registro del apagado (ya estaba así en el primer barrido): cuenta desde que se detecta
        $desde = $f ?: ($s['estado_desde'] ?: date('Y-m-d H:i:s'));
        if (self::nombreDeBaja((string) $s['maq'])) {
            [, $ur] = self::quien($s, ['renombrada']);
            // Si la apagó vCenter solo (o no se sabe), quien la renombró es quien la está dando de baja
            return ['en baja', "Apagada y renombrada como «{$s['maq']}»", $desde, $u && !str_starts_with($u, 'vCenter') ? $u : ($ur ?: $u)];
        }
        if (strtotime($desde) < strtotime('-' . self::DIAS_BAJA . ' days')) return ['en baja', 'Más de ' . self::DIAS_BAJA . ' días apagada', $desde, $u];
        return ['apagado', ($s['suspendida'] ? 'Suspendida' : 'Apagada') . " en $donde", $desde, $u];
    }

    /** Fecha y usuario del último cambio de esos tipos en la máquina */
    private static function quien(array $s, array $tipos): array
    {
        $ph = implode(',', array_fill(0, count($tipos), '?'));
        $k = $s['tipo'] === 'gcp' ? DB::one("SELECT fecha, NULL u FROM cambios_gcp WHERE vm_id = ? AND tipo IN ($ph) ORDER BY id DESC LIMIT 1", [$s['mid'], ...$tipos])
                                  : DB::one("SELECT fecha, usuario_vc u FROM cambios_vmware WHERE vm_id = ? AND tipo IN ($ph) ORDER BY id DESC LIMIT 1", [$s['mid'], ...$tipos]);
        return [$k['fecha'] ?? null, $k['u'] ?? null];
    }

    private static function aplicar(int $cuenta, array $x, ?int $corrida): void
    {
        $s = $x['s']; $ahora = date('Y-m-d H:i:s');
        DB::update('servidores', (int) $s['id'], $x['a'] === 'activo'
            ? ['estado' => 'activo', 'estado_auto' => 0, 'estado_desde' => $ahora, 'estado_motivo' => null, 'estado_por' => null, 'remedir' => $ahora]
            : ['estado' => $x['a'], 'estado_auto' => 1, 'estado_desde' => $x['desde'], 'estado_motivo' => $x['motivo'], 'estado_por' => $x['por']]);
        DB::insert('operacion_eventos', ['cuenta_id' => $cuenta, 'servidor_id' => $s['id'], 'corrida_id' => $corrida, 'hostname' => $s['hostname'] ?: $s['maq'],
            'de' => $x['de'], 'a' => $x['a'], 'motivo' => $x['motivo'] ?: 'La volvieron a encender', 'por' => $x['por'], 'prod' => $x['prod'] ? 1 : 0, 'fecha' => $ahora]);
    }

    /** Cambio a mano: confirmar la baja definitiva (con su número de cambio) o regresar a operación */
    public static function aMano(int $cuenta, int $sid, string $estado, ?string $crq = null): array
    {
        $s = DB::one('SELECT * FROM servidores WHERE id = ? AND cuenta_id = ?', [$sid, $cuenta]) ?? throw new \RuntimeException('Ese servidor no existe en esta cuenta.');
        if (!in_array($estado, ['activo', 'baja'], true)) throw new \RuntimeException('Estado no válido.');
        if ($estado === 'baja' && !preg_match('/^[A-Za-z]{0,6}\d{3,}$/', (string) $crq)) throw new \RuntimeException('Escribe el número de cambio (CRQ) que autoriza la baja.');
        $u = Auth::usuario()['usuario'] ?? null; $ahora = date('Y-m-d H:i:s');
        DB::update('servidores', $sid, $estado === 'baja'
            ? ['estado' => 'baja', 'estado_auto' => 0, 'estado_crq' => strtoupper((string) $crq), 'estado_desde' => $s['estado_desde'] ?: $ahora, 'estado_motivo' => "Baja confirmada por $u", 'remedir' => null]
            : ['estado' => 'activo', 'estado_auto' => 0, 'estado_crq' => null, 'estado_desde' => $ahora, 'estado_motivo' => null, 'estado_por' => null, 'remedir' => $ahora]);
        DB::insert('operacion_eventos', ['cuenta_id' => $cuenta, 'servidor_id' => $sid, 'hostname' => $s['hostname'], 'de' => $s['estado'] ?: 'activo', 'a' => $estado,
            'motivo' => $estado === 'baja' ? 'Baja definitiva · ' . strtoupper((string) $crq) : 'Regresado a operación a mano', 'por' => $u, 'prod' => 0, 'fecha' => $ahora]);
        return $s;
    }

    /** Lista para la pestaña «Fuera de operación», con su último resultado de cada módulo */
    public static function lista(int $cuenta): array
    {
        $ctx = Ambientes::contexto($cuenta);
        $r = DB::all("SELECT s.*, v.nombre maq, v.power, v.desaparecida_en vm_fuera, v.vcenter_id, v.datacenter, v.cluster, v.os_vmware, c.nombre vcenter_nombre,
                    g.id g_id, g.nombre g_nombre, g.estado g_estado, g.desaparecida_en g_fuera, g.proyecto g_proyecto, g.ambiente g_ambiente
                FROM servidores s LEFT JOIN vm_vmware v ON v.id = COALESCE(s.vm_id, s.vm_previa) LEFT JOIN vcenters c ON c.id = v.vcenter_id
                LEFT JOIN vm_gcp g ON g.id = (SELECT x.id FROM vm_gcp x WHERE x.servidor_id = s.id ORDER BY x.desaparecida_en IS NOT NULL, x.visto_en DESC LIMIT 1)
                WHERE s.cuenta_id = ? AND s.estado IN ('" . implode("','", self::FUERA) . "') ORDER BY s.estado_desde DESC", [$cuenta]);
        if (!$r) return [];
        $in = implode(',', array_map(fn($s) => (int) $s['id'], $r));
        $csd = array_column(DB::all("SELECT m.servidor_id, m.pct, m.fecha, e.nombre est FROM csd_mediciones m JOIN estandares e ON e.id = m.estandar_id
            WHERE m.id IN (SELECT MAX(id) FROM csd_mediciones WHERE estado = 'ok' AND servidor_id IN ($in) GROUP BY servidor_id)"), null, 'servidor_id');
        $acc = array_column(DB::all("SELECT servidor_id, sfit_estado, fecha FROM acc_escaneos WHERE id IN (SELECT MAX(id) FROM acc_escaneos WHERE estado = 'ok' AND servidor_id IN ($in) GROUP BY servidor_id)"), null, 'servidor_id');
        foreach ($r as &$s) {
            $gcp = $s['g_id'] && !$s['maq'];
            $s['sitio_ef'] = Plataforma::sitio($s['datacenter'], $s['sitio'], $gcp ? 'GCP' : 'VMware');
            $s['prod'] = (bool) Ambientes::resolver($s, $ctx)['protegido'];
            $s['windows'] = Recoleccion::esWindows($s['so'] ?: $s['os_vmware']);
            $s['maquina'] = $gcp ? $s['g_nombre'] : $s['maq'];
            // La dieron de baja a mano, pero la máquina sigue prendida: hay que revisarlo
            $s['encendida'] = $gcp ? (!$s['g_fuera'] && $s['g_estado'] === 'RUNNING') : ($s['maq'] && !$s['vm_fuera'] && $s['power'] === 'poweredOn');
            $s['csd'] = $csd[$s['id']] ?? null; $s['acc'] = $acc[$s['id']] ?? null;
        }
        return $r;
    }

    /**
     * Pestaña «Apagados y sin tarjeta»: máquinas que existen pero no dan servicio, estén o no en el inventario.
     * Apagadas o suspendidas (VMware y GCP) y encendidas de VMware sin tarjeta de red o con todas desconectadas.
     * Las clasificadas (appliance, template) no salen: ya tienen su pestaña.
     * red: 'sin' (no tiene tarjeta) | 'desc' (todas desconectadas) | 'ok' | null (el barrido aún no lo revisa)
     */
    public static function apagadosSinTarjeta(int $cuenta): array
    {
        $r = DB::all("SELECT 'VMware' plataforma, v.id mid, v.nombre, v.power, v.dns_name, v.ip_primaria ip, v.os_vmware, v.datacenter, c.nombre origen, v.nics, v.nics_con, s.id sid, s.hostname, s.so, s.estado
                FROM vm_vmware v JOIN vcenters c ON c.id = v.vcenter_id LEFT JOIN servidores s ON s.id = (SELECT MIN(x.id) FROM servidores x WHERE x.vm_id = v.id)
                WHERE v.cuenta_id = ? AND v.desaparecida_en IS NULL AND v.marca IS NULL AND COALESCE(v.es_template, 0) = 0 AND (v.power <> 'poweredOn' OR v.nics = 0 OR v.nics_con = 0)
            UNION ALL
            SELECT 'GCP', g.id, g.nombre, g.estado, g.hostname, g.ip_primaria, g.os_largo, g.zona, g.proyecto, NULL, NULL, s.id, s.hostname, s.so, s.estado
                FROM vm_gcp g LEFT JOIN servidores s ON s.id = g.servidor_id
                WHERE g.cuenta_id = ? AND g.desaparecida_en IS NULL AND g.marca IS NULL AND g.estado IN ('TERMINATED', 'STOPPED', 'SUSPENDED')
            ORDER BY 3 COLLATE NOCASE", [$cuenta, $cuenta]);
        $ult = [];
        foreach (['VMware' => ['cambios_vmware', 'usuario_vc'], 'GCP' => ['cambios_gcp', 'NULL']] as $p => [$t, $u])
            foreach (DB::all("SELECT vm_id, fecha, $u u FROM $t WHERE cuenta_id = ? AND tipo IN ('apagada', 'suspendida') ORDER BY id", [$cuenta]) as $k) $ult[$p][(int) $k['vm_id']] = $k;
        foreach ($r as &$x) {
            $x['encendida'] = $x['power'] === 'poweredOn';
            $k = $x['encendida'] ? null : ($ult[$x['plataforma']][(int) $x['mid']] ?? null);
            $x['desde'] = $k['fecha'] ?? null; $x['quien'] = $k['u'] ?? null;
            $x['red'] = match (true) { $x['nics'] === null => null, (int) $x['nics'] === 0 => 'sin', $x['nics_con'] === null => null, (int) $x['nics_con'] === 0 => 'desc', default => 'ok' };
            $x['suspendida'] = in_array($x['power'], ['suspended', 'SUSPENDED'], true);
        }
        return $r;
    }

    /** Producción apagada o desaparecida sin baja confirmada: se enseña en rojo en el tablero y en Servidores */
    public static function produccion(int $cuenta): array
    {
        return array_values(array_filter(self::lista($cuenta), fn($s) => $s['prod'] && $s['estado'] !== 'baja'));
    }

    /** Orígenes donde el candado detuvo el cambio */
    public static function retenidos(int $cuenta): array
    {
        $r = [];
        foreach (['vmware' => 'vcenters', 'gcp' => 'gcp_conexiones'] as $o => $t)
            foreach (DB::all("SELECT id, nombre, op_retenido FROM $t WHERE cuenta_id = ? AND activo = 1 AND op_retenido IS NOT NULL", [$cuenta]) as $x)
                $r[] = ['origen' => $o, 'id' => (int) $x['id'], 'nombre' => $x['nombre']] + (json_decode((string) $x['op_retenido'], true) ?: ['n' => 0, 'desde' => null, 'nombres' => []]);
        return $r;
    }

    /** Servidores que volvieron a operación y todavía no se han vuelto a medir */
    public static function porRemedir(int $cuenta): array
    {
        return DB::all("SELECT s.id, s.hostname, s.remedir FROM servidores s WHERE s.cuenta_id = ? AND s.remedir IS NOT NULL AND " . self::sqlEnOperacion('s.estado') . "
            AND NOT EXISTS (SELECT 1 FROM csd_mediciones m WHERE m.servidor_id = s.id AND m.estado = 'ok' AND m.fecha > s.remedir) ORDER BY s.remedir DESC", [$cuenta]);
    }
}
