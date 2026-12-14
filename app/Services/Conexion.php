<?php
namespace App\Services;

use App\Core\Database as DB;
use App\Core\Secreto;

/** Arma la configuración de conexión con secretos descifrados y llaves en archivos temporales 0600. */
class Conexion
{
    private array $temporales = [];

    public static function tmp(): string
    {
        $d = BASE_PATH . '/storage/tmp';
        if (!is_dir($d)) mkdir($d, 0700, true);
        return $d;
    }

    public function archivoLlave(string $contenido): string
    {
        $f = self::tmp() . '/k_' . bin2hex(random_bytes(8));
        $old = umask(0077); file_put_contents($f, rtrim(str_replace("\r", '', $contenido)) . "\n"); umask($old); chmod($f, 0600);
        return $this->temporales[] = $f;
    }

    public function bastion(?int $id): ?array
    {
        if (!$id) return null;
        $b = DB::one('SELECT * FROM bastiones WHERE id = ?', [$id]);
        if (!$b) return null;
        if ($b['modo'] === 'alias') return ['modo' => 'alias', 'alias' => $b['alias']];
        $o = ['modo' => 'manual', 'host' => $b['host'], 'puerto' => (int) $b['puerto'], 'usuario' => $b['usuario'], 'auth' => $b['auth']];
        if ($b['auth'] === 'llave') { $o['llave_path'] = $this->archivoLlave(Secreto::descifrar($b['llave'])); $o['passphrase'] = Secreto::descifrar($b['passphrase']); }
        else $o['password'] = Secreto::descifrar($b['secreto']);
        return $o;
    }

    /** Túneles SOCKS abiertos por esta conexión (proceso ssh): se cierran al destruirse */
    private array $tuneles = [];

