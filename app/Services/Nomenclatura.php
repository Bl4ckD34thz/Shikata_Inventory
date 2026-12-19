<?php
namespace App\Services;

use App\Core\{Auth, Database as DB};

/**
 * Nomenclatura de hostnames: reemplaza el Excel donde se apartan los nombres de servidor.
 *
 * - Esquemas: cada cuenta define sus propias reglas (segmentos en orden: listas de códigos, un consecutivo numérico con rangos, texto libre).
 *   Puede haber varios a la vez (por ejemplo, el formato viejo y el nuevo); uno inactivo solo sirve para leer nombres existentes.
 * - Registro: cada nombre reservado, asignado o dado de baja, con quién, cuándo, para qué y con qué folio. Todo cambio queda en el historial.
 * - Generador: arma el nombre con los códigos y propone el siguiente consecutivo libre, contando el registro y lo que ya existe en el inventario.
 * - Cruce: lo que existe en VMware / GCP / servidores y no está registrado, y lo registrado que no aparece en ningún lado.
 * No entra a ningún servidor.
 */
final class Nomenclatura
{
    /** estado => [texto, color, ícono] */
    public const ESTADOS = [
        'reservado' => ['Reservado', 'warning', 'bookmark'],
        'asignado'  => ['Asignado', 'success', 'check-circle'],
        'baja'      => ['Baja', 'secondary', 'archive'],
    ];
    public const TIPOS = ['lista' => 'Lista de códigos', 'numero' => 'Consecutivo numérico', 'texto' => 'Texto libre'];
    /** Un reservado con más de estos días sin aparecer en el inventario sale en el cruce */
    public const DIAS_RESERVA = 30;
    private const MAX_IMPORTAR = 20000;

    /** Esquema genérico de ejemplo (se ofrece al crear el primero): País + Sitio + Sistema + Ambiente + Función + consecutivo */
    public const EJEMPLO = [
        'segmentos' => [
            ['clave' => 'pais', 'nombre' => 'País', 'tipo' => 'lista', 'valores' => [['c' => 'MX', 'd' => 'México'], ['c' => 'US', 'd' => 'Estados Unidos'], ['c' => 'CO', 'd' => 'Colombia']]],
            ['clave' => 'sitio', 'nombre' => 'Sitio', 'tipo' => 'lista', 'valores' => [['c' => 'A', 'd' => 'Centro de datos A'], ['c' => 'B', 'd' => 'Centro de datos B'], ['c' => 'C', 'd' => 'Nube']]],
            ['clave' => 'sistema', 'nombre' => 'Sistema', 'tipo' => 'lista', 'valores' => [['c' => 'L', 'd' => 'Linux'], ['c' => 'W', 'd' => 'Windows'], ['c' => 'AP', 'd' => 'Appliance']]],
            ['clave' => 'ambiente', 'nombre' => 'Ambiente', 'tipo' => 'lista', 'valores' => [['c' => 'PR', 'd' => 'Producción'], ['c' => 'QA', 'd' => 'Calidad'], ['c' => 'DV', 'd' => 'Desarrollo'], ['c' => 'DR', 'd' => 'Recuperación (DRP)']]],
            ['clave' => 'funcion', 'nombre' => 'Función', 'tipo' => 'lista', 'valores' => [['c' => 'WS', 'd' => 'Servidor web'], ['c' => 'AS', 'd' => 'Servidor de aplicación'], ['c' => 'DS', 'd' => 'Base de datos']]],
            ['clave' => 'consecutivo', 'nombre' => 'Consecutivo', 'tipo' => 'numero', 'ancho' => 4, 'rangos' => [['desde' => 1, 'hasta' => 1999, 'd' => 'Producción'], ['desde' => 2000, 'hasta' => 3999, 'd' => 'No productivo']]],
        ],
        'alcance' => ['pais', 'sitio', 'sistema', 'ambiente', 'funcion'],
    ];

    // ───────────────────────────── Esquemas ─────────────────────────────

    public static function esquemas(int $cuenta, bool $soloActivos = false): array
    {
        $r = DB::all('SELECT * FROM nomen_esquemas WHERE cuenta_id = ?' . ($soloActivos ? ' AND activo = 1' : '') . ' ORDER BY activo DESC, orden, id', [$cuenta]);
        foreach ($r as &$e) $e['def'] = json_decode($e['definicion'], true) ?: ['segmentos' => [], 'alcance' => []];
        return $r;
    }

    public static function esquema(int $cuenta, int $id): ?array
    {
        foreach (self::esquemas($cuenta) as $e) if ((int) $e['id'] === $id) return $e;
        return null;
    }

    /** Valida y limpia una definición. Lanza RuntimeException con un mensaje para la pantalla. */
    public static function normalizar(array $def): array
    {
        $segs = []; $claves = [];
        foreach ((array) ($def['segmentos'] ?? []) as $i => $s) {
            $nombre = trim((string) ($s['nombre'] ?? ''));
            if ($nombre === '') continue;
            $tipo = isset(self::TIPOS[$s['tipo'] ?? '']) ? $s['tipo'] : 'lista';
            $clave = strtolower(trim((string) ($s['clave'] ?? ''))) ?: self::slug($nombre);
            $clave = preg_replace('/[^a-z0-9_]/', '', $clave) ?: 'seg' . ($i + 1);
            for ($b = $clave, $n = 2; in_array($clave, $claves, true); $n++) $clave = $b . $n;
            $claves[] = $clave;
            $seg = ['clave' => $clave, 'nombre' => mb_substr($nombre, 0, 60), 'tipo' => $tipo];
            if ($tipo === 'lista') {
                $vals = []; $vistos = [];
                foreach ((array) ($s['valores'] ?? []) as $v) {
                    $c = strtoupper(trim((string) ($v['c'] ?? '')));
                    if ($c === '') continue;
                    if (!preg_match('/^[A-Z0-9-]{1,10}$/', $c)) throw new \RuntimeException("«{$nombre}»: el código «{$c}» solo puede llevar letras, números o guion (máximo 10).");
                    if (isset($vistos[$c])) throw new \RuntimeException("«{$nombre}»: el código «{$c}» está repetido.");
                    $vistos[$c] = 1;
                    $vals[] = ['c' => $c, 'd' => mb_substr(trim((string) ($v['d'] ?? '')), 0, 120)];
                }
                if (!$vals) throw new \RuntimeException("«{$nombre}» es una lista y no tiene ningún código.");
                $seg['valores'] = $vals;
            } elseif ($tipo === 'numero') {
                $ancho = max(1, min(8, (int) ($s['ancho'] ?? 4)));
                $max = 10 ** $ancho - 1;
                $rangos = [];
                foreach ((array) ($s['rangos'] ?? []) as $r) {
                    $d = (int) ($r['desde'] ?? 0); $h = (int) ($r['hasta'] ?? 0);
                    if ($h > $max) $h = $max;   // «8001 - 10000» con 4 dígitos llega a 9999
                    if ($d < 0 || $d > $h) throw new \RuntimeException("«{$nombre}»: el rango {$d}-{$h} no es válido.");
                    $rangos[] = ['desde' => $d, 'hasta' => $h, 'd' => mb_substr(trim((string) ($r['d'] ?? '')), 0, 80)];
                }
                $seg['ancho'] = $ancho; $seg['rangos'] = $rangos;
            } else {
                $seg['largo'] = max(1, min(20, (int) ($s['largo'] ?? 3)));
            }
            $segs[] = $seg;
        }
        if (!$segs) throw new \RuntimeException('El esquema necesita al menos un segmento.');
        if (count(array_filter($segs, fn($s) => $s['tipo'] === 'numero')) > 1) throw new \RuntimeException('Solo puede haber un consecutivo numérico por esquema.');
        $listas = array_column(array_filter($segs, fn($s) => $s['tipo'] !== 'numero'), 'clave');
        $alc = array_values(array_intersect($listas, (array) ($def['alcance'] ?? $listas)));
        return ['segmentos' => $segs, 'alcance' => $alc];
    }

