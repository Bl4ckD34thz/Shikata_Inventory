<?php
namespace App\Services;

use App\Core\{Auth, Database as DB, Secreto};

/**
 * Reporte PDF de una ventana de parches: comparación de la configuración antes y después, evidencias y paquetes.
 * Se guarda en storage/reportes (conviene un filesystem propio), de solo lectura, con su SHA-256 y la firma de Shikata
 * (Firmas). El registro en parches_reportes va en la cadena de integridad, así que tampoco se puede cambiar la huella guardada.
 */
class ParchesReporte
{
    /**
     * clave de la evidencia => [nombre, modo]. «igual»: si algo que estaba falta, hay que revisarlo;
     * «info»: es normal que cambie con los parches, solo se informa.
     */
    public const CONFIG = [
        'c_so' => ['Versión del sistema', 'info'], 'c_kernel' => ['Kernel', 'info'], 'c_cmdline' => ['Parámetros de arranque', 'info'], 'c_target' => ['Modo de arranque', 'igual'], 'c_selinux' => ['SELinux', 'igual'],
        'c_montajes' => ['Montajes', 'igual'], 'c_fstab' => ['fstab', 'igual'], 'c_lvm' => ['Volúmenes LVM', 'igual'], 'c_swap' => ['Swap', 'igual'], 'c_multipath' => ['Discos multipath', 'igual'],
        'c_ip' => ['Direcciones IP', 'igual'], 'c_rutas' => ['Rutas de red', 'igual'], 'c_dns' => ['DNS', 'igual'], 'c_hosts' => ['Archivo hosts', 'igual'],
        'c_puertos' => ['Puertos escuchando', 'igual'], 'c_servicios' => ['Servicios corriendo', 'igual'], 'c_habilitados' => ['Servicios habilitados', 'igual'], 'c_fallidos' => ['Servicios en falla', 'falla'],
        'c_usuarios' => ['Usuarios locales', 'igual'], 'c_grupos' => ['Grupos locales', 'igual'], 'c_sysctl' => ['Parámetros del kernel (sysctl)', 'info'], 'c_rpmnew' => ['Archivos .rpmnew / .rpmsave', 'info'], 'c_etc' => ['Archivos de /etc', 'info'],
    ];
    /** Servicios de escritorio o que se prenden solo cuando alguien los pide: que no corran después de reiniciar es normal */
    public const DEMANDA = '/^(accounts-daemon|bolt|colord|fprintd|geoclue|ModemManager|packagekit|realmd|rhsm|rtkit-daemon|switcheroo-control|udisks2|upower|wpa_supplicant|cups-browsed|flatpak-.*|gdm|systemd-(hostnamed|localed|timedated|machined))\.service$/';
    /** Lo que se imprime tal cual en el reporte, en este orden */
    private const EVIDENCIA = ['e_so', 'e_kernel', 'e_uptime', 'e_selinux', 'e_df', 'e_mem', 'e_ip', 'e_rutas', 'e_fstab', 'e_fallidos', 'e_ultimos'];
    public const AJUSTES = ['empresa' => 'Shikata', 'area' => 'Servicios de infraestructura', 'cliente' => '', 'color' => '#2563EB', 'pie' => 'Confidencial: uso interno', 'ocultar' => []];

    // ------------------------------------------------------------------ evidencias

    public static function guardarEvidencia(int $ventana, int $servidor, string $momento, string $b64): void
    {
        if ($b64 === '') return;
        DB::run('INSERT INTO parches_evidencias (ventana_id, servidor_id, momento, datos, sha256, fecha) VALUES (?, ?, ?, ?, ?, ?)
                 ON CONFLICT (ventana_id, servidor_id, momento) DO UPDATE SET datos = excluded.datos, sha256 = excluded.sha256, fecha = excluded.fecha',
            [$ventana, $servidor, $momento, $b64, hash('sha256', $b64), date('Y-m-d H:i:s')]);
    }

    /** @return array{fecha: string, s: array<string, array{cmd: string, l: string[]}>}|null */
    public static function evidencia(int $ventana, int $servidor, string $momento): ?array
    {
        $e = DB::one('SELECT * FROM parches_evidencias WHERE ventana_id = ? AND servidor_id = ? AND momento = ?', [$ventana, $servidor, $momento]);
        if (!$e || !hash_equals($e['sha256'], hash('sha256', $e['datos']))) return null;
        return ['fecha' => $e['fecha'], 's' => self::partir((string) @gzdecode((string) base64_decode($e['datos'], true)))];
    }

    public static function partir(string $t): array
    {
        $r = []; $k = null;
        foreach (explode("\n", $t) as $l) {
            if (preg_match('/^@@([a-z_]+)\|(.*)$/', $l, $m)) { $k = $m[1]; $r[$k] = ['cmd' => $m[2], 'l' => []]; }
            elseif ($k !== null) $r[$k]['l'][] = rtrim($l);
        }
        foreach ($r as &$x) while ($x['l'] && end($x['l']) === '') array_pop($x['l']);
        return $r;
    }

