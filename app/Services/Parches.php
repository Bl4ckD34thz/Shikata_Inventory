<?php
namespace App\Services;

use App\Core\{Auth, Database as DB};

/**
 * Ventanas de parches (RHEL y compatibles): validar → snapshot → descargar → parchar → reiniciar → verificar.
 * yum/dnf corre como unidad de systemd en el servidor (ansible/parches/parches.sh): un corte de red no lo interrumpe.
 * Cada acción queda en parches_registro con el folio, quién la lanzó y los paquetes que cambiaron.
 */
class Parches
{
    /** acción => [nombre, icono, rol, prefijo de columnas, palabra que se escribe para confirmar] */
    public const ACCIONES = [
        'validar'     => ['Validar', 'clipboard-check', 'operador', 'val', null],
        'snapshot'    => ['Tomar snapshot', 'camera', 'admin', 'snap', null],
        'descargar'   => ['Descargar parches', 'cloud-download', 'operador', 'des', null],
        'parchar'     => ['Parchar', 'shield-plus', 'admin', 'par', 'PARCHAR'],
        'revisar'     => ['Revisar si terminó', 'arrow-repeat', 'operador', 'par', null],
        'reiniciar'   => ['Reiniciar', 'power', 'admin', 'rei', 'REINICIAR'],
        'verificar'   => ['Verificar', 'check2-circle', 'operador', 'ver', null],
        'borrar_snap' => ['Borrar snapshot', 'trash', 'admin', 'snap', 'BORRAR'],
        'diagnostico' => ['Diagnóstico', 'activity', 'operador', null, null],
        'detener'     => ['Detener la tarea', 'stop-circle', 'admin', null, 'DETENER'],
        'reporte'     => ['Reporte PDF', 'file-earmark-pdf', 'operador', null, null],
    ];
    /** Días que vale una validación para poder parchar */
    public const VIGENCIA_VAL = 3;
    /** Seguimiento automático: cada cuántos minutos y cuántas veces antes de darlo por atorado (6 h) */
    private const AUTO_MIN = 10, AUTO_MAX = 36;
    /** MB libres mínimos por filesystem (los que no están montados aparte cuentan en «/») */
    private const ESPACIO = ['/var' => 2048, '/' => 1536, '/usr' => 1024, '/boot' => 150];
    private const FOLIO = '/^[A-Za-z]{2,6}[-_ ]?\d{3,}/';

    // ------------------------------------------------------------------ ventanas

    public static function ventana(int $cuenta, int $id): ?array
    {
        $v = DB::one('SELECT * FROM parches_ventanas WHERE id = ? AND cuenta_id = ?', [$id, $cuenta]);
        if ($v) $v['op'] = (json_decode((string) $v['opciones'], true) ?: []) + ['seguridad' => 0, 'saltar' => 0, 'excluir' => []];
        return $v;
    }

    /** Servidores de la ventana con sus datos de inventario (medibles) y sus pasos */
    public static function servidores(int $cuenta, int $ventana): array
    {
        $inv = array_column(Csd::medibles($cuenta), null, 'id'); $r = [];
        foreach (DB::all('SELECT * FROM parches_servidores WHERE ventana_id = ? ORDER BY host COLLATE NOCASE', [$ventana]) as $s) {
            $s['inv'] = $inv[$s['servidor_id']] ?? null;
            foreach (['val', 'des', 'par', 'rei', 'ver'] as $c) $s[$c] = json_decode((string) $s[$c], true) ?: [];
            $r[(int) $s['servidor_id']] = $s;
        }
        return $r;
    }

    public static function folioValido(?string $f): bool { return (bool) preg_match(self::FOLIO, trim((string) $f)); }

    /** Nombres de paquete que se aceptan en «excluir» (llegan a la línea de comandos de yum/dnf) */
    public static function excluir(string $t): array
    {
        return array_slice(array_values(array_unique(array_filter(preg_split('/[\s,;]+/', $t), fn($x) => preg_match('/^[A-Za-z0-9][A-Za-z0-9._+*-]{0,79}$/', $x)))), 0, 40);
    }

    /** Opciones de yum/dnf de la ventana. La validación y la descarga solo valen para las mismas opciones. */
    private static function opciones(array $v): array
    {
        $o = []; if ($v['op']['seguridad']) $o[] = 'seguridad=1'; if ($v['op']['saltar']) $o[] = 'saltar=1';
        if ($v['op']['excluir']) $o[] = 'excluir=' . implode(',', $v['op']['excluir']);
        return $o;
    }
    public static function firma(array $v): string { return substr(hash('sha256', implode('|', self::opciones($v))), 0, 12); }

    // ------------------------------------------------------------------ candados

    /** Motivos por los que una acción no puede correr. @return string[] */
    public static function candados(array $v, array $srv, string $accion, array $p = []): array
    {
        $no = [];
        if ($accion === 'reporte') return $srv ? [] : ['La ventana no tiene servidores.'];
        if ($v['estado'] !== 'abierta' && $accion !== 'borrar_snap') return ['La ventana está cerrada.'];
        $toca = in_array($accion, ['snapshot', 'descargar', 'parchar', 'reiniciar', 'borrar_snap'], true);
        $prod = array_filter($srv, fn($s) => !empty($s['inv']['prod']));
        if ($prod && $toca && !self::folioValido($v['folio'])) $no[] = count($prod) . ' servidor(es) de producción: la ventana necesita su CRQ o WO.';
        if ($prod && in_array($accion, ['parchar', 'reiniciar'], true)) {
            $ah = date('Y-m-d H:i');
            if (!$v['inicio'] || !$v['fin']) $no[] = 'Hay servidores de producción: la ventana necesita hora de inicio y de fin.';
            elseif ($ah < substr($v['inicio'], 0, 16) || $ah > substr($v['fin'], 0, 16)) $no[] = 'Producción fuera de horario: la ventana es de ' . fecha($v['inicio'], true) . ' a ' . fecha($v['fin'], true) . '.';
        }
        $firma = self::firma($v); $lim = date('Y-m-d H:i:s', time() - self::VIGENCIA_VAL * 86400);
        foreach ($srv as $s) {
            $h = $s['host'] . ': ';
            if (!$s['inv']) { $no[] = $h . 'ya no está en el inventario'; continue; }
            if ($accion === 'borrar_snap') { if ($s['snap_estado'] !== 'ok') $no[] = $h . 'no tiene un snapshot tomado por Shikata'; continue; }
            if ($s['inv']['motivo']) { $no[] = $h . $s['inv']['motivo']; continue; }
            if (in_array($accion, ['descargar', 'parchar'], true)) {
                if (!in_array($s['val_estado'], ['ok', 'aviso'], true)) { $no[] = $h . ($s['val_estado'] === 'bloqueo' ? 'la validación encontró un bloqueo' : 'falta validarlo'); continue; }
                if (in_array('corriendo', [$s['des_estado'], $s['par_estado']], true)) { $no[] = $h . 'en el servidor puede seguir corriendo una tarea: usa «Revisar si terminó»'; continue; }
                if ($s['val_en'] < $lim || ($s['val']['firma'] ?? '') !== $firma) { $no[] = $h . 'la validación ya no vale (pasaron ' . self::VIGENCIA_VAL . ' días o cambiaron las opciones): valida de nuevo'; continue; }
            }
            if ($accion === 'parchar') {
                if (!in_array($s['snap_estado'], ['ok', 'manual', 'exento'], true)) $no[] = $h . 'falta el snapshot (o registra uno manual, o por qué va sin snapshot)';
                if (!empty($s['val']['d']['cluster']) && empty($s['val']['d']['cluster_mant']) && empty($p['cluster'])) $no[] = $h . 'es nodo de cluster (' . $s['val']['d']['cluster'] . ') y no está en mantenimiento';
                if (!empty($s['val']['d']['quitar']) && empty($p['quitar'])) $no[] = $h . 'la actualización quitaría paquetes (' . mb_strimwidth(str_replace("\n", ', ', $s['val']['d']['quitar']), 0, 120, '…') . '): revísalos y acéptalo';
            }
            // Revisar algo que ya terminó no encontraría la tarea y borraría el resultado bueno
            if ($accion === 'revisar' && !self::porRevisar($s)) $no[] = $h . 'no hay nada pendiente de revisar: ' . ($s['par_en'] ? 'la instalación ya terminó' : ($s['des_en'] ? 'la descarga ya terminó' : 'todavía no se descarga ni se instala nada'));
            if ($accion === 'reiniciar' && $s['par_estado'] === 'corriendo') $no[] = $h . 'la instalación sigue corriendo: usa «Revisar si terminó»';
        }
        return $no;
    }