    /** Del formulario (tabla de segmentos con textareas) a una definición */
    public static function desdeFormulario(array $p): array
    {
        $segs = [];
        foreach ((array) ($p['seg_nombre'] ?? []) as $i => $nombre) {
            if (trim((string) $nombre) === '') continue;   // fila vacía del formulario
            $tipo = $p['seg_tipo'][$i] ?? 'lista';
            $s = ['clave' => $p['seg_clave'][$i] ?? '', 'nombre' => $nombre, 'tipo' => $tipo, 'ancho' => $p['seg_ancho'][$i] ?? 4, 'largo' => $p['seg_ancho'][$i] ?? 3, 'alcance' => !empty($p['seg_alcance'][$i])];
            foreach (preg_split('/\R/', (string) ($p['seg_valores'][$i] ?? '')) as $l) {
                if (trim($l) === '') continue;
                if ($tipo === 'numero') {
                    if (!preg_match('/^\s*(\d+)\s*[-–a]\s*(\d+)\s*(?:[=:]\s*(.*))?$/u', $l, $m)) throw new \RuntimeException("Rango no válido: «{$l}». Usa «0001-1999 = Producción».");
                    $s['rangos'][] = ['desde' => (int) $m[1], 'hasta' => (int) $m[2], 'd' => $m[3] ?? ''];
                } else {
                    [$c, $d] = array_pad(preg_split('/\s*[=:]\s*/u', trim($l), 2), 2, '');
                    $s['valores'][] = ['c' => $c, 'd' => $d];
                }
            }
            $segs[] = $s;
        }
        $norm = self::normalizar(['segmentos' => $segs]);
        // El alcance se marca por fila; se cruza por posición (las filas vacías ya se quitaron y normalizar puede renombrar claves)
        $alc = [];
        foreach ($norm['segmentos'] as $k => $s) if ($s['tipo'] !== 'numero' && !empty($segs[$k]['alcance'])) $alc[] = $s['clave'];
        $norm['alcance'] = $alc ?: $norm['alcance'];
        return $norm;
    }

    /** Texto para el textarea de un segmento: «M = México» por línea, o «0001-1999 = Producción» */
    public static function textoSegmento(array $s): string
    {
        if ($s['tipo'] === 'numero') return implode("\n", array_map(fn($r) => sprintf('%0' . $s['ancho'] . 'd-%0' . $s['ancho'] . 'd', $r['desde'], $r['hasta']) . ($r['d'] !== '' ? ' = ' . $r['d'] : ''), $s['rangos'] ?? []));
        if ($s['tipo'] === 'lista') return implode("\n", array_map(fn($v) => $v['c'] . ($v['d'] !== '' ? ' = ' . $v['d'] : ''), $s['valores']));
        return '';
    }

    public static function guardarEsquema(int $cuenta, ?int $id, string $nombre, string $descripcion, array $def, bool $activo): int
    {
        $nombre = trim($nombre);
        if ($nombre === '') throw new \RuntimeException('Ponle nombre al esquema.');
        $def = self::normalizar($def);
        $otro = DB::val('SELECT id FROM nomen_esquemas WHERE cuenta_id = ? AND nombre = ? AND id <> ?', [$cuenta, $nombre, (int) $id]);
        if ($otro) throw new \RuntimeException("Ya hay un esquema llamado «{$nombre}».");
        $d = ['nombre' => mb_substr($nombre, 0, 80), 'descripcion' => mb_substr(trim($descripcion), 0, 500), 'definicion' => json_encode($def, JSON_UNESCAPED_UNICODE),
              'activo' => $activo ? 1 : 0, 'actualizado_en' => date('Y-m-d H:i:s'), 'actualizado_por' => self::yo()];
        if ($id) { DB::update('nomen_esquemas', $id, $d); Auth::evento('nomenclatura_esquema', "cambio: {$nombre}"); }
        else {
            $d += ['cuenta_id' => $cuenta, 'orden' => (int) DB::val('SELECT COALESCE(MAX(orden), 0) + 1 FROM nomen_esquemas WHERE cuenta_id = ?', [$cuenta])];
            $id = DB::insert('nomen_esquemas', $d); Auth::evento('nomenclatura_esquema', "alta: {$nombre}");
        }
        self::$cacheEsq = [];
        self::releer($cuenta);
        return $id;
    }

    /** Vuelve a leer los nombres del registro con los esquemas actuales (después de cambiar uno) */
    public static function releer(int $cuenta): int
    {
        $n = 0;
        DB::transaccion(function () use ($cuenta, &$n) {
            foreach (DB::all('SELECT id, hostname, esquema_id, valores FROM nomen_registros WHERE cuenta_id = ?', [$cuenta]) as $r) {
                $dec = self::decodificar($cuenta, $r['hostname']);
                $e = $dec ? (int) $dec['esquema']['id'] : null; $v = $dec ? json_encode($dec['valores'], JSON_UNESCAPED_UNICODE) : null;
                if ($e !== ($r['esquema_id'] === null ? null : (int) $r['esquema_id']) || $v !== $r['valores']) { DB::run('UPDATE nomen_registros SET esquema_id = ?, valores = ? WHERE id = ?', [$e, $v, $r['id']]); $n++; }
            }
        });
        return $n;
    }