    /** Compara dos evidencias. @return array<int, array{clave, nombre, antes, despues, estado, faltan, nuevos, cambian}> estado: igual / cambio / revisar */
    public static function comparar(array $a, array $d): array
    {
        $r = [];
        foreach (self::CONFIG as $k => [$n, $modo]) {
            if (!isset($a['s'][$k]) || !isset($d['s'][$k])) continue;
            $la = array_values(array_filter(array_map('trim', $a['s'][$k]['l']), 'strlen')); $ld = array_values(array_filter(array_map('trim', $d['s'][$k]['l']), 'strlen'));
            // Cambian en cada arranque y no dicen nada: la llave aleatoria de la red y el puerto UDP reservado que rpcbind toma al azar
            $rpc = $k === 'c_puertos' && in_array('udp 111', $la, true) && in_array('udp 111', $ld, true);
            $fijo = fn(string $y) => !str_starts_with($y, 'net.core.netdev_rss_key') && !($rpc && preg_match('/^udp (\d+)$/', $y, $m) && $m[1] >= 600 && $m[1] <= 1023 && !in_array((int) $m[1], [623, 631, 636, 853], true));
            $la = array_values(array_filter($la, $fijo)); $ld = array_values(array_filter($ld, $fijo));
            $fal = array_values(array_diff($la, $ld)); $nue = array_values(array_diff($ld, $la)); $cam = [];
            // «clave valor»: lo que está en los dos lados con otro valor es un cambio, no uno que falta y otro nuevo
            $cl = match ($k) { 'c_sysctl' => '/^(\S+) = /', 'c_etc', 'c_montajes' => '/^(\S+) /', 'c_fstab' => '/^\S+ (\S+) /', 'c_usuarios' => '/^(\S+) /', 'c_grupos' => '/^([^:]+):/', 'c_lvm' => '/^(\S+ \S+) /', default => null };
            if ($cl) {
                $ix = function (array $l) use ($cl) { $o = []; foreach ($l as $x) if (preg_match($cl, $x, $m)) $o[$m[1]] = $x; return $o; };
                $fa = $ix($fal); $nu = $ix($nue);
                foreach (array_intersect_key($fa, $nu) as $c => $x) { $cam[] = [$x, $nu[$c]]; $fal = array_values(array_diff($fal, [$x])); $nue = array_values(array_diff($nue, [$nu[$c]])); }
            }
            // fstab: la misma línea con la fuente CIFS en \\SRV\rec antes y //SRV/rec después es la corrección que pide cifs-utils 7, no un faltante
            $camR = $k === 'c_fstab' ? array_values(array_filter($cam, fn($p) => !self::soloUnc($p[0], $p[1]))) : $cam;
            if ($k === 'c_etc') { $cam = array_map(fn($x) => [strtok($x[0], ' '), strtok($x[1], ' ')], $cam); $fal = array_map(fn($x) => strtok($x, ' '), $fal); $nue = array_map(fn($x) => strtok($x, ' '), $nue); }
            $e = !$fal && !$nue && !$cam ? 'igual' : match ($modo) { 'info' => 'cambio', 'falla' => $nue ? 'revisar' : 'cambio', default => $fal || $camR ? 'revisar' : 'cambio' };
            if ($k === 'c_servicios' && $e === 'revisar' && !array_filter($fal, fn($x) => !preg_match(self::DEMANDA, $x))) $e = 'cambio';
            // Usuarios, grupos y volúmenes que solo crecen son normales (paquetes nuevos); un grupo con miembros distintos sí se revisa
            $v = fn(array $l) => count($l) === 1 && $k !== 'c_fallidos' ? mb_strimwidth($l[0], 0, 90, '…') : (string) count($l);
            $r[] = ['clave' => $k, 'nombre' => $n, 'antes' => $v($la), 'despues' => $v($ld), 'estado' => $e, 'faltan' => $fal, 'nuevos' => $nue, 'cambian' => $cam];
        }
        return $r;
    }

    /** fstab: la misma línea, solo con la fuente CIFS de \\SRV\rec a //SRV/rec (la corrección que pide cifs-utils 7); no es un faltante */
    private static function soloUnc(string $antes, string $despues): bool
    {
        return $antes !== $despues && str_contains($antes, '\\') && str_replace('\\', '/', $antes) === $despues;
    }

    /** Diferencias que hay que revisar, en texto corto (las que la foto básica ya reporta no se repiten) */
    public static function porRevisar(array $cmp): array
    {
        $r = [];
        foreach ($cmp as $c) {
            if ($c['estado'] !== 'revisar' || in_array($c['clave'], ['c_puertos', 'c_servicios', 'c_fallidos'], true)) continue;
            $fal = $c['clave'] === 'c_montajes' ? [] : $c['faltan'];   // los montajes que faltan ya los dice la foto básica
            $cam = array_filter($c['cambian'], fn($p) => $c['clave'] !== 'c_fstab' || !self::soloUnc($p[0], $p[1]));
            $x = array_merge(array_map(fn($l) => "falta «{$l}»", $fal), array_map(fn($l) => "«{$l[0]}» ahora es «{$l[1]}»", $cam));
            if ($x) $r[] = mb_strtolower($c['nombre'], 'UTF-8') . ': ' . implode(', ', array_slice($x, 0, 5)) . (count($x) > 5 ? ' … y ' . (count($x) - 5) . ' más' : '');
        }
        return $r;
    }

    // ------------------------------------------------------------------ validación posterior al parche

    /** Compara versiones como RPM. @return int -1, 0 o 1 */
    public static function rpmver(string $a, string $b): int
    {
        foreach ([0, 1] as $p) {
            [$x, $y] = [explode('-', $a, 2)[$p] ?? '', explode('-', $b, 2)[$p] ?? ''];
            preg_match_all('/\d+|[A-Za-z]+|~|\^/', $x, $mx); preg_match_all('/\d+|[A-Za-z]+|~|\^/', $y, $my);
            for ($i = 0, $n = max(count($mx[0]), count($my[0])); $i < $n; $i++) {
                $u = $mx[0][$i] ?? null; $w = $my[0][$i] ?? null;
                if ($u === $w) continue;
                if ($u === '~') return -1; if ($w === '~') return 1;
                if ($u === null) return -1; if ($w === null) return 1;
                $nu = ctype_digit($u); $nw = ctype_digit($w);
                if ($nu !== $nw) return $nu ? 1 : -1;
                $c = $nu ? [strlen(ltrim($u, '0')), ltrim($u, '0')] <=> [strlen(ltrim($w, '0')), ltrim($w, '0')] : strcmp($u, $w) <=> 0;
                if ($c) return $c;
            }
        }
        return 0;
    }