    /** ¿Quedó una descarga o instalación sin resultado? */
    public static function porRevisar(array $s): bool
    {
        foreach (['par', 'des'] as $c) if (in_array($s[$c . '_estado'], ['corriendo', 'atorado'], true) || ($s[$c . '_estado'] === 'error' && !isset($s[$c]['d']))) return true;
        return false;
    }

    // ------------------------------------------------------------------ corrida

    /** Corrida «par» */
    public static function ejecutar(int $corrida, int $cuenta, array $par, callable $log): string
    {
        $v = self::ventana($cuenta, (int) ($par['ventana_id'] ?? 0)); $accion = (string) ($par['accion'] ?? '');
        if (!$v || !isset(self::ACCIONES[$accion])) throw new \RuntimeException('La ventana o la acción ya no existe.');
        $srv = array_intersect_key(self::servidores($cuenta, (int) $v['id']), array_flip(array_map('intval', $par['servidores'] ?? [])));
        if ($accion === 'reporte') return self::reportePdf($corrida, $cuenta, $v, $par, $log);
        if (!$srv) throw new \RuntimeException('Ningún servidor de la ventana.');
        // Los candados se revisan otra vez aquí: entre el clic y el arranque pudo cambiar algo
        if ($no = self::candados($v, $srv, $accion, $par)) throw new \RuntimeException('No se ejecuta: ' . implode(' · ', array_slice($no, 0, 8)));
        $por = (string) ($par['por'] ?? '');
        $log(self::ACCIONES[$accion][0] . " · ventana «{$v['nombre']}»" . ($v['folio'] ? " · {$v['folio']}" : '') . ' · ' . count($srv) . ' servidor(es)' . ($por ? " · $por" : ''));
        $reg = fn(array $s, string $estado, string $resumen, ?array $cambios = null) => DB::insert('parches_registro', ['cuenta_id' => $cuenta, 'ventana_id' => $v['id'], 'ventana' => $v['nombre'], 'folio' => $v['folio'],
            'servidor_id' => $s['servidor_id'], 'host' => $s['host'], 'corrida_id' => $corrida, 'accion' => $accion, 'estado' => $estado, 'resumen' => mb_substr($resumen, 0, 1500),
            'cambios' => $cambios ? json_encode($cambios, JSON_UNESCAPED_UNICODE) : null, 'por' => $por ?: null]);
        return in_array($accion, ['snapshot', 'borrar_snap'], true)
            ? self::snapshots($corrida, $cuenta, $v, $srv, $accion, $log, $reg)
            : self::ansible($corrida, $cuenta, $v, $srv, $accion, $par, $log, $reg);
    }

    private static function ansible(int $corrida, int $cuenta, array $v, array $srv, string $accion, array $par, callable $log, callable $reg): string
    {
        $cred = !empty($par['credencial_id']) ? (int) $par['credencial_id'] : null;
        [$sel, $saltados] = Csd::seleccionar($cuenta, array_keys($srv), true, $cred);   // producción ya pasó por candados()
        foreach ($saltados as $x) $log("  · se salta $x");
        if (!$sel) return 'Parches: ningún servidor (' . count($saltados) . ' saltados)';
        $dir = BASE_PATH . "/storage/corridas/{$corrida}_par"; @mkdir("$dir/rep", 0700, true);
        $bloque = max(1, min(10, (int) ($par['bloque'] ?? 5)));
        $cambia = in_array($accion, ['parchar', 'reiniciar'], true); $canario = $cambia && !empty($par['canario']);
        $detener = $cambia && !empty($par['detener']);
        $hostsProg = []; foreach ($sel as $id => $s) $hostsProg["s$id"] = ['id' => $id, 'nombre' => $s['hostname'], 'ip' => $s['g_id'] ? "IAP {$s['g_nombre']}" : $s['ip_acceso']];
        $escribir = function (string $fase) use ($corrida, $hostsProg, $dir, $accion) {
            if ($fase === 'Revisando controles…') $fase = self::ACCIONES[$accion][0] . '…';
            Progreso::escribir($corrida, ['tipo' => 'par', 'accion' => $accion, 'fase' => $fase, 'hosts' => $hostsProg, 'archivo' => "$dir/prog.tsv", 'total' => count($hostsProg)]);
        };
        $escribir('Conectando…');
        // Un grupo por credencial; si uno falla y se pidió detenerse, los que siguen ya no arrancan
        $grupos = []; foreach ($sel as $id => $s) $grupos[$cred ?: (int) $s['credencial_id']][$id] = $s;
        // Con y sin descarga previa no se mezclan: los descargados se instalan solo con lo que ya está en el servidor (-C)
        $firma = self::firma($v); $lotes = [];
        foreach ($grupos as $g) foreach ($g as $id => $s) {
            $cache = $accion === 'parchar' && $srv[$id]['des_estado'] === 'ok' && ($srv[$id]['des']['firma'] ?? '') === $firma && $srv[$id]['des_en'] >= (string) $srv[$id]['par_en'];
            $lotes[($cred ?: (int) $s['credencial_id']) . ($cache ? '_c' : '_l')][$id] = $s;
        }
        $fallos = []; $corrio = []; $primero = true;
        try {
            foreach ($lotes as $k => $lote) {
                if ($detener && $fallos) { $log('  · detenido por el error anterior: ' . count($lote) . ' servidor(es) sin tocar'); continue; }
                $ops = self::opciones($v); if (str_ends_with((string) $k, '_c')) $ops[] = 'cache=1';
                $extra = json_encode(['accion' => $accion, 'report_dir' => "$dir/rep", 'opciones' => $ops, 'detener' => $detener,
                    'bloques' => $canario && $primero && count($lote) > 1 ? [1, $bloque] : [$cambia ? $bloque : 10], 'permitir_cluster' => !empty($par['cluster']), 'permitir_fstab' => !empty($par['fstab']),
                    'limpiar_kernels' => !empty($par['kernels']), 'modo_texto' => !empty($par['texto'])]) . "\n";
                if ($cambia) $log('Bloques: ' . ($canario && $primero && count($lote) > 1 ? 'primero 1 (canario) y luego ' : '') . "de $bloque en $bloque" . ($detener ? '; si uno falla, se detiene' : '') . ($accion === 'parchar' ? (str_ends_with((string) $k, '_c') ? ' · con los parches ya descargados' : ' · bajando de los repositorios') : ''));
                $fallos += Csd::ejecutarAnsible($lote, $cuenta, $cred, BASE_PATH . '/ansible/parches/site.yml', BASE_PATH . '/ansible/parches', $dir, $extra, $log, $escribir);
                $corrio += $lote; $primero = false;
            }
            $escribir('Guardando resultados…');
            $ok = 0;
            foreach ($sel as $id => $s) {
                // Sin falla propia y sin un solo archivo: Ansible se detuvo en un bloque anterior y a este no llegó
                $tocado = isset($corrio[$id]) && (isset($fallos[$id]) || glob("$dir/rep/s{$id}_*"));
                try { $bien = self::guardar($v, $srv[$id], $accion, "$dir/rep/s{$id}", $tocado ? ($fallos[$id] ?? null) : 'no se tocó: la corrida se detuvo antes', $s, $log, $reg, $corrida); }
                catch (\Throwable $t) { $bien = false; $log("  ✖ {$s['hostname']}: " . $t->getMessage()); }
                $ok += $bien ? 1 : 0;
            }
            self::avisarPerdidos($cuenta, $v, array_keys($sel));
        } finally {
            @rename("$dir/ansible.out", BASE_PATH . "/storage/corridas/{$corrida}_ansible.log");
            Csd::borrarDir($dir);
        }
        $mal = count($sel) - $ok;
        return self::ACCIONES[$accion][0] . ": $ok de " . count($sel) . ' servidor(es) bien' . ($mal ? ", $mal por revisar" : '') . ($saltados ? ', ' . count($saltados) . ' saltados' : '');
    }