    /**
     * Túnel SOCKS (ssh -N -D) por un bastión, para protocolos que no son SSH (WinRM de Windows). Devuelve el puerto local.
     * Respeta la configuración SSH del usuario de Shikata (~/.ssh/config): si ese usuario sale por otro salto, el túnel también.
     * No reutiliza conexiones maestras (ControlMaster=no): al cerrar el proceso se cierra el túnel. Tunnel=no: hay ssh_config
     * del sistema con «Tunnel yes» (pide un dispositivo tun, que no se puede sin root).
     */
    public function socks(array $b): int
    {
        if ($b['modo'] === 'manual' && ($b['auth'] !== 'llave' || !empty($b['passphrase'])))
            throw new \RuntimeException('WinRM por bastión: el bastión debe ser un alias o entrar con llave sin passphrase.');
        $s = @stream_socket_server('tcp://127.0.0.1:0', $en, $es);
        if (!$s) throw new \RuntimeException("No hay puerto local libre para el túnel ($es).");
        $puerto = (int) substr(strrchr(stream_socket_get_name($s, false), ':'), 1); fclose($s);
        $cmd = ['ssh', '-N', '-D', "127.0.0.1:$puerto", '-o', 'ExitOnForwardFailure=yes', '-o', 'BatchMode=yes', '-o', 'ControlMaster=no', '-o', 'ControlPath=none', '-o', 'Tunnel=no',
                '-o', 'ConnectTimeout=' . (int) \App\Core\Config::get('timeout_ssh', 15), '-o', 'ServerAliveInterval=15'];
        if ($b['modo'] === 'alias') $cmd[] = $b['alias'];
        else array_push($cmd, '-i', $b['llave_path'], '-o', 'IdentitiesOnly=yes', '-o', 'StrictHostKeyChecking=accept-new',
            '-o', 'UserKnownHostsFile=' . BASE_PATH . '/storage/known_hosts', '-p', (string) $b['puerto'], $b['usuario'] . '@' . $b['host']);
        $p = proc_open($cmd, [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'a'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($p)) throw new \RuntimeException('No se pudo abrir el túnel al bastión.');
        stream_set_blocking($pipes[2], false);
        for ($t = 0; $t < 100; $t++) {   // hasta ~25 s: que el puerto escuche o que ssh termine con error
            if ($c = @fsockopen('127.0.0.1', $puerto, $en, $es, 0.2)) { fclose($c); $this->tuneles[] = [$p, $pipes[2]]; return $puerto; }
            if (!proc_get_status($p)['running']) break;
            usleep(250000);
        }
        $err = (string) stream_get_contents($pipes[2]); fclose($pipes[2]); proc_terminate($p); proc_close($p);
        // Sin el aviso legal (banner) del bastión: solo las líneas del error, y las últimas, que son las que dicen por qué
        $err = trim(implode(' ', array_filter(array_map('trim', explode("\n", $err)), fn($l) => $l !== '' && !preg_match('/^[║╔╚═╗╝|*#-]/u', $l))));
        throw new \RuntimeException('No se pudo abrir el túnel al bastión: ' . (mb_substr(preg_replace('/\s+/', ' ', $err), -240) ?: 'no contestó a tiempo'));
    }

    public function vcenter(array $v, bool $soloProbar = false): array
    {
        return ['host' => $v['host'], 'puerto' => (int) $v['puerto'], 'usuario' => $v['usuario'], 'password' => Secreto::descifrar($v['secreto']),
                'verificar_tls' => (bool) $v['verificar_tls'], 'huella' => $v['huella_tls'] ?? null, 'bastion' => $this->bastion($v['bastion_id'] ? (int) $v['bastion_id'] : null),
                'known_hosts' => BASE_PATH . '/storage/known_hosts', 'tmp' => self::tmp(), 'solo_probar' => $soloProbar];
    }

    /**
     * Inventario de Ansible (YAML, que acepta la sintaxis JSON) con los datos que vienen de fuera marcados «!unsafe»:
     * Ansible evalúa «{{ … }}» en cualquier variable, así que una contraseña o un usuario con esa forma ejecutaría
     * plantillas (p. ej. lookup('pipe', …)) EN LA MÁQUINA DE SHIKATA. Con !unsafe se usan tal cual, como texto.
     */
    public static function inventario(array $inv): string
    {
        $marcas = []; $n = 0;
        // $insegura: el arreglo es el valor de una variable insegura (p. ej. los pedazos del script): cada elemento va !unsafe
        $walk = function (&$x, bool $insegura = false) use (&$walk, &$marcas, &$n) {
            foreach ($x as $k => &$v) {
                if (is_array($v)) { $walk($v, in_array($k, self::INSEGURAS, true)); continue; }
                if (is_string($v) && ($insegura || in_array($k, self::INSEGURAS, true))) { $tok = "__ATL_UNSAFE_" . ($n++) . "__"; $marcas['"' . $tok . '"'] = '!unsafe ' . json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); $v = $tok; }
            }
        };
        $walk($inv);
        return strtr(json_encode($inv, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $marcas);
    }
    /** Variables que pueden traer texto elegido por un usuario: se pasan a Ansible sin evaluar */
    private const INSEGURAS = ['ansible_password', 'ansible_become_password', 'ansible_ssh_pass', 'ansible_become_pass', 'ansible_user',
        'ansible_become_user', 'ansible_ssh_private_key_passphrase', 'ansible_ssh_private_key_file', 'atalaya_ps', 'atalaya_ps_textos', 'ansible_winrm_proxy'];

    public static function python(): string
    {
        $p = \App\Core\Config::get('python');
        return $p && is_executable($p) ? $p : 'python3';
    }

    public function __destruct()
    {
        foreach ($this->tuneles as [$p, $e]) { if (is_resource($e)) fclose($e); if (is_resource($p)) { proc_terminate($p); proc_close($p); } }
        foreach ($this->temporales as $f) if (is_file($f)) { @file_put_contents($f, str_repeat("\0", (int) filesize($f))); @unlink($f); }
    }
}