    /**
     * Avisos (RHSA) y CVE que cerró esta ventana: los de cada paquete con versión mayor a la de antes y hasta la de después.
     * @return array{avisos: array<int, array{0: string, 1: string, 2: string[]}>, cves: array<string, string>}|null null = sin datos
     */
    public static function corregidos(array $d, array $cambios, ?string $kernelAntes): ?array
    {
        if (!isset($d['s']['p_avisos_security'])) return null;
        $ka = preg_replace('/\.[^.]+$/', '', (string) $kernelAntes); $v = [];
        foreach ($cambios as [$n, $a, $b]) {
            if (!$b) continue;
            $ul = fn(string $x) => array_reduce(explode(', ', $x), fn($m, $y) => $m === '' || self::rpmver($y, $m) > 0 ? $y : $m, '');
            if (!$a && str_starts_with($n, 'kernel')) $a = $ka;   // el kernel nuevo se instala junto al viejo: no «cambia» de versión
            if ($a) $v[$n] = [$ul($a), $ul($b)];
        }
        $ORD = ['Critical' => 0, 'Important' => 1, 'Moderate' => 2, 'Low' => 3]; $av = []; $cv = [];
        foreach (['security' => &$av, 'cves' => &$cv] as $k => &$o) foreach ($d['s']["p_avisos_$k"]['l'] ?? [] as $l) {
            if (!preg_match('/^(\S+) (\S+) (\S+)-([^-]+-[^-]+)\.([^.]+)$/', $l, $m) || !isset($v["$m[3].$m[5]"])) continue;
            $ver = preg_replace('/^\d+:/', '', $m[4]); [$a, $b] = $v["$m[3].$m[5]"];
            if (self::rpmver($ver, $a) <= 0 || self::rpmver($ver, $b) > 0) continue;
            $sev = strtok($m[2], '/');
            if ($k === 'security') { $o[$m[1]][0] = $m[1]; $o[$m[1]][1] = $sev; $o[$m[1]][2][$m[3]] = $m[3]; }
            elseif (str_starts_with($m[1], 'CVE-') && isset($ORD[$sev]) && (!isset($o[$m[1]]) || $ORD[$sev] < $ORD[$o[$m[1]]])) $o[$m[1]] = $sev;
        }
        unset($o);
        uasort($av, fn($x, $y) => [$ORD[$x[1]] ?? 9, $y[0]] <=> [$ORD[$y[1]] ?? 9, $x[0]]); krsort($cv, SORT_NATURAL); uasort($cv, fn($x, $y) => $ORD[$x] <=> $ORD[$y]);
        return ['avisos' => array_map(fn($x) => [$x[0], $x[1], array_values($x[2])], array_values($av)), 'cves' => $cv];
    }

