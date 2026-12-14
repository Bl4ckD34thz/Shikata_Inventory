<?php
namespace App\Services;

/**
 * Healthcheck de Windows: convierte las métricas crudas de ansible/salud/salud_windows.ps1 en las mismas revisiones (líneas R)
 * que produce salud.py en Linux, con los mismos umbrales (Salud::umbrales) y los mismos grupos, para reusar sal_* y las pantallas.
 */
final class SaludWin
{
    /** Servicios automáticos que en Windows suelen estar detenidos sin que sea falla (se arrancan solos cuando hacen falta) */
    private const IGNORAR = ['gupdate', 'gupdatem', 'edgeupdate', 'edgeupdatem', 'MicrosoftEdgeElevationService', 'sppsvc', 'RemoteRegistry', 'MapsBroker',
        'CDPSvc', 'tiledatamodelsvc', 'WbioSrvc', 'TrustedInstaller', 'ShellHWDetection', 'BITS', 'wuauserv', 'UsoSvc', 'DoSvc', 'WaaSMedicSvc', 'sedsvc',
        'dmwappushservice', 'stisvc', 'Wcmsvc', 'clr_optimization_v4.0.30319_32', 'clr_optimization_v4.0.30319_64', 'NetTcpPortSharing', 'GoogleUpdaterService',
        'GoogleUpdaterInternalService', 'AdobeARMservice', 'OneSyncSvc', 'CDPUserSvc', 'WpnUserService', 'tzautoupdate', 'SysMain'];
    /** Eventos del log System que indican falla de disco, de hardware o caídas */
    private const HW_CRIT = [41 => 'apagado inesperado (Kernel-Power)', 6008 => 'el apagado anterior fue inesperado', 1001 => 'pantalla azul (BugCheck)', 55 => 'NTFS: estructura dañada', 98 => 'NTFS: volumen con errores'];
    private const HW_WARN = [7 => 'bloque dañado en disco', 11 => 'error del controlador de disco', 51 => 'error de paginación en disco', 153 => 'reintento de E/S en disco', 129 => 'reinicio del controlador de almacenamiento', 18 => 'WHEA: error de hardware', 19 => 'WHEA: error de hardware corregido', 47 => 'WHEA: error de memoria corregido'];

