<?php
namespace App\Services;

/**
 * Accesos en Windows: convierte la salida de ansible/accesos/accesos_windows.ps1 al formato de la auditoría de Linux (líneas H/G/U)
 * y define el «sudo» de Windows: pertenecer a grupos locales con privilegio. Administradores = TOTAL (equivale a root);
 * Operadores de copia, de servidores, de cuentas, de impresión y Administradores de Hyper-V = parcial con escape conocido
 * (pueden llegar a administrador); Usuarios avanzados = parcial; Escritorio remoto y Administración remota = acceso, sin privilegio.
 */
final class AccesosWin
{
    /** SID del grupo local → [nombre, nivel] */
    public const GRUPOS = [
        'S-1-5-32-544' => ['Administradores', 'TOTAL'],
        'S-1-5-32-551' => ['Operadores de copia de seguridad', 'PARCIAL_REVISAR'],
        'S-1-5-32-549' => ['Operadores de servidores', 'PARCIAL_REVISAR'],
        'S-1-5-32-548' => ['Operadores de cuentas', 'PARCIAL_REVISAR'],
        'S-1-5-32-550' => ['Operadores de impresión', 'PARCIAL_REVISAR'],
        'S-1-5-32-578' => ['Administradores de Hyper-V', 'PARCIAL_REVISAR'],
        'S-1-5-32-547' => ['Usuarios avanzados', 'PARCIAL'],
        'S-1-5-32-555' => ['Usuarios de escritorio remoto', 'NINGUNO'],
        'S-1-5-32-580' => ['Usuarios de administración remota', 'NINGUNO'],
    ];
    private const PESO = ['NINGUNO' => 0, 'PARCIAL' => 1, 'PARCIAL_REVISAR' => 2, 'TOTAL' => 3];
    /** Cuentas integradas por RID (último número del SID) */
    public const INTEGRADAS = [500 => 'Administrador integrado de Windows', 501 => 'Invitado', 503 => 'Cuenta predeterminada (DefaultAccount)', 504 => 'Cuenta de Windows Defender Application Guard'];