    /** Lista de comprobación después del parche. @return array<int, array{0: string, 1: string, 2: string}> [control, resultado, ok|av|mal|na] */
    public static function comprobaciones(array $s, ?array $a, array $d, array $cmp): array
    {
        $l = fn(string $k) => array_values(array_filter(array_map('trim', $d['s'][$k]['l'] ?? []), 'strlen')); $hay = fn(string $k) => isset($d['s'][$k]);
        $rc = function (string $k) use ($l) { foreach ($l($k) as $x) if (preg_match('/^rc=(\d+)$/', $x, $m)) return (int) $m[1]; return null; };
        $e = array_column($cmp, 'estado', 'clave'); $x = array_column($cmp, null, 'clave'); $r = []; $corto = fn(array $q) => implode(', ', array_slice($q, 0, 8)) . (count($q) > 8 ? ' … y ' . (count($q) - 8) . ' más' : '');
        $inst = in_array($s['par_estado'], ['ok', 'nada'], true);
        $r[] = ['Instalación de paquetes', $inst ? 'Terminó sin errores: ' . count($s['par']['cambios'] ?? []) . ' paquetes' . (!empty($s['par']['d']['historial']) ? ", transacción #{$s['par']['d']['historial']}" : '') : 'No terminó bien', $inst ? 'ok' : 'mal'];
        $k = $l('e_kernel')[0] ?? ''; $g = str_replace('/boot/vmlinuz-', '', $l('p_grub')[0] ?? '');
        $r[] = ['Kernel en uso', $g === '' ? $k : ($g === $k ? "$k, el que arranca por omisión" : "Corre $k, pero el de arranque es $g: falta reiniciar"), $g === '' ? 'na' : ($g === $k ? 'ok' : 'av')];
        $ar = (string) ($s['ver']['d']['arranque'] ?? ''); $tras = $ar !== '' && $s['par_en'] && $ar > $s['par_en'];
        $r[] = ['Reinicio después de instalar', $tras ? 'Arrancó el ' . fecha($ar, true) : ($ar !== '' ? 'No se ha reiniciado desde la instalación (arrancó el ' . fecha($ar, true) . ')' : 'Sin dato'), $tras ? 'ok' : (empty($s['par']['d']['reinicio']) ? 'na' : 'av')];
        if ($hay('p_segpend')) { $q = $rc('p_segpend'); $n = count(array_filter($l('p_segpend'), fn($y) => preg_match('/^\S+\.(x86_64|noarch|i686|ppc64le|s390x)\s+\S+\s+\S+/', $y))); $tot = $rc('p_pend') !== null && $rc('p_pend') !== 1 ? (int) ($l('p_pend')[0] ?? 0) : null;
            $r[] = ['Parches de seguridad pendientes', in_array($q, [0, 100], true) ? ($n ? "$n todavía pendientes" : 'Ninguno') . ($tot !== null && $tot > $n ? ' · quedan ' . ($tot - $n) . ' actualizaciones que no son de seguridad' : '') : 'No se pudo consultar el repositorio', in_array($q, [0, 100], true) ? ($n ? 'av' : 'ok') : 'na']; }
        if ($hay('p_paquetes') && $rc('p_paquetes') !== null) $r[] = ['Dependencias de paquetes', $rc('p_paquetes') === 0 ? 'Sin conflictos ni duplicados' : 'Hay problemas: ' . $corto(array_filter($l('p_paquetes'), fn($y) => !str_starts_with($y, 'rc='))), $rc('p_paquetes') === 0 ? 'ok' : 'av'];
        // fstab contra lo montado, y si lo que falta ya faltaba antes
        $mt = fn(?array $z) => array_map(fn($y) => strtok($y, ' '), $z['s']['c_montajes']['l'] ?? []); $md = $mt($d); $ma = $mt($a); $no = [];
        foreach ($l('c_fstab') as $y) { $c = preg_split('/\s+/', $y); if (isset($c[3]) && str_starts_with($c[1], '/') && !in_array($c[2], ['swap', 'tmpfs', 'proc', 'sysfs', 'devpts'], true) && !preg_match('/(^|,)noauto(,|$)/', $c[3]) && !in_array(rtrim($c[1], '/') ?: '/', $md, true)) $no[] = $c[1] . ($a && !in_array($c[1], $ma, true) ? ' (tampoco estaba antes)' : ''); }
        $r[] = ['Sistemas de archivos', count($md) . ' montados' . ($no ? ' · del fstab no están: ' . $corto($no) : ', todos los del fstab'), $no ? 'av' : 'ok'];
        if ($df = array_filter($l('e_df'), fn($y) => preg_match('/\s(\d+)% (\S+)$/', $y, $m) && (int) $m[1] >= 90)) $r[] = ['Espacio en disco', $corto(array_map(fn($y) => preg_replace('/^.*\s(\d+%) (\S+)$/', '$2 al $1', $y), $df)), 'av'];
        else $r[] = ['Espacio en disco', 'Ningún sistema de archivos arriba de 90 %', 'ok'];
        $red = array_filter(['c_ip', 'c_rutas', 'c_dns', 'c_hosts'], fn($y) => ($e[$y] ?? 'igual') === 'revisar');
        $r[] = ['Red', !$cmp ? 'Sin foto de antes para comparar' : ($red ? 'Cambió: ' . implode(', ', array_map(fn($y) => self::CONFIG[$y][0], $red)) : 'IP, rutas, DNS y hosts iguales que antes'), !$cmp ? 'na' : ($red ? 'av' : 'ok')];
        if ($cmp) {
            $f = $x['c_puertos']['faltan'] ?? []; $r[] = ['Puertos', $f ? 'Ya no escuchan: ' . $corto($f) : 'Siguen escuchando los mismos' . (($x['c_puertos']['nuevos'] ?? []) ? ' · nuevos: ' . $corto($x['c_puertos']['nuevos']) : ''), $f ? 'av' : 'ok'];
            $f = $x['c_servicios']['faltan'] ?? []; $im = array_filter($f, fn($y) => !preg_match(self::DEMANDA, $y));
            $r[] = ['Servicios', $im ? 'Ya no corren: ' . $corto($im) : 'Corren los mismos que antes' . ($f ? ' · ' . count($f) . ' de escritorio o bajo demanda no se han prendido, es normal' : ''), $im ? 'av' : 'ok'];
        }
        $f = $l('c_fallidos'); $nu = $a ? ($x['c_fallidos']['nuevos'] ?? []) : $f;
        $r[] = ['Servicios en falla', !$f ? 'Ninguno' : ($nu ? 'Nuevos: ' . $corto($nu) : 'Ninguno nuevo') . (($v = array_diff($f, $nu)) ? ' · ya fallaban antes: ' . $corto($v) : ''), $nu ? 'av' : 'ok'];
        if ($hay('p_hora')) { $t = implode("\n", array_merge($l('p_hora'), $l('p_sincronia'))); $si = (bool) preg_match('/synchronized: yes/i', $t); $r[] = ['Hora sincronizada', $si ? 'Sí' . (preg_match('/^Reference ID\s*:.*\((.+)\)/m', $t, $m) ? ", con {$m[1]}" : '') : 'No está sincronizada', $si ? 'ok' : 'av']; }
        if (isset($e['c_selinux'])) $r[] = ['SELinux', $e['c_selinux'] === 'igual' ? 'Igual que antes: ' . ($l('e_selinux')[0] ?? '') : "Cambió de {$x['c_selinux']['antes']} a {$x['c_selinux']['despues']}", $e['c_selinux'] === 'igual' ? 'ok' : 'av'];
        if ($hay('p_errores')) $r[] = ['Errores en el arranque', ($n = count($l('p_errores'))) ? ($n >= 20 ? '20 o más' : $n) . ' renglones de error en el journal; se listan en las evidencias' : 'Ninguno en el journal', $n ? 'na' : 'ok'];
        return $r;
    }

    // ------------------------------------------------------------------ formato