    public static function convertir(string $crudo, array $U): string
    {
        if (!str_contains($crudo, '##FIN')) return "H\terror\tla salida de PowerShell vino incompleta\n";
        $h = []; $w = []; $sv = []; $dk = []; $red = []; $ev = []; $pg = []; $top = []; $un = []; $x1 = [];
        foreach (preg_split('/\r?\n/', $crudo) as $l) {
            $x = explode("\t", rtrim($l, "\r"));
            match ($x[0]) {
                'H' => $h[$x[1] ?? ''] = $x[2] ?? '',
                'W' => $w[] = $x[1] ?? '',
                'S' => $sv[] = $x, 'D' => $dk[] = $x, 'N' => $red[] = $x, 'E' => $ev[] = $x, 'G' => $pg[] = $x, 'X' => $top[] = $x, 'U' => $un[] = $x,
                'B', 'C', 'M', 'P', 'WS', 'GW', 'DNS' => $x1[$x[0]] = $x,
                default => null,
            };
        }
        $o = ["H\tso\t" . ($h['so'] ?? ''), "H\tkernel\t" . ($h['kernel'] ?? ''), "H\troot\t" . ($h['root'] ?? '0'), "H\tsistema\twindows"];
        $R = function (string $g, string $k, string $rev, string $e, string $v = '', string $d = '') use (&$o) {
            $o[] = implode("\t", ['R', $g, $k, $rev, $e, mb_substr(str_replace(["\t", "\n"], ' ', $v), 0, 200), mb_substr(str_replace(["\t", "\n"], ' ', $d), 0, 1500)]);
        };
        $nivel = fn(?float $v, float $wn, float $cr, bool $rev = false) => $v === null ? 'NA' : ($rev ? ($v <= $cr ? 'CRIT' : ($v <= $wn ? 'WARN' : 'OK')) : ($v >= $cr ? 'CRIT' : ($v >= $wn ? 'WARN' : 'OK')));
        $f1 = fn($v) => rtrim(rtrim(sprintf('%.1f', $v), '0'), '.');
        $gb = fn($b) => $f1($b / 1073741824);

        // Sistema
        if (isset($x1['B'])) {
            $up = max(0, (int) $x1['B'][2] - (int) $x1['B'][1]); $o[] = "H\tuptime\t$up";
            $d = intdiv($up, 86400); $hh = intdiv($up % 86400, 3600); $mm = intdiv($up % 3600, 60);
            $info = $up < $U['uptime_info'] * 86400;
            $R('Sistema', 'uptime', 'Tiempo encendido', $info ? 'INFO' : 'OK', $d ? "$d d $hh h" : ($hh ? "$hh h $mm min" : "$mm min"), $info ? 'Reinició hace poco' : '');
        }
        if (isset($x1['C'])) {
            $cpu = (float) $x1['C'][1]; $cola = (int) $x1['C'][2]; $n = max(1, (int) $x1['C'][3]);
            $R('Sistema', 'cpu', 'Uso de CPU', $nivel($cpu, $U['cpu_warn'], $U['cpu_crit']), $f1($cpu) . ' %', 'muestra de 2 s');
            $R('Sistema', 'carga', 'Cola del procesador', $nivel($cola / $n, $U['carga_warn'], $U['carga_crit']), "$cola / $n CPU", 'procesos esperando CPU');
        }
        // Memoria
        if (isset($x1['M'])) {
            [, $tot, $lib, $vt, $vl] = array_map('floatval', $x1['M']) + [0, 0, 0, 0, 0];
            if ($tot > 0) {
                $pd = $lib / $tot * 100;
                $R('Memoria', 'memoria', 'Memoria disponible', $nivel($pd, $U['mem_warn'], $U['mem_crit'], true), $f1($pd) . ' %',
                    $f1($lib / 1048576) . ' GB libres de ' . $f1($tot / 1048576) . ' GB' . ($top ? ' · más usados: ' . implode(', ', array_map(fn($t) => "{$t[1]} {$t[2]} MB", $top)) : ''));
            }
            if ($vt > 0) { $pc = ($vt - $vl) / $vt * 100; $R('Memoria', 'commit', 'Memoria comprometida (RAM + paginación)', $nivel($pc, 90, 97), $f1($pc) . ' %', $f1(($vt - $vl) / 1048576) . ' GB de ' . $f1($vt / 1048576) . ' GB'); }
        }
        $at = array_sum(array_map(fn($p) => (int) $p[2], $pg)); $us = array_sum(array_map(fn($p) => (int) $p[3], $pg));
        if ($at > 0) $R('Memoria', 'swap', 'Archivo de paginación en uso', $nivel($us / $at * 100, $U['swap_warn'], $U['swap_crit']), $f1($us / $at * 100) . ' %',
            implode(', ', array_map(fn($p) => "{$p[1]}: {$p[3]} MB de {$p[2]} MB (pico {$p[4]} MB)", $pg)));
        else $R('Memoria', 'swap', 'Archivo de paginación en uso', 'INFO', 'sin archivo de paginación', '');
        // Discos
        $peor = 'OK';
        foreach ($dk as $d) {
            [, $u, $tam, $libre] = $d + [0, '', 0, 0];
            if ((float) $tam <= 0) continue;
            $pc = ((float) $tam - (float) $libre) / (float) $tam * 100;
            $e = $nivel($pc, $U['disco_warn'], $U['disco_crit']);
            $R('Discos', 'fs:' . $u, 'Espacio ' . $u, $e, $f1($pc) . ' %', $gb((float) $libre) . ' GB libres de ' . $gb((float) $tam) . ' GB' . (!empty($d[4]) ? " ({$d[4]})" : '') . (!empty($d[5]) ? " · {$d[5]}" : ''));
        }
        if (!$dk) $R('Discos', 'df', 'Espacio en disco', 'NA', 'no se pudo leer', '');
        // Unidades de red (equivale a los montajes de red de Linux)
        if ($un) $R('Montajes', 'red', 'Unidades de red', array_filter($un, fn($u) => (float) ($u[3] ?? 0) <= 0) ? 'WARN' : 'OK', (string) count($un),
            implode(', ', array_map(fn($u) => "{$u[1]} → {$u[2]}" . ((float) ($u[3] ?? 0) <= 0 ? ' (sin respuesta)' : ''), $un)));
        // Hora
        $wt = implode("\n", $w); $fuente = preg_match('/^Source:\s*(.+)$/mi', $wt, $m) ? trim($m[1]) : null;
        $off = preg_match('/^Phase Offset:\s*(-?[\d.]+)s/mi', $wt, $m) ? abs((float) $m[1]) : null;
        $err = preg_match('/^Last Sync Error:\s*(\d+)/mi', $wt, $m) ? (int) $m[1] : null;
        $hace = preg_match('/^Time since Last Good Sync Time:\s*([\d.]+)s/mi', $wt, $m) ? (float) $m[1] : null;
        if (($x1['WS'][1] ?? '') !== 'Running') $R('Hora', 'ntp', 'Hora sincronizada (NTP)', 'CRIT', 'w32time detenido', 'El servicio de hora de Windows no está corriendo');
        elseif ($fuente === null) $R('Hora', 'ntp', 'Hora sincronizada (NTP)', 'NA', 'no se pudo leer', 'w32tm /query /status no regresó datos en inglés o sin permiso');
        elseif (preg_match('/Local CMOS Clock|Free-running System Clock/i', $fuente)) $R('Hora', 'ntp', 'Hora sincronizada (NTP)', 'CRIT', 'no sincroniza', "Fuente: $fuente (reloj local, sin servidor de hora)");
        else {
            $e = $err ? 'WARN' : $nivel($off ?? 0.0, $U['offset_warn'], $U['offset_crit']);
            if ($hace !== null && $hace > 86400 && $e === 'OK') $e = 'WARN';
            $R('Hora', 'ntp', 'Hora sincronizada (NTP)', $e, $off !== null ? $f1($off * 1000) . ' ms' : 'sí', "Fuente: $fuente" . ($hace !== null ? ' · última sincronización hace ' . $f1($hace) . ' s' : '') . ($err ? " · último error $err" : ''));
        }
        // Servicios automáticos detenidos (sin contar los de inicio retrasado o por desencadenador que ya terminaron, ni los conocidos)
        $ign = array_merge(self::IGNORAR, (array) ($U['servicios_ignorar_windows'] ?? []));
        $caidos = []; $omit = [];
        foreach ($sv as $s) {
            $base = preg_replace('/_[0-9a-f]{4,}$/i', '', (string) $s[1]);
            if (in_array($s[1], $ign, true) || in_array($base, $ign, true) || (($s[4] ?? '0') === '1' || ($s[5] ?? '0') === '1') && (int) ($s[6] ?? 0) === 0) { $omit[] = $s[1]; continue; }
            $caidos[] = "{$s[2]} ({$s[1]})" . ((int) ($s[6] ?? 0) ? ' · código ' . $s[6] : '');
        }
        $R('Servicios', 'failed', 'Servicios automáticos detenidos', $caidos ? 'WARN' : 'OK', (string) count($caidos), implode(', ', array_slice($caidos, 0, 25)) . ($omit ? ($caidos ? ' · ' : '') . 'no cuentan (retrasados, por desencadenador o conocidos): ' . implode(', ', $omit) : ''));
        // Reinicio pendiente
        $pend = array_filter(explode(',', (string) ($x1['P'][1] ?? '')));
        $fuerte = array_intersect($pend, ['CBS', 'WindowsUpdate']);
        $R('Kernel', 'reinicio', 'Reinicio pendiente', $fuerte ? 'WARN' : ($pend ? 'INFO' : 'OK'), $pend ? 'sí' : 'no',
            $fuerte ? 'Actualizaciones instaladas que esperan reinicio (' . implode(', ', $fuerte) . ')' : ($pend ? 'Solo hay archivos por reemplazar al reiniciar (PendingFileRename): es común y no siempre requiere reinicio' : ''));
        // Errores de disco / hardware y del sistema (24 h)
        $hw = []; $crit = false; $por = [];
        foreach ($ev as $e) {
            $id = (int) ($e[1] ?? 0); $prov = (string) ($e[2] ?? '');
            $por[$prov] = ($por[$prov] ?? 0) + 1;
            if (isset(self::HW_CRIT[$id]) && preg_match('/Kernel-Power|EventLog|BugCheck|WER-SystemErrorReporting|Ntfs/i', $prov)) { $hw[] = "$id " . self::HW_CRIT[$id]; $crit = true; }
            elseif (isset(self::HW_WARN[$id]) && preg_match('/disk|storport|stor|iaStor|LSI|vmw|pvscsi|WHEA|Ntfs|volmgr/i', $prov)) $hw[] = "$id " . self::HW_WARN[$id] . " ($prov)";
        }
        $hw = array_count_values($hw); arsort($hw);
        $R('Kernel', 'errores_hw', 'Errores de disco / hardware (24 h)', $hw ? ($crit ? 'CRIT' : 'WARN') : 'OK', (string) array_sum($hw),
            implode(', ', array_map(fn($k, $n) => $n > 1 ? "$k ×$n" : $k, array_keys($hw), $hw)));
        arsort($por);
        $R('Kernel', 'eventos', 'Errores en el log System (24 h)', $ev ? 'INFO' : 'OK', (string) count($ev) . (count($ev) >= 500 ? '+' : ''),
            implode(', ', array_map(fn($k, $n) => "$k ×$n", array_keys(array_slice($por, 0, 8, true)), array_slice($por, 0, 8, true))));
        // Red
        $desc = array_filter($red, fn($n) => (int) ($n[2] ?? 2) !== 2);
        if ($red) $R('Red', 'adaptadores', 'Adaptadores de red conectados', $desc ? 'WARN' : 'OK', (count($red) - count($desc)) . ' de ' . count($red),
            $desc ? 'Desconectados: ' . implode(', ', array_map(fn($n) => "{$n[1]} ({$n[3]}, " . ((int) $n[2] === 7 ? 'sin cable / sin red' : 'estado ' . $n[2]) . ')', $desc)) : '');
        if (isset($x1['GW'])) {
            $g = $x1['GW'][1] ?? ''; $ok = (int) ($x1['GW'][2] ?? 0);
            $arp = ($x1['GW'][3] ?? '0') === '1';   // muchos gateways filtran ICMP: si está en la tabla ARP, la red sí está
            $R('Red', 'gateway', 'Gateway responde', $g === '' ? 'WARN' : ($ok === 0 ? ($arp ? 'OK' : 'CRIT') : ($ok < 3 ? 'WARN' : 'OK')), $g ?: 'sin ruta por defecto',
                $g === '' ? '' : ($ok === 0 ? ($arp ? 'no contesta ping (ICMP filtrado) pero responde en la red (ARP)' : 'no contestó ping ni está en la tabla ARP') : ($ok < 3 ? (3 - $ok) . ' de 3 pings perdidos' : '3 de 3 pings')));
        }
        if (isset($x1['DNS'])) $R('Red', 'dns', 'Se resuelve su propio nombre', ($x1['DNS'][2] ?? '0') === '1' ? 'OK' : 'WARN', (string) ($x1['DNS'][1] ?? ''), ($x1['DNS'][2] ?? '0') === '1' ? '' : 'el DNS no lo resuelve');
        $o[] = '##FIN';
        return implode("\n", $o) . "\n";
    }
}
