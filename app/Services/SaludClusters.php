<?php
namespace App\Services;

use App\Core\{Auth, Database as DB};

/**
 * Seguimiento del healthcheck de clusters: a qué sitio (vCenter) pertenece cada cluster, sus alertas abiertas, desde cuándo están
 * y las notas que les pone el equipo. Una alerta es «cluster + revisión» (no se repite por nodo). La nota se cierra sola cuando un
 * healthcheck posterior comprueba que ya no está; si no se pudo comprobar (nodo sin respuesta, sin permiso) sigue abierta.
 */
class SaludClusters
{
    public const ALERTA = ['CRIT', 'ERROR', 'WARN'];

    /** Identidad estable: la tabla clusters se rehace en cada recolección (cambia el id) y su clave trae al final los nodos en línea */
    public static function base(string $clave): string
    {
        return preg_match('/^(.*:[0-9a-f]{32}):/', $clave, $m) ? $m[1] : $clave;
    }

    /** Agrega a lo que da Salud::clusters(): base, sede [clave, nombre], otras sedes y la lista de alertas con su nota */
    public static function completar(array $cl, int $cuenta): array
    {
        $vc = array_column(DB::all('SELECT s.id, vc.id vid, vc.nombre FROM servidores s JOIN vm_vmware v ON v.id = s.vm_id JOIN vcenters vc ON vc.id = v.vcenter_id
            WHERE s.cuenta_id = ? AND s.id IN (SELECT servidor_id FROM cluster_nodos)', [$cuenta]), null, 'id');
        $notas = [];
        foreach (DB::all('SELECT * FROM sal_notas WHERE cuenta_id = ? AND cerrada_en IS NULL', [$cuenta]) as $n) $notas[$n['objeto']][$n['clave']] = $n;
        $hist = self::historia($cuenta);
        foreach ($cl as &$c) {
            $c['base'] = self::base($c['clave']);
            $sedes = [];
            foreach ($c['nodos'] as $n) if ($x = $vc[$n['servidor_id']] ?? null) $sedes['vc' . $x['vid']] = ['n' => ($sedes['vc' . $x['vid']]['n'] ?? 0) + 1, 'nombre' => $x['nombre']];
            uasort($sedes, fn($a, $b) => $b['n'] <=> $a['n']);
            // Sin nodos en vCenter: físicos, GCP o fuera del inventario
            $c['sede'] = $sedes ? [array_key_first($sedes), reset($sedes)['nombre']] : ($c['sitio'] !== '' ? ['x-' . Csd::normal($c['sitio']), $c['sitio']] : ['x-sin', 'Sin vCenter']);
            $c['sedes_mas'] = array_column(array_slice($sedes, 1), 'nombre');
            $c['alertas_l'] = [];
            if ($c['estado'] === 'aislado') continue;
            $al = [];
            foreach ($c['nodos'] as $n) {
                if (!$n['esc']) continue;
                $res = $n['esc']['estado'] === 'ok' ? $n['res'] : [['clave' => 'conexion', 'revision' => 'Conexión con el nodo', 'estado' => 'ERROR', 'valor' => 'sin respuesta', 'detalle' => $n['esc']['error']]];
                foreach ($res as $x) {
                    if (!in_array($x['estado'], self::ALERTA, true)) continue;
                    [$desde, $nueva] = self::desde($hist[$n['servidor_id']] ?? [], $x['clave'], $n['esc']['fecha']);
                    $a = &$al[$x['clave']];
                    $a ??= ['clave' => $x['clave'], 'revision' => $x['revision'], 'estado' => $x['estado'], 'nodos' => [], 'desde' => $desde, 'nueva' => true];
                    $a['estado'] = Salud::peor($a['estado'], $x['estado']);
                    $a['desde'] = min($a['desde'], $desde); $a['nueva'] = $a['nueva'] && $nueva;
                    $a['nodos'][] = ['sid' => (int) $n['servidor_id'], 'nombre' => $n['hostname'] ?: $n['nodo'], 'estado' => $x['estado'], 'valor' => (string) $x['valor'], 'detalle' => (string) $x['detalle']];
                    unset($a);
                }
            }
            foreach ($c['avisos'] as [$ae, $at]) if ($ae === 'CRIT')
                $al['particion'] = ['clave' => 'particion', 'revision' => 'Los nodos no ven lo mismo', 'estado' => 'CRIT', 'desde' => $c['fecha'], 'nueva' => false,
                    'nodos' => [['sid' => 0, 'nombre' => '', 'estado' => 'CRIT', 'valor' => 'posible partición', 'detalle' => $at]]];
            foreach ($al as $k => &$a) $a['nota'] = $notas[$c['base']][$k] ?? null;
            unset($a);
            uasort($al, fn($a, $b) => Salud::peso($b['estado']) <=> Salud::peso($a['estado']));
            $c['alertas_l'] = $al;
        }
        unset($c);
        return $cl;
    }

    /** [servidor => [[fecha, estado, [clave => estado]], …]] del healthcheck más nuevo al más viejo (solo los que guardan resultados) */
    private static function historia(int $cuenta): array
    {
        $r = []; $de = [];
        foreach (DB::all("SELECT id, servidor_id, fecha, estado FROM (SELECT e.*, ROW_NUMBER() OVER (PARTITION BY servidor_id ORDER BY id DESC) n FROM sal_escaneos e
                WHERE cuenta_id = ? AND modo IN ('todo','cluster') AND servidor_id IN (SELECT servidor_id FROM cluster_nodos)) WHERE n <= 30 ORDER BY id DESC", [$cuenta]) as $e) {
            $r[$e['servidor_id']][$e['id']] = [$e['fecha'], $e['estado'], []]; $de[] = (int) $e['id'];
        }
        if ($de) foreach (DB::all("SELECT escaneo_id, servidor_id, clave, estado FROM sal_resultados WHERE grupo = 'Cluster' AND escaneo_id IN (" . implode(',', $de) . ')') as $x) $r[$x['servidor_id']][$x['escaneo_id']][2][$x['clave']] = $x['estado'];
        return array_map('array_values', $r);
    }

    /** Desde qué healthcheck está la alerta sin interrupción, y si es nueva (el anterior la vio bien). Lo que no se pudo ver no la corta. */
    private static function desde(array $h, string $clave, string $fecha): array
    {
        $desde = $fecha; $corte = false;
        foreach ($h as [$f, $est, $res]) {
            if ($clave === 'conexion') { if ($est === 'ok') { $corte = true; break; } $desde = $f; continue; }
            if ($est !== 'ok') continue;
            $v = $clave === 'sin_cluster' ? ($res ? 'OK' : 'WARN') : ($res[$clave] ?? 'OK');
            if ($v === 'NA') continue;
            if (!in_array($v, self::ALERTA, true)) { $corte = true; break; }
            $desde = $f;
        }
        return [$desde, $corte && $desde === $fecha];
    }

    /** Alertas abiertas al cierre de cada día (cluster + revisión), con el último healthcheck que tenía cada nodo ese día */
    public static function tendencia(array $cl, int $cuenta, int $dias = 21): array
    {
        $hist = self::historia($cuenta); $nodos = []; $ini = null; $piso = '';
        foreach ($cl as $c) foreach ($c['nodos'] as $n) if ($h = $hist[$n['servidor_id']] ?? null) {
            $nodos[] = [$c['base'], $h];
            $f = substr(end($h)[0], 0, 10); $ini = min($ini ?? $f, $f);
            if (count($h) >= 30) $piso = max($piso, $f);   // los más viejos ya se borraron: antes de ese día el conteo saldría incompleto
        }
        $r = ['x' => [], 'CRIT' => [], 'WARN' => [], 'ERROR' => []];
        if ($ini === null) return $r;
        for ($d = max($ini, $piso, date('Y-m-d', strtotime('-' . ($dias - 1) . ' days'))); $d <= date('Y-m-d'); $d = date('Y-m-d', strtotime("$d +1 day"))) {
            $al = [];
            foreach ($nodos as [$b, $h]) foreach ($h as [$f, $est, $res]) {
                if (substr($f, 0, 10) > $d) continue;
                foreach ($est !== 'ok' ? ['conexion' => 'ERROR'] : ($res ?: ['sin_cluster' => 'WARN']) as $k => $v)
                    if (in_array($v, self::ALERTA, true)) $al["$b|$k"] = Salud::peor($al["$b|$k"] ?? null, $v);
                break;
            }
            $n = array_count_values($al);
            $r['x'][] = substr($d, 8, 2) . '/' . substr($d, 5, 2);
            foreach (['CRIT', 'WARN', 'ERROR'] as $e) $r[$e][] = $n[$e] ?? 0;
        }
        return $r;
    }

    /** Guarda, cambia o quita (los dos campos vacíos) la nota de una alerta. Devuelve el mensaje; lanza \RuntimeException si no se puede. */
    public static function anotar(int $cuenta, string $base, string $clave, string $folio, string $nota): string
    {
        $folio = mb_substr(trim($folio), 0, 60); $nota = mb_substr(trim($nota), 0, 1000);
        $n = DB::one('SELECT * FROM sal_notas WHERE cuenta_id = ? AND objeto = ? AND clave = ? AND cerrada_en IS NULL', [$cuenta, $base, $clave]);
        $quien = Auth::usuario()['usuario'] ?? null;
        $txt = fn($f, $t) => trim("$f · $t", ' ·') ?: '(vacía)';
        if ($folio === '' && $nota === '') {
            if (!$n) return 'No había nada que guardar.';
            DB::run('DELETE FROM sal_notas WHERE id = ?', [$n['id']]);
            Auth::evento('sal_nota', "{$n['nombre']} · {$n['revision']}: " . $txt($n['folio'], $n['nota']) . ' → (vacía)');
            return 'Nota quitada.';
        }
        $c = self::porBase(self::completar(Salud::clusters($cuenta), $cuenta))[$base] ?? null;
        $a = $c['alertas_l'][$clave] ?? null;
        if (!$n && !$a) throw new \RuntimeException('Esa alerta ya no está abierta: no se guardó la nota.');
        if ($n && (string) $n['folio'] === $folio && (string) $n['nota'] === $nota) return 'La nota no cambió.';
        if ($n) DB::run("UPDATE sal_notas SET folio = ?, nota = ?, por = ?, en = datetime('now','localtime') WHERE id = ?", [$folio ?: null, $nota ?: null, $quien, $n['id']]);
        else DB::insert('sal_notas', ['cuenta_id' => $cuenta, 'objeto' => $base, 'clave' => $clave, 'nombre' => $c['nombre'] ?: $c['clave'], 'sede' => $c['sede'][0], 'revision' => $a['revision'],
            'estado' => $a['estado'], 'nodos' => json_encode(array_values(array_filter(array_column($a['nodos'], 'sid')))), 'folio' => $folio ?: null, 'nota' => $nota ?: null, 'por' => $quien]);
        Auth::evento('sal_nota', ($n['nombre'] ?? ($c['nombre'] ?: $c['clave'])) . ' · ' . ($n['revision'] ?? $a['revision']) . ': ' . $txt($n['folio'] ?? '', $n['nota'] ?? '') . ' → ' . $txt($folio, $nota));
        return 'Nota guardada.';
    }

    private static function porBase(array $cl): array
    {
        $r = []; foreach ($cl as $c) if ($c['estado'] !== 'aislado') $r[$c['base']] = $c;
        return $r;
    }

    /** Después de un healthcheck de clusters: cierra las notas de las alertas que ya se comprobó que no están. Devuelve las cerradas. */
    public static function cerrarCorregidas(int $cuenta, ?int $corrida = null): array
    {
        $ab = DB::all('SELECT * FROM sal_notas WHERE cuenta_id = ? AND cerrada_en IS NULL', [$cuenta]);
        if (!$ab) return [];
        $cl = self::porBase(self::completar(Salud::clusters($cuenta), $cuenta)); $r = [];
        foreach ($ab as $n) {
            $c = $cl[$n['objeto']] ?? null; if (!$c) continue;   // el cluster ya no aparece así: la nota queda abierta para que alguien decida
            $con = (array) json_decode((string) $n['nodos'], true);
            if ($a = $c['alertas_l'][$n['clave']] ?? null) {
                // Sigue: se recuerdan todos los nodos que la han tenido, para no cerrarla hasta comprobarlos a todos
                $u = array_values(array_unique(array_merge($con, array_filter(array_column($a['nodos'], 'sid')))));
                if ($u !== $con || $a['estado'] !== $n['estado']) DB::run('UPDATE sal_notas SET nodos = ?, estado = ? WHERE id = ?', [json_encode($u), $a['estado'], $n['id']]);
                continue;
            }
            if (!self::comprobada($c, $n['clave'], $con)) continue;
            DB::run("UPDATE sal_notas SET cerrada_en = datetime('now','localtime'), corrida_id = ? WHERE id = ?", [$corrida, $n['id']]);
            Auth::evento('sal_nota', "{$n['nombre']} · {$n['revision']}: corregida, la nota se cerró sola" . ($corrida ? " (corrida #$corrida)" : ''));
            $r[] = $n;
        }
        return $r;
    }

    /** La alerta ya no sale: ¿de verdad está bien, o es que no se pudo ver? */
    private static function comprobada(array $c, string $clave, array $con): bool
    {
        if ($clave === 'particion') return count($c['vistas']) > 1;   // al menos dos nodos dieron su versión y coinciden
        $vistos = 0;
        foreach ($c['nodos'] as $n) {
            if (!in_array((int) $n['servidor_id'], $con, true)) continue;
            if (!$n['esc'] || $n['esc']['estado'] !== 'ok') return false;
            $est = array_column($n['res'], 'estado', 'clave');
            if (($est[$clave] ?? '') === 'NA') return false;
            // Revisiones que solo salen cuando hay problema (mantenimiento, DC): sin ella cuenta como bien solo si el nodo dejó ver el cluster
            if (!isset($est[$clave]) && !in_array($clave, ['conexion', 'sin_cluster'], true)) {
                $ki = json_decode((string) $n['esc']['cluster_info'], true) ?: [];
                if (empty($ki[$c['tipo']]['visible'])) return false;
            }
            $vistos++;
        }
        return $vistos > 0;
    }

    /** Notas ya cerradas (historial) y las abiertas cuya alerta no se ve pero tampoco se ha podido comprobar */
    public static function otras(array $cl, int $cuenta): array
    {
        $viva = []; foreach ($cl as $c) foreach ($c['alertas_l'] as $a) if ($a['nota']) $viva[$a['nota']['id']] = 1;
        return ['pendientes' => array_values(array_filter(DB::all('SELECT * FROM sal_notas WHERE cuenta_id = ? AND cerrada_en IS NULL ORDER BY id DESC', [$cuenta]), fn($n) => !isset($viva[$n['id']]))),
            'cerradas' => DB::all("SELECT * FROM sal_notas WHERE cuenta_id = ? AND cerrada_en >= datetime('now','localtime','-90 days') ORDER BY cerrada_en DESC LIMIT 100", [$cuenta])];
    }
}
