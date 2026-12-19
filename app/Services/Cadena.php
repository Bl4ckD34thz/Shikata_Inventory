<?php
namespace App\Services;

use App\Core\{Database as DB, Secreto};

/**
 * Cadena de integridad: cada registro de la bitácora, de los cambios y de los eventos lleva un «sello»
 * = HMAC-SHA256(sello del registro anterior + id + sus datos), con una llave derivada de storage/llaves/maestra.key
 * (fuera de la base). Editar o borrar un registro rompe la cadena desde ahí, y sin la llave no se puede volver a sellar.
 * Lo que NO detecta: que alguien con la llave rehaga toda la cadena, o que se borren los últimos registros
 * (por eso se guarda un ancla con el último id sellado fuera de la base y conviene mandar las alertas a otro lado).
 */
class Cadena
{
    /** tabla => [nombre, columnas que se sellan] */
    public const TABLAS = [
        'app_bitacora'   => ['Bitácora', ['usuario_id', 'usuario', 'cuenta_id', 'evento', 'detalle', 'ip', 'fecha']],
        'cambios_vmware' => ['Cambios VMware', ['cuenta_id', 'vcenter_id', 'corrida_id', 'vm_nombre', 'tipo', 'antes', 'despues', 'fecha', 'usuario_vc']],
        'cambios_gcp'    => ['Cambios GCP', ['cuenta_id', 'conexion_id', 'corrida_id', 'vm_nombre', 'proyecto', 'tipo', 'antes', 'despues', 'fecha']],
        'eventos_vmware' => ['Eventos vCenter', ['cuenta_id', 'vcenter_id', 'evento_key', 'tipo', 'fecha', 'usuario', 'vm_moref', 'vm_nombre', 'antes', 'despues', 'mensaje']],
        'parches_registro' => ['Registro de parches', ['cuenta_id', 'ventana_id', 'ventana', 'folio', 'servidor_id', 'host', 'corrida_id', 'accion', 'estado', 'resumen', 'cambios', 'por', 'fecha']],
        'parches_reportes' => ['Reportes de parches', ['cuenta_id', 'ventana_id', 'corrida_id', 'folio', 'ventana', 'cambio', 'archivo', 'ruta', 'bytes', 'sha256', 'huella_datos', 'firma_id', 'servidores', 'resultado', 'por', 'fecha']],
    ];
    private const GENESIS = 'shikata-genesis';
    /** Retención: tabla => [columna de fecha, días]. Lo más viejo se purga una vez al día sin romper la cadena (ver purgar). */
    public const RETENCION = ['eventos_vmware' => ['fecha', 90]];

    private static function firma(string $prev, array $r, array $cols): string
    {
        $d = [(int) $r['id']]; foreach ($cols as $c) $d[] = $r[$c] === null ? null : (string) $r[$c];
        return hash_hmac('sha256', $prev . "\n" . json_encode($d, JSON_UNESCAPED_UNICODE), Secreto::derivar('cadena'));
    }

    private static function ancla(string $t): string { return BASE_PATH . "/storage/cadena/$t.ancla"; }