    // ───────────────────────────── Leer y armar nombres ─────────────────────────────

    private static array $cacheEsq = [];
    private static function esqCache(int $cuenta): array { return self::$cacheEsq[$cuenta] ??= self::esquemas($cuenta); }

    /** Expresión regular del esquema; un grupo por segmento */
    public static function regex(array $def): string
    {
        $p = '';
        foreach ($def['segmentos'] as $s) {
            if ($s['tipo'] === 'lista') {
                $c = array_column($s['valores'], 'c');
                usort($c, fn($a, $b) => strlen($b) <=> strlen($a));   // «AP» antes que «A»
                $p .= '(' . implode('|', array_map(fn($x) => preg_quote($x, '/'), $c)) . ')';
            } elseif ($s['tipo'] === 'numero') $p .= '(\d{' . $s['ancho'] . '})';
            else $p .= '([A-Z0-9]{' . $s['largo'] . '})';
        }
        return '/^' . $p . '$/';
    }

    /**
     * Qué significa un hostname según el primer esquema que le queda (activos primero).
     * @return array{esquema: array, valores: array, partes: list<array{0:string,1:string,2:string}>, rango: ?string, fuera_rango: bool}|null
     */
    public static function decodificar(int $cuenta, string $hostname, ?array $esquemas = null): ?array
    {
        $h = strtoupper(trim($hostname));
        if ($h === '') return null;
        foreach ($esquemas ?? self::esqCache($cuenta) as $e) {
            if (!$e['def']['segmentos'] || !preg_match(self::regex($e['def']), $h, $m)) continue;
            $val = []; $partes = []; $rango = null; $fuera = false;
            foreach ($e['def']['segmentos'] as $i => $s) {
                $c = $m[$i + 1]; $val[$s['clave']] = $c; $desc = '';
                if ($s['tipo'] === 'lista') foreach ($s['valores'] as $v) { if ($v['c'] === $c) { $desc = $v['d']; break; } }
                if ($s['tipo'] === 'numero' && $s['rangos']) {
                    foreach ($s['rangos'] as $r) if ((int) $c >= $r['desde'] && (int) $c <= $r['hasta']) { $rango = $r['d']; break; }
                    $fuera = $rango === null; $desc = $rango ?? 'fuera de los rangos';
                }
                $partes[] = [$s['nombre'], $c, $desc];
            }
            return ['esquema' => $e, 'valores' => $val, 'partes' => $partes, 'rango' => $rango, 'fuera_rango' => $fuera];
        }
        return null;
    }

    /** Texto corto del significado: «México · Sitio A · Linux · Producción…» */
    public static function significado(?array $dec): string
    {
        return $dec ? implode(' · ', array_map(fn($p) => $p[2] !== '' ? $p[2] : $p[1], $dec['partes'])) : '';
    }

    /** Llave del alcance del consecutivo: los segmentos marcados, en orden */
    private static function llave(array $def, array $val): string
    {
        return implode('|', array_map(fn($k) => $val[$k] ?? '', $def['alcance']));
    }

    /** Arma el nombre. $num = null deja el consecutivo como ####. Lanza si un código no existe. */
    public static function componer(array $def, array $val, ?int $num = null): string
    {
        $h = '';
        foreach ($def['segmentos'] as $s) {
            $v = strtoupper(trim((string) ($val[$s['clave']] ?? '')));
            if ($s['tipo'] === 'lista') {
                if (!in_array($v, array_column($s['valores'], 'c'), true)) throw new \RuntimeException("Escoge un valor para «{$s['nombre']}».");
                $h .= $v;
            } elseif ($s['tipo'] === 'numero') $h .= $num === null ? str_repeat('#', $s['ancho']) : sprintf('%0' . $s['ancho'] . 'd', $num);
            else {
                if (!preg_match('/^[A-Z0-9]{' . $s['largo'] . '}$/', $v)) throw new \RuntimeException("«{$s['nombre']}» lleva {$s['largo']} letras o números.");
                $h .= $v;
            }
        }
        return $h;
    }

    /**
     * Los siguientes $cantidad consecutivos libres para esos códigos, dentro del rango escogido.
     * Ocupado = está en el registro (aunque sea baja: un nombre dado de baja no se recicla) o existe en el inventario.
     * @return array{hostnames: list<string>, ocupados: int, rango: array}
     */
    public static function siguiente(int $cuenta, array $esq, array $val, ?int $rango, int $cantidad = 1): array
    {
        $def = $esq['def'];
        $seg = null; foreach ($def['segmentos'] as $s) if ($s['tipo'] === 'numero') $seg = $s;
        if (!$seg) throw new \RuntimeException('Este esquema no tiene consecutivo: el nombre se arma completo con los códigos.');
        self::componer($def, $val, 0);   // valida los códigos
        $r = $seg['rangos'][$rango ?? -1] ?? ['desde' => 1, 'hasta' => 10 ** $seg['ancho'] - 1, 'd' => 'todo'];
        if ($rango === null && $seg['rangos']) {
            // Sin rango escogido: el primero cuyo texto coincide con algún código (p. ej. «Producción» con Ambiente = PR), si no el primero
            $r = $seg['rangos'][0];
            $desc = []; foreach ($def['segmentos'] as $s) if ($s['tipo'] === 'lista') foreach ($s['valores'] as $v) if ($v['c'] === strtoupper((string) ($val[$s['clave']] ?? ''))) $desc[] = mb_strtolower($v['d']);
            foreach ($seg['rangos'] as $x) if ($x['d'] !== '' && in_array(mb_strtolower($x['d']), $desc, true)) { $r = $x; break; }
        }
        $llave = self::llave($def, array_map('strtoupper', $val));
        $usados = [];
        $nombres = array_column(DB::all('SELECT hostname FROM nomen_registros WHERE cuenta_id = ?', [$cuenta]), 'hostname');
        $nombres = array_merge($nombres, array_keys(self::inventario($cuenta)));
        $re = self::regex($def); $pos = array_search($seg['clave'], array_column($def['segmentos'], 'clave'), true);
        foreach ($nombres as $h) {
            if (!preg_match($re, strtoupper($h), $m)) continue;
            $v = []; foreach ($def['segmentos'] as $i => $s) $v[$s['clave']] = $m[$i + 1];
            if (self::llave($def, $v) === $llave) $usados[(int) $m[$pos + 1]] = true;
        }
        $libres = [];
        // Nunca se propone el 0 (…0000): aunque el rango empiece ahí, ese nombre confunde
        for ($n = max(1, $r['desde']); $n <= $r['hasta'] && count($libres) < $cantidad; $n++) if (!isset($usados[$n])) $libres[] = self::componer($def, $val, $n);
        if (count($libres) < $cantidad) throw new \RuntimeException("Ya no hay {$cantidad} consecutivo(s) libre(s) en el rango «{$r['d']}» ({$r['desde']}-{$r['hasta']}).");
        return ['hostnames' => $libres, 'ocupados' => count(array_filter(array_keys($usados), fn($n) => $n >= $r['desde'] && $n <= $r['hasta'])), 'rango' => $r];
    }

