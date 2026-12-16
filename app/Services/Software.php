<?php
namespace App\Services;

use App\Core\{Auth, Database as DB};

/**
 * Software instalado: la lista COMPLETA de paquetes (Linux) y programas (Windows) de cada servidor, comparada contra la política
 * de la cuenta: permitido, no permitido o por revisar. SOLO LECTURA y sin sudo: no instala ni desinstala nada.
 *  - «Software descubierto» dice qué CORRE (productos conocidos, instancias, puertos); aquí está todo lo INSTALADO.
 *  - Cada software distinto vive una vez en sw_catalogo con su clasificación; sw_instalado solo liga servidor ↔ catálogo.
 *  - Una regla es un patrón de nombre y/o de editor (* y ?). Si dos reglas chocan gana «no permitido». Una excepción acepta un
 *    software no permitido en UN servidor y siempre vence.
 */
class Software
{
    /** estado => [nombre, color bootstrap, ícono, color de gráfica] */
    public const ESTADOS = [
        'no_permitido' => ['No permitido', 'danger', 'x-octagon', 'var(--sg-crit)'],
        'excepcion' => ['Excepción', 'primary', 'calendar-check', 'var(--sg-1)'],
        'revisar' => ['Por revisar', 'warning', 'question-circle', 'var(--sg-warn)'],
        'permitido' => ['Permitido', 'success', 'check-circle', 'var(--sg-ok)'],
    ];
    public const CAMBIOS = ['alta' => ['Instalado', 'primary'], 'baja' => ['Desinstalado', 'secondary'], 'version' => ['Cambió de versión', 'warning']];
    public const REPORTES = [
        'no_permitido' => ['Software no permitido', 'En qué servidores está cada software no permitido, y las excepciones vigentes'],
        'revisar' => ['Software por revisar', 'Lo que ninguna regla cubre: hay que decidir si se permite o no'],
        'inventario' => ['Inventario de software instalado', 'Todo el software, con su clasificación, versiones y en cuántos servidores está'],
        'cambios' => ['Cambios de software', 'Lo que se instaló, se quitó o cambió de versión en los últimos 30 días'],
    ];
    /** Con más filas que esto, el detalle por servidor no cabe en el Excel ni en el PDF: se baja en CSV */
    public const TOPE_XLSX = 60000;
    public const TOPE_PDF = 3000;

    /** Punto de partida de la política: [decisión, sistema, patrón, editor, motivo]. Solo se cargan si el administrador lo pide. */
    public const SUGERIDAS = [
        ['permitido', 'linux', '', 'Red Hat*', 'Paquetes del sistema operativo'], ['permitido', 'linux', '', 'CentOS*', 'Paquetes del sistema operativo'],
        ['permitido', 'linux', '', 'Rocky*', 'Paquetes del sistema operativo'], ['permitido', 'linux', '', 'AlmaLinux*', 'Paquetes del sistema operativo'],
        ['permitido', 'linux', '', 'Oracle America*', 'Paquetes del sistema operativo'], ['permitido', 'linux', '', 'SUSE*', 'Paquetes del sistema operativo'],
        ['permitido', 'linux', '', 'Ubuntu Developers*', 'Paquetes del sistema operativo'], ['permitido', 'linux', '', 'Debian *', 'Paquetes del sistema operativo'],
        ['permitido', 'windows', '', 'Microsoft*', 'Software de Microsoft'], ['permitido', 'windows', 'Microsoft Edge*', '', 'Software de Microsoft'], ['permitido', 'todos', '', 'VMware*', 'Herramientas de virtualización'],
        ['no_permitido', 'todos', 'TeamViewer*', '', 'Control remoto no autorizado'], ['no_permitido', 'todos', 'AnyDesk*', '', 'Control remoto no autorizado'],
        ['no_permitido', 'todos', 'RustDesk*', '', 'Control remoto no autorizado'], ['no_permitido', 'windows', 'LogMeIn*', '', 'Control remoto no autorizado'],
        ['no_permitido', 'windows', 'Ammyy*', '', 'Control remoto no autorizado'], ['no_permitido', 'windows', 'Supremo*', '', 'Control remoto no autorizado'],
        ['no_permitido', 'windows', 'Splashtop*', '', 'Control remoto no autorizado'], ['no_permitido', 'windows', '*VNC*', '', 'Control remoto no autorizado'],
        ['no_permitido', 'linux', 'tigervnc-server*', '', 'Control remoto no autorizado'], ['no_permitido', 'linux', 'x11vnc', '', 'Control remoto no autorizado'],
        ['no_permitido', 'linux', 'telnet-server', '', 'Protocolo sin cifrar'], ['no_permitido', 'linux', 'rsh-server', '', 'Protocolo sin cifrar'],
        ['no_permitido', 'linux', 'tftp-server', '', 'Protocolo sin cifrar'], ['no_permitido', 'linux', 'ypserv', '', 'Protocolo sin cifrar'],
        ['no_permitido', 'linux', 'nmap', '', 'Herramienta de escaneo'], ['no_permitido', 'windows', 'Nmap*', '', 'Herramienta de escaneo'],
        ['no_permitido', 'todos', 'Wireshark*', '', 'Captura de tráfico'], ['no_permitido', 'windows', 'Advanced IP Scanner*', '', 'Herramienta de escaneo'],
        ['no_permitido', 'windows', 'Angry IP Scanner*', '', 'Herramienta de escaneo'], ['no_permitido', 'linux', 'john', '', 'Ruptura de contraseñas'],
        ['no_permitido', 'linux', 'hydra', '', 'Ruptura de contraseñas'], ['no_permitido', 'todos', 'hashcat*', '', 'Ruptura de contraseñas'],
        ['no_permitido', 'linux', 'aircrack-ng', '', 'Herramienta de ataque'], ['no_permitido', 'todos', 'xmrig*', '', 'Minería de criptomonedas'],
        ['no_permitido', 'windows', '*Torrent*', '', 'Intercambio de archivos P2P'], ['no_permitido', 'linux', 'transmission*', '', 'Intercambio de archivos P2P'],
        ['no_permitido', 'windows', 'Dropbox*', '', 'Nube personal'], ['no_permitido', 'windows', 'Steam', '', 'Juegos'],
        ['no_permitido', 'windows', 'Adobe Flash Player*', '', 'Sin soporte del fabricante'],
    ];