    public static function convertir(string $crudo): string
    {
        if (!str_contains($crudo, '##FIN##')) return "##INICIO##\nH\terror\tla salida de PowerShell vino incompleta\n##FIN##\n";
        $h = []; $grp = []; $mem = []; $usr = []; $llaves = []; $perfil = []; $pol = [];
        foreach (preg_split('/\r?\n/', $crudo) as $l) {
            $x = explode("\t", rtrim($l, "\r"));
            switch ($x[0]) {
                case 'H': $h[$x[1] ?? ''] = $x[2] ?? ''; break;
                case 'G': $grp[$x[1]] = $x[2] ?? ''; break;
                case 'M': if (count($x) >= 4) $mem[$x[1]][] = ['ruta' => $x[2], 'clase' => $x[3], 'sid' => $x[4] ?? '']; break;
                case 'U': if (count($x) >= 12) $usr[$x[1]] = $x; break;
                case 'K': $llaves[$x[1]] = (int) ($x[2] ?? 0); break;
                case 'Z': $perfil[$x[1]] = $x[2] ?? ''; break;
                case 'A': $pol[$x[1] ?? ''] = $x[2] ?? ''; break;
            }
        }
        $hoy = (int) ($h['hoy_dias'] ?? intdiv(time(), 86400));
        $local = []; foreach ($usr as $n => $u) $local[strtolower($n)] = $u;
        // Miembros de cada grupo con privilegio → por cuenta (local por nombre, de dominio por «DOMINIO\nombre»)
        $priv = []; $gl = [];
        foreach (self::GRUPOS as $sid => [$nom]) {
            if (!isset($grp[$sid])) continue;
            $nombres = [];
            foreach ($mem[$sid] ?? [] as $m) {
                $p = explode('/', preg_replace('~^WinNT://~', '', $m['ruta']));
                $esLocal = count($p) === 3 && isset($local[strtolower($p[2])]);
                $clave = $esLocal ? $usr[$local[strtolower($p[2])][1]][1] : (count($p) >= 2 ? $p[count($p) - 2] . '\\' . end($p) : $m['ruta']);
                $priv[$clave]['grupos'][] = $nom;
                $priv[$clave] += ['clase' => $m['clase'], 'sid' => $m['sid'], 'local' => $esLocal];
                $nombres[] = $clave;
            }
            $gl[] = "G\t$nom\t$sid\t" . implode(',', $nombres);
        }
        // Grupos locales de cada cuenta local (todos, no solo los de privilegio)
        $deLocal = [];
        foreach ($mem as $gsid => $ms) foreach ($ms as $m) { $p = explode('/', preg_replace('~^WinNT://~', '', $m['ruta'])); if (count($p) === 3) $deLocal[strtolower($p[2])][] = $grp[$gsid] ?? $gsid; }

        $o = ['##INICIO##'];
        foreach ($h as $k => $v) $o[] = "H\t$k\t$v";
        foreach ($pol as $k => $v) $o[] = "H\tpol:$k\t$v";
        array_push($o, ...$gl);
        $dias = fn(?string $f) => $f ? intdiv((int) strtotime($f . ' UTC'), 86400) : '';
        foreach ($usr as $n => $u) {
            [, , $sid, $dis, $lock, $edad, $max, $flags, $ult, $exp, $nombre, , $vencida] = array_pad($u, 13, '');
            $flags = (int) $flags; $activa = !(int) $dis && !(int) $lock;
            $noVence = (bool) ($flags & 0x10000);
            $uc = (int) $vencida ? 0 : max(1, $hoy - intdiv((int) $edad, 86400));
            $via = $priv[$n]['grupos'] ?? [];
            $o[] = implode("\t", ['U', $n, $sid, '', 'Windows', $activa ? 'si' : 'no', 'local', (int) $dis ? 'BLOQUEADA' : ((int) $lock ? 'BLOQUEADA' : 'ACTIVA'),
                $uc, $noVence ? 99999 : intdiv((int) $max, 86400), $dias($exp), implode(',', array_unique($deLocal[strtolower($n)] ?? [])),
                ($llaves[$sid] ?? 0) + (in_array('Administradores', $via, true) ? ($llaves['administradores'] ?? 0) : 0), $ult ?: ($perfil[$sid] ?? ''),
                $via ? implode('+', $via) : 'no', $nombre . ((int) $lock ? ' (bloqueada por intentos)' : ''), '', '', '']);
        }
        foreach ($priv as $clave => $p) {
            if ($p['local']) continue;
            $grupo = strcasecmp((string) $p['clase'], 'Group') === 0;
            $o[] = implode("\t", ['U', $clave, $p['sid'], '', 'Windows', 'si', 'externo', 'DOMINIO', '', '', '', implode(',', array_unique($p['grupos'])),
                ($llaves[$p['sid']] ?? 0) + (in_array('Administradores', $p['grupos'], true) && !$grupo ? ($llaves['administradores'] ?? 0) : 0), $perfil[$p['sid']] ?? '',
                implode('+', array_unique($p['grupos'])), $grupo ? 'Grupo de dominio: todos sus miembros tienen este acceso' : 'Cuenta de dominio', '', '', '']);
        }
        $o[] = '##FIN##';
        return implode("\n", $o) . "\n";
    }

    /** Nivel real de una cuenta según sus grupos con privilegio (campo «via»): el más alto */
    public static function nivel(string $via): array
    {
        $n = 'NINGUNO'; $reglas = []; $rev = [];
        foreach (array_filter(explode('+', $via), fn($g) => $g !== 'no') as $g) {
            foreach (self::GRUPOS as $sid => [$nom, $niv]) if ($nom === $g) {
                $reglas[] = "$nom (grupo local $sid)";
                if ($niv === 'PARCIAL_REVISAR') $rev[] = "$nom: puede llegar a administrador";
                if (self::PESO[$niv] > self::PESO[$n]) $n = $niv;
            }
        }
        return [$n, false, $rev, [], $reglas];
    }

    /** Rol esperado de las cuentas integradas (por RID); null si no es integrada */
    public static function integrada(string $sid, string $activa): ?array
    {
        $rid = (int) substr(strrchr($sid, '-') ?: '-0', 1);
        if (!isset(self::INTEGRADAS[$rid]) || !preg_match('/^S-1-5-21-/', $sid)) return null;
        if ($rid === 500) return [self::INTEGRADAS[500], 'TOTAL', '-'];
        return [self::INTEGRADAS[$rid], 'NINGUNO', '-'];
    }
}