    /** Sella lo que falte, en orden de id. Serializado con BEGIN IMMEDIATE para que dos procesos no se encimen. */
    public static function sellar(?string $solo = null): int
    {
        $n = 0; $pdo = DB::pdo();
        foreach (self::TABLAS as $t => [, $cols]) {
            if ($solo && $solo !== $t) continue;
            if ($pdo->inTransaction()) continue;   // dentro de otra transacción: se sella en la siguiente llamada
            if (!DB::val("SELECT 1 FROM $t WHERE sello IS NULL LIMIT 1")) continue;
            $pdo->exec('BEGIN IMMEDIATE');
            try {
                $ult = DB::one("SELECT id, sello FROM $t WHERE sello IS NOT NULL ORDER BY id DESC LIMIT 1");
                $a = self::leerAncla($t);
                // Si se purgó todo lo sellado, la cadena sigue desde la base de la última purga
                $prev = $ult['sello'] ?? ($a['base']['sello'] ?? self::GENESIS);
                $ant = (int) ($ult['id'] ?? ($a['base']['id'] ?? 0)); $huecos = []; $borrados = [];
                // solo lo posterior al último sellado: un registro «sin sello» metido antes rompería la cadena y se reporta en verificar()
                foreach (DB::all("SELECT * FROM $t WHERE sello IS NULL AND id > ? ORDER BY id", [$ant]) as $r) {
                    $id = (int) $r['id'];
                    if ($ant && $id > $ant + 1) {
                        // Ids que nunca se sellaron (un insert descartado gasta id): hueco de numeración, no borrado.
                        // Pero si el ancla dice que ya se habían sellado más allá de $ant, esos últimos sí se borraron.
                        $hasta = min($id - 1, max($ant, (int) ($a['ultimo'] ?? 0)));
                        if ($hasta > $ant) $borrados[] = [$ant + 1, $hasta];
                        if ($id - 1 > max($ant, $hasta)) $huecos[] = [max($ant, $hasta) + 1, $id - 1];
                    }
                    $prev = self::firma($prev, $r, $cols);
                    DB::run("UPDATE $t SET sello = ? WHERE id = ?", [$prev, $r['id']]); $n++; $last = $ant = $id;
                }
                $pdo->exec('COMMIT');
            } catch (\Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
            if (isset($last)) {   // el ancla se escribe tras el COMMIT; $huecos/$borrados vienen del bloque de arriba
                @mkdir(dirname(self::ancla($t)), 0700, true);
                $a = self::leerAncla($t);
                $a['ultimo'] = $last; $a['primero'] ??= (int) DB::val("SELECT MIN(id) FROM $t WHERE sello IS NOT NULL");
                if ($huecos) $a['huecos'] = array_merge($a['huecos'] ?? [], $huecos);
                if ($borrados) $a['borrados'] = array_merge($a['borrados'] ?? [], $borrados);
                file_put_contents(self::ancla($t), json_encode($a), LOCK_EX); unset($last);
            }
        }
        return $n;
    }

    private static function leerAncla(string $t): array
    {
        $f = self::ancla($t);
        return is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: []) : [];
    }

    /** Recalcula la cadena de una tabla. Devuelve el diagnóstico. */
    public static function verificar(string $t): array
    {
        $cols = self::TABLAS[$t][1];
        $r = ['tabla' => $t, 'nombre' => self::TABLAS[$t][0], 'ok' => true, 'sellados' => 0, 'sin_sello' => 0, 'alterados' => [], 'faltan' => [], 'ultimo' => null, 'nota' => null];
        $a = self::leerAncla($t);
        // Tras una purga, la cadena arranca del sello del último registro purgado
        $prev = $a['base']['sello'] ?? self::GENESIS; $esperado = isset($a['base']) ? (int) $a['base']['id'] + 1 : null;
        // Huecos de numeración: ids que nunca llegaron a sellarse (no son borrados). Si se borraran los registros de
        // alrededor de uno, el siguiente no cuadraría con su sello y saldría como editado.
        $conocidos = $a['huecos'] ?? []; $r['huecos'] = array_sum(array_map(fn($h) => $h[1] - $h[0] + 1, $conocidos));
        $st = DB::pdo()->query("SELECT * FROM $t ORDER BY id");
        while ($x = $st->fetch()) {
            if ($x['sello'] === null) { $r['sin_sello']++; continue; }
            $id = (int) $x['id'];
            if ($esperado !== null && $id !== $esperado)
                foreach (self::restar([$esperado, $id - 1], array_merge($conocidos, $a['borrados'] ?? [])) as [$i, $f]) $r['faltan'][] = $i === $f ? "#$i" : "#{$i}–#$f";
            if (!hash_equals(self::firma($prev, $x, $cols), (string) $x['sello'])) $r['alterados'][] = $id;
            $prev = (string) $x['sello']; $esperado = $id + 1; $r['sellados']++; $r['ultimo'] = $id;
        }
        foreach ($a['borrados'] ?? [] as [$i, $f]) $r['faltan'][] = ($i === $f ? "#$i" : "#{$i}–#$f") . ' (sellados y borrados)';
        if (!empty($a['ultimo']) && (int) $a['ultimo'] > (int) $r['ultimo']) $r['faltan'][] = '#' . ((int) $r['ultimo'] + 1) . '–#' . $a['ultimo'] . ' (los últimos)';
        if (!empty($a['primero']) && $r['sellados'] && (int) DB::val("SELECT MIN(id) FROM $t WHERE sello IS NOT NULL") > (int) $a['primero'])
            $r['faltan'][] = 'los primeros (desde #' . $a['primero'] . ')';
        // Cada registro se compara contra el sello guardado del anterior: solo fallan el editado y el que sigue a un hueco
        $r['primer_alterado'] = $r['alterados'][0] ?? null; $r['n_alterados'] = count($r['alterados']); $r['alterados'] = array_slice($r['alterados'], 0, 20);
        $r['ok'] = !$r['n_alterados'] && !$r['faltan'];
        return $r;
    }

