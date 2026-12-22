<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database as DB;
use App\Core\Permisos;

class AdminController extends Controller
{
    public function usuarios(): void
    {
        $filas = DB::all("SELECT u.*, c.usuario creador, (SELECT group_concat(x.nombre, ', ') FROM usuario_cuenta uc JOIN cuentas x ON x.id = uc.cuenta_id WHERE uc.usuario_id = u.id AND x.activa = 1) cuentas FROM app_usuarios u LEFT JOIN app_usuarios c ON c.id = u.creado_por ORDER BY u.activo DESC, u.rol, u.usuario");
        $porRol = [];
        foreach ($filas as $f) if ($f['activo']) { $k = Permisos::rolDe($f)['clave']; $porRol[$k] = ($porRol[$k] ?? 0) + 1; }
        $this->render('admin/usuarios', ['titulo' => 'Usuarios y roles', 'filas' => $filas, 'porRol' => $porRol,
            'yo' => Auth::usuario(), 'temporal' => $_SESSION['pass_temporal'] ?? null, 'conectados' => Auth::conectados()]);
        unset($_SESSION['pass_temporal']);
    }

    public function nuevo(): void
    {
        $this->render('admin/usuario_form', ['titulo' => 'Nuevo usuario', 'd' => ['rol' => 'consulta', 'activo' => 1], 'cuentas' => self::cuentasDe(0)]);
    }

    public function editar(): void
    {
        $d = DB::one('SELECT * FROM app_usuarios WHERE id = ?', [$this->id()]);
        if (!$d) $this->redirect('admin/usuarios');
        $this->render('admin/usuario_form', ['titulo' => 'Editar ' . $d['usuario'], 'd' => $d, 'cuentas' => self::cuentasDe((int) $d['id'])]);
    }