    /** Carpetas donde vive el software que no llegó como paquete (Tomcat, WebSphere, Oracle…): se toma de «Software descubierto» */
    private const FUERA = '#^/(opt|u01|usr/local|usr/sap|apps?|home|data|oracle|srv|db2|opt2)(/|$)#';

    // ------------------------------------------------------------------ lectura

    /** Salida del recolector → ['so', 'gestor', 'fin', 'sw' => [[nombre, versión, arq, editor, fecha, origen, ruta]…]] */
    public static function parsear(string $t): array
    {
        $r = ['so' => '', 'gestor' => null, 'fin' => str_contains($t, '##FIN'), 'sw' => []];
        $sec = ''; $n = fn($x) => in_array($x = trim((string) $x), ['(none)', ''], true) ? '' : $x;
        $fecha = fn($d) => preg_match('/^(\d{4})(\d{2})(\d{2})$/', $d, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? "$m[1]-$m[2]-$m[3]" : '';
        foreach (preg_split('/\r?\n/', mb_scrub($t, 'UTF-8')) as $l) {   // un editor con acentos en latin1 rompería el JSON de las gráficas
            $l = rtrim($l, "\r");
            if (preg_match('/^##([A-Z]+)$/', $l, $m)) { $sec = $m[1]; if (in_array($sec, ['RPM', 'DPKG'], true)) $r['gestor'] = strtolower($sec); continue; }
            if ($l === '') continue;
            $c = explode("\t", $l);
            if ($sec === 'OS') {
                if (preg_match('/^PRETTY_NAME=(.*)$/', $l, $m)) $r['so'] = trim($m[1], "\"'");
                elseif ($r['so'] === '' && preg_match('/ release \d/', $l)) $r['so'] = trim($l);
            } elseif ($sec === 'RPM') {
                if (count($c) < 7 || $c[0] === 'gpg-pubkey') continue;
                $ep = $n($c[1]);
                $r['sw'][] = [$c[0], ($ep !== '' && $ep !== '0' ? "$ep:" : '') . "{$c[2]}-{$c[3]}", $n($c[4]), $n($c[5]), (int) $c[6] ? date('Y-m-d', (int) $c[6]) : '', 'rpm', ''];
            } elseif ($sec === 'DPKG') {
                if (count($c) < 4 || !str_starts_with($c[3], 'ii')) continue;
                $r['sw'][] = [$c[0], $c[1], $c[2], trim(preg_replace('/\s*<[^>]*>/', '', $n($c[4] ?? ''))), '', 'dpkg', ''];
            } elseif ($sec === 'SNAP') {
                $x = preg_split('/\s+/', trim($l));
                if (count($x) >= 5 && $x[0] !== 'Name') $r['sw'][] = [$x[0], $x[1], '', rtrim($x[4], '*✓'), '', 'snap', ''];
            } elseif ($sec === 'FLATPAK') {
                $r['sw'][] = [$c[0], $n($c[1] ?? ''), '', $n($c[2] ?? ''), '', 'flatpak', ''];
            } elseif ($c[0] === 'H' && ($c[1] ?? '') === 'so') { $r['so'] = trim($c[2] ?? ''); $r['gestor'] = 'windows'; }
            elseif ($c[0] === 'P' && trim($c[1] ?? '') !== '') $r['sw'][] = [trim($c[1]), $n($c[2] ?? ''), '', $n($c[3] ?? ''), $fecha(trim($c[4] ?? '')), $n($c[6] ?? ''), $n($c[5] ?? '')];
            elseif ($c[0] === 'F' && trim($c[1] ?? '') !== '') $r['sw'][] = [trim($c[1]), '', '', 'Microsoft Windows', '', 'rol', ''];
        }
        return $r;
    }

    /** Software fuera del gestor de paquetes, del último descubrimiento del servidor (solo Linux) */
    private static function fueraDePaquetes(int $cuenta, int $sid): array
    {
        $e = DB::val("SELECT MAX(id) FROM dsc_escaneos WHERE cuenta_id = ? AND servidor_id = ? AND estado = 'ok'", [$cuenta, $sid]);
        if (!$e) return [];
        $cats = array_filter([...Descubrimiento::APLICATIVO, 'Runtime'], fn($c) => !str_starts_with($c, 'Aplicación '));
        $r = [];
        foreach (DB::all('SELECT categoria, producto, version, ruta FROM dsc_componentes WHERE escaneo_id = ?', [$e]) as $c)
            if (in_array($c['categoria'], $cats, true) && preg_match(self::FUERA, (string) $c['ruta']))
                $r[$c['producto'] . '|' . $c['version']] = [$c['producto'], (string) $c['version'], '', '', '', 'fuera', (string) $c['ruta']];
        return array_values($r);
    }

    // ------------------------------------------------------------------ guardar

    public static function guardar(int $cuenta, ?int $corrida, array $s, ?string $crudo, ?string $error = null): int
    {
        $d = ['cuenta_id' => $cuenta, 'servidor_id' => $s['id'], 'corrida_id' => $corrida, 'host' => $s['hostname']];
        $p = $crudo !== null ? self::parsear($crudo) : null;
        if ($p && !$p['fin']) $error = 'La lista de software vino incompleta: vuelve a escanear.';
        elseif ($p && !$p['sw']) $error = $p['gestor'] ? "Se leyó el servidor pero no su software ({$p['gestor']} no devolvió nada): vuelve a escanear." : 'El servidor no tiene un gestor de paquetes conocido (rpm o dpkg).';
        if (!$p || $error !== null) return DB::insert('sw_escaneos', $d + ['estado' => 'error', 'error' => mb_substr((string) $error, 0, 1000)]);   // lo último bueno se conserva
        $sis = $p['gestor'] === 'windows' ? 'windows' : 'linux';
        if ($sis === 'linux') $p['sw'] = [...$p['sw'], ...self::fueraDePaquetes($cuenta, (int) $s['id'])];
        return DB::transaccion(function () use ($d, $p, $s, $cuenta, $sis) {
            $sid = (int) $s['id'];
            $prev = (bool) DB::val("SELECT 1 FROM sw_escaneos WHERE cuenta_id = ? AND servidor_id = ? AND estado = 'ok'", [$cuenta, $sid]);
            $leer = function () use ($sid): array {
                // Lo instalado «por usuario» solo se ve con la sesión abierta: no cuenta como cambio
                $r = [];
                foreach (DB::all("SELECT i.catalogo_id, i.version, c.nombre, c.editor FROM sw_instalado i JOIN sw_catalogo c ON c.id = i.catalogo_id WHERE i.servidor_id = ? AND COALESCE(i.origen,'') <> 'usuario'", [$sid]) as $x) {
                    $r[$x['catalogo_id']] ??= ['nombre' => $x['nombre'], 'editor' => $x['editor'], 'v' => []];
                    $r[$x['catalogo_id']]['v'][(string) $x['version']] = true;
                }
                return $r;
            };
            $antes = $prev ? $leer() : [];
            DB::run('DELETE FROM sw_instalado WHERE servidor_id = ?', [$sid]);
            $pdo = DB::pdo();
            $alta = $pdo->prepare('INSERT OR IGNORE INTO sw_catalogo (cuenta_id, sistema, nombre, editor) VALUES (?,?,?,?)');
            $busca = $pdo->prepare('SELECT id FROM sw_catalogo WHERE cuenta_id = ? AND sistema = ? AND nombre = ? AND editor = ?');
            $ins = $pdo->prepare('INSERT INTO sw_instalado (servidor_id, catalogo_id, version, arch, instalado_en, origen, ruta) VALUES (?,?,?,?,?,?,?)');
            $ids = []; $vistos = [];
            foreach ($p['sw'] as [$nom, $ver, $arch, $ed, $fe, $or, $ruta]) {
                $nom = mb_substr($nom, 0, 300); $ed = mb_substr($ed, 0, 200);
                if (isset($vistos["$nom\t$ver\t$arch\t$ed"])) continue;
                $vistos["$nom\t$ver\t$arch\t$ed"] = true;
                $k = "$cuenta\t$sis\t$nom\t$ed";
                if (!isset($ids[$k])) {
                    $alta->execute([$cuenta, $sis, $nom, $ed]); $busca->execute([$cuenta, $sis, $nom, $ed]);
                    $ids[$k] = (int) $busca->fetchColumn(); $busca->closeCursor();
                }
                $ins->execute([$sid, $ids[$k], $ver ?: null, $arch ?: null, $fe ?: null, $or ?: null, $ruta !== '' ? mb_substr($ruta, 0, 400) : null]);
            }
            $n = ['alta' => [], 'baja' => [], 'version' => []];
            if ($prev) {
                $hoy = $leer();
                $vs = function (array $x): string { $v = array_filter(array_map('strval', array_keys($x['v'])), 'strlen'); sort($v, SORT_NATURAL); return implode(', ', $v); };
                foreach ($hoy as $c => $x) {
                    if (!isset($antes[$c])) $n['alta'][] = [$c, $x, null, $vs($x)];
                    elseif ($vs($antes[$c]) !== $vs($x)) $n['version'][] = [$c, $x, $vs($antes[$c]), $vs($x)];
                }
                foreach (array_diff_key($antes, $hoy) as $c => $x) $n['baja'][] = [$c, $x, $vs($x), null];
            }
            $eid = DB::insert('sw_escaneos', $d + ['estado' => 'ok', 'so' => $p['so'] ?: null, 'gestor' => $p['gestor'], 'total' => count($vistos),
                'altas' => count($n['alta']), 'bajas' => count($n['baja']), 'versiones' => count($n['version'])]);
            $st = $pdo->prepare('INSERT INTO sw_cambios (cuenta_id, servidor_id, escaneo_id, catalogo_id, tipo, nombre, editor, antes, despues) VALUES (?,?,?,?,?,?,?,?,?)');
            foreach ($n as $tipo => $l) foreach ($l as [$c, $x, $a, $b]) $st->execute([$cuenta, $sid, $eid, $c, $tipo, $x['nombre'], $x['editor'], $a, $b]);
            return $eid;
        });
    }

    // ------------------------------------------------------------------ política

    /** Patrón con * y ? → expresión regular (sin distinguir mayúsculas). Vacío = cualquiera. */
    private static function regex(string $p): ?string
    {
        return $p === '' ? null : '/^' . strtr(preg_quote($p, '/'), ['\*' => '.*', '\?' => '.']) . '$/iu';
    }

    public static function reglas(int $cuenta): array
    {
        return DB::all("SELECT r.*, (SELECT COUNT(*) FROM sw_catalogo c WHERE c.regla_id = r.id) n FROM sw_reglas r WHERE r.cuenta_id = ? ORDER BY r.decision, r.sistema, r.patron COLLATE NOCASE, r.editor COLLATE NOCASE", [$cuenta]);
    }

    /** Vuelve a pasar la política por todo el catálogo. Devuelve cuántos cambiaron de clasificación. */
    public static function clasificar(int $cuenta): int
    {
        return DB::transaccion(function () use ($cuenta) {
            $rs = [];
            foreach (DB::all("SELECT * FROM sw_reglas WHERE cuenta_id = ? ORDER BY CASE decision WHEN 'no_permitido' THEN 0 ELSE 1 END, id", [$cuenta]) as $r)
                $rs[] = [(int) $r['id'], $r['decision'], $r['sistema'], self::regex($r['patron']), self::regex($r['editor'])];
            $up = DB::pdo()->prepare('UPDATE sw_catalogo SET estado = ?, regla_id = ? WHERE id = ?'); $n = 0;
            foreach (DB::all('SELECT id, sistema, nombre, editor, estado, regla_id FROM sw_catalogo WHERE cuenta_id = ?', [$cuenta]) as $c) {
                $est = 'revisar'; $rid = null;
                foreach ($rs as [$id, $dec, $sis, $rn, $re]) {
                    if ($sis !== 'todos' && $sis !== $c['sistema']) continue;
                    if (($rn && !preg_match($rn, $c['nombre'])) || ($re && !preg_match($re, $c['editor']))) continue;
                    $est = $dec; $rid = $id; break;
                }
                if ($est === $c['estado'] && $rid === ($c['regla_id'] === null ? null : (int) $c['regla_id'])) continue;
                $up->execute([$est, $rid, $c['id']]);
                if ($est !== $c['estado']) $n++;
            }
            return $n;
        });
    }

    /** Agrega una regla (si ya existe igual, no la repite). Devuelve true si es nueva. */
    public static function agregarRegla(int $cuenta, string $dec, string $sis, string $patron, string $editor, string $motivo, string $por): bool
    {
        $patron = mb_substr(trim($patron), 0, 300); $editor = mb_substr(trim($editor), 0, 200);
        if (!in_array($dec, ['permitido', 'no_permitido'], true) || !in_array($sis, ['todos', 'linux', 'windows'], true)) throw new \InvalidArgumentException('La regla no es válida.');
        if (trim($patron, '*? ') === '' && trim($editor, '*? ') === '') throw new \InvalidArgumentException('Escribe un nombre o un editor: una regla vacía abarcaría todo el software.');
        return DB::run('INSERT OR IGNORE INTO sw_reglas (cuenta_id, decision, sistema, patron, editor, motivo, creado_por) VALUES (?,?,?,?,?,?,?)',
            [$cuenta, $dec, $sis, $patron, $editor, mb_substr(trim($motivo), 0, 300) ?: null, $por]) > 0;
    }

    // ------------------------------------------------------------------ consultas

    /** Estado efectivo: la excepción vigente manda sobre «no permitido» */
    private const ESTADO = "CASE WHEN c.estado = 'no_permitido' AND x.id IS NOT NULL THEN 'excepcion' ELSE c.estado END";
    private const DESDE = "FROM sw_instalado i JOIN sw_catalogo c ON c.id = i.catalogo_id
        LEFT JOIN sw_excepciones x ON x.servidor_id = i.servidor_id AND x.catalogo_id = i.catalogo_id AND x.vence >= date('now','localtime')";

    private static function en(array $ids): string { return implode(',', array_map('intval', $ids)) ?: '0'; }

    public static function ultimos(int $cuenta): array
    {
        return array_column(DB::all('SELECT e.* FROM sw_escaneos e JOIN (SELECT MAX(id) id FROM sw_escaneos WHERE cuenta_id = ? GROUP BY servidor_id) u ON u.id = e.id', [$cuenta]), null, 'servidor_id');
    }

    /** servidor_id => [estado => cuántos software] de lo último bueno de cada servidor */
    public static function porServidor(array $sids): array
    {
        $r = [];
        foreach (DB::all('SELECT i.servidor_id s, ' . self::ESTADO . ' e, COUNT(DISTINCT i.catalogo_id) n ' . self::DESDE . ' WHERE i.servidor_id IN (' . self::en($sids) . ') GROUP BY 1, 2') as $x) $r[(int) $x['s']][$x['e']] = (int) $x['n'];
        return $r;
    }

    /** Cada software distinto instalado en esos servidores: en cuántos está, en cuántos con excepción y sus versiones */
    public static function catalogo(array $sids, ?string $estado = null): array
    {
        $in = self::en($sids);
        $w = $estado && isset(self::ESTADOS[$estado]) ? " AND c.estado = '" . ($estado === 'excepcion' ? 'no_permitido' : $estado) . "'" : '';
        $rows = DB::all("SELECT c.id, c.sistema, c.nombre, c.editor, c.estado, c.regla_id, COUNT(DISTINCT i.servidor_id) srv, COUNT(DISTINCT x.servidor_id) exc, COUNT(DISTINCT i.version) nver, MIN(i.version) ver1 " . self::DESDE
            . " WHERE i.servidor_id IN ($in)$w GROUP BY c.id ORDER BY CASE c.estado WHEN 'no_permitido' THEN 0 WHEN 'revisar' THEN 1 ELSE 2 END, srv DESC, c.nombre COLLATE NOCASE");
        if ($estado === 'excepcion') $rows = array_values(array_filter($rows, fn($r) => $r['exc'] > 0));
        if ($estado === 'no_permitido') $rows = array_values(array_filter($rows, fn($r) => $r['srv'] > $r['exc']));
        return $rows;
    }

    /** Filas servidor × software (generador: en una flota grande son cientos de miles) */
    public static function detalle(array $sids, ?string $estado = null, ?int $cat = null): \Generator
    {
        $w = ' WHERE i.servidor_id IN (' . self::en($sids) . ')' . ($cat ? " AND i.catalogo_id = $cat" : '') . ($estado && isset(self::ESTADOS[$estado]) ? ' AND ' . self::ESTADO . " = '$estado'" : '');
        $st = DB::pdo()->query('SELECT i.*, c.nombre, c.editor, c.sistema, c.regla_id, s.hostname host, ' . self::ESTADO . ' estado, r.motivo, x.id exc_id, x.motivo exc_motivo, x.folio exc_folio, x.vence exc_vence, x.creado_por exc_por '
            . self::DESDE . ' JOIN servidores s ON s.id = i.servidor_id LEFT JOIN sw_reglas r ON r.id = c.regla_id' . $w . ' ORDER BY s.hostname COLLATE NOCASE, c.nombre COLLATE NOCASE');
        while ($x = $st->fetch()) yield $x;
    }

    public static function contarDetalle(array $sids): int { return (int) DB::val('SELECT COUNT(*) FROM sw_instalado WHERE servidor_id IN (' . self::en($sids) . ')'); }

    /** Cambios de esos servidores en los últimos $dias, con la clasificación actual de cada software */
    public static function cambios(array $sids, int $dias = 30, int $tope = 5000, ?int $sid = null): array
    {
        return DB::all("SELECT k.*, s.hostname host, COALESCE(c.estado, 'revisar') estado FROM sw_cambios k JOIN servidores s ON s.id = k.servidor_id LEFT JOIN sw_catalogo c ON c.id = k.catalogo_id
            WHERE k.servidor_id IN (" . self::en($sid ? [$sid] : $sids) . ") AND k.fecha >= datetime('now','localtime', ?) ORDER BY k.id DESC LIMIT " . $tope, ["-$dias days"]);
    }

    public static function origen(?string $o): string
    {
        return ['rpm' => 'Paquete RPM', 'dpkg' => 'Paquete DEB', 'snap' => 'Snap', 'flatpak' => 'Flatpak', 'fuera' => 'Fuera de paquetes', 'rol' => 'Rol o característica',
            '64 bits' => 'Programa de 64 bits', '32 bits' => 'Programa de 32 bits', 'usuario' => 'Solo para un usuario'][(string) $o] ?? (string) $o;
    }

    // ------------------------------------------------------------------ corrida «sw»

    public static function ejecutar(int $corrida, int $cuenta, array $par, callable $log): string
    {
        $cred = !empty($par['credencial_id']) ? (int) $par['credencial_id'] : null;
        $todos = array_column(Descubrimiento::escaneables($cuenta), null, 'id');
        $sel = []; $saltados = [];
        foreach (array_unique(array_map('intval', $par['servidores'] ?? [])) as $id) {
            $s = $todos[$id] ?? null; if (!$s) continue;
            if ($s['motivo']) { $saltados[] = "{$s['hostname']}: {$s['motivo']}"; continue; }
            if ($s['prod'] && empty($par['prod'])) { $saltados[] = "{$s['hostname']}: producción sin autorización"; continue; }
            if (!$cred && $s['sin_cred']) { $saltados[] = "{$s['hostname']}: ninguna credencial ha entrado; escoge una al escanear"; continue; }
            $sel[$id] = $s;
        }
        foreach ($saltados as $x) $log("  · se salta $x");
        if (!$sel) return 'Software instalado: ningún servidor' . ($saltados ? ' (' . count($saltados) . ' saltados)' : '');
        $log('Software instalado en ' . count($sel) . ' servidor(es) · solo lectura: sin sudo, no deja archivos, no instala ni desinstala nada');
        $dir = BASE_PATH . "/storage/corridas/{$corrida}_sw"; @mkdir("$dir/rep", 0700, true);
        $hostsProg = []; foreach ($sel as $id => $s) $hostsProg["s$id"] = ['id' => $id, 'nombre' => $s['hostname'], 'ip' => $s['g_id'] ? "IAP {$s['g_nombre']}" : $s['ip_acceso']];
        $escribir = function (string $fase) use ($corrida, $hostsProg, $dir) {
            if ($fase === 'Revisando controles…') $fase = 'Leyendo el software instalado…';
            Progreso::escribir($corrida, ['tipo' => 'sw', 'fase' => $fase, 'tareas' => 3, 'hosts' => $hostsProg, 'archivo' => "$dir/prog.tsv", 'total' => count($hostsProg)]);
        };
        $escribir('Conectando…');
        $ok = []; $tot = 0;
        try {
            $win = array_filter($sel, [WinModulo::class, 'es']);
            $lin = array_diff_key($sel, $win);
            $fallos = $lin ? Csd::ejecutarAnsible($lin, $cuenta, $cred, BASE_PATH . '/ansible/software/site.yml', BASE_PATH . '/ansible/software', $dir,
                json_encode(['report_dir' => "$dir/rep"]) . "\n", $log, $escribir, false) : [];
            if ($win) {
                $escribir('Leyendo los programas de Windows…');
                $w = WinModulo::correr($win, $cuenta, $cred, BASE_PATH . '/ansible/software/software_windows.ps1', "$dir/win", $log);
                foreach ($w['salida'] as $id => $t) file_put_contents("$dir/rep/s$id.txt", $t);
                $fallos += $w['fallos'];
            }
            $escribir('Guardando…');
            foreach ($sel as $id => $s) {
                $f = "$dir/rep/s$id.txt";
                $crudo = is_file($f) ? (string) file_get_contents($f) : null;
                $eid = self::guardar($cuenta, $corrida, $s, $crudo, $crudo === null ? ($fallos[$id] ?? 'No se trajo la lista de software (revisa el log de Ansible)') : null);
                $e = DB::one('SELECT * FROM sw_escaneos WHERE id = ?', [$eid]);
                if ($e['estado'] !== 'ok') { $log("  ✖ {$s['hostname']}: " . mb_substr((string) $e['error'], 0, 300)); continue; }
                $ok[$id] = $e; $tot += $e['total'];
            }
            $escribir('Comparando contra la política…');
            self::clasificar($cuenta);
        } finally {
            @rename("$dir/ansible.out", BASE_PATH . "/storage/corridas/{$corrida}_ansible.log");
            Csd::borrarDir($dir);
        }
        $pol = self::porServidor(array_keys($ok)); $malos = 0;
        foreach ($ok as $id => $e) {
            $np = $pol[$id]['no_permitido'] ?? 0; $malos += $np ? 1 : 0;
            $log('  ' . ($np ? '⚠' : '✔') . " {$e['host']}: {$e['total']} instalados · $np no permitidos · " . ($pol[$id]['revisar'] ?? 0) . ' por revisar'
                . ($e['altas'] + $e['bajas'] + $e['versiones'] ? " · desde el anterior: {$e['altas']} nuevos, {$e['bajas']} quitados, {$e['versiones']} con otra versión" : ''));
        }
        // Un renglón por corrida no pesa, pero con escaneos diarios se juntan: se guarda el último año de cambios y 20 escaneos por servidor
        DB::run('DELETE FROM sw_escaneos WHERE id IN (SELECT id FROM (SELECT id, ROW_NUMBER() OVER (PARTITION BY servidor_id ORDER BY id DESC) n FROM sw_escaneos WHERE cuenta_id = ?) WHERE n > 20)', [$cuenta]);
        DB::run("DELETE FROM sw_cambios WHERE cuenta_id = ? AND fecha < datetime('now','localtime','-365 days')", [$cuenta]);
        $np = count(array_filter($sel, fn($s) => $s['prod']));
        if ($np) Auth::evento('sw_produccion', "Software instalado (solo lectura) en $np servidor(es) de producción, corrida #$corrida");
        $mal = count($sel) - count($ok);
        return 'Software instalado: ' . count($ok) . ' de ' . count($sel) . " servidor(es) · $tot instalaciones" . ($malos ? " · $malos servidor(es) con software no permitido" : '')
            . ($mal ? ", $mal con error" : '') . ($saltados ? ', ' . count($saltados) . ' saltados' : '');
    }

    // ------------------------------------------------------------------ reportes

    private static function badge(string $e): array { return ['t' => self::ESTADOS[$e][0] ?? $e, 'c' => self::ESTADOS[$e][1] ?? 'secondary']; }

    /** Reporte para Accesos::xlsx / Accesos::pdf. $sids = servidores del alcance (o uno solo) */
    public static function reporte(string $tipo, int $cuenta, array $sids, string $alcance, bool $pdf = false): array
    {
        $map = Descubrimiento::mapa($cuenta);
        $host = fn($x) => $x['host'] . (!empty($map[$x['servidor_id']]['prod']) ? ' (PROD)' : '');
        $sitio = fn($x) => (string) ($map[$x['servidor_id']]['sitio'] ?? '');
        $con = array_map('intval', array_column(DB::all('SELECT DISTINCT servidor_id FROM sw_instalado WHERE servidor_id IN (' . self::en($sids) . ')'), 'servidor_id'));
        $cat = self::catalogo($sids); $ps = self::porServidor($sids);
        $n = array_fill_keys(array_keys(self::ESTADOS), 0); foreach ($cat as $c) $n[$c['estado']]++;
        $malos = count(array_filter($ps, fn($p) => !empty($p['no_permitido'])));
        [$titulo, $desc] = self::REPORTES[$tipo];
        $r = ['titulo' => $titulo, 'subtitulo' => "$alcance · " . count($con) . " servidor(es) · $desc",
            'resumen' => [['Servidores', (string) count($con), 'primary'], ['Software distinto', (string) count($cat), 'info'], ['No permitidos', (string) $n['no_permitido'], $n['no_permitido'] ? 'danger' : 'success'],
                ['Servidores con no permitido', (string) $malos, $malos ? 'danger' : 'success'], ['Por revisar', (string) $n['revisar'], $n['revisar'] ? 'warning' : 'success']], 'secciones' => []];
        $recorta = function (array $f, string &$nota) use ($pdf): array {
            if (!$pdf || count($f) <= self::TOPE_PDF) return $f;
            $nota .= ' El PDF muestra ' . self::TOPE_PDF . ' de ' . count($f) . ' filas: el resto está en el Excel.';
            return array_slice($f, 0, self::TOPE_PDF);
        };
        $sec = function (string $t, string $nota, array $cols, array $filas) use (&$r, $recorta) { $f = $recorta($filas, $nota); $r['secciones'][] = ['titulo' => $t, 'nota' => $nota, 'columnas' => $cols, 'filas' => $f]; };
        $colCat = [['Software', 30], ['Editor', 20], ['Sistema', 8], ['Servidores', 8], ['Versiones', 8], ['Clasificación', 10]];
        $filaCat = fn($c) => [$c['nombre'], $c['editor'], $c['sistema'] === 'windows' ? 'Windows' : 'Linux', (int) $c['srv'], (int) $c['nver'], self::badge($c['estado'])];
        if ($tipo === 'no_permitido') {
            $sec('Servidores con software no permitido', 'Una fila por software encontrado. El motivo es el de la regla que lo prohíbe.',
                [['Servidor', 16], ['Sitio', 10], ['Software', 24], ['Versión', 14], ['Editor', 18], ['Instalado el', 9], ['Motivo', 24]],
                array_map(fn($x) => [$host($x), $sitio($x), $x['nombre'], (string) $x['version'], $x['editor'], (string) $x['instalado_en'], (string) $x['motivo']], iterator_to_array(self::detalle($sids, 'no_permitido'), false)));
            $sec('Excepciones vigentes', 'Software no permitido que se aceptó en un servidor hasta la fecha indicada. Al vencer vuelve a salir como no permitido.',
                [['Servidor', 16], ['Sitio', 10], ['Software', 24], ['Versión', 14], ['Motivo', 26], ['Folio', 12], ['Vence', 9], ['Autorizó', 10]],
                array_map(fn($x) => [$host($x), $sitio($x), $x['nombre'], (string) $x['version'], (string) $x['exc_motivo'], (string) $x['exc_folio'], (string) $x['exc_vence'], (string) $x['exc_por']], iterator_to_array(self::detalle($sids, 'excepcion'), false)));
            $sec('Política aplicada', 'Reglas vigentes. El asterisco abarca cualquier texto; si dos reglas chocan, gana «No permitido».',
                [['Decisión', 10], ['Sistema', 8], ['Nombre', 24], ['Editor', 20], ['Motivo', 28], ['Software que abarca', 10]],
                array_map(fn($x) => [self::badge($x['decision']), ['todos' => 'Todos', 'linux' => 'Linux', 'windows' => 'Windows'][$x['sistema']], $x['patron'] ?: 'Cualquiera', $x['editor'] ?: 'Cualquiera', (string) $x['motivo'], (int) $x['n']], self::reglas($cuenta)));
        } elseif ($tipo === 'revisar') {
            $sec('Software por revisar', 'Ninguna regla lo cubre. Va primero lo que está en más servidores.', $colCat, array_map($filaCat, array_values(array_filter($cat, fn($c) => $c['estado'] === 'revisar'))));
        } elseif ($tipo === 'cambios') {
            $sec('Cambios de los últimos 30 días', 'La fecha es la del escaneo que lo detectó. La clasificación es la actual.',
                [['Servidor', 16], ['Sitio', 10], ['Detectado', 12], ['Cambio', 11], ['Software', 24], ['Editor', 16], ['Antes', 16], ['Después', 16], ['Clasificación', 10]],
                array_map(fn($x) => [$host($x), $sitio($x), substr($x['fecha'], 0, 16), ['t' => self::CAMBIOS[$x['tipo']][0], 'c' => self::CAMBIOS[$x['tipo']][1]], $x['nombre'], (string) $x['editor'], (string) $x['antes'], (string) $x['despues'], self::badge($x['estado'])],
                    self::cambios($sids, 30, self::TOPE_XLSX)));
        } else {
            $sec('Por servidor', 'Cuánto software tiene cada servidor y cómo se clasifica.', [['Servidor', 20], ['Sitio', 12], ['Permitido', 9], ['No permitido', 9], ['Excepción', 9], ['Por revisar', 9]],
                array_map(fn($x) => [$host($x), $sitio($x), $ps[$x['servidor_id']]['permitido'] ?? 0, $ps[$x['servidor_id']]['no_permitido'] ?? 0, $ps[$x['servidor_id']]['excepcion'] ?? 0, $ps[$x['servidor_id']]['revisar'] ?? 0],
                    DB::all('SELECT id servidor_id, hostname host FROM servidores WHERE id IN (' . self::en($con) . ') ORDER BY hostname COLLATE NOCASE')));
            if (count($con) !== 1) $sec('Catálogo de software', 'Cada software una sola vez, con en cuántos servidores está.', $colCat, array_map($filaCat, $cat));
            $filas = self::contarDetalle($sids);
            if ($filas <= self::TOPE_XLSX && (!$pdf || count($con) === 1))
                $sec('Detalle por servidor', 'Todo lo instalado. «Fuera de paquetes» es software en carpetas propias (por ejemplo /opt), tomado de Software descubierto.',
                    [['Servidor', 14], ['Software', 24], ['Versión', 16], ['Editor', 16], ['Instalado el', 9], ['Origen', 12], ['Clasificación', 10]],
                    array_map(fn($x) => [$host($x), $x['nombre'], (string) $x['version'], $x['editor'], (string) $x['instalado_en'], self::origen($x['origen']), self::badge($x['estado'])], iterator_to_array(self::detalle($sids), false)));
            else $r['subtitulo'] .= ' · el detalle por servidor (' . number_format($filas) . ' filas) se baja en ' . ($pdf && $filas <= self::TOPE_XLSX ? 'Excel o CSV' : 'CSV');
        }
        return $r;
    }
}
