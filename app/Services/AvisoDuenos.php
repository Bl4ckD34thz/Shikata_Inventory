<?php
namespace App\Services;

use App\Core\{Auth, Config, Database as DB};

/**
 * Aviso por correo a los dueños de las cuentas autorizadas (2026-12-18).
 * Una vez al día revisa las cuentas autorizadas que tienen dueño con correo y le avisa cuando:
 *  - la contraseña vence en N días (umbrales configurables, 15/7/1 por omisión), ya venció o debe cambiarse: hay que rotarla;
 *  - la cuenta misma expira (chage -E);
 *  - el permiso de root está por vencer (para que pida la renovación).
 * Tiene su propio servidor SMTP (contraseña cifrada). Cada aviso (cuenta, servidor, fecha y umbral) se manda una sola vez;
 * si el envío falla, se reintenta en la siguiente revisión. No cambia nada en los servidores.
 */
class AvisoDuenos
{
    public const TIPOS = ['pass' => 'Contraseña', 'cuenta' => 'Cuenta', 'permiso' => 'Permiso de root'];

    public static function cfg(int $cuenta): array
    {
        return (DB::one('SELECT * FROM acc_aviso_cfg WHERE cuenta_id = ?', [$cuenta]) ?: []) + ['cuenta_id' => $cuenta, 'activo' => 0, 'smtp' => null, 'secreto' => null, 'dias' => '15,7,1', 'hora' => 8, 'copia' => null, 'ultima_revision' => null];
    }

    /** El SMTP configurado, con la forma de un canal de correo para Alertas::correo; null si falta servidor o remitente */
    public static function canal(array $cfg): ?array
    {
        $k = json_decode((string) $cfg['smtp'], true) ?: [];
        if (empty($k['smtp_host']) || empty($k['remitente'])) return null;
        return ['tipo' => 'correo', 'config' => json_encode($k), 'secreto' => $cfg['secreto']];
    }

    /** «15, 7,1» → [15, 7, 1] (0 a 365, sin repetir, de mayor a menor) */
    public static function umbrales(string $t): array
    {
        $d = array_values(array_unique(array_filter(array_map('intval', array_filter(preg_split('/[\s,;]+/', $t, -1, PREG_SPLIT_NO_EMPTY), 'ctype_digit')), fn($x) => $x >= 0 && $x <= 365)));
        rsort($d);
        return $d ?: [15, 7, 1];
    }

    /** Correos válidos de un texto separado por comas, punto y coma o espacios */
    public static function correos(?string $t): array
    {
        return array_values(array_unique(array_filter(array_map('strtolower', preg_split('/[\s,;]+/', (string) $t, -1, PREG_SPLIT_NO_EMPTY)), fn($a) => filter_var($a, FILTER_VALIDATE_EMAIL))));
    }

    /** Umbral que toca para «faltan $dias»: el más chico que ya se cruzó, o «vencida» */
    private static function umbral(int $dias, array $u): ?string
    {
        if ($dias < 0) return 'vencida';
        $c = array_filter($u, fn($d) => $dias <= $d);
        return $c ? (string) min($c) : null;
    }