    /** Una vez al día (desde el programador): verifica todo; si algo no cuadra, lo deja en la bitácora y avisa por todos los canales de alertas */
    public static function revisionDiaria(): ?string
    {
        $f = BASE_PATH . '/storage/cadena/revision'; $hoy = date('Y-m-d');
        if (is_file($f) && trim((string) file_get_contents($f)) === $hoy) return null;
        @mkdir(dirname($f), 0700, true); file_put_contents($f, $hoy);
        $mal = array_filter(self::verificarTodo(), fn($r) => !$r['ok']);
        if (!$mal) return null;
        $txt = implode(' · ', array_map(fn($r) => $r['nombre'] . ': ' . ($r['n_alterados'] ? "{$r['n_alterados']} alterados desde #{$r['primer_alterado']}" : '') . ($r['faltan'] ? ' faltan ' . implode(', ', $r['faltan']) : ''), $mal));
        \App\Core\Auth::log(null, 'sistema', 'integridad_rota', $txt);
        foreach (DB::all('SELECT * FROM alertas_canales WHERE activo = 1') as $c) {
            try { Alertas::enviar($c, ['titulo' => 'Shikata: la verificación de integridad encontró registros alterados o borrados', 'resumen' => $txt, 'lineas' => [], 'url' => null, 'corrida' => null]); }
            catch (\Throwable $e) {}
        }
        return "✖ Integridad: $txt";
    }

    /** Lo que queda de [i, f] después de quitarle los rangos conocidos */
    private static function restar(array $rango, array $quitar): array
    {
        $res = [$rango];
        foreach ($quitar as [$qi, $qf]) {
            $n = [];
            foreach ($res as [$i, $f]) {
                if ($qf < $i || $qi > $f) { $n[] = [$i, $f]; continue; }
                if ($qi > $i) $n[] = [$i, $qi - 1];
                if ($qf < $f) $n[] = [$qf + 1, $f];
            }
            $res = $n;
        }
        return $res;
    }

    /**
     * Para los huecos que ya había antes de que sellar() los anotara: reconoce como «hueco de numeración» cada hueco
     * cuyo registro siguiente cuadra con su sello (si alguien hubiera borrado registros sellados, ese no cuadraría).
     * Con $aplicar = false solo dice cuáles reconocería. Queda en la bitácora.
     */
    public static function reconocerHuecos(string $t, bool $aplicar = false, string $quien = 'sistema'): array
    {
        $cols = self::TABLAS[$t][1]; $a = self::leerAncla($t); $conocidos = $a['huecos'] ?? [];
        $nuevos = []; $rechazados = []; $prev = $a['base']['sello'] ?? self::GENESIS; $esperado = isset($a['base']) ? (int) $a['base']['id'] + 1 : null;
        $st = DB::pdo()->query("SELECT * FROM $t WHERE sello IS NOT NULL ORDER BY id");
        while ($x = $st->fetch()) {
            $id = (int) $x['id'];
            $cuadra = hash_equals(self::firma($prev, $x, $cols), (string) $x['sello']);
            if ($esperado !== null && $id !== $esperado)
                foreach (self::restar([$esperado, $id - 1], $conocidos) as $h) { if ($cuadra) $nuevos[] = $h; else $rechazados[] = $h; }
            $prev = (string) $x['sello']; $esperado = $id + 1;
        }
        if ($aplicar && $nuevos) {
            $a['huecos'] = array_merge($conocidos, $nuevos);
            file_put_contents(self::ancla($t), json_encode($a), LOCK_EX);
            \App\Core\Auth::log(null, $quien, 'integridad_huecos', self::TABLAS[$t][0] . ': reconocidos como huecos de numeración '
                . implode(', ', array_map(fn($h) => "#{$h[0]}–#{$h[1]}", $nuevos)));
        }
        return ['reconocidos' => $nuevos, 'rechazados' => $rechazados];
    }

