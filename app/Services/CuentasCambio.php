<?php
namespace App\Services;

use App\Core\{Auth, Database as DB, Secreto};

/**
 * Cambios en cuentas locales desde Cuentas autorizadas: extender la vigencia (chage -E / -d) y poner una contraseña nueva
 * (chpasswd -e). Playbooks ansible/accesos/vigencia.yml y contrasena.yml. Flujo obligatorio: simular → canario → aplicar en bloques.
 * La contraseña nunca se guarda: Shikata calcula el hash SHA-512, lo guarda cifrado en la corrida solo mientras corre y lo borra al terminar.
 */
class CuentasCambio
{
    public const ACCIONES = ['vigencia' => 'Extender vigencia', 'contrasena' => 'Contraseña nueva'];
    public const ESTADOS = ['ok' => ['Hecho', 'success'], 'simulado' => ['Simulado', 'info'], 'sin_cambio' => ['Ya estaba así', 'secondary'],
        'no_existe' => ['No existe', 'warning'], 'no_local' => ['No es local', 'warning'], 'error' => ['Error', 'danger']];
    /** Días que vale una simulación para poder aplicar */
    public const VIGENCIA_SIM = 7;
    public const DIAS_MAX = 3650;
    public const BLOQUE_MAX = 50;
    public const PASS_MIN = 14;   // chpasswd -e se salta pwquality del servidor: se alinea a CIS (minlen 14)
    /** Días que vale un canario: pasado eso, la siguiente corrida en varios servidores pide otro */
    public const VIGENCIA_CANARIO = 30;
    /** Parámetros que deben ser iguales entre la simulación y el aplicar */
    public const FIRMA = ['vigencia' => ['dias', 'cuenta', 'pass', 'poner', 'homologar'], 'contrasena' => ['forzar', 'desbloquear', 'bloqueadas']];

    /** «servidor_id|usuario» → [servidor_id => [usuarios]] (solo cuentas que el último escaneo encontró; nunca root ni UID 0) */
    public static function objetivos(int $cuenta, array $pares): array
    {
        $hay = [];
        // Sin reglas huérfanas (nombrada en sudoers pero la cuenta no existe) ni servidores fuera de operación: ahí no hay nada que cambiar
        $fuera = Sistema::fuera($cuenta);
        foreach (Accesos::cuentasFlota($cuenta) as $r) if ($r['usuario'] !== 'root' && (string) $r['uid'] !== '0' && $r['origen'] !== 'NO_EXISTE' && !isset($fuera[(int) $r['servidor_id']])) $hay[$r['servidor_id'] . '|' . $r['usuario']] = true;
        $o = [];
        foreach (array_unique(array_map('strval', $pares)) as $p) {
            if (!isset($hay[$p]) || !preg_match('/^(\d+)\|([A-Za-z0-9._@-]{1,64})$/', $p, $m) || $m[2][0] === '-') continue;
            $o[(int) $m[1]][] = $m[2];
        }
        return $o;
    }

    /** Para «En todos los servidores»: usuario de cada permiso → servidores Linux en operación donde el último escaneo encontró la cuenta (tenga root o no; sin reglas huérfanas) */
    public static function donde(int $cuenta, array $todas): array
    {
        $us = array_flip(array_column(DB::all('SELECT DISTINCT usuario FROM acc_excepciones WHERE cuenta_id = ?', [$cuenta]), 'usuario'));
        $med = array_column(Csd::medibles($cuenta), null, 'id'); $r = []; $fuera = Sistema::fuera($cuenta);
        foreach ($todas as $x) {
            if (!isset($us[$x['usuario']]) || $x['usuario'] === 'root' || (string) $x['uid'] === '0' || $x['origen'] === 'NO_EXISTE' || isset($fuera[(int) $x['servidor_id']])) continue;
            $s = $med[(int) $x['servidor_id']] ?? null; if (!$s || WinModulo::es($s)) continue;
            $r[$x['usuario']][] = ['k' => $x['servidor_id'] . '|' . $x['usuario'], 'usuario' => $x['usuario'], 'host' => $x['host'], 'prod' => !empty($s['prod']) ? '1' : '0'];
        }
        return $r;
    }