    // ───────────────────────────── Registro ─────────────────────────────

    /** Filtros: q, estado, grupo, esquema (id | «ninguno»), problema (no_cuadra | fuera_rango) */
    public static function registros(int $cuenta, array $f = []): array
    {
        $w = ['cuenta_id = ?']; $p = [$cuenta];
        if (($f['estado'] ?? '') !== '' && isset(self::ESTADOS[$f['estado']])) { $w[] = 'estado = ?'; $p[] = $f['estado']; }
        if (($f['grupo'] ?? '') !== '') { $w[] = "COALESCE(grupo, '') = ?"; $p[] = $f['grupo'] === '—' ? '' : $f['grupo']; }
        if (($f['esquema'] ?? '') === 'ninguno') $w[] = 'esquema_id IS NULL';
        elseif ((int) ($f['esquema'] ?? 0)) { $w[] = 'esquema_id = ?'; $p[] = (int) $f['esquema']; }
        if (($q = trim((string) ($f['q'] ?? ''))) !== '') {
            $w[] = "(hostname LIKE ? OR descripcion LIKE ? OR ticket LIKE ? OR solicitante LIKE ? OR notas LIKE ?)";
            array_push($p, ...array_fill(0, 5, '%' . $q . '%'));
        }
        $filas = DB::all('SELECT * FROM nomen_registros WHERE ' . implode(' AND ', $w) . ' ORDER BY hostname COLLATE NOCASE', $p);
        foreach ($filas as &$r) { $r['dec'] = self::decodificar($cuenta, $r['hostname']); }
        unset($r);
        if (($f['problema'] ?? '') === 'no_cuadra') $filas = array_values(array_filter($filas, fn($r) => !$r['dec']));
        if (($f['problema'] ?? '') === 'fuera_rango') $filas = array_values(array_filter($filas, fn($r) => $r['dec'] && $r['dec']['fuera_rango']));
        return $filas;
    }

    public static function registro(int $cuenta, int $id): ?array
    {
        $r = DB::one('SELECT * FROM nomen_registros WHERE cuenta_id = ? AND id = ?', [$cuenta, $id]);
        if ($r) $r['dec'] = self::decodificar($cuenta, $r['hostname']);
        return $r;
    }

    public static function resumen(int $cuenta): array
    {
        $r = ['total' => 0, 'reservado' => 0, 'asignado' => 0, 'baja' => 0, 'no_cuadra' => 0, 'fuera_rango' => 0, 'grupos' => []];
        foreach (DB::all('SELECT hostname, estado, grupo FROM nomen_registros WHERE cuenta_id = ?', [$cuenta]) as $x) {
            $r['total']++; $r[$x['estado']]++;
            $g = (string) ($x['grupo'] ?? ''); $r['grupos'][$g === '' ? '—' : $g] = ($r['grupos'][$g === '' ? '—' : $g] ?? 0) + 1;
            $d = self::decodificar($cuenta, $x['hostname']);
            if (!$d) $r['no_cuadra']++; elseif ($d['fuera_rango']) $r['fuera_rango']++;
        }
        ksort($r['grupos'], SORT_NATURAL | SORT_FLAG_CASE);
        return $r;
    }

    private const CAMPOS = ['grupo' => 'Grupo', 'descripcion' => 'Descripción', 'ticket' => 'Folio', 'solicitante' => 'Solicitante', 'notas' => 'Notas'];

    private static function limpiar(array $d): array
    {
        $o = [];
        foreach (self::CAMPOS as $k => $_) if (array_key_exists($k, $d)) { $v = trim((string) $d[$k]); $o[$k] = $v === '' ? null : mb_substr($v, 0, $k === 'notas' ? 2000 : 300); }
        return $o;
    }

    /** Alta de un nombre (que ya existe o que se aparta a mano). Lanza si ya está registrado. */
    public static function alta(int $cuenta, string $hostname, string $estado, array $datos, string $accion = 'alta'): int
    {
        $h = strtoupper(trim($hostname));
        if (!preg_match('/^[A-Z0-9][A-Z0-9-]{0,62}$/', $h)) throw new \RuntimeException("«{$hostname}» no es un hostname válido (letras, números y guion; máximo 63).");
        if (!isset(self::ESTADOS[$estado])) $estado = 'asignado';
        $ya = DB::one('SELECT estado FROM nomen_registros WHERE cuenta_id = ? AND hostname = ?', [$cuenta, $h]);
        if ($ya) throw new \RuntimeException("{$h} ya está registrado (" . self::ESTADOS[$ya['estado']][0] . ').');
        $dec = self::decodificar($cuenta, $h);
        $id = DB::insert('nomen_registros', self::limpiar($datos) + ['cuenta_id' => $cuenta, 'hostname' => $h, 'estado' => $estado, 'esquema_id' => $dec ? $dec['esquema']['id'] : null,
            'valores' => $dec ? json_encode($dec['valores'], JSON_UNESCAPED_UNICODE) : null, 'creado_por' => self::yo()]);
        $extra = array_filter([self::ESTADOS[$estado][0], ($datos['ticket'] ?? '') ?: null, ($datos['descripcion'] ?? '') ?: null, $dec ? null : 'no sigue ningún esquema']);
        self::hist($cuenta, $id, $h, $accion, implode(' · ', $extra));
        return $id;
    }