    /** Lee un archivo clave=valor del guion (los saltos de línea van como \037) */
    private static function leer(string $f): array
    {
        $r = []; if (!is_file($f)) return $r;
        foreach (file($f, FILE_IGNORE_NEW_LINES) as $l) if (preg_match('/^([a-z_]+)=(.*)$/s', $l, $m)) $r[$m[1]] = trim(str_replace("\037", "\n", $m[2]));
        return $r;
    }

    private static function poner(array $s, array $d): void { DB::update('parches_servidores', (int) $s['id'], $d); }

    /** Guarda el resultado de un servidor. Devuelve si quedó bien. */
    private static function guardar(array $v, array $s, string $accion, string $base, ?string $fallo, array $inv, callable $log, callable $reg, int $corrida): bool
    {
        $ah = date('Y-m-d H:i:s'); $h = $s['host']; $j = fn($x) => json_encode($x, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($accion === 'validar') {
            $d = self::leer("{$base}_validar.txt");
            if (empty($d['fin'])) { $m = $fallo ?? 'la validación no terminó'; self::poner($s, ['val_estado' => 'error', 'val' => $j(['bloqueos' => [$m]]), 'val_en' => $ah]); $reg($s, 'error', $m); $log("  ✖ $h: $m"); return false; }
            [$bl, $av] = self::dictamen($d, (int) $inv['ver'], $v);
            $e = $bl ? 'bloqueo' : ($av ? 'aviso' : 'ok');
            self::poner($s, ['val_estado' => $e, 'val' => $j(['firma' => self::firma($v), 'd' => $d, 'bloqueos' => $bl, 'avisos' => $av]), 'val_en' => $ah]);
            $t = (int) ($d['actualizar'] ?? 0) . ' por actualizar, ' . (int) ($d['instalar'] ?? 0) . ' nuevos, ' . (int) ($d['seguridad'] ?? 0) . ' de seguridad' . ($bl ? ' · BLOQUEO: ' . implode('; ', $bl) : '') . ($av ? ' · ' . implode('; ', $av) : '');
            $reg($s, $e, $t); $log(($bl ? '  ✖ ' : ($av ? '  ⚠ ' : '  ✔ ')) . "$h: $t");
            return !$bl;
        }
        if (in_array($accion, ['diagnostico', 'detener'], true)) {
            $d = self::leer("{$base}_diagnostico.txt");
            if (empty($d['fin'])) { $m = $fallo ?? 'sin respuesta'; $reg($s, 'error', $m); $log("  ✖ $h: $m"); return false; }
            $t = !empty($d['error']) ? mb_strtolower(mb_substr($d['error'], 0, 1)) . mb_substr($d['error'], 1) : "{$d['tarea']} · " . ($d['unidad'] === 'active' ? 'corriendo' : 'ya no corre (código ' . ($d['rc'] ?: '?') . ')') . ' · ' . ($d['fase'] === 'transaccion' ? 'instalando paquetes' : 'todavía sin instalar') . " · {$d['minutos']} min, {$d['sin_log']} min sin escribir en el log";
            if ($accion === 'detener') { [$r, $m] = array_pad(explode('|', trim((string) @file_get_contents("{$base}_detener.txt")), 2), 2, ''); $d['detener'] = $m ?: ($fallo ?? 'sin respuesta'); $t = $d['detener']; }
            ParchesReporte::guardarEvidencia((int) $v['id'], (int) $s['servidor_id'], 'diagnostico', base64_encode((string) gzencode($j($d), 9)));
            $ok = $accion === 'diagnostico' || str_starts_with((string) ($r ?? ''), 'SHK_DETENIDO'); $reg($s, $ok ? 'ok' : 'aviso', $t); $log(($ok ? '  ✔ ' : '  ⚠ ') . "$h: $t");
            foreach (array_filter(explode("\n", (string) ($d['procesos'] ?? ''))) as $l) $log('      ' . $l);
            return $ok;
        }
        if (is_file("{$base}_antes.txt") && ($an = self::leer("{$base}_antes.txt")) && !empty($an['fin'])
            && ($accion === 'parchar' ? empty($s['par_en']) || !$s['antes'] : !$s['antes'])) {
            ParchesReporte::guardarEvidencia((int) $v['id'], (int) $s['servidor_id'], 'antes', (string) ($an['evi'] ?? '')); unset($an['evi']);
            self::poner($s, ['antes' => $j($an)]); $s['antes'] = $j($an);
        }
        // Se parchó sin foto completa (versión anterior de Shikata, o se perdió): al menos se guarda la de antes de reiniciar
        elseif ($accion === 'reiniciar' && !empty($an['evi']) && !ParchesReporte::evidencia((int) $v['id'], (int) $s['servidor_id'], 'antes')) ParchesReporte::guardarEvidencia((int) $v['id'], (int) $s['servidor_id'], 'antes', $an['evi']);

        if (in_array($accion, ['descargar', 'parchar', 'revisar'], true)) {
            $d = self::leer("{$base}_resultado.txt");
            // «Revisar» puede encontrarse con una descarga que seguía corriendo: cuenta como descarga
            $c = ($d['tarea'] ?? ($accion === 'descargar' ? 'descargar' : 'parchar')) === 'descargar' ? 'des' : 'par';
            if ($accion === 'parchar' && $c === 'des') { $d = []; $c = 'par'; $fallo = 'lo que corrió en el servidor fue la descarga, no la instalación'; }
            if (empty($d['fin'])) {
                // Sin resultado: si se perdió la conexión a medias, en el servidor puede seguir corriendo
                $arranco = is_file("{$base}_iniciado.txt") || ($accion === 'parchar' && $fallo && str_starts_with($fallo, 'Sin conexión') && is_file("{$base}_antes.txt")) || ($accion === 'revisar' && $fallo && str_starts_with($fallo, 'Sin conexión'));
                if ($accion === 'revisar') $c = in_array($s['des_estado'], ['corriendo', 'atorado'], true) && !in_array($s['par_estado'], ['corriendo', 'atorado'], true) ? 'des' : 'par';
                $e = $arranco || !empty($d['corriendo']) ? 'corriendo' : 'error';
                $m = $e === 'corriendo' ? 'se perdió el contacto mientras corría: en el servidor puede seguir. Shikata lo vuelve a revisar solo cada ' . self::AUTO_MIN . ' minutos' : ($d['error'] ?? $fallo ?? 'sin resultado');
                if (!str_starts_with((string) $fallo, 'no se tocó')) self::poner($s, [$c . '_estado' => $e, $c => $j(['error' => $m, 'corrida' => $corrida]), $c . '_en' => $ah]);
                $st = str_starts_with((string) $fallo, 'no se tocó');
                // El seguimiento automático intenta cada pocos minutos: mientras no cambie nada no se llena el registro
                if ($accion !== 'revisar' || $e !== 'corriendo' || !$s['auto_n']) $reg($s, $st ? 'sin_tocar' : $e, $m);
                $log(($st ? '  · ' : '  ✖ ') . "$h: $m"); return false;
            }
            $ok = ($d['rc'] ?? '') === '0'; $cam = self::cambios($d['cambios'] ?? ''); $nada = !empty($d['nada']) && !$cam;
            $e = !$ok ? 'error' : ($nada ? 'nada' : 'ok');
            $logz = (string) ($d['log'] ?? ''); unset($d['log'], $d['cambios']);
            self::poner($s, [$c . '_estado' => $e, $c => $j(['firma' => self::firma($v), 'd' => $d, 'cambios' => $c === 'par' ? $cam : null, 'log' => $logz, 'corrida' => $corrida]), $c . '_en' => $ah, 'auto_n' => 0, 'auto_en' => null]);
            $t = !$ok ? 'yum/dnf terminó con código ' . ($d['rc'] !== '' ? $d['rc'] : '(se interrumpió)') . ': ' . ($d['error'] ?: 'revisa el log')
                : ($nada ? 'no había nada que actualizar' : ($c === 'des' ? 'parches descargados, sin instalar' : count($cam) . ' paquete(s) cambiaron' . ($d['historial'] ? " · historial #{$d['historial']}" : '') . (!empty($d['reinicio']) ? ' · falta reiniciar' : '')));
            $reg($s, $e, $t, $c === 'par' ? $cam : null); if ($c === 'par' && $e === 'ok') Parchado::sincronizar((int) $s['servidor_id']); $log(($ok ? '  ✔ ' : '  ✖ ') . "$h: $t");
            return $ok;
        }
        // reiniciar / verificar
        $d = self::leer("{$base}_despues.txt");
        if (empty($d['fin'])) {
            $m = $fallo ?? 'no se pudo revisar'; $c = $accion === 'reiniciar' ? 'rei' : 'ver'; $st = str_starts_with($m, 'no se tocó');
            // Se mandó reiniciar y no contestó: no es lo mismo que un error. Shikata lo sigue buscando solo
            $nv = !$st && (is_file("{$base}_reiniciando.txt") || ($accion === 'verificar' && $s['rei_estado'] === 'no_volvio'));
            if ($nv && $accion === 'verificar') { $log("  · $h: todavía no contesta"); return false; }
            if ($nv) $m = 'no regresó después del reinicio: revisa su consola' . ($s['snap_estado'] === 'ok' ? " (hay snapshot «{$s['snap_nombre']}» para regresarlo)" : '') . '. ' . $m;
            if (!$st) self::poner($s, [$c . '_estado' => $nv ? 'no_volvio' : 'error', $c => $j(['error' => $m]), $c . '_en' => $ah]);
            $reg($s, $st ? 'sin_tocar' : 'error', $m); $log("  ✖ $h: $m"); return false;
        }
        $evi = (string) ($d['evi'] ?? ''); unset($d['evi']); ParchesReporte::guardarEvidencia((int) $v['id'], (int) $s['servidor_id'], 'despues', $evi);
        $an = json_decode((string) $s['antes'], true) ?: []; $dif = self::comparar($an, $d);
        $ea = ParchesReporte::evidencia((int) $v['id'], (int) $s['servidor_id'], 'antes'); $ed = ParchesReporte::evidencia((int) $v['id'], (int) $s['servidor_id'], 'despues');
        if ($ea && $ed && $evi !== '') $dif = array_merge($dif, ParchesReporte::porRevisar(ParchesReporte::comparar($ea, $ed)));
        $e = $dif ? 'diferencias' : 'ok';
        $upd = ['ver_estado' => $e, 'ver' => $j(['d' => $d, 'dif' => $dif]), 'ver_en' => $ah];
        if ($accion === 'reiniciar') $upd += ['rei_estado' => 'ok', 'rei' => $j(['arranque' => $d['arranque'] ?? null, 'kernel' => $d['kernel'] ?? null]), 'rei_en' => $ah];
        if ($accion === 'verificar' && $s['rei_estado'] === 'no_volvio') {   // contestó: ¿de verdad reinició?
            $re = empty($an['arranque']) || ($d['arranque'] ?? '') !== $an['arranque'];
            $upd += ['rei_estado' => $re ? 'ok' : 'error', 'rei' => $j($re ? ['arranque' => $d['arranque'] ?? null, 'kernel' => $d['kernel'] ?? null] : ['error' => 'el servidor contesta pero no se reinició']), 'auto_n' => 0, 'auto_en' => null];
        }
        self::poner($s, $upd);
        $t = ($accion === 'reiniciar' ? 'reiniciado' : 'revisado') . ' · kernel ' . ($d['kernel'] ?? '?') . ($s['antes'] ? '' : ' · sin foto de antes para comparar') . ($dif ? ' · ' . implode('; ', $dif) : ($s['antes'] ? ' · igual que antes' : ''));
        $reg($s, $e, $t); $log(($dif ? '  ⚠ ' : '  ✔ ') . "$h: $t");
        return !$dif;
    }

    /** [bloqueos, avisos] a partir de la validación */
    private static function dictamen(array $d, int $ver, array $v): array
    {
        $b = $a = []; $l1 = fn($t) => mb_strimwidth(str_replace("\n", ', ', (string) $t), 0, 220, '…');
        $nube = !empty($d['rhui']); $rh = stripos($d['so'] ?? '', 'red hat') !== false;
        if ($rh && ($d['sub_rc'] ?? '1') !== '0' && !$nube) $b[] = 'sin suscripción: ' . ($l1($d['sub_error'] ?? '') ?: 'no está registrado');
        if (in_array($d['sub_estado'] ?? '', ['Invalid', 'Insufficient'], true) && !$nube) $a[] = "estado de la suscripción: {$d['sub_estado']}";
        // Registrado en un ambiente de otra versión (p. ej. un RHEL 8 en «…/rhel7»): no ve sus repositorios
        if (preg_match('/rhel[-_ ]?(\d+)/i', $d['sub_env'] ?? '', $m) && $ver && (int) $m[1] !== $ver) $b[] = "registrado en «{$d['sub_env']}» pero es RHEL $ver";
        if (!empty($d['sub_release']) && !str_contains($d['sub_release'], 'not set')) $a[] = "versión fija en {$d['sub_release']} (subscription-manager release)";
        if (empty($d['repos'])) $b[] = 'ningún repositorio habilitado';
        if (!in_array($d['check_rc'] ?? '', ['0', '100'], true)) $b[] = 'no pudo consultar los repositorios: ' . ($l1($d['check_error'] ?? '') ?: 'código ' . ($d['check_rc'] ?? '?'));
        if (!empty($d['simula_error'])) $b[] = 'la simulación falla: ' . $l1($d['simula_error']) . ($v['op']['saltar'] ? '' : ' (puedes excluir el paquete o marcar «saltar los que tengan conflicto»)');
        // La descarga tiene que caber donde va el caché (/var o /), y quedar 1 GB libre
        if (preg_match('/^([\d.]+) ?([kMG])/', $d['descarga'] ?? '', $m)) {
            $mb = (int) ceil((float) $m[1] * ['k' => 1 / 1024, 'M' => 1, 'G' => 1024][$m[2]]); $lib = [];
            foreach (explode("\n", $d['espacio'] ?? '') as $l) if (preg_match('/^(\S+) (\d+) /', $l, $x)) $lib[$x[1]] = (int) $x[2];
            $fs = isset($lib['/var']) ? '/var' : '/'; if (isset($lib[$fs]) && $lib[$fs] < $mb + 1024) $b[] = "la descarga ($mb MB) no cabe en $fs: quedan {$lib[$fs]} MB libres";
        }
        if (!empty($d['ocupado'])) $b[] = 'ya hay un yum/dnf corriendo: ' . $l1($d['ocupado']);
        foreach (explode("\n", $d['espacio'] ?? '') as $l) if (preg_match('/^(\S+) (\d+) (\S+)$/', $l, $m)) {
            if (isset(self::ESPACIO[$m[1]]) && (int) $m[2] < self::ESPACIO[$m[1]]) $b[] = "poco espacio en {$m[1]}: {$m[2]} MB libres (mínimo " . self::ESPACIO[$m[1]] . ')';
            elseif ($m[1] === '/opt' && (int) $m[2] < 2048) $a[] = "/opt con {$m[2]} MB libres";
        }
        if (!empty($d['quitar'])) $a[] = 'quitaría paquetes: ' . $l1($d['quitar']);
        if (!empty($d['cluster'])) $a[] = "nodo de cluster: {$d['cluster']}" . (!empty($d['cluster_mant']) ? ' (en mantenimiento)' : ' — SIN mantenimiento');
        if (!empty($d['fstab'])) $a[] = 'fstab con errores (no reiniciar sin corregir): ' . $l1($d['fstab']);
        if (!empty($d['apps'])) $a[] = 'bases o aplicaciones arriba: ' . $l1($d['apps']) . ' (que las bajen antes de reiniciar)';
        if (!empty($d['excluidos'])) $a[] = 'excluye paquetes por configuración: ' . $l1($d['excluidos']);
        if (!empty($d['reinicio']) && ($d['kernel_nuevo'] ?? '') !== ($d['kernel_corre'] ?? '')) $a[] = 'ya tenía un reinicio pendiente';
        return [$b, $a];
    }

    /** «-nombre.arch ver» / «+nombre.arch ver» → [[nombre, antes, después]] */
    private static function cambios(string $t): array
    {
        $x = [];
        foreach (array_filter(explode("\n", $t)) as $l) if (preg_match('/^([+-])(\S+) (\S+)$/', $l, $m)) $x[$m[2]][$m[1]][] = $m[3];
        $r = []; foreach ($x as $n => $p) $r[] = [$n, implode(', ', $p['-'] ?? []) ?: null, implode(', ', $p['+'] ?? []) ?: null];
        return $r;
    }

    /** Lo que estaba antes y ya no está (montajes, servicios, puertos) y lo que quedó en falla */
    private static function comparar(array $a, array $d): array
    {
        if (!$a) return [];
        $l = fn($x, $k) => array_filter(explode("\n", $x[$k] ?? '')); $r = [];
        foreach (['montajes' => 'faltan montajes', 'servicios' => 'servicios que ya no corren', 'puertos' => 'puertos que ya no escuchan'] as $k => $t)
            if ($f = array_filter(array_diff($l($a, $k), $l($d, $k)), fn($x) => $k !== 'servicios' || !preg_match(ParchesReporte::DEMANDA, $x))) $r[] = "$t: " . implode(', ', array_slice($f, 0, 15)) . (count($f) > 15 ? '…' : '');
        if ($f = array_diff($l($d, 'fallidos'), $l($a, 'fallidos'))) $r[] = 'servicios en falla: ' . implode(', ', array_slice($f, 0, 15));
        return $r;
    }

    // ------------------------------------------------------------------ snapshots

    /** BIOS UUID con los tres primeros grupos al revés (según la versión de hardware virtual, el SO lo ve así) */
    private static function uuidVolteado(string $u): string
    {
        $p = explode('-', $u); if (count($p) !== 5) return $u;
        foreach ([0, 1, 2] as $i) $p[$i] = implode('', array_reverse(str_split($p[$i], 2)));
        return implode('-', $p);
    }

    /** ¿Se le puede tomar snapshot desde Shikata? null = sí; si no, el motivo */
    public static function motivoSinSnapshot(array $s): ?string
    {
        $i = $s['inv']; if (!$i) return 'ya no está en el inventario';
        if ($i['g_id']) return 'VM de Google Cloud: tómalo en GCP y regístralo como manual';
        if (!$i['vm_id'] || !$i['vm'] || $i['vm_fuera']) return 'no es una VM de VMware (físico o sin ligar)';
        static $vcs = [];
        $vc = $vcs[$i['vcenter_id']] ??= DB::one('SELECT nombre, activo, permisos_total, permisos_extra FROM vcenters WHERE id = ?', [$i['vcenter_id']]) ?: ['activo' => 0, 'nombre' => '?', 'permisos_total' => null, 'permisos_extra' => null];
        if (!$vc['activo']) return "el vCenter «{$vc['nombre']}» está inactivo en Shikata";
        if ($vc['permisos_total'] !== null && !in_array('VirtualMachine.State.CreateSnapshot', json_decode((string) $vc['permisos_extra'], true) ?: [], true))
            return "la cuenta del vCenter «{$vc['nombre']}» es de solo lectura: tómalo a mano y regístralo";
        return null;
    }

    private static function snapshots(int $corrida, int $cuenta, array $v, array $srv, string $accion, callable $log, callable $reg): string
    {
        $crear = $accion === 'snapshot'; $ok = 0; $por = []; $est = [];
        $nombre = trim(preg_replace('/[^A-Za-z0-9]+/', '_', $v['folio'] ?: 'Parches_' . $v['nombre']), '_') . '_' . date('Ymd');
        foreach ($srv as $id => $s) $est["s$id"] = ['id' => $id, 'nombre' => $s['host'], 'ip' => $s['inv']['ip_acceso'] ?? '', 'estado' => 'en espera', 'pct' => 0, 'tarea' => ''];
        $pinta = fn() => Progreso::escribir($corrida, ['tipo' => 'par', 'accion' => $accion, 'fase' => self::ACCIONES[$accion][0] . '…', 'total' => count($est), 'listos' => array_values($est)]);
        $mal = function (array $s, string $m) use (&$est, $crear, $reg, $log) {
            if ($crear && $s['snap_estado'] !== 'ok') self::poner($s, ['snap_estado' => 'error', 'snap_nota' => $m, 'snap_en' => date('Y-m-d H:i:s')]);
            $est['s' . $s['servidor_id']] = ['estado' => 'error', 'pct' => 100, 'tarea' => $m] + $est['s' . $s['servidor_id']];
            $reg($s, 'error', $m); $log("  ✖ {$s['host']}: $m");
        };
        foreach ($srv as $id => $s) {
            if (!$crear) { $por[(int) $s['snap_vcenter']][] = ['id' => $id, 'moref' => $s['snap_moref'], 'bios_uuid' => DB::val('SELECT bios_uuid FROM vm_vmware WHERE vcenter_id = ? AND moref = ?', [$s['snap_vcenter'], $s['snap_moref']]), 'snapshot' => $s['snap_ref'], 'nombre' => $s['snap_nombre']]; continue; }
            if ($s['snap_estado'] === 'ok') { $ok++; $est["s$id"] = ['estado' => 'listo', 'pct' => 100, 'tarea' => 'ya tenía el de esta ventana'] + $est["s$id"]; $log("  · {$s['host']}: ya tiene el snapshot de esta ventana ({$s['snap_nombre']})"); continue; }
            if ($m = self::motivoSinSnapshot($s)) { $mal($s, $m); continue; }
            $vm = DB::one('SELECT * FROM vm_vmware WHERE id = ?', [$s['inv']['vm_id']]); $bios = strtolower((string) $vm['bios_uuid']);
            // La VM ligada tiene que ser la que se va a parchar: UUID que reportó el propio servidor al validarlo
            $u = strtolower((string) ($s['val']['d']['uuid'] ?? ''));
            if ($u === '') { $mal($s, 'valídalo primero: con eso se confirma que la VM del vCenter es este servidor'); continue; }
            if ($u !== $bios && self::uuidVolteado($u) !== $bios) { $mal($s, "la VM «{$vm['nombre']}» del vCenter no es este servidor (UUID distinto)"); continue; }
            if (DB::val('SELECT COUNT(*) FROM vm_vmware WHERE cuenta_id = ? AND id <> ? AND desaparecida_en IS NULL AND LOWER(bios_uuid) = ?', [$cuenta, $vm['id'], $bios])
                && !in_array($s['inv']['ip_acceso'], json_decode((string) $vm['ips'], true) ?: [], true)) { $mal($s, 'hay otra VM con el mismo UUID (clon) y la ligada no reporta esta IP: confirma cuál es'); continue; }
            $por[(int) $vm['vcenter_id']][] = ['id' => $id, 'moref' => $vm['moref'], 'bios_uuid' => $bios];
        }
        $pinta();
        foreach ($por as $vcId => $vms) {
            $vc = DB::one('SELECT * FROM vcenters WHERE id = ? AND cuenta_id = ?', [$vcId, $cuenta]); $faltan = array_column($vms, null, 'id');
            if (!$vc) { foreach ($faltan as $id => $_) $mal($srv[$id], 'ese vCenter ya no está en Conexiones'); continue; }
            $log("vCenter «{$vc['nombre']}»: " . count($vms) . ' VM(s)' . ($crear ? " · snapshot «{$nombre}» (sin memoria)" : ''));
            $cx = new Conexion();
            $cfg = $cx->vcenter($vc) + ['accion' => $crear ? 'crear' : 'borrar', 'nombre' => $nombre, 'descripcion' => "Shikata · {$v['nombre']}" . ($v['folio'] ? " · {$v['folio']}" : '') . ' · antes de parchar', 'vms' => $vms];
            $p = proc_open([Conexion::python(), '-I', BASE_PATH . '/bin/vmware_snapshot.py'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pp);
            if (!is_resource($p)) { foreach ($faltan as $id => $_) $mal($srv[$id], 'no se pudo ejecutar Python'); continue; }
            fwrite($pp[0], json_encode($cfg)); fclose($pp[0]); unset($cfg); $err = 'el proceso terminó sin contestar: revisa en el vCenter si quedó creado';
            while (($l = fgets($pp[1])) !== false) {
                $x = json_decode($l, true); if (!is_array($x)) continue;
                if (($x['ev'] ?? '') === 'error') { $err = $x['error']; continue; }
                $id = (int) ($x['id'] ?? 0); if (!isset($faltan[$id])) continue; $s = $srv[$id];
                if ($x['ev'] === 'avance') { $est["s$id"] = ['estado' => 'revisando', 'pct' => (int) $x['pct'], 'tarea' => $x['texto']] + $est["s$id"]; $pinta(); continue; }
                unset($faltan[$id]);
                if (!$x['ok']) { $mal($s, $x['error']); $pinta(); continue; }
                $ah = date('Y-m-d H:i:s');
                if ($crear) {
                    $pv = $x['previos'] ?? []; $m = "snapshot «{$nombre}» en «{$vc['nombre']}»" . ($pv ? ' · ya tenía otros: ' . implode(', ', array_column($pv, 'nombre')) : '');
                    self::poner($s, ['snap_estado' => 'ok', 'snap_nombre' => $nombre, 'snap_ref' => $x['snapshot'], 'snap_vcenter' => $vcId, 'snap_moref' => array_column($vms, 'moref', 'id')[$id], 'snap_nota' => $pv ? 'Ya tenía otros: ' . implode(', ', array_column($pv, 'nombre')) : null, 'snap_en' => $ah]);
                } else { $m = "snapshot «{$s['snap_nombre']}» borrado"; self::poner($s, ['snap_estado' => 'borrado', 'snap_en' => $ah]); }
                $ok++; $est["s$id"] = ['estado' => 'listo', 'pct' => 100, 'tarea' => $m] + $est["s$id"]; $reg($s, 'ok', $m); $log("  ✔ {$s['host']}: $m"); $pinta();
            }
            fclose($pp[1]); proc_close($p); unset($cx);
            foreach ($faltan as $id => $_) $mal($srv[$id], $err);
            $pinta();
        }
        return self::ACCIONES[$accion][0] . ": $ok de " . count($srv) . ' servidor(es)';
    }

    // ------------------------------------------------------------------ avance

    /** Avance por servidor de una corrida «par» (lo usa Progreso::leer) */
    public static function progreso(array $p): array
    {
        if (isset($p['listos'])) return $p['listos'];
        $ac = $p['accion'] ?? ''; $por = [];
        $ult = ['diagnostico' => 'Guardar diagnóstico', 'detener' => 'Guardar respuesta', 'validar' => 'Guardar validación', 'reiniciar' => 'Guardar la foto de después', 'verificar' => 'Guardar la foto de después'][$ac] ?? '¿Terminó bien?';
        // Peso de las tareas que no reportan avance propio (Ansible también avisa el inicio de las que se va a saltar: solo cuentan las de esta acción)
        $peso = ['validar' => ['Validar suscripción' => 35], 'parchar' => ['Foto de antes' => 2, 'Resultado' => 99], 'descargar' => ['Resultado' => 99], 'revisar' => ['Resultado' => 99], 'verificar' => ['Foto de después' => 40],
            'reiniciar' => ['Foto de antes' => 2, '¿Es seguro' => 8, 'Reiniciando' => 35, 'Foto de después' => 85]][$ac] ?? [];
        if (!empty($p['archivo']) && is_file($p['archivo'])) foreach (file($p['archivo'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $l) {
            [$h, $st, $t] = array_pad(explode("\t", $l, 3), 3, '');
            $x = $por[$h] ?? ['estado' => 'revisando', 'pct' => 1, 'tarea' => ''];
            if ($st === 'fin' || in_array($x['estado'], ['listo', 'error'], true)) continue;
            if ($st === 'avance') { [$n, $txt] = array_pad(explode('|', $t, 2), 2, ''); $x['pct'] = max($x['pct'], min(99, (int) $n)); $x['tarea'] = $txt; }
            elseif ($st === 'inicia') { foreach ($peso as $k => $n) if (str_starts_with($t, $k)) { $x['tarea'] = $t; $x['pct'] = max($x['pct'], $n); } }
            elseif ($st === 'unreachable' || $st === 'failed') $x = ['estado' => 'error', 'pct' => 100, 'tarea' => $t];
            elseif ($st === 'ok' && str_starts_with($t, $ult)) $x = ['estado' => 'listo', 'pct' => 100, 'tarea' => ''];
            $por[$h] = $x;
        }
        $r = []; foreach ($p['hosts'] ?? [] as $h => $x) $r[] = ['id' => $x['id'], 'nombre' => $x['nombre'], 'ip' => $x['ip']] + ($por[$h] ?? ['estado' => 'en espera', 'pct' => 0, 'tarea' => '']);
        return $r;
    }

    // ------------------------------------------------------------------ si algo se cuelga, y descargas programadas

    /** Aviso por los canales de Administración → Alertas. Nunca rompe la corrida. */
    public static function avisar(int $cuenta, string $titulo, string $texto): void
    {
        foreach (DB::all('SELECT * FROM alertas_canales WHERE activo = 1 AND cuenta_id = ?', [$cuenta]) as $c) {
            try { Alertas::enviar($c, ['titulo' => "Shikata · $titulo", 'resumen' => $texto, 'lineas' => [], 'url' => null, 'corrida' => null]); } catch (\Throwable $e) {}
        }
    }

    private static function avisarPerdidos(int $cuenta, array $v, array $ids): void
    {
        $l = [];
        foreach (self::servidores($cuenta, (int) $v['id']) as $id => $s) if (in_array($id, $ids, true) && !$s['auto_n']) {
            if ($s['rei_estado'] === 'no_volvio') $l[] = "{$s['host']} no regresó del reinicio";
            elseif (in_array('corriendo', [$s['des_estado'], $s['par_estado']], true)) $l[] = "{$s['host']} perdió el contacto a media tarea";
        }
        if ($l) self::avisar($cuenta, "Parches · {$v['nombre']}", implode(' · ', $l));
    }

    /** Corridas que se cortaron (reinicio de Shikata, cancelada, proceso muerto): rescata lo que alcanzó a llegar y marca lo que pudo quedar corriendo */
    private static function rescatar(): array
    {
        $out = []; Trabajos::limpiarHuerfanas();
        foreach (glob(BASE_PATH . '/storage/corridas/*_par', GLOB_ONLYDIR) ?: [] as $dir) {
            $id = (int) basename($dir); $c = DB::one('SELECT * FROM corridas WHERE id = ?', [$id]);
            if ($c && in_array($c['estado'], ['en_cola', 'corriendo'], true)) continue;
            if (!$c || $c['estado'] === 'terminada') { Csd::borrarDir($dir); continue; }   // terminó bien: solo quedó la carpeta
            $p = json_decode((string) ($c['parametros'] ?? ''), true) ?: []; $v = $c ? self::ventana((int) $c['cuenta_id'], (int) ($p['ventana_id'] ?? 0)) : null; $accion = (string) ($p['accion'] ?? ''); $n = 0;
            if ($v && isset(self::ACCIONES[$accion])) {
                $logf = BASE_PATH . "/storage/corridas/$id.log"; $log = fn(string $m) => file_put_contents($logf, '[' . date('H:i:s') . "] $m\n", FILE_APPEND); $log('Shikata rescata lo que alcanzó a llegar de esta corrida:');
                $reg = fn(array $s, string $e, string $r, ?array $cam = null) => DB::insert('parches_registro', ['cuenta_id' => $c['cuenta_id'], 'ventana_id' => $v['id'], 'ventana' => $v['nombre'], 'folio' => $v['folio'], 'servidor_id' => $s['servidor_id'], 'host' => $s['host'], 'corrida_id' => $id,
                    'accion' => $accion, 'estado' => $e, 'resumen' => mb_substr($r, 0, 1500), 'cambios' => $cam ? json_encode($cam, JSON_UNESCAPED_UNICODE) : null, 'por' => ($p['por'] ?? null)]);
                $ids = [];
                foreach (self::servidores((int) $c['cuenta_id'], (int) $v['id']) as $sid => $s) {
                    if (!$s['inv'] || !glob("$dir/rep/s{$sid}_*")) continue;
                    try { self::guardar($v, $s, $accion, "$dir/rep/s{$sid}", 'la corrida se cortó', $s['inv'], $log, $reg, $id); $n++; $ids[] = $sid; } catch (\Throwable $t) { $log('  ✖ ' . $s['host'] . ': ' . $t->getMessage()); }
                }
                self::avisarPerdidos((int) $c['cuenta_id'], $v, $ids);
            }
            Csd::borrarDir($dir); $out[] = "Parches: corrida #$id cortada, $n servidor(es) rescatados";
        }
        return $out;
    }

    /** Lo llama el programador cada minuto */
    public static function vigilar(): array
    {
        $out = self::rescatar(); $ocupada = [];
        $libre = function (int $cu) use (&$ocupada) { return empty($ocupada[$cu]) && !DB::val("SELECT 1 FROM corridas WHERE cuenta_id = ? AND tipo = 'par' AND estado IN ('en_cola','corriendo') AND json_extract(parametros, '$.accion') NOT IN ('diagnostico','detener')", [$cu]); };
        $lanza = function (array $v, string $accion, array $ids, string $por, ?int $cred) use (&$ocupada, &$out) {
            $id = Trabajos::lanzar((int) $v['cuenta_id'], 'par', ['ventana_id' => (int) $v['id'], 'accion' => $accion, 'servidores' => array_values($ids), 'credencial_id' => $cred ?: null, 'bloque' => 5, 'por' => $por]);
            $ocupada[(int) $v['cuenta_id']] = true; $out[] = "Parches «{$v['nombre']}»: " . self::ACCIONES[$accion][0] . ' en ' . count($ids) . " servidor(es), corrida #$id"; return $id;
        };
        foreach (DB::all("SELECT id, cuenta_id FROM parches_ventanas WHERE estado = 'abierta' ORDER BY id") as $x) {
            $cu = (int) $x['cuenta_id']; $v = self::ventana($cu, (int) $x['id']); $ah = date('Y-m-d H:i:s');
            try {
                // 1) Perdieron el contacto: se buscan solos
                $por = [];
                foreach (self::servidores($cu, (int) $v['id']) as $sid => $s) {
                    $cor = in_array('corriendo', [$s['des_estado'], $s['par_estado']], true); $nv = $s['rei_estado'] === 'no_volvio';
                    if (!$cor && !$nv) continue;
                    if ($s['auto_n'] >= self::AUTO_MAX) {
                        $k = $nv ? 'rei' : ($s['par_estado'] === 'corriendo' ? 'par' : 'des'); $m = $nv ? 'no regresó del reinicio en 6 horas: hay que entrar por consola' : 'sin respuesta de la tarea en 6 horas: usa «Diagnóstico» o entra por consola';
                        self::poner($s, [$k . '_estado' => $nv ? 'error' : 'atorado', $k => json_encode(['error' => $m] + $s[$k], JSON_UNESCAPED_UNICODE), 'auto_n' => 0, 'auto_en' => null]);
                        DB::insert('parches_registro', ['cuenta_id' => $cu, 'ventana_id' => $v['id'], 'ventana' => $v['nombre'], 'folio' => $v['folio'], 'servidor_id' => $sid, 'host' => $s['host'], 'accion' => $nv ? 'reiniciar' : 'revisar', 'estado' => 'atorado', 'resumen' => $m, 'por' => 'Shikata (automático)']);
                        self::avisar($cu, "Parches · {$v['nombre']}", "{$s['host']}: $m"); continue;
                    }
                    if ($s['auto_en'] && $s['auto_en'] > date('Y-m-d H:i:s', time() - self::AUTO_MIN * 60)) continue;
                    if (!$s['auto_en'] && max((string) $s['des_en'], (string) $s['par_en'], (string) $s['rei_en']) > date('Y-m-d H:i:s', time() - 120)) continue;
                    if ($s['inv'] && !$s['inv']['motivo']) $por[$nv ? 'verificar' : 'revisar'][$sid] = $s;
                }
                foreach ($por as $accion => $l) if ($libre($cu)) {
                    foreach ($l as $s) self::poner($s, ['auto_n' => (int) $s['auto_n'] + 1, 'auto_en' => $ah]);
                    $lanza($v, $accion, array_keys($l), 'Shikata (automático)', null);
                }
                // 2) Descarga programada: valida lo que falte, descarga y avisa
                if (in_array($v['pred_estado'], ['pendiente', 'validando', 'descargando'], true) && $v['pred_en'] <= $ah && $libre($cu)) $out = array_merge($out, self::predescarga($cu, $v, $lanza));
            } catch (\Throwable $e) { $out[] = "Parches «{$v['nombre']}»: " . $e->getMessage(); }
        }
        return $out;
    }

    private static function predescarga(int $cu, array $v, callable $lanza): array
    {
        $fin = function (string $e, string $nota) use ($cu, $v) {
            DB::update('parches_ventanas', (int) $v['id'], ['pred_estado' => $e, 'pred_nota' => $nota]);
            if ($e !== 'lista') self::avisar($cu, "Parches · {$v['nombre']}", "Descarga programada: $nota");
            return ["Parches «{$v['nombre']}»: descarga programada: $nota"];
        };
        // Si el programador estuvo apagado, no se arranca una descarga a deshoras
        if ($v['pred_estado'] === 'pendiente' && strtotime($v['pred_en']) < time() - 12 * 3600) return $fin('error', 'se pasó la hora por más de 12 horas y no se hizo');
        $srv = self::servidores($cu, (int) $v['id']); $firma = self::firma($v); $por = ($v['pred_por'] ?: 'Shikata') . ' (programada)'; $cred = $v['pred_cred'] ? (int) $v['pred_cred'] : null;
        $lista = fn($s) => in_array($s['des_estado'], ['ok', 'nada'], true) && ($s['des']['firma'] ?? '') === $firma;
        $faltan = array_filter($srv, fn($s) => !$lista($s) && !in_array($s['par_estado'], ['ok', 'nada', 'corriendo'], true) && $s['inv'] && !$s['inv']['motivo'] && ($v['pred_prod'] || empty($s['inv']['prod'])));
        if ($v['pred_estado'] === 'pendiente') {
            $lim = date('Y-m-d H:i:s', time() - (self::VIGENCIA_VAL * 86400 - 7200));
            $sin = array_filter($faltan, fn($s) => !in_array($s['val_estado'], ['ok', 'aviso'], true) || $s['val_en'] < $lim || ($s['val']['firma'] ?? '') !== $firma);
            if ($sin) { $lanza($v, 'validar', array_keys($sin), $por, $cred); DB::update('parches_ventanas', (int) $v['id'], ['pred_estado' => 'validando', 'pred_nota' => null]); return []; }
        }
        if ($v['pred_estado'] !== 'descargando') {
            $ok = array_filter($faltan, fn($s) => !self::candados($v, [$s['servidor_id'] => $s], 'descargar'));
            if ($ok) { $lanza($v, 'descargar', array_keys($ok), $por, $cred); DB::update('parches_ventanas', (int) $v['id'], ['pred_estado' => 'descargando', 'pred_nota' => null]); return []; }
        }
        if (array_filter($srv, fn($s) => $s['des_estado'] === 'corriendo')) return [];   // alguno perdió el contacto: se espera a saber cómo terminó
        $n = count(array_filter($srv, $lista)); $t = count($srv); $f = array_map(fn($s) => $s['host'], array_filter($srv, fn($s) => !$lista($s)));
        return $fin($n === $t ? 'lista' : 'error', "$n de $t servidores con los parches ya descargados" . ($f ? ' · faltan: ' . implode(', ', array_slice($f, 0, 15)) : ''));
    }

    // ------------------------------------------------------------------ reporte

    private static function reportePdf(int $corrida, int $cuenta, array $v, array $par, callable $log): string
    {
        $pinta = fn(string $f, int $n = 0, int $t = 1) => Progreso::escribir($corrida, ['tipo' => 'par', 'accion' => 'reporte', 'fase' => $f, 'total' => 1, 'listos' => [['id' => 0, 'nombre' => 'Reporte PDF', 'ip' => '', 'estado' => 'revisando', 'pct' => (int) (60 * $n / max(1, $t)), 'tarea' => $f]]]);
        $pinta('Juntando evidencias…');
        $r = ParchesReporte::emitir($cuenta, $v, (string) ($par['por'] ?? '') ?: null, $corrida, $log, fn($n, $t, $h) => $pinta("Juntando evidencias: $h", $n, $t));
        return "Reporte {$r['folio']} emitido · {$r['resultado']}";
    }


    public static function reporte(int $cuenta, array $v): Xlsx
    {
        $srv = self::servidores($cuenta, (int) $v['id']); $n = fn($c, $e) => count(array_filter($srv, fn($s) => in_array($s[$c], (array) $e, true)));
        $x = new Xlsx('Parches · ' . $v['nombre']);
        $x->resumen('Resumen', [['Ventana', $v['nombre']], ['CRQ / WO', $v['folio']], ['Horario', $v['inicio'] ? "{$v['inicio']} a {$v['fin']}" : null], ['Estado', $v['estado']], ['Servidores', count($srv)],
            ['Con snapshot', $n('snap_estado', ['ok', 'manual', 'borrado'])], ['Parchados', $n('par_estado', 'ok')], ['Sin nada que actualizar', $n('par_estado', 'nada')], ['Con error al parchar', $n('par_estado', 'error')],
            ['Reiniciados', $n('rei_estado', 'ok')], ['Verificados sin diferencias', $n('ver_estado', 'ok')], ['Notas', $v['notas']], ['Generado', date('Y-m-d H:i')]]);
        $x->hoja('Servidores', ['Servidor', 'IP', 'Sistema antes', 'Sistema después', 'Suscripción', 'Validación', 'Observaciones', 'Snapshot', 'Nombre del snapshot', 'Nota del snapshot', 'Descarga', 'Parche', 'Fecha del parche', 'Paquetes', 'Historial yum/dnf', 'Kernel antes', 'Kernel después', 'Reinicio', 'Verificación', 'Diferencias'],
            array_map(function ($s) { $d = $s['val']['d'] ?? []; $an = json_decode((string) $s['antes'], true) ?: []; $de = $s['ver']['d'] ?? [];
                return [$s['host'], $s['inv']['ip_acceso'] ?? null, $an['so'] ?? $d['so'] ?? null, $de['so'] ?? null, ($d['sub_env'] ?? '') ?: ($d['rhui'] ?? null), $s['val_estado'], implode('; ', array_merge($s['val']['bloqueos'] ?? [], $s['val']['avisos'] ?? [])) ?: null,
                    $s['snap_estado'], $s['snap_nombre'], $s['snap_nota'], $s['des_estado'], $s['par_estado'], substr((string) $s['par_en'], 0, 16) ?: null, count($s['par']['cambios'] ?? []), $s['par']['d']['historial'] ?? null,
                    $an['kernel'] ?? null, $de['kernel'] ?? null, substr((string) $s['rei_en'], 0, 16) ?: null, $s['ver_estado'], implode('; ', $s['ver']['dif'] ?? []) ?: null]; }, array_values($srv)), ['IP' => 'texto', 'Paquetes' => 'num']);
        $f = []; foreach ($srv as $s) foreach ($s['par']['cambios'] ?? [] as [$p, $a, $b]) $f[] = [$s['host'], $p, $a, $b, $a === null ? 'Instalado' : ($b === null ? 'Quitado' : 'Actualizado')];
        $x->hoja('Paquetes', ['Servidor', 'Paquete', 'Versión antes', 'Versión después', 'Cambio'], $f, ['Versión antes' => 'texto', 'Versión después' => 'texto']);
        $x->hoja('Registro', ['Fecha', 'Servidor', 'Acción', 'Estado', 'Resumen', 'Quién', 'Corrida'], array_map(fn($r) => [$r['fecha'], $r['host'], self::ACCIONES[$r['accion']][0] ?? $r['accion'], $r['estado'], $r['resumen'], $r['por'], $r['corrida_id']],
            DB::all('SELECT * FROM parches_registro WHERE cuenta_id = ? AND ventana_id = ? ORDER BY id', [$cuenta, $v['id']])));
        return $x;
    }
}