    /** Valida la contraseña nueva. @return string|null motivo por el que no sirve */
    public static function validarPass(string $p, array $usuarios): ?string
    {
        if (strlen($p) < self::PASS_MIN) return 'La contraseña debe tener al menos ' . self::PASS_MIN . ' caracteres.';
        if (strlen($p) > 128) return 'La contraseña es demasiado larga (máximo 128).';
        if (preg_match('/[\x00-\x1F\x7F:]/', $p)) return 'La contraseña no puede llevar «:» ni caracteres de control.';
        $clases = (int) preg_match('/[a-z]/', $p) + (int) preg_match('/[A-Z]/', $p) + (int) preg_match('/\d/', $p) + (int) preg_match('/[^A-Za-z0-9]/', $p);
        if ($clases < 3) return 'Usa al menos tres de: minúsculas, mayúsculas, números y símbolos.';
        foreach ($usuarios as $u) if (strlen($u) >= 3 && stripos($p, $u) !== false) return "La contraseña no puede contener el nombre de la cuenta ($u).";
        return null;
    }

    /** Hash SHA-512 con sal aleatoria (el formato que entiende chpasswd -e en RHEL 6 a 10) */
    public static function hash(string $p): string
    {
        $abc = './0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz'; $sal = '';
        for ($i = 0; $i < 16; $i++) $sal .= $abc[random_int(0, 63)];
        $h = crypt($p, '$6$rounds=65536$' . $sal . '$');
        if (!str_starts_with($h, '$6$')) throw new \RuntimeException('PHP no pudo calcular el hash SHA-512.');
        return $h;
    }

    /**
     * Candados para aplicar: cada cuenta en cada servidor necesita una simulación correcta de la misma acción en los últimos 7 días,
     * y si son varios servidores la acción ya debe haberse aplicado bien en uno (canario). @return string[] motivos por los que NO
     */
    public static function firma(string $accion, array $par): string
    {
        $f = []; foreach (self::FIRMA[$accion] ?? [] as $k) $f[$k] = (int) ($par[$k] ?? 0);
        return json_encode($f);
    }