    public static function ajustes(int $cuenta): array
    {
        return (json_decode((string) DB::val('SELECT datos FROM parches_ajustes WHERE cuenta_id = ?', [$cuenta]), true) ?: []) + ['cliente' => (string) DB::val('SELECT nombre FROM cuentas WHERE id = ?', [$cuenta])] + self::AJUSTES;
    }

    public static function dir(): string { return BASE_PATH . '/storage/reportes'; }

    /** Motivo por el que no se puede guardar ahora (p. ej. el filesystem no está montado), o null */
    public static function problema(): ?string
    {
        $d = self::dir(); if (!is_dir($d)) @mkdir($d, 0700, true);
        if (!is_dir($d) || !is_writable($d)) return 'La carpeta de reportes (storage/reportes) no permite escribir: revisa que su filesystem esté montado.';
        if (disk_free_space($d) < 200 * 1048576) return 'Quedan menos de 200 MB libres en la carpeta de reportes.';
        return null;
    }

    // ------------------------------------------------------------------ cifrado en disco

    private const MAGIA = "SHKREP1\n";

    /** Archivo en disco. El registro guarda la ruta del PDF; el cifrado es esa misma ruta con .shk (los de antes de cifrar no lo llevan) */
    public static function ruta(array $r): string { $f = self::dir() . '/' . $r['ruta']; return is_file("$f.shk") || !is_file($f) ? "$f.shk" : $f; }

    /**
     * XChaCha20-Poly1305 con una llave derivada de la maestra (storage/llaves, fuera de la carpeta de reportes).
     * Formato: marca · huella de la llave (8 B) · nonce (24 B) · datos. El folio va autenticado: un archivo no puede pasar por otro.
     */
    private static function cifrar(string $pdf, string $folio): string
    {
        $k = Secreto::derivar('reportes'); $cab = self::MAGIA . substr(hash('sha256', $k, true), 0, 8); $n = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        return $cab . $n . sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($pdf, $cab . $folio, $n, $k);
    }