    /**
     * Avisos que tocan hoy y no se han mandado (o fallaron). Cada uno: clave, tipo, usuario, host, objetivo, umbral, dias, para[], dueno, excepcion_id.
     * $todos = true también incluye los ya enviados (para la vista previa).
     */
    public static function pendientes(int $cuenta, ?array $cfg = null, bool $todos = false): array
    {
        $cfg ??= self::cfg($cuenta); $u = self::umbrales((string) $cfg['dias']); $max = max($u); $hoy = strtotime(date('Y-m-d'));
        Accesos::vencerExcepciones($cuenta);
        $exc = Accesos::excepciones($cuenta); $r = [];
        $add = function (array $z, string $tipo, string $usuario, string $host, int $srv, string $obj, string $umb, ?int $dias) use (&$r) {
            $clave = "$tipo|{$z['id']}|$srv|$usuario|$obj|$umb";
            $r[$clave] = ['clave' => $clave, 'tipo' => $tipo, 'usuario' => $usuario, 'host' => $host, 'objetivo' => $obj, 'umbral' => $umb, 'dias' => $dias,
                'para' => self::correos($z['dueno_correo']), 'dueno' => (string) ($z['dueno'] ?? ''), 'excepcion_id' => (int) $z['id']];
        };
        foreach (Accesos::cuentasFlota($cuenta, $max) as $x) {
            if (!Accesos::esAutorizada($x) || !($z = Accesos::excepcionDe($exc, $x, (int) $x['servidor_id'])) || !self::correos($z['dueno_correo'])) continue;
            if ($x['contrasena'] === 'ACTIVA') {   // con la contraseña bloqueada (entra con llave) no hay nada que rotar
                if ($x['vigencia'] === 'debe_cambiar') $add($z, 'pass', $x['usuario'], $x['host'], (int) $x['servidor_id'], 'debe_cambiar', 'ya', null);
                elseif ($x['dias_pass'] !== null && ($um = self::umbral((int) $x['dias_pass'], $u)) !== null) $add($z, 'pass', $x['usuario'], $x['host'], (int) $x['servidor_id'], (string) $x['pass_vence'], $um, (int) $x['dias_pass']);
            }
            if ($x['dias_cuenta'] !== null && ($um = self::umbral((int) $x['dias_cuenta'], $u)) !== null) $add($z, 'cuenta', $x['usuario'], $x['host'], (int) $x['servidor_id'], (string) $x['cuenta_vence'], $um, (int) $x['dias_cuenta']);
        }
        foreach (DB::all("SELECT x.*, s.hostname FROM acc_excepciones x LEFT JOIN servidores s ON s.id = x.servidor_id WHERE x.cuenta_id = ? AND x.vencida = 0 AND x.vence IS NOT NULL AND x.vence >= ? AND IFNULL(x.dueno_correo, '') <> ''", [$cuenta, date('Y-m-d')]) as $z) {
            $dias = (int) round((strtotime($z['vence']) - $hoy) / 86400);
            if (self::correos($z['dueno_correo']) && ($um = self::umbral($dias, $u)) !== null) $add($z, 'permiso', $z['usuario'], (string) ($z['hostname'] ?? ''), (int) $z['servidor_id'], $z['vence'], $um, $dias);
        }
        if (!$todos && $r) {
            $ya = array_flip(array_column(DB::all('SELECT clave FROM acc_avisos WHERE cuenta_id = ? AND ok = 1', [$cuenta]), 'clave'));
            $r = array_filter($r, fn($a) => !isset($ya[$a['clave']]));
        }
        return array_values($r);
    }

    /** Agrupa por cuenta, tipo y fecha: una línea aunque la cuenta esté en muchos servidores */
    public static function agrupar(array $avisos): array
    {
        $g = [];
        foreach ($avisos as $a) {
            $k = "{$a['usuario']}|{$a['tipo']}|{$a['objetivo']}|{$a['umbral']}";
            $g[$k] ??= $a + ['hosts' => []];
            if ($a['host'] !== '') $g[$k]['hosts'][] = $a['host'];
        }
        foreach ($g as &$x) { $x['hosts'] = array_values(array_unique($x['hosts'])); sort($x['hosts'], SORT_NATURAL | SORT_FLAG_CASE); }
        unset($x);
        usort($g, fn($a, $b) => [$a['dias'] ?? -99, $a['usuario']] <=> [$b['dias'] ?? -99, $b['usuario']]);
        return $g;
    }

    /** Texto de una línea agrupada */
    public static function linea(array $a): string
    {
        $n = count($a['hosts']);
        $donde = $a['tipo'] === 'permiso' && !$n ? 'en todos los servidores' : ($n === 0 ? '' : ($n === 1 ? "en {$a['hosts'][0]}" : "en $n servidores: " . implode(', ', array_slice($a['hosts'], 0, 15)) . ($n > 15 ? ' …' : '')));
        $cuando = fn(string $que) => $a['umbral'] === 'vencida' ? "$que ya venció el {$a['objetivo']}" : ($a['dias'] === 0 ? "$que vence hoy ({$a['objetivo']})" : "$que vence el {$a['objetivo']} (en {$a['dias']} día" . ($a['dias'] === 1 ? '' : 's') . ')');
        $t = match ($a['tipo']) {
            'pass' => $a['objetivo'] === 'debe_cambiar' ? 'la contraseña está marcada para cambiarse en el siguiente inicio de sesión. Rótala.' : $cuando('la contraseña') . '. Rótala' . ($a['umbral'] === 'vencida' ? ' cuanto antes.' : ' antes de esa fecha.'),
            'cuenta' => $cuando('la cuenta') . '. Si se sigue usando, pide que se extienda su vigencia.',
            'permiso' => $cuando('el permiso para tener root') . '. Si se sigue necesitando, pide la renovación con su folio.',
        };
        return "{$a['usuario']} $donde: $t";
    }