    /** Aparta los siguientes consecutivos libres. Todo en una transacción para que dos personas no se lleven el mismo. */
    public static function reservar(int $cuenta, int $esquemaId, array $val, ?int $rango, int $cantidad, array $datos, string $estado = 'reservado'): array
    {
        $esq = self::esquema($cuenta, $esquemaId);
        if (!$esq || !$esq['activo']) throw new \RuntimeException('Ese esquema no existe o está inactivo.');
        $cantidad = max(1, min(50, $cantidad));
        return DB::transaccion(function () use ($cuenta, $esq, $val, $rango, $cantidad, $datos, $estado) {
            $hs = self::tieneNumero($esq['def']) ? self::siguiente($cuenta, $esq, $val, $rango, $cantidad)['hostnames'] : [self::componer($esq['def'], $val)];
            foreach ($hs as $h) self::alta($cuenta, $h, $estado, $datos, $estado === 'reservado' ? 'reserva' : 'alta');
            Auth::evento('nomenclatura_reserva', implode(', ', $hs));
            return $hs;
        });
    }

    public static function tieneNumero(array $def): bool { return (bool) array_filter($def['segmentos'], fn($s) => $s['tipo'] === 'numero'); }

    /** Cambia datos, estado o el nombre mismo (corregir un error de dedo). Guarda qué cambió. */
    public static function actualizar(int $cuenta, int $id, array $d): void
    {
        $r = self::registro($cuenta, $id);
        if (!$r) throw new \RuntimeException('Ese registro no existe.');
        $nuevo = self::limpiar($d);
        if (isset($d['estado']) && isset(self::ESTADOS[$d['estado']])) $nuevo['estado'] = $d['estado'];
        $h = strtoupper(trim((string) ($d['hostname'] ?? $r['hostname'])));
        if ($h !== strtoupper($r['hostname'])) {
            if (!preg_match('/^[A-Z0-9][A-Z0-9-]{0,62}$/', $h)) throw new \RuntimeException("«{$h}» no es un hostname válido.");
            if (DB::val('SELECT 1 FROM nomen_registros WHERE cuenta_id = ? AND hostname = ? AND id <> ?', [$cuenta, $h, $id])) throw new \RuntimeException("{$h} ya está registrado.");
            $nuevo['hostname'] = $h;
            $dec = self::decodificar($cuenta, $h);
            $nuevo['esquema_id'] = $dec ? $dec['esquema']['id'] : null; $nuevo['valores'] = $dec ? json_encode($dec['valores'], JSON_UNESCAPED_UNICODE) : null;
        }
        $cambios = [];
        foreach ($nuevo as $k => $v) {
            if (in_array($k, ['esquema_id', 'valores'], true) || (string) $v === (string) $r[$k]) continue;
            $et = $k === 'hostname' ? 'Nombre' : ($k === 'estado' ? 'Estado' : self::CAMPOS[$k]);
            $a = $k === 'estado' ? self::ESTADOS[$r[$k]][0] : ((string) $r[$k] === '' ? '(vacío)' : $r[$k]);
            $b = $k === 'estado' ? self::ESTADOS[$v][0] : ((string) $v === '' ? '(vacío)' : $v);
            $cambios[] = "{$et}: " . mb_strimwidth((string) $a, 0, 80, '…') . ' → ' . mb_strimwidth((string) $b, 0, 80, '…');
        }
        if (!$cambios) return;
        DB::update('nomen_registros', $id, $nuevo + ['actualizado_en' => date('Y-m-d H:i:s'), 'actualizado_por' => self::yo()]);
        $acc = isset($nuevo['estado']) && $nuevo['estado'] !== $r['estado'] ? ($nuevo['estado'] === 'baja' ? 'baja' : ($r['estado'] === 'baja' ? 'reactivado' : 'cambio')) : 'cambio';
        self::hist($cuenta, $id, $nuevo['hostname'] ?? $r['hostname'], $acc, implode('; ', $cambios));
    }

    /** Cambio de estado de varios a la vez (con folio y nota opcionales) */
    public static function cambiarEstado(int $cuenta, array $ids, string $estado, string $ticket = '', string $nota = ''): int
    {
        if (!isset(self::ESTADOS[$estado])) throw new \RuntimeException('Estado no válido.');
        $n = 0;
        DB::transaccion(function () use ($cuenta, $ids, $estado, $ticket, $nota, &$n) {
            foreach (array_unique(array_map('intval', $ids)) as $id) {
                $r = self::registro($cuenta, $id);
                if (!$r || ($r['estado'] === $estado && $ticket === '')) continue;
                $d = ['estado' => $estado];
                if ($ticket !== '') $d['ticket'] = $ticket;
                if ($nota !== '') $d['notas'] = trim(($r['notas'] ? $r['notas'] . "\n" : '') . date('Y-m-d') . ' ' . $nota);
                self::actualizar($cuenta, $id, $d); $n++;
            }
        });
        if ($n) Auth::evento('nomenclatura_estado', "{$n} → {$estado}");
        return $n;
    }

    public static function borrar(int $cuenta, int $id, string $motivo): void
    {
        $r = self::registro($cuenta, $id);
        if (!$r) return;
        DB::run('DELETE FROM nomen_registros WHERE id = ?', [$id]);
        self::hist($cuenta, $id, $r['hostname'], 'borrado', trim('Estaba ' . self::ESTADOS[$r['estado']][0] . ($motivo !== '' ? ". Motivo: {$motivo}" : '')));
        Auth::evento('nomenclatura_borrado', $r['hostname']);
    }

    public static function historial(int $cuenta, ?int $registro = null, ?string $hostname = null, int $limite = 500): array
    {
        if ($registro) return DB::all('SELECT * FROM nomen_historial WHERE cuenta_id = ? AND (registro_id = ? OR hostname = ?) ORDER BY id DESC LIMIT ' . $limite, [$cuenta, $registro, (string) $hostname]);
        return DB::all('SELECT * FROM nomen_historial WHERE cuenta_id = ? ORDER BY id DESC LIMIT ' . $limite, [$cuenta]);
    }

    private static function hist(int $cuenta, int $id, string $h, string $accion, string $detalle): void
    {
        DB::insert('nomen_historial', ['cuenta_id' => $cuenta, 'registro_id' => $id, 'hostname' => $h, 'accion' => $accion, 'detalle' => $detalle, 'usuario' => self::yo()]);
    }