    /** Cuentas activas y si el usuario las tiene */
    private static function cuentasDe(int $uid): array
    {
        return DB::all('SELECT c.id, c.nombre, c.color, c.logo, (SELECT COUNT(*) FROM servidores s WHERE s.cuenta_id = c.id) servidores,
                        EXISTS(SELECT 1 FROM usuario_cuenta uc WHERE uc.cuenta_id = c.id AND uc.usuario_id = ?) asignada FROM cuentas c WHERE c.activa = 1 ORDER BY c.nombre', [$uid]);
    }

    /** Guarda las cuentas marcadas en el formulario. A un administrador no se le mueven (entra a todas); las de cuentas inactivas se conservan. */
    private function guardarCuentas(int $uid, string $usuario, string $rol): void
    {
        if (!$this->input('con_cuentas') || $rol === 'admin') return;
        $quiere = array_map('intval', (array) ($_POST['cuentas'] ?? []));
        $mas = $menos = [];
        DB::transaccion(function () use ($uid, $quiere, &$mas, &$menos) {
            $mas = $menos = [];
            foreach (self::cuentasDe($uid) as $c) {
                $si = in_array((int) $c['id'], $quiere, true);
                if ($si && !$c['asignada']) { DB::run('INSERT OR IGNORE INTO usuario_cuenta (usuario_id, cuenta_id) VALUES (?, ?)', [$uid, $c['id']]); $mas[] = $c['nombre']; }
                if (!$si && $c['asignada']) { DB::run('DELETE FROM usuario_cuenta WHERE usuario_id = ? AND cuenta_id = ?', [$uid, $c['id']]); $menos[] = $c['nombre']; }
            }
        });
        if ($mas || $menos) Auth::evento('cuentas_usuario', $usuario . ($mas ? ' · entra a: ' . implode(', ', $mas) : '') . ($menos ? ' · sale de: ' . implode(', ', $menos) : ''));
    }

    public function guardar(): void
    {
        $yo = Auth::usuario();
        $id = $this->id();
        $d = ['nombre' => (string) $this->input('nombre', ''), 'correo' => ((string) $this->input('correo', '')) ?: null,
              'rol' => (string) $this->input('rol', 'consulta')];
        // Rol propio: «r<id>». Se guarda como consulta + rol_id (ver App\Core\Permisos)
        $d['rol_id'] = null;
        if (preg_match('/^r(\d+)$/', $d['rol'], $m)) {
            if (!isset(Permisos::propios()[(int) $m[1]])) { flash('Ese rol ya no existe: escoge otro.', 'error'); $this->redirect($id ? '/admin/usuarios/editar' : '/admin/usuarios/nuevo', $id ? ['id' => $id] : []); }
            $d['rol'] = 'consulta'; $d['rol_id'] = (int) $m[1];
        }
        if (!isset(Auth::ROLES[$d['rol']])) $d['rol'] = 'consulta';
        $volver = $id ? ['admin/usuarios/editar', ['id' => $id]] : ['admin/usuarios/nuevo', []];
        if ($d['nombre'] === '') { flash('El nombre es obligatorio.', 'error'); $this->redirect(...$volver); }
        if ($id) {
            $antes = DB::one('SELECT * FROM app_usuarios WHERE id = ?', [$id]);
            if (!$antes) $this->redirect('admin/usuarios');
            if ($antes['rol'] === 'admin' && $d['rol'] !== 'admin' && $this->adminsActivos() <= 1) {
                flash('No puedes quitar el rol al último administrador activo.', 'error'); $this->redirect(...$volver);
            }
            DB::run("UPDATE app_usuarios SET nombre = ?, correo = ?, rol = ?, rol_id = ?, actualizado_en = datetime('now','localtime') WHERE id = ?",
                [$d['nombre'], $d['correo'], $d['rol'], $d['rol_id'], $id]);
            if (($a = Permisos::rolDe($antes)) !== ($b = Permisos::rolDe($d))) Auth::log((int) $yo['id'], null, 'cambio_rol', "{$antes['usuario']}: {$a['nombre']} → {$b['nombre']}");
            $this->guardarCuentas($id, $antes['usuario'], $d['rol']);
            flash("Usuario {$antes['usuario']} actualizado.", 'ok');
            $this->redirect('admin/usuarios');
        }
        $usuario = strtolower((string) $this->input('usuario', ''));
        if (!preg_match('/^[a-z][a-z0-9._-]{2,31}$/', $usuario)) { flash('Usuario: 3 a 32 caracteres, minúsculas, números, punto o guion; empieza con letra.', 'error'); $this->redirect(...$volver); }
        if (DB::val('SELECT 1 FROM app_usuarios WHERE usuario = ?', [$usuario])) { flash("El usuario $usuario ya existe.", 'error'); $this->redirect(...$volver); }
        $tmp = self::passTemporal();
        $nid = DB::insert('app_usuarios', $d + ['usuario' => $usuario, 'pass_hash' => password_hash($tmp, PASSWORD_DEFAULT),
            'cambiar_pass' => 1, 'creado_por' => $yo['id']]);
        Auth::log((int) $yo['id'], null, 'alta', "$usuario (" . Permisos::rolDe($d)['nombre'] . ')');
        $this->guardarCuentas($nid, $usuario, $d['rol']);
        $_SESSION['pass_temporal'] = ['usuario' => $usuario, 'pass' => $tmp];
        $this->redirect('admin/usuarios');
    }

    public function estado(): void
    {
        $yo = Auth::usuario();
        $u = DB::one('SELECT * FROM app_usuarios WHERE id = ?', [$this->id()]);
        if (!$u) $this->redirect('admin/usuarios');
        if ((int) $u['id'] === (int) $yo['id']) { flash('No puedes desactivar tu propia cuenta.', 'error'); $this->redirect('admin/usuarios'); }
        $nuevo = (int) $u['activo'] ? 0 : 1;
        if (!$nuevo && $u['rol'] === 'admin' && $this->adminsActivos() <= 1) { flash('Es el último administrador activo.', 'error'); $this->redirect('admin/usuarios'); }
        DB::run("UPDATE app_usuarios SET activo = ?, intentos = 0, bloqueado_hasta = NULL, actualizado_en = datetime('now','localtime') WHERE id = ?", [$nuevo, $u['id']]);
        Auth::log((int) $yo['id'], null, $nuevo ? 'activar' : 'desactivar', $u['usuario']);
        flash("Usuario {$u['usuario']} " . ($nuevo ? 'activado' : 'desactivado') . '.', 'ok');
        $this->redirect('admin/usuarios');
    }

    /**
     * Elimina un usuario. Solo si antes se desactivó (dos pasos a propósito) y nunca a uno mismo.
     * Lo que hizo se conserva: la bitácora guarda su nombre en cada evento; sus corridas se quedan (sin el enlace al usuario).
     */
    public function eliminar(): void
    {
        $yo = Auth::usuario();
        $u = DB::one('SELECT * FROM app_usuarios WHERE id = ?', [$this->id()]);
        if (!$u) $this->redirect('admin/usuarios');
        if ((int) $u['id'] === (int) $yo['id']) { flash('No puedes eliminar tu propia cuenta.', 'error'); $this->redirect('admin/usuarios'); }
        if ((int) $u['activo']) { flash("Primero desactiva a {$u['usuario']}; luego ya se puede eliminar.", 'error'); $this->redirect('admin/usuarios'); }
        DB::run('DELETE FROM app_sesiones WHERE usuario_id = ?', [$u['id']]);
        DB::run('DELETE FROM app_usuarios WHERE id = ? AND activo = 0', [$u['id']]);   // usuario_cuenta se va en cascada
        Auth::log((int) $yo['id'], null, 'eliminar_usuario', "{$u['usuario']} (#{$u['id']}, {$u['rol']}, alta " . ($u['creado_en'] ?? '?') . ')');
        flash("Usuario {$u['usuario']} eliminado.", 'ok');
        $this->redirect('admin/usuarios');
    }

    public function reset(): void
    {
        $yo = Auth::usuario();
        $u = DB::one('SELECT * FROM app_usuarios WHERE id = ?', [$this->id()]);
        if (!$u) $this->redirect('admin/usuarios');
        if (($u['origen'] ?? 'local') === 'sso') { flash("{$u['usuario']} entra por SSO: su contraseña se administra en el proveedor de identidad.", 'error'); $this->redirect('admin/usuarios'); }
        $tmp = self::passTemporal();
        DB::run("UPDATE app_usuarios SET pass_hash = ?, cambiar_pass = 1, intentos = 0, bloqueado_hasta = NULL, actualizado_en = datetime('now','localtime') WHERE id = ?",
            [password_hash($tmp, PASSWORD_DEFAULT), $u['id']]);
        Auth::log((int) $yo['id'], null, 'reset_pass', $u['usuario']);
        $_SESSION['pass_temporal'] = ['usuario' => $u['usuario'], 'pass' => $tmp];
        $this->redirect('admin/usuarios');
    }

    public function bitacora(): void
    {
        $ev = (string) $this->input('evento', '');
        $w = $ev !== '' ? 'WHERE evento = ?' : '';
        $filas = DB::all("SELECT * FROM app_bitacora $w ORDER BY id DESC LIMIT 1000", $ev !== '' ? [$ev] : []);
        $eventos = DB::all('SELECT evento, COUNT(*) n FROM app_bitacora GROUP BY evento ORDER BY n DESC');
        $this->render('admin/bitacora', ['titulo' => 'Bitácora de accesos', 'filas' => $filas, 'eventos' => $eventos, 'ev' => $ev]);
    }

    /** Integridad de la bitácora, cambios y eventos (cadena de sellos) */
    public function integridad(): void
    {
        $res = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $res = \App\Services\Cadena::verificarTodo();
            $mal = array_filter($res, fn($r) => !$r['ok']);
            Auth::evento('integridad', $mal ? 'verificación con problemas: ' . implode(', ', array_column($mal, 'nombre')) : 'verificación correcta');
        }
        $this->render('admin/integridad', ['titulo' => 'Integridad de registros', 'res' => $res,
            'ultima' => DB::one("SELECT fecha, detalle, evento FROM app_bitacora WHERE evento IN ('integridad', 'integridad_rota') ORDER BY id DESC LIMIT 1")]);
    }

    private function adminsActivos(): int
    {
        return (int) DB::val("SELECT COUNT(*) FROM app_usuarios WHERE rol = 'admin' AND activo = 1");
    }

    /** 16 caracteres legibles con las 4 clases; se muestra una sola vez */
    private static function passTemporal(): string
    {
        $sets = ['abcdefghijkmnpqrstuvwxyz', 'ABCDEFGHJKLMNPQRSTUVWXYZ', '23456789', '#%+=@!?'];
        $p = [];
        foreach ($sets as $s) $p[] = $s[random_int(0, strlen($s) - 1)];
        $todo = implode('', $sets);
        while (count($p) < 16) $p[] = $todo[random_int(0, strlen($todo) - 1)];
        for ($i = count($p) - 1; $i > 0; $i--) { $j = random_int(0, $i); [$p[$i], $p[$j]] = [$p[$j], $p[$i]]; }
        return implode('', $p);
    }
}