    /** Arma el correo de un dueño */
    public static function mensaje(int $cuenta, string $dueno, array $grupos): array
    {
        $cta = (string) DB::val('SELECT nombre FROM cuentas WHERE id = ?', [$cuenta]);
        $url = rtrim((string) (Config::get('url_base') ?? ''), '/');
        $pass = count(array_filter($grupos, fn($g) => $g['tipo'] === 'pass'));
        $asunto = 'Shikata · ' . $cta . ': ' . ($pass ? "rotar la contraseña de $pass cuenta(s) a tu cargo" : count($grupos) . ' aviso(s) de cuentas a tu cargo');
        $cuerpo = 'Hola' . ($dueno !== '' ? " $dueno" : '') . ",\n\n"
            . "Eres responsable de estas cuentas con permiso para tener root. Por seguridad, la contraseña de una cuenta privilegiada debe rotarse antes de que venza:\n\n"
            . implode("\n", array_map(fn($g) => '- ' . self::linea($g), $grupos))
            . ($url !== '' ? "\n\nDetalle: $url/accesos/autorizadas" : '')
            . "\n\n-- \nShikata (aviso automático). Cada aviso se manda una sola vez; no respondas a este correo.";
        return [$asunto, $cuerpo];
    }

    /** Manda los avisos pendientes, un correo por dueño. Devuelve [correos enviados, correos fallidos, avisos]. */
    public static function enviar(int $cuenta, ?callable $log = null): array
    {
        $log ??= fn() => null;
        $cfg = self::cfg($cuenta);
        $canal = self::canal($cfg);
        if (!$canal) throw new \RuntimeException('Falta configurar el servidor SMTP de los avisos.');
        $pend = self::pendientes($cuenta, $cfg);
        $porPara = [];
        foreach ($pend as $a) $porPara[implode(',', $a['para'])][] = $a;
        $ok = $mal = 0; $cc = self::correos($cfg['copia']);
        foreach ($porPara as $para => $avisos) {
            $duenos = array_values(array_unique(array_filter(array_column($avisos, 'dueno'))));
            [$asunto, $cuerpo] = self::mensaje($cuenta, implode(', ', $duenos), self::agrupar($avisos));
            $err = null;
            try { Alertas::correo($canal, explode(',', $para), $asunto, $cuerpo, $cc); $ok++; }
            catch (\Throwable $e) { $err = mb_substr($e->getMessage(), 0, 300); $mal++; }
            DB::transaccion(function () use ($avisos, $cuenta, $para, $err) {
                foreach ($avisos as $a) DB::run('INSERT INTO acc_avisos (cuenta_id, clave, excepcion_id, usuario, host, tipo, objetivo, umbral, para, ok, error, fecha) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)
                    ON CONFLICT (cuenta_id, clave) DO UPDATE SET para = excluded.para, ok = excluded.ok, error = excluded.error, fecha = excluded.fecha',
                    [$cuenta, $a['clave'], $a['excepcion_id'], $a['usuario'], $a['host'], $a['tipo'], $a['objetivo'], $a['umbral'], $para, $err ? 0 : 1, $err, date('Y-m-d H:i:s')]);
            });
            $log($err ? "✖ Aviso a $para: $err" : "✔ Aviso a $para: " . count($avisos) . ' aviso(s)');
        }
        if ($pend) Auth::log(null, 'sistema', 'acc_aviso', "Avisos a dueños: $ok correo(s) enviado(s)" . ($mal ? ", $mal con error" : '') . ', ' . count($pend) . ' aviso(s)');
        return [$ok, $mal, count($pend)];
    }

    /** Programador (cada minuto): una revisión al día por cuenta, a partir de la hora configurada */
    public static function tick(): array
    {
        $out = []; $hoy = date('Y-m-d');
        foreach (DB::all("SELECT * FROM acc_aviso_cfg WHERE activo = 1 AND smtp IS NOT NULL AND IFNULL(ultima_revision, '') < ? AND hora <= ?", [$hoy, (int) date('G')]) as $c) {
            DB::run('UPDATE acc_aviso_cfg SET ultima_revision = ? WHERE cuenta_id = ?', [$hoy, $c['cuenta_id']]);   // antes de mandar: si truena no se repite en cada minuto
            try {
                [$ok, $mal, $n] = self::enviar((int) $c['cuenta_id']);
                if ($n) $out[] = "Avisos a dueños (cuenta {$c['cuenta_id']}): $ok correo(s)" . ($mal ? ", $mal con error" : '') . " · $n aviso(s)";
            } catch (\Throwable $e) { $out[] = "✖ Avisos a dueños (cuenta {$c['cuenta_id']}): " . $e->getMessage(); }
        }
        return $out;
    }
}