    /**
     * Purga lo más viejo de una tabla sellada (registros con fecha anterior a $dias) sin romper la cadena:
     * 1) verifica la tabla completa; si algo no cuadra NO purga (no se borra la evidencia);
     * 2) borra el prefijo (id <= el último registro viejo) y guarda en el ancla la «base» = id y sello de ese último,
     *    para que la verificación arranque desde ahí; 3) lo deja en la bitácora. Devuelve cuántos borró.
     */
    public static function purgar(string $t, string $colFecha, int $dias, string $quien = 'sistema'): array
    {
        if (!isset(self::TABLAS[$t]) || $dias < 1) return ['n' => 0, 'msg' => 'tabla o plazo no válido'];
        self::sellar($t);
        $hasta = (int) DB::val("SELECT MAX(id) FROM $t WHERE $colFecha < datetime('now','localtime', ?) AND sello IS NOT NULL", ["-$dias days"]);
        if (!$hasta) return ['n' => 0, 'msg' => 'nada que purgar'];
        $v = self::verificar($t);
        if (!$v['ok']) {
            $m = self::TABLAS[$t][0] . ": no se purgó porque la verificación de integridad no cuadra ({$v['n_alterados']} alterados" . ($v['faltan'] ? ', faltan ' . implode(', ', $v['faltan']) : '') . ')';
            \App\Core\Auth::log(null, $quien, 'retencion_omitida', $m);
            return ['n' => 0, 'msg' => $m];
        }
        $pdo = DB::pdo(); $f = self::ancla($t); $antes = is_file($f) ? (string) file_get_contents($f) : null;
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            $sello = (string) DB::val("SELECT sello FROM $t WHERE id = ?", [$hasta]);
            $n = DB::run("DELETE FROM $t WHERE id <= ?", [$hasta]);
            $a = self::leerAncla($t);
            $a['base'] = ['id' => $hasta, 'sello' => $sello, 'fecha' => date('Y-m-d H:i:s')];
            $a['primero'] = (int) (DB::val("SELECT MIN(id) FROM $t") ?: $hasta + 1);
            // Los huecos y borrados ya reconocidos que quedaron dentro de lo purgado ya no aplican
            foreach (['huecos', 'borrados'] as $k) if (isset($a[$k])) $a[$k] = array_values(array_filter($a[$k], fn($h) => $h[1] > $hasta));
            $a['purgas'] = array_slice(array_merge($a['purgas'] ?? [], [['hasta' => $hasta, 'n' => $n, 'dias' => $dias, 'fecha' => date('Y-m-d H:i:s')]]), -50);
            @mkdir(dirname($f), 0700, true);
            file_put_contents($f, json_encode($a), LOCK_EX);
            $pdo->exec('COMMIT');
        } catch (\Throwable $e) {
            $pdo->exec('ROLLBACK');
            if ($antes !== null) file_put_contents($f, $antes, LOCK_EX);
            throw $e;
        }
        $m = self::TABLAS[$t][0] . ": retención de $dias días, se purgaron $n registro(s) hasta el #$hasta; la cadena sigue desde su sello";
        \App\Core\Auth::log(null, $quien, 'retencion', $m);
        return ['n' => $n, 'msg' => $m];
    }

    /** Una vez al día (desde el programador): aplica RETENCION. Devuelve el texto para el log o null. */
    public static function retencionDiaria(): ?string
    {
        $f = BASE_PATH . '/storage/cadena/retencion'; $hoy = date('Y-m-d');
        if (is_file($f) && trim((string) file_get_contents($f)) === $hoy) return null;
        @mkdir(dirname($f), 0700, true); file_put_contents($f, $hoy);
        $out = [];
        foreach (self::RETENCION as $t => [$col, $dias]) { $r = self::purgar($t, $col, $dias); if ($r['n'] || $r['msg'] !== 'nada que purgar') $out[] = $r['msg']; }
        return $out ? implode(' · ', $out) : null;
    }

    public static function verificarTodo(): array
    {
        self::sellar();
        return array_map([self::class, 'verificar'], array_keys(self::TABLAS));
    }
}