    private static function descifrar(string $c, string $folio): string
    {
        $k = Secreto::derivar('reportes'); $l = strlen(self::MAGIA); $nl = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES; $cab = substr($c, 0, $l + 8);
        if (!str_starts_with($c, self::MAGIA) || strlen($c) < $l + 8 + $nl + 16) throw new \RuntimeException('el archivo cifrado está dañado');
        if (!hash_equals(substr(hash('sha256', $k, true), 0, 8), substr($cab, $l))) throw new \RuntimeException('se cifró con otra llave maestra: recupera storage/llaves/maestra.key del respaldo');
        $p = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($c, $l + 8 + $nl), $cab . $folio, substr($c, $l + 8, $nl), $k);
        if ($p === false) throw new \RuntimeException('el archivo cambió: no pasa la autenticación del cifrado');
        return $p;
    }

    /** Guarda el PDF cifrado con otro nombre, comprueba que se puede abrir y hasta entonces lo renombra */
    private static function guardarCifrado(string $pdf, string $folio, string $dest): void
    {
        $c = self::cifrar($pdf, $folio); $t = "$dest.tmp"; $o = umask(0077);
        try {
            if (@file_put_contents($t, $c) !== strlen($c) || self::descifrar((string) file_get_contents($t), $folio) !== $pdf || !chmod($t, 0400) || !rename($t, $dest)) throw new \RuntimeException('No se pudo guardar el reporte: revisa el espacio de storage/reportes.');
        } finally { umask($o); if (is_file($t)) @unlink($t); }
    }

    /** Cifra los PDF emitidos antes de que existiera el cifrado. Solo los que pasan la comprobación; el original se borra cuando el cifrado ya se comprobó. @return string[] */
    public static function cifrarPendientes(): array
    {
        $hechos = [];
        foreach (DB::all('SELECT * FROM parches_reportes ORDER BY id') as $r) {
            $f = self::dir() . '/' . $r['ruta']; if (!is_file($f)) continue;
            if (!is_file("$f.shk")) { $x = self::revisar($r); if (!$x['ok']) continue; self::guardarCifrado($x['pdf'], $r['folio'], "$f.shk"); }
            if (!self::revisar($r)['ok']) continue;   // ya lee el cifrado: si no abre bien, el original se queda
            @chmod($f, 0600); if ($h = @fopen($f, 'r+b')) { fwrite($h, str_repeat("\0", (int) filesize($f))); fflush($h); fsync($h); fclose($h); }
            unlink($f); $hechos[] = $r['folio'];
        }
        return $hechos;
    }

    /** Abre el archivo guardado, vuelve a calcular la huella del PDF y comprueba su firma. @return array{ok: bool, motivo: string, sha256: ?string, pdf?: string} */
    public static function revisar(array $r): array
    {
        $f = self::ruta($r);
        if (!is_file($f)) return ['ok' => false, 'motivo' => 'el archivo no está en la carpeta de reportes', 'sha256' => null];
        $pdf = (string) @file_get_contents($f);
        if (str_ends_with($f, '.shk')) try { $pdf = self::descifrar($pdf, $r['folio']); } catch (\RuntimeException $e) { return ['ok' => false, 'motivo' => $e->getMessage(), 'sha256' => null]; }
        $sha = hash('sha256', $pdf);
        if (!hash_equals($r['sha256'], $sha)) return ['ok' => false, 'motivo' => 'el archivo cambió: su huella ya no es la que se registró al emitirlo', 'sha256' => $sha];
        $fi = DB::one('SELECT * FROM firmas WHERE id = ?', [$r['firma_id']]);
        if (!$fi || $fi['sha256'] !== $sha) return ['ok' => false, 'motivo' => 'no se encontró su firma', 'sha256' => $sha];
        $c = Firmas::comprobar($fi);
        if (!$c['valida']) return ['ok' => false, 'motivo' => 'la firma no es válida', 'sha256' => $sha];
        return ['ok' => true, 'motivo' => 'Auténtico: es exactamente el que emitió Shikata' . ($c['postcuantica'] ? ' (firma ML-DSA-65 + Ed25519)' : ' (firma Ed25519)'), 'sha256' => $sha, 'pdf' => $pdf];
    }

    // ------------------------------------------------------------------ emisión

    /** Emite el reporte de la ventana. Devuelve la fila registrada. */
    public static function emitir(int $cuenta, array $v, ?string $por, int $corrida, callable $log, ?callable $avance = null): array
    {
        if ($e = self::problema()) throw new \RuntimeException($e);
        $folio = 'SHK-PAR-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
        $log("Juntando evidencias · folio $folio");
        $d = self::datos($cuenta, $v, $folio, $por, $avance);
        $j = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); $huella = hash('sha256', $j);
        $d['verificacion'] = ['folio' => $folio, 'datos' => $huella, 'llave' => Firmas::publicas()['huella'], 'alg' => Firmas::publicas()['alg']];
        // El PDF sin cifrar solo existe en memoria (/dev/shm) mientras se arma
        $tmp = is_writable('/dev/shm') ? '/dev/shm' : BASE_PATH . '/storage/tmp'; @mkdir($tmp, 0700, true); $base = $tmp . '/shikata_par_' . bin2hex(random_bytes(6));
        $o = umask(0077);
        try {
            file_put_contents("$base.json", json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
            $log('Armando el PDF (' . count($d['servidores']) . ' servidor(es))…');
            $py = is_executable(BASE_PATH . '/.venv/bin/python') ? BASE_PATH . '/.venv/bin/python' : 'python3';
            exec(escapeshellarg($py) . ' ' . escapeshellarg(BASE_PATH . '/bin/pdf_parches.py') . ' ' . escapeshellarg("$base.json") . ' ' . escapeshellarg("$base.pdf") . ' 2>&1', $out, $rc);
            if ($rc !== 0 || !is_file("$base.pdf")) throw new \RuntimeException('No se pudo generar el PDF: ' . mb_substr(implode(' ', array_slice($out, -3)), 0, 400));
            $n = trim((string) preg_replace('/[^A-Za-z0-9]+/', '_', (string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $v['folio'] ?: $v['nombre'])), '_');
            $sub = $cuenta . '/' . date('Y/m'); $nombre = "Reporte_Parches_{$n}_{$folio}.pdf";
            if (!is_dir(self::dir() . "/$sub") && !mkdir(self::dir() . "/$sub", 0700, true)) throw new \RuntimeException('No se pudo crear la carpeta del reporte.');
            $dest = self::dir() . "/$sub/$nombre.shk"; $pdf = (string) file_get_contents("$base.pdf");
            self::guardarCifrado($pdf, $folio, $dest);
            $fid = Firmas::registrar("$base.pdf", $nombre, $cuenta, $por);   // la huella y la firma son del PDF, no del archivo cifrado
        } finally { umask($o); @unlink("$base.json"); @unlink("$base.pdf"); }
        if (!$fid) { @unlink($dest); throw new \RuntimeException('No se pudo firmar el reporte, así que no se emitió.'); }
        $r = ['cuenta_id' => $cuenta, 'ventana_id' => $v['id'], 'corrida_id' => $corrida, 'folio' => $folio, 'ventana' => $v['nombre'], 'cambio' => $v['folio'], 'archivo' => $nombre, 'ruta' => "$sub/$nombre", 'bytes' => strlen($pdf),
            'sha256' => hash('sha256', $pdf), 'huella_datos' => $huella, 'firma_id' => $fid, 'servidores' => count($d['servidores']), 'resultado' => $d['dictamen'][0], 'por' => $por, 'fecha' => date('Y-m-d H:i:s')];
        $r['id'] = DB::insert('parches_reportes', $r);
        try { Cadena::sellar('parches_reportes'); } catch (\Throwable $t) {}
        $log("✔ $nombre · " . round($r['bytes'] / 1024) . ' KB'); $log('  SHA-256 ' . $r['sha256']);
        return $r;
    }

    /** Todo lo que lleva el PDF */
    private static function datos(int $cuenta, array $v, string $folio, ?string $por, ?callable $avance): array
    {
        $aj = self::ajustes($cuenta); $srv = Parches::servidores($cuenta, (int) $v['id']); $omit = 0; $oc = array_filter(array_map('mb_strtolower', (array) $aj['ocultar']));
        // Renglones con datos de administración (cuentas técnicas, saltos…): no se imprimen y el reporte dice cuántos se omitieron
        $limpia = function (array $l) use ($oc, &$omit) { return array_values(array_filter($l, function ($x) use ($oc, &$omit) { foreach ($oc as $o) if (str_contains(mb_strtolower(is_array($x) ? implode(' ', $x) : $x), $o)) { $omit++; return false; } return true; })); };
        $E = ['ok' => ['Correcto', 'ok'], 'nada' => ['Ya estaba al día', 'ok'], 'diferencias' => ['Con diferencias', 'av'], 'aviso' => ['Con avisos', 'av'], 'error' => ['Con error', 'mal'], 'bloqueo' => ['Bloqueado', 'mal'], 'corriendo' => ['Sin confirmar', 'av'], 'no_volvio' => ['No regresó', 'mal'], 'atorado' => ['Atorado', 'mal'],
            'manual' => ['Tomado por fuera', 'ok'], 'exento' => ['Sin snapshot', 'av'], 'borrado' => ['Tomado y borrado', 'ok']];
        $et = fn($e) => $E[$e] ?? [$e ? (string) $e : 'No se hizo', 'na'];
        $out = []; $i = 0; $paq = 0; $seg = 0; $bien = 0; $dif = 0; $mal = 0; $pend = 0;
        foreach ($srv as $id => $s) {
            $a = self::evidencia((int) $v['id'], $id, 'antes'); $d = self::evidencia((int) $v['id'], $id, 'despues'); $vd = $s['val']['d'] ?? []; $an = json_decode((string) $s['antes'], true) ?: [];
            $cmp = $a && $d ? self::comparar($a, $d) : []; $cam = $s['par']['cambios'] ?? []; $paq += count($cam);
            $listo = in_array($s['par_estado'], ['ok', 'nada'], true); $revisar = array_merge($s['ver']['dif'] ?? [], []);
            $fr = !empty($s['par']['d']['reinicio']) && (!$s['rei_en'] || $s['rei_en'] < $s['par_en'] || $s['rei_estado'] !== 'ok');
            if (in_array($s['par_estado'], ['error', 'atorado'], true) || in_array($s['rei_estado'], ['error', 'no_volvio'], true)) { $mal++; $g = 'mal'; }
            elseif (!$listo || $fr || !$d) { $pend++; $g = 'na'; } elseif ($s['ver_estado'] !== 'ok') { $dif++; $g = 'av'; } else { $bien++; $g = 'ok'; }
            $term = function (?array $e, array $cl = self::EVIDENCIA) use ($limpia) { $r = []; if ($e) foreach ($cl as $k) if (isset($e['s'][$k])) $r[] = ['cmd' => $e['s'][$k]['cmd'], 'l' => array_slice($limpia($e['s'][$k]['l']), 0, 45)]; return $r; };
            $logi = ($z = base64_decode((string) ($s['par']['log'] ?? ''), true)) ? array_values(array_filter(explode("\n", (string) @gzdecode($z)), 'strlen')) : [];
            $out[] = ['host' => (string) $s['host'], 'ip' => (string) ($s['inv']['ip_acceso'] ?? ''), 'prod' => !empty($s['inv']['prod']), 'estado' => $g,
                'so_antes' => $an['so'] ?? $vd['so'] ?? null, 'so_despues' => $s['ver']['d']['so'] ?? null, 'kernel_antes' => $an['kernel'] ?? $vd['kernel_corre'] ?? null, 'kernel_despues' => $s['ver']['d']['kernel'] ?? null,
                'datos' => array_values(array_filter([
                    ['Servidor', $s['host'] . ' — ' . ($s['inv']['ip_acceso'] ?? '') . (!empty($s['inv']['prod']) ? ' (producción)' : '')],
                    ['Suscripción', implode(' · ', array_filter([$vd['sub_org'] ?? '', $vd['sub_env'] ?? '', $vd['sub_servidor'] ?? '', $vd['rhui'] ?? '']))],
                    ['Snapshot', $et($s['snap_estado'])[0] . ($s['snap_nombre'] ? " — {$s['snap_nombre']}" : '') . ($s['snap_nota'] ? " ({$s['snap_nota']})" : '') . ($s['snap_en'] ? ', ' . fecha($s['snap_en'], true) : '')],
                    ['Descarga previa', $s['des_estado'] ? $et($s['des_estado'])[0] . ', ' . fecha($s['des_en'], true) : 'No se hizo'],
                    ['Instalación', $et($s['par_estado'])[0] . ($s['par_en'] ? ', ' . fecha($s['par_en'], true) . ' · ' . count($cam) . ' paquetes' . (!empty($s['par']['d']['historial']) ? " · transacción #{$s['par']['d']['historial']} de yum/dnf" : '') : '') . (!empty($s['par']['error']) ? " — {$s['par']['error']}" : (($s['par_estado'] === 'error' && !empty($s['par']['d']['error'])) ? ' — ' . mb_substr($s['par']['d']['error'], 0, 300) : ''))],
                    ['Reinicio', $et($s['rei_estado'])[0] . ($s['rei_en'] ? ', ' . fecha($s['rei_en'], true) : '') . ($fr ? ' — REINICIO PENDIENTE' : '') . (!empty($s['rei']['error']) ? ' — ' . mb_substr($s['rei']['error'], 0, 300) : '')],
                    ['Foto de antes', $a && $s['par_en'] && $a['fecha'] > $s['par_en'] ? 'Se tomó después de instalar y antes de reiniciar (' . fecha($a['fecha'], true) . '): los cambios de la instalación no salen en la comparación' : ''],
                    ['Verificación', $et($s['ver_estado'])[0] . ($s['ver_en'] ? ', ' . fecha($s['ver_en'], true) : '')],
                ], fn($x) => trim((string) $x[1]) !== '')),
                'estados' => array_map($et, [$s['val_estado'], $s['snap_estado'], $s['par_estado'], $s['rei_estado'], $s['ver_estado']]), 'npaq' => count($cam), 'revisar' => $limpia($revisar),
                'config' => array_map(function ($c) use ($limpia) {
                    $x = array_merge(array_map(fn($l) => '− ' . $l, $c['faltan']), array_map(fn($l) => '+ ' . $l, $c['nuevos']), array_map(fn($l) => $l[0] === $l[1] ? '~ ' . $l[0] : "~ {$l[0]} → {$l[1]}", $c['cambian']));
                    $x = $limpia($x); $m = count($x);
                    return ['nombre' => $c['nombre'], 'antes' => $c['antes'], 'despues' => $c['despues'], 'estado' => $c['estado'], 'detalle' => array_merge(array_slice($x, 0, 12), $m > 12 ? ['… y ' . ($m - 12) . ' más'] : [])]; }, $cmp),
                'fecha_antes' => $a ? fecha($a['fecha'], true) : null, 'fecha_despues' => $d ? fecha($d['fecha'], true) : null, 'antes' => $term($a), 'despues' => $term($d),
                'post' => array_map(fn($b) => ['l' => array_values(array_filter($b['l'], fn($x) => !preg_match('/^rc=\d+$/', $x))) ?: ['(sin resultados)']] + $b, $term($d, ['p_kernel', 'p_grub', 'p_reinicio', 'p_historial', 'p_segpend', 'p_paquetes', 'p_estado', 'p_hora', 'p_suscripcion', 'p_discos', 'p_errores'])),
                'comprobaciones' => $d ? self::comprobaciones($s, $a, $d, $cmp) : [], 'corregidos' => $d && $cam ? self::corregidos($d, $cam, $an['kernel'] ?? null) : null,
                'instalacion' => $logi ? ['cmd' => trim((string) ($s['par']['d']['cmd'] ?? 'dnf -y update')), 'l' => $limpia(array_slice($logi, -22))] : null, 'paquetes' => $cam];
            if ($avance) $avance(++$i, count($srv), $s['host']);
        }
        $n = count($out);
        $dict = $mal ? ["$mal de $n con error", 'mal'] : ($pend ? ["$pend de $n sin terminar", 'na'] : ($dif ? ["$bien de $n correctos, $dif con diferencias", 'av'] : ["$n de $n correctos", 'ok']));
        $reg = DB::all('SELECT fecha, host, accion, estado, resumen, por FROM parches_registro WHERE cuenta_id = ? AND ventana_id = ? ORDER BY id', [$cuenta, $v['id']]);
        $ini = DB::val("SELECT MIN(fecha) FROM parches_registro WHERE ventana_id = ? AND accion IN ('parchar','reiniciar')", [$v['id']]); $fin = DB::val("SELECT MAX(fecha) FROM parches_registro WHERE ventana_id = ? AND accion IN ('parchar','revisar','reiniciar','verificar')", [$v['id']]);
        return ['marca' => ['empresa' => $aj['empresa'], 'area' => $aj['area'], 'cliente' => $aj['cliente'], 'color' => $aj['color'], 'pie' => $aj['pie'], 'producto' => Tema::producto(Tema::global())], 'folio' => $folio, 'titulo' => $v['nombre'], 'preliminar' => $pend > 0, 'cambio' => $v['folio'], 'generado' => date('d/m/Y H:i'), 'por' => $por,
            'dictamen' => $dict, 'omitidos' => &$omit, 'kpis' => [['Servidores', $n, 'na'], ['Correctos', $bien, 'ok'], ['Con diferencias', $dif, $dif ? 'av' : 'na'], ['Con error', $mal, $mal ? 'mal' : 'na'], ['Sin terminar', $pend, $pend ? 'av' : 'na'], ['Paquetes cambiados', $paq, 'na']],
            'datos' => array_values(array_filter([['Cambio (CRQ / WO)', $v['folio'] ?: 'Sin folio'], ['Horario autorizado', $v['inicio'] ? fecha($v['inicio'], true) . ' a ' . fecha($v['fin'], true) : 'Sin horario'], ['Ejecución', $ini ? fecha($ini, true) . ' a ' . fecha($fin, true) : 'Sin instalaciones'],
                ['Alcance', $n . ' servidor(es)' . (($np = count(array_filter($out, fn($x) => $x['prod']))) ? ", $np de producción" : '')], ['Parches', ($v['op']['seguridad'] ? 'Solo los de seguridad' : 'Todos los disponibles') . ($v['op']['excluir'] ? ', sin actualizar: ' . implode(', ', $v['op']['excluir']) : '')], ['Estado de la ventana', $v['estado']], ['Notas', $v['notas']]], fn($x) => (string) $x[1] !== '')),
            'servidores' => $out, 'linea' => $limpia(array_map(fn($r) => [fecha($r['fecha'], true), $r['host'], Parches::ACCIONES[$r['accion']][0] ?? $r['accion'], $et($r['estado'])[0], mb_strimwidth((string) $r['resumen'], 0, 260, '…'), (string) $r['por']], $reg))];
    }

    /** Una vez al día: todos los reportes siguen ahí y su huella no cambió. Si algo no cuadra, avisa. */
    public static function revisionDiaria(): ?string
    {
        $f = BASE_PATH . '/storage/cadena/reportes_revision'; $hoy = date('Y-m-d');
        if (is_file($f) && trim((string) file_get_contents($f)) === $hoy) return null;
        $mal = []; self::cifrarPendientes();
        foreach (DB::all('SELECT * FROM parches_reportes') as $r) { $x = self::revisar($r); if (!$x['ok']) $mal[$r['cuenta_id']][] = "{$r['folio']}: {$x['motivo']}"; }
        @mkdir(dirname($f), 0700, true); file_put_contents($f, $hoy);
        foreach ($mal as $c => $l) { Parches::avisar((int) $c, 'Reportes de parches que no pasaron la verificación', implode(' · ', array_slice($l, 0, 10))); Auth::log(null, 'sistema', 'parches_reporte_alterado', implode(' · ', array_slice($l, 0, 10))); }
        return $mal ? '✖ Reportes de parches: ' . implode(' · ', array_merge(...array_values($mal))) : null;
    }
}