    private static function yo(): string { return (string) (Auth::usuario()['usuario'] ?? 'sistema'); }
    private static function slug(string $t): string { return trim(preg_replace('/[^a-z0-9]+/', '_', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $t) ?: $t)), '_'); }

    // ───────────────────────────── Cruce con el inventario ─────────────────────────────

    /**
     * Todos los nombres que existen hoy en Shikata: servidores, VMs de VMware y de GCP.
     * Del nombre de la VM se toma también lo que va antes de «_», espacio o paréntesis (APPSRV01_CAMBIO123 → APPSRV01).
     * @return array<string, array{fuentes: list<string>, sistema: string, detalle: string, sid: ?int}>
     */
    public static function inventario(int $cuenta): array
    {
        static $cache = [];
        if (isset($cache[$cuenta])) return $cache[$cuenta];
        $o = [];
        $add = function (?string $n, string $fuente, string $sis, string $det, ?int $sid = null) use (&$o) {
            $n = trim((string) $n);
            if ($n === '') return;
            $k = host_clave($n);
            $cands = [$k];
            if (preg_match('/^([A-Z0-9-]+)[_ (]/', $k, $m)) $cands[] = $m[1];
            foreach (array_unique($cands) as $c) {
                if (!preg_match('/^[A-Z0-9][A-Z0-9-]{1,62}$/', $c)) continue;
                $x = &$o[$c];
                $x ??= ['fuentes' => [], 'sistema' => $sis, 'detalle' => $det, 'sid' => $sid];
                if (!in_array($fuente, $x['fuentes'], true)) $x['fuentes'][] = $fuente;
                if ($sid && !$x['sid']) { $x['sid'] = $sid; $x['sistema'] = $sis; }
                unset($x);
            }
        };
        $sisMap = Sistema::mapa($cuenta);
        foreach (DB::all('SELECT id, hostname, ip_acceso, so FROM servidores WHERE cuenta_id = ?', [$cuenta]) as $s)
            $add($s['hostname'], 'Servidores', $sisMap[$s['id']] ?? 'linux', trim(($s['ip_acceso'] ?? '') . ' · ' . ($s['so'] ?? ''), ' ·'), (int) $s['id']);
        foreach (DB::all('SELECT nombre, dns_name, power, os_vmware, ip_primaria FROM vm_vmware WHERE cuenta_id = ?', [$cuenta]) as $v) {
            $sis = stripos((string) $v['os_vmware'], 'windows') !== false ? 'windows' : 'linux';
            $det = trim(($v['ip_primaria'] ?? '') . ' · ' . ($v['power'] === 'poweredOn' ? 'encendida' : 'apagada'), ' ·');
            $add($v['nombre'], 'VMware', $sis, $det);
            if ($v['dns_name']) $add($v['dns_name'], 'VMware', $sis, $det);
        }
        foreach (DB::all('SELECT nombre, hostname, ip_primaria, estado, proyecto, os_largo FROM vm_gcp WHERE cuenta_id = ?', [$cuenta]) as $g) {
            $sis = stripos((string) $g['os_largo'], 'windows') !== false ? 'windows' : 'linux';
            $det = trim(($g['ip_primaria'] ?? '') . ' · ' . ($g['proyecto'] ?? ''), ' ·');
            $add($g['nombre'], 'GCP', $sis, $det);
            if ($g['hostname']) $add($g['hostname'], 'GCP', $sis, $det);
        }
        return $cache[$cuenta] = $o;
    }

    /** Diferencias entre el registro y el inventario. $sis filtra lo que sale del inventario (linux | windows | todos). */
    public static function cruce(int $cuenta, string $sis = 'todos'): array
    {
        $inv = self::inventario($cuenta);
        $reg = [];
        foreach (DB::all('SELECT * FROM nomen_registros WHERE cuenta_id = ?', [$cuenta]) as $r) $reg[strtoupper($r['hostname'])] = $r;
        $enSis = fn($i) => $sis === 'todos' || $i['sistema'] === $sis;
        $o = ['sin_registro' => [], 'no_existe' => [], 'reservado_existe' => [], 'reserva_vieja' => [], 'baja_existe' => []];
        foreach ($inv as $h => $i) {
            if (!$enSis($i)) continue;
            $r = $reg[$h] ?? null;
            if (!$r) {
                // Lo que se sacó del nombre de la VM (antes del «_») solo cuenta si sigue un esquema: evita «VM» de «VM_PRUEBA»
                $dec = self::decodificar($cuenta, $h);
                $o['sin_registro'][] = ['hostname' => $h, 'inv' => $i, 'dec' => $dec];
            } elseif ($r['estado'] === 'reservado') $o['reservado_existe'][] = $r + ['inv' => $i];
            elseif ($r['estado'] === 'baja') $o['baja_existe'][] = $r + ['inv' => $i];
        }
        $limite = date('Y-m-d H:i:s', strtotime('-' . self::DIAS_RESERVA . ' days'));
        foreach ($reg as $h => $r) {
            if (isset($inv[$h])) continue;
            if ($r['estado'] === 'asignado') $o['no_existe'][] = $r;
            elseif ($r['estado'] === 'reservado' && $r['creado_en'] < $limite) $o['reserva_vieja'][] = $r;
        }
        // Primero los que siguen la nomenclatura: son los que casi seguro hay que registrar
        usort($o['sin_registro'], fn($a, $b) => [!$a['dec'], $a['hostname']] <=> [!$b['dec'], $b['hostname']]);
        return $o;
    }

    // ───────────────────────────── Importar (Excel / CSV) ─────────────────────────────

    /** Encabezados que se reconocen (sin acentos, minúsculas) */
    private const COLUMNAS = [
        'hostname' => ['hostname', 'host', 'nombre', 'servidor', 'server', 'nombre del servidor', 'equipo'],
        'descripcion' => ['observaciones', 'descripcion', 'aplicacion', 'aplicativo', 'uso', 'comentarios', 'funcion', 'servicio', 'description'],
        'ticket' => ['ticket', 'folio', 'crq', 'wo', 'cambio', 'solicitud', 'requerimiento', 'orden'],
        'estado' => ['estado', 'estatus', 'status'],
        'solicitante' => ['solicitante', 'responsable', 'dueno', 'owner', 'solicito'],
        'notas' => ['notas', 'nota', 'comentario adicional'],
    ];

    /**
     * Lee el archivo y arma el plan: qué entra, qué ya estaba, repetidos y vacíos. No escribe nada.
     * @return array{filas: list<array>, nuevos: int, existentes: list<string>, repetidos: list<string>, vacias: int, no_cuadran: list<string>, hojas: array, error: ?string}
     */
    public static function planImportar(int $cuenta, string $archivo, string $nombre, string $grupoDef = ''): array
    {
        $ext = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));
        $hojas = $ext === 'xlsx' || $ext === 'xlsm' ? self::leerXlsx($archivo) : ['' => self::leerCsv($archivo)];
        $plan = ['filas' => [], 'nuevos' => 0, 'existentes' => [], 'repetidos' => [], 'vacias' => 0, 'no_cuadran' => [], 'hojas' => [], 'error' => null];
        $ya = array_flip(array_map('strtoupper', array_column(DB::all('SELECT hostname FROM nomen_registros WHERE cuenta_id = ?', [$cuenta]), 'hostname')));
        $vistos = [];
        foreach ($hojas as $hoja => $filas) {
            [$fila0, $mapa, $extras] = self::encabezados($filas);
            $grupo = $hoja !== '' ? $hoja : ($grupoDef !== '' ? $grupoDef : pathinfo($nombre, PATHINFO_FILENAME));
            if ($mapa === null) { $plan['hojas'][$hoja ?: $nombre] = ['usada' => false, 'motivo' => 'sin columna «Hostname»']; continue; }
            $n = 0;
            foreach (array_slice($filas, $fila0 + 1) as $f) {
                $h = strtoupper(trim((string) ($f[$mapa['hostname']] ?? '')));
                if ($h === '' || in_array(self::norm($h), self::COLUMNAS['hostname'], true)) { if (array_filter($f, fn($x) => trim((string) $x) !== '')) $plan['vacias']++; continue; }
                $h = preg_replace('/\s+/', '', $h);
                if (isset($vistos[$h])) { $plan['repetidos'][] = $h . ' (' . ($hoja ?: 'archivo') . ')'; continue; }
                $vistos[$h] = true;
                if (isset($ya[$h])) { $plan['existentes'][] = $h; continue; }
                $d = ['hostname' => $h, 'grupo' => $grupo];
                foreach (['descripcion', 'ticket', 'solicitante', 'notas'] as $k) if (isset($mapa[$k])) $d[$k] = trim((string) ($f[$mapa[$k]] ?? ''));
                $otras = [];
                foreach ($extras as $col => $et) if (trim((string) ($f[$col] ?? '')) !== '') $otras[] = "{$et}: " . trim((string) $f[$col]);
                if ($otras) $d['notas'] = trim(($d['notas'] ?? '') . "\n" . implode("\n", $otras));
                $d['estado'] = self::estadoDeTexto(isset($mapa['estado']) ? (string) ($f[$mapa['estado']] ?? '') : '');
                if (!self::decodificar($cuenta, $h)) $plan['no_cuadran'][] = $h;
                $plan['filas'][] = $d; $n++;
            }
            $plan['hojas'][$hoja ?: $nombre] = ['usada' => true, 'filas' => $n, 'columnas' => array_merge(array_map(fn($k) => self::etiquetaCol($k), array_keys($mapa)), array_values($extras))];
            if (count($plan['filas']) > self::MAX_IMPORTAR) { $plan['error'] = 'El archivo trae más de ' . self::MAX_IMPORTAR . ' nombres.'; break; }
        }
        $plan['nuevos'] = count($plan['filas']);
        if (!$plan['nuevos'] && !$plan['existentes'] && !$plan['error']) $plan['error'] = 'No encontré ninguna columna «Hostname» con nombres.';
        return $plan;
    }

    public static function aplicarImportacion(int $cuenta, array $filas, string $archivo): int
    {
        $n = 0;
        DB::transaccion(function () use ($cuenta, $filas, $archivo, &$n) {
            foreach ($filas as $d) {
                if (DB::val('SELECT 1 FROM nomen_registros WHERE cuenta_id = ? AND hostname = ?', [$cuenta, $d['hostname']])) continue;
                self::alta($cuenta, $d['hostname'], $d['estado'] ?? 'asignado', $d, 'importado');
                $n++;
            }
        });
        Auth::evento('nomenclatura_importar', "{$n} nombre(s) de {$archivo}");
        return $n;
    }

    private static function etiquetaCol(string $k): string { return ['hostname' => 'Hostname', 'descripcion' => 'Descripción', 'ticket' => 'Folio', 'estado' => 'Estado', 'solicitante' => 'Solicitante', 'notas' => 'Notas'][$k] ?? $k; }

    private static function estadoDeTexto(string $t): string
    {
        $t = self::norm($t);
        if ($t === '') return 'asignado';
        if (preg_match('/baja|liberad|eliminad|borrad|retirad|decom/', $t)) return 'baja';
        if (preg_match('/reserv|apartad|pendiente/', $t)) return 'reservado';
        return 'asignado';
    }

    private static function norm(string $t): string
    {
        $t = mb_strtolower(trim($t));
        return trim(preg_replace('/\s+/', ' ', strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', 'ü' => 'u'])));
    }

    /**
     * Busca en las primeras 15 filas la que tiene «Hostname». Mapea las columnas conocidas; las demás con encabezado
     * que están a la derecha del hostname se guardan en Notas (a la izquierda suelen ir los códigos, que salen del nombre).
     * @return array{0:int, 1:?array, 2:array}
     */
    private static function encabezados(array $filas): array
    {
        foreach (array_slice($filas, 0, 15, true) as $i => $f) {
            $mapa = [];
            foreach ($f as $col => $v) {
                $n = self::norm((string) $v);
                foreach (self::COLUMNAS as $k => $alias) if (!isset($mapa[$k]) && in_array($n, $alias, true)) { $mapa[$k] = $col; break; }
            }
            if (!isset($mapa['hostname'])) continue;
            $extras = [];
            $usadas = array_values($mapa);
            $max = 0; foreach ($filas as $x) $max = max($max, $x ? max(array_keys($x)) : 0);
            for ($c = $mapa['hostname'] + 1; $c <= $max; $c++) {
                if (in_array($c, $usadas, true)) continue;
                $hay = false; foreach (array_slice($filas, $i + 1) as $x) if (trim((string) ($x[$c] ?? '')) !== '') { $hay = true; break; }
                if ($hay) $extras[$c] = trim((string) ($f[$c] ?? '')) !== '' ? trim((string) $f[$c]) : 'Columna ' . self::letra($c);
            }
            return [$i, $mapa, $extras];
        }
        return [0, null, []];
    }

    private static function letra(int $i): string { $s = ''; for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s; return $s; }

    /** CSV con , ; o tabulador; si no viene en UTF-8 (Excel en español guarda en Windows-1252) se convierte */
    private static function leerCsv(string $archivo): array
    {
        $txt = (string) file_get_contents($archivo, false, null, 0, 20 * 1024 * 1024);
        $txt = preg_replace('/^\xEF\xBB\xBF/', '', $txt);
        if (!mb_check_encoding($txt, 'UTF-8')) $txt = mb_convert_encoding($txt, 'UTF-8', 'Windows-1252');
        $primera = strtok($txt, "\n");
        $sep = ','; $max = -1;
        foreach ([',', ';', "\t", '|'] as $s) if (($c = substr_count((string) $primera, $s)) > $max) { $max = $c; $sep = $s; }
        $o = [];
        $fh = fopen('php://memory', 'r+'); fwrite($fh, $txt); rewind($fh);
        while (($f = fgetcsv($fh, 0, $sep, '"', '')) !== false) $o[] = $f;
        fclose($fh);
        return $o;
    }

    /**
     * Lector mínimo de .xlsx (sin librerías): hoja => filas (índice de columna desde 0 => texto).
     * Toma el valor ya calculado de las fórmulas (CONCAT…). Con límites contra archivos inflados.
     */
    public static function leerXlsx(string $archivo): array
    {
        $z = new \ZipArchive();
        if ($z->open($archivo) !== true) throw new \RuntimeException('El archivo no es un Excel (.xlsx) válido.');
        $total = 0;
        for ($i = 0; $i < $z->numFiles; $i++) $total += (int) ($z->statIndex($i)['size'] ?? 0);
        if ($total > 150 * 1024 * 1024) { $z->close(); throw new \RuntimeException('El Excel descomprimido pesa demasiado.'); }
        $xml = function (string $p) use ($z) { $t = $z->getFromName($p); return $t === false ? null : simplexml_load_string($t, 'SimpleXMLElement', LIBXML_NONET | LIBXML_COMPACT); };
        $ss = [];
        if ($s = $xml('xl/sharedStrings.xml')) foreach ($s->si as $si) {
            $t = isset($si->t) ? (string) $si->t : '';
            if (isset($si->r)) { $t = ''; foreach ($si->r as $r) $t .= (string) $r->t; }
            $ss[] = $t;
        }
        $wb = $xml('xl/workbook.xml'); $rels = $xml('xl/_rels/workbook.xml.rels');
        if (!$wb || !$rels) { $z->close(); throw new \RuntimeException('El Excel no trae hojas.'); }
        $dest = []; foreach ($rels->Relationship as $r) $dest[(string) $r['Id']] = (string) $r['Target'];
        $o = [];
        foreach ($wb->sheets->sheet as $sh) {
            $rid = (string) $sh->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            $t = ltrim($dest[$rid] ?? '', '/'); $t = str_starts_with($t, 'xl/') ? $t : 'xl/' . $t;
            $hx = $xml($t);
            if (!$hx || !isset($hx->sheetData)) continue;
            $filas = [];
            foreach ($hx->sheetData->row as $row) {
                $f = [];
                foreach ($row->c as $c) {
                    $ref = (string) $c['r'];
                    $col = 0; foreach (str_split(preg_replace('/\d/', '', $ref)) as $ch) $col = $col * 26 + ord($ch) - 64;
                    $tipo = (string) $c['t'];
                    if ($tipo === 's') $v = $ss[(int) $c->v] ?? '';
                    elseif ($tipo === 'inlineStr') $v = (string) ($c->is->t ?? '');
                    else $v = (string) $c->v;
                    $f[$col - 1] = $v;
                }
                $filas[(int) $row['r'] - 1] = $f;
            }
            ksort($filas);
            $o[(string) $sh['name']] = array_values($filas);
        }
        $z->close();
        return $o;
    }

    // ───────────────────────────── Reporte ─────────────────────────────

    public static function excel(int $cuenta, array $filas): Xlsx
    {
        $x = new Xlsx('Nomenclatura de hostnames');
        $res = self::resumen($cuenta);
        $x->resumen('Resumen', [['Generado', date('Y-m-d H:i')], ['Nombres registrados', $res['total']], ['Asignados', $res['asignado']], ['Reservados', $res['reservado']],
            ['Dados de baja', $res['baja']], ['No siguen ningún esquema', $res['no_cuadra']], ['Consecutivo fuera de rango', $res['fuera_rango']]],
            ['Grupo', 'Nombres'], array_map(fn($g, $n) => [$g, $n], array_keys($res['grupos']), $res['grupos']));
        $enc = ['Hostname', 'Estado', 'Grupo', 'Descripción', 'Folio', 'Solicitante', 'Esquema', 'Significado', 'Alta', 'Alta por', 'Último cambio', 'Notas'];
        $fila = fn($r) => [$r['hostname'], self::ESTADOS[$r['estado']][0], $r['grupo'], $r['descripcion'], $r['ticket'], $r['solicitante'],
            $r['dec']['esquema']['nombre'] ?? '(no sigue ningún esquema)', self::significado($r['dec']), $r['creado_en'], $r['creado_por'], $r['actualizado_en'], $r['notas']];
        $porGrupo = [];
        foreach ($filas as $r) $porGrupo[(string) ($r['grupo'] ?? '') ?: 'Sin grupo'][] = $fila($r);
        if (count($porGrupo) > 1) $x->hoja('Todos', $enc, array_map($fila, $filas));
        foreach ($porGrupo as $g => $fs) $x->hoja(mb_substr($g, 0, 31), $enc, $fs);
        $esq = [];
        foreach (self::esquemas($cuenta) as $e) foreach ($e['def']['segmentos'] as $i => $s) {
            if ($s['tipo'] === 'lista') foreach ($s['valores'] as $v) $esq[] = [$e['nombre'], $i + 1, $s['nombre'], $v['c'], $v['d']];
            elseif ($s['tipo'] === 'numero') { foreach ($s['rangos'] ?: [['desde' => 0, 'hasta' => 10 ** $s['ancho'] - 1, 'd' => '']] as $r) $esq[] = [$e['nombre'], $i + 1, $s['nombre'], sprintf('%0' . $s['ancho'] . 'd-%0' . $s['ancho'] . 'd', $r['desde'], $r['hasta']), $r['d']]; }
            else $esq[] = [$e['nombre'], $i + 1, $s['nombre'], str_repeat('X', $s['largo']), 'Texto libre'];
        }
        $x->hoja('Esquemas', ['Esquema', 'Posición', 'Segmento', 'Código', 'Significado'], $esq);
        $x->hoja('Historial', ['Fecha', 'Hostname', 'Acción', 'Detalle', 'Usuario'], array_map(fn($h) => [$h['en'], $h['hostname'], $h['accion'], $h['detalle'], $h['usuario']], self::historial($cuenta, null, null, 20000)));
        return $x;
    }
}