    public static function candados(int $cuenta, string $accion, array $obj, array $par = []): array
    {
        $no = []; $firma = self::firma($accion, $par);
        foreach ($obj as $sid => $us) foreach ($us as $u) {
            $sims = DB::all("SELECT parametros FROM acc_cambios WHERE cuenta_id = ? AND servidor_id = ? AND usuario = ? AND accion = ? AND modo = 'simular' AND estado IN ('ok','sin_cambio')
                AND fecha >= datetime('now','localtime', ?)", [$cuenta, $sid, $u, $accion, '-' . self::VIGENCIA_SIM . ' days']);
            $ok = array_filter($sims, fn($x) => self::firma($accion, json_decode((string) $x['parametros'], true) ?: []) === $firma);
            if (!$ok) $no[] = (DB::val('SELECT hostname FROM servidores WHERE id = ?', [$sid]) ?: "#$sid") . " · $u: sin simulación correcta con estas mismas opciones en los últimos " . self::VIGENCIA_SIM . ' días';
        }
        if (count($obj) > 1 && !DB::val("SELECT id FROM acc_cambios WHERE cuenta_id = ? AND accion = ? AND modo = 'aplicar' AND estado = 'ok' AND fecha >= datetime('now','localtime', ?)",
                [$cuenta, $accion, '-' . self::VIGENCIA_CANARIO . ' days']))
            $no[] = '«' . self::ACCIONES[$accion] . '» no se ha aplicado bien en ningún servidor en los últimos ' . self::VIGENCIA_CANARIO . ' días: primero aplícalo en UNO (canario), revisa que la cuenta entre y luego en bloques.';
        return $no;
    }

    /** Última simulación y último cambio aplicado por «servidor|usuario» */
    public static function ultimos(int $cuenta): array
    {
        $r = [];
        foreach (DB::all("SELECT a.* FROM acc_cambios a JOIN (SELECT MAX(id) id FROM acc_cambios WHERE cuenta_id = ? GROUP BY servidor_id, usuario, accion, modo) u ON u.id = a.id", [$cuenta]) as $a)
            $r[$a['servidor_id'] . '|' . $a['usuario']][$a['accion']][$a['modo']] = $a;
        return $r;
    }

    /** Las corridas que ya no están vivas no conservan el hash (ni cifrado) */
    public static function limpiarSecretos(int $cuenta): void
    {
        foreach (DB::all("SELECT id, parametros FROM corridas WHERE cuenta_id = ? AND tipo = 'cta' AND parametros LIKE '%hash_c%'
                AND (estado NOT IN ('en_cola','corriendo') OR (estado = 'en_cola' AND inicio < datetime('now','localtime','-30 minutes')))", [$cuenta]) as $c) {
            $p = json_decode((string) $c['parametros'], true) ?: []; unset($p['hash_c']);
            DB::run('UPDATE corridas SET parametros = ? WHERE id = ?', [json_encode($p), $c['id']]);
        }
        // Carpetas de trabajo de corridas que ya no corren (canceladas o muertas): el log de Ansible se conserva, lo demás se borra
        foreach (glob(BASE_PATH . '/storage/corridas/*_cta', GLOB_ONLYDIR) ?: [] as $d) {
            $id = (int) basename($d);
            if (in_array(DB::val('SELECT estado FROM corridas WHERE id = ?', [$id]), ['en_cola', 'corriendo'], true)) continue;
            if (is_file("$d/ansible.out")) @rename("$d/ansible.out", BASE_PATH . "/storage/corridas/{$id}_ansible.log");
            Csd::borrarDir($d);
        }
    }

    private static function fechaDia(?string $d): ?string { return is_numeric($d) && (int) $d > 0 ? gmdate('Y-m-d', (int) $d * 86400) : null; }

    /** «estado|ult_cambio|max_dias|expira» → arreglo con fechas legibles */
    private static function campos(array $c): array
    {
        [$est, $lc, $mx, $ex] = array_pad($c, 4, '');
        $num = fn($v) => is_numeric($v) ? (int) $v : null;
        return ['contrasena' => $est, 'ult_cambio' => $num($lc), 'max_dias' => $num($mx), 'expira' => $num($ex), 'cuenta_vence' => self::fechaDia($ex),
            'pass_vence' => $est === 'ACTIVA' && $num($lc) && $num($mx) !== null && $num($mx) < 99999 ? self::fechaDia((string) ((int) $lc + (int) $mx)) : null];
    }

    /** Salida de cuentas_cambio.sh → [usuario => [estado, detalle, antes, despues]] */
    public static function parsear(string $t): array
    {
        $r = [];
        foreach (preg_split('/\R/', $t) as $l) {
            $f = explode('|', $l);
            if ($f[0] === '##ANT' && isset($f[1])) $r[$f[1]]['antes'] = self::campos(array_slice($f, 2));
            elseif ($f[0] === '##DES' && isset($f[1])) $r[$f[1]]['despues'] = self::campos(array_slice($f, 2));
            elseif ($f[0] === '##CTA' && isset($f[2])) $r[$f[1]] = ($r[$f[1]] ?? []) + ['estado' => match ($f[2]) { 'OK' => 'ok', 'SIMULADO' => 'simulado', 'SIN_CAMBIO' => 'sin_cambio',
                'NOEXISTE' => 'no_existe', 'NOLOCAL' => 'no_local', default => 'error' }, 'detalle' => trim(implode('|', array_slice($f, 3)))];
        }
        return $r;
    }

    /** Después de aplicar: el renglón del último escaneo toma las fechas nuevas (sin esperar al siguiente escaneo) */
    private static function refrescar(int $cuenta, int $sid, string $u, array $d): void
    {
        $eid = DB::val("SELECT MAX(id) FROM acc_escaneos WHERE cuenta_id = ? AND servidor_id = ? AND estado = 'ok'", [$cuenta, $sid]);
        if (!$eid) return;
        $v = Accesos::vigencia($d);
        DB::run('UPDATE acc_cuentas SET contrasena = ?, ult_cambio = ?, max_dias = ?, expira = ?, pass_vence = ?, cuenta_vence = ?, vigencia = ? WHERE escaneo_id = ? AND usuario = ?',
            [$d['contrasena'], $d['ult_cambio'], $d['max_dias'], $d['expira'], $v['pass_vence'], $v['cuenta_vence'], $v['debe_cambiar'] ? 'debe_cambiar' : null, $eid, $u]);
    }

    /** Corrida «cta»: simula o aplica la acción en las cuentas y servidores elegidos */
    public static function ejecutar(int $corrida, int $cuenta, array $par, callable $log): string
    {
        $accion = $par['accion'] ?? '';
        if (!isset(self::ACCIONES[$accion])) throw new \RuntimeException('Acción desconocida.');
        $aplicar = ($par['modo'] ?? '') === 'aplicar';
        $obj = [];
        foreach ((array) ($par['objetivos'] ?? []) as $sid => $us) $obj[(int) $sid] = array_values(array_filter((array) $us, fn($u) => preg_match('/^[A-Za-z0-9._@][A-Za-z0-9._@-]{0,63}$/', $u)));
        $cred = !empty($par['credencial_id']) ? (int) $par['credencial_id'] : null;
        $hash = null;
        try {
            if ($aplicar && $accion === 'contrasena') {
                $hash = Secreto::descifrar($par['hash_c'] ?? null);
                if (!$hash || !str_starts_with($hash, '$6$')) throw new \RuntimeException('La contraseña nueva ya no está (las corridas no la guardan): vuelve a lanzarla.');
            }
            if ($accion === 'vigencia' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($par['fecha'] ?? ''))) throw new \RuntimeException('Falta la fecha nueva.');
            if ($aplicar && ($no = self::candados($cuenta, $accion, $obj, $par))) throw new \RuntimeException('No se aplica: ' . implode(' · ', $no));
            [$sel, $saltados] = Csd::seleccionar($cuenta, array_keys($obj), !empty($par['prod']), $cred);
            foreach ($sel as $id => $s) if (WinModulo::es($s)) { $saltados[] = "{$s['hostname']}: Windows (por ahora solo Linux)"; unset($sel[$id]); }
            foreach ($saltados as $x) $log("  · se salta $x");
            if (!$sel) return self::ACCIONES[$accion] . ': ningún servidor' . ($saltados ? ' (' . count($saltados) . ' saltados)' : '');

            $dia = $accion === 'vigencia' ? (int) floor(strtotime($par['fecha'] . ' 00:00:00 UTC') / 86400) : 0;
            $que = $accion === 'vigencia' ? implode(' y ', array_filter([!empty($par['cuenta']) ? 'la cuenta expira' : null, !empty($par['pass']) ? 'la contraseña vence' : null])) . ' el ' . $par['fecha'] . (!empty($par['homologar']) ? ' · HOMOLOGAR: la misma fecha en todos (también acorta y pone fecha a las que no vencían)' : (!empty($par['poner']) ? ' (también las que no vencían)' : '') . ' · nunca se acorta')
                : 'contraseña nueva' . (!empty($par['forzar']) ? ' (deberá cambiarla al entrar)' : '') . (!empty($par['desbloquear']) ? ', intentos fallidos en cero' : '') . (!empty($par['bloqueadas']) ? ', también las bloqueadas' : '');
            $n = array_sum(array_map(fn($id) => count($obj[$id]), array_keys($sel)));
            $log(($aplicar ? 'APLICAR' : 'Simular') . ' «' . self::ACCIONES[$accion] . "»: $que · $n cuenta(s) en " . count($sel) . ' servidor(es)'
                . ($aplicar ? ', en bloques de ' . (int) ($par['bloque'] ?? 5) . (!empty($par['crq']) ? " · CRQ {$par['crq']}" : '') : ' (solo lectura: no cambia nada)'));
            $dir = BASE_PATH . "/storage/corridas/{$corrida}_cta"; @mkdir("$dir/rep", 0700, true);
            $hostsProg = []; foreach ($sel as $id => $s) $hostsProg["s$id"] = ['id' => $id, 'nombre' => $s['hostname'], 'ip' => $s['g_id'] ? "IAP {$s['g_nombre']}" : $s['ip_acceso']];
            $escribir = function (string $fase) use ($corrida, $hostsProg, $dir) {
                if ($fase === 'Revisando controles…') $fase = 'Revisando cuentas…';
                Progreso::escribir($corrida, ['tipo' => 'cta', 'fase' => $fase, 'tareas' => 5, 'hosts' => $hostsProg, 'archivo' => "$dir/prog.tsv", 'total' => count($hostsProg)]);
            };
            $escribir('Conectando…');
            $objH = []; foreach ($sel as $id => $s) $objH["s$id"] = implode(' ', $obj[$id]);
            $extra = ['modo' => $aplicar ? 'aplicar' : 'simular', 'objetivos' => $objH, 'report_dir' => "$dir/rep", 'bloque' => max(1, min(self::BLOQUE_MAX, (int) ($par['bloque'] ?? 5)))]
                + ($accion === 'vigencia' ? ['dia' => $dia, 'cuenta' => !empty($par['cuenta']), 'extender_pass' => !empty($par['pass']), 'poner' => !empty($par['poner']), 'homologar' => !empty($par['homologar'])]
                                          : ['forzar' => !empty($par['forzar']), 'desbloquear' => !empty($par['desbloquear']), 'bloqueadas' => !empty($par['bloqueadas'])]);
            $por = Auth::usuario()['usuario'] ?? (string) DB::val('SELECT u.usuario FROM corridas c JOIN app_usuarios u ON u.id = c.usuario_id WHERE c.id = ?', [$corrida]);
            $parGuardar = array_intersect_key($par, array_flip(['fecha', 'dias', 'cuenta', 'pass', 'poner', 'homologar', 'forzar', 'desbloquear', 'bloqueadas', 'bloque']));
            $tot = ['ok' => 0, 'error' => 0, 'otros' => 0];
            try {
                $fallos = Csd::ejecutarAnsible($sel, $cuenta, $cred, BASE_PATH . '/ansible/accesos/' . ($accion === 'vigencia' ? 'vigencia.yml' : 'contrasena.yml'),
                    BASE_PATH . '/ansible/accesos', $dir, json_encode($extra) . "\n", $log, $escribir, true, $hash ? ['SHK_HASH' => $hash] : []);
                $escribir('Guardando resultados…');
                foreach ($sel as $id => $s) {
                    $res = is_file($f = "$dir/rep/s{$id}_cta.txt") ? self::parsear((string) file_get_contents($f)) : [];
                    foreach ($obj[$id] as $u) {
                        $x = $res[$u] ?? ['estado' => 'error', 'detalle' => $fallos[$id] ?? 'El servidor no devolvió resultado (revisa el log de Ansible)'];
                        $est = $x['estado'] === 'simulado' ? 'ok' : $x['estado'];   // en simular, «ok» = se puede aplicar
                        DB::insert('acc_cambios', ['cuenta_id' => $cuenta, 'corrida_id' => $corrida, 'servidor_id' => $id, 'host' => $s['hostname'], 'usuario' => $u, 'accion' => $accion,
                            'modo' => $aplicar ? 'aplicar' : 'simular', 'estado' => $est, 'antes' => isset($x['antes']) ? json_encode($x['antes']) : null,
                            'despues' => isset($x['despues']) ? json_encode($x['despues']) : null, 'detalle' => mb_substr((string) $x['detalle'], 0, 1000),
                            'parametros' => json_encode($parGuardar), 'crq' => $par['crq'] ?? null, 'por' => $por]);
                        if ($aplicar && $est === 'ok' && isset($x['despues'])) self::refrescar($cuenta, $id, $u, $x['despues']);
                        $tot[$est === 'ok' || $est === 'sin_cambio' ? 'ok' : ($est === 'error' ? 'error' : 'otros')]++;
                        $ic = match ($est) { 'ok', 'sin_cambio' => '✔', 'error' => '✖', default => '·' };
                        $log("  $ic {$s['hostname']} · $u: " . self::ESTADOS[$x['estado']][0] . ($x['detalle'] !== '' ? ' — ' . mb_substr($x['detalle'], 0, 300) : ''));
                    }
                }
            } finally {
                @rename("$dir/ansible.out", BASE_PATH . "/storage/corridas/{$corrida}_ansible.log");
                Csd::borrarDir($dir);
            }
            if ($aplicar) Auth::evento('cuentas_' . $accion, self::ACCIONES[$accion] . ": $que · {$tot['ok']} cuenta(s) OK, {$tot['error']} con error · corrida #$corrida" . (!empty($par['crq']) ? " CRQ {$par['crq']}" : ''));
            return self::ACCIONES[$accion] . ' ' . ($aplicar ? 'aplicado' : 'simulado') . ": {$tot['ok']} de $n cuenta(s) OK" . ($tot['error'] ? ", {$tot['error']} con error" : '')
                . ($tot['otros'] ? ", {$tot['otros']} no existen o no son locales" : '') . ($saltados ? ', ' . count($saltados) . ' servidor(es) saltados' : '');
        } finally {
            $hash = null;
            // La corrida no conserva el hash (ni cifrado)
            $p = json_decode((string) DB::val('SELECT parametros FROM corridas WHERE id = ?', [$corrida]), true) ?: [];
            if (isset($p['hash_c'])) { unset($p['hash_c']); DB::run('UPDATE corridas SET parametros = ? WHERE id = ?', [json_encode($p), $corrida]); }
        }
    }
}
