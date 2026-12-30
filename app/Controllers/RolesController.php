<?php
namespace App\Controllers;

use App\Core\{Auth, Controller, Database as DB, Permisos};

/** Roles propios: qué ve, qué ejecuta y qué cambia cada rol, módulo por módulo (solo administrador; rutas /admin/roles) */
class RolesController extends Controller
{
    public function index(): void
    {
        $n = []; $quien = [];
        foreach (DB::all('SELECT usuario, rol, rol_id FROM app_usuarios WHERE activo = 1 ORDER BY usuario') as $u) {
            $k = Permisos::rolDe($u)['clave']; $n[$k] = ($n[$k] ?? 0) + 1; $quien[$k][] = $u['usuario'];
        }
        $this->render('admin/roles', ['titulo' => 'Roles y permisos', 'propios' => Permisos::propios(), 'n' => $n, 'quien' => $quien]);
    }

    public function editar(): void
    {
        $id = $this->id(); $copia = (string) $this->input('copia', '');
        $d = ['id' => 0, 'nombre' => '', 'descripcion' => '', 'color' => Permisos::COLORES[count(Permisos::propios()) % count(Permisos::COLORES)], 'niveles' => Permisos::plantilla(['*' => 1])];
        if ($id) { $d = Permisos::propios()[$id] ?? null; if (!$d) { flash('Ese rol ya no existe.', 'error'); $this->redirect('/admin/roles'); } }
        elseif (isset(Auth::ROLES[$copia]) && $copia !== 'admin') $d = ['nombre' => Auth::ROLES[$copia][0] . ' (copia)', 'niveles' => Permisos::normalizar(Permisos::nivelesBase($copia))] + $d;
        elseif ($o = Permisos::propios()[(int) $copia] ?? null) $d = ['nombre' => $o['nombre'] . ' (copia)', 'descripcion' => $o['descripcion'], 'niveles' => $o['niveles']] + $d;
        $this->render('admin/rol_form', ['titulo' => $id ? 'Rol ' . $d['nombre'] : 'Nuevo rol', 'd' => $d,
            'usuarios' => $id ? DB::all("SELECT id, usuario, nombre, foto, activo FROM app_usuarios WHERE rol = 'consulta' AND rol_id = ? ORDER BY usuario", [$id]) : []]);
    }

    public function guardar(): void
    {
        $id = $this->id(); $antes = $id ? (Permisos::propios()[$id] ?? null) : null;
        if ($id && !$antes) { flash('Ese rol ya no existe.', 'error'); $this->redirect('/admin/roles'); }
        $nombre = mb_substr((string) $this->input('nombre', ''), 0, 40);
        $volver = fn(string $m) => [flash($m, 'error'), $this->redirect('/admin/roles/editar', $id ? ['id' => $id] : [])];
        if (mb_strlen($nombre) < 3) $volver('Ponle un nombre al rol (mínimo 3 letras).');
        if (in_array(mb_strtolower($nombre), array_map('mb_strtolower', [...array_keys(Auth::ROLES), ...array_column(Auth::ROLES, 0)]), true)) $volver('Ese nombre es de un rol incluido: usa otro.');
        if (DB::val('SELECT 1 FROM app_roles WHERE nombre = ? AND id <> ?', [$nombre, $id])) $volver('Ya existe un rol con ese nombre.');
        $niv = Permisos::normalizar((array) ($_POST['n'] ?? []));
        $yo = Auth::usuario()['usuario'] ?? null; $ahora = date('Y-m-d H:i:s');
        $d = ['nombre' => $nombre, 'descripcion' => mb_substr((string) $this->input('descripcion', ''), 0, 200) ?: null,
              'color' => in_array($c = (string) $this->input('color'), Permisos::COLORES, true) ? $c : Permisos::COLORES[0], 'permisos' => json_encode($niv)];
        if ($id) DB::update('app_roles', $id, $d + ['actualizado_por' => $yo, 'actualizado_en' => $ahora]);
        else $id = DB::insert('app_roles', $d + ['creado_por' => $yo]);
        // La bitácora guarda el antes y el después de cada módulo que cambió
        $dif = [];
        foreach ($niv as $k => $v) if (!$antes || $antes['niveles'][$k] !== $v) $dif[] = Permisos::MODULOS[$k][0] . ': ' . ($antes ? Permisos::NIVELES[$antes['niveles'][$k]][0] . ' → ' : '') . Permisos::NIVELES[$v][0];
        Auth::evento('rol_permisos', ($antes ? 'editó' : 'creó') . " «{$nombre}»" . ($antes && $antes['nombre'] !== $nombre ? " (antes «{$antes['nombre']}»)" : '') . ($dif ? ' · ' . implode(', ', $dif) : ''));
        flash("Rol «{$nombre}» guardado. " . ($antes ? 'Los cambios ya aplican a quien lo tiene.' : 'Ya lo puedes asignar en Usuarios y roles.'));
        $this->redirect('/admin/roles');
    }

    public function borrar(): void
    {
        $r = Permisos::propios()[$this->id()] ?? null;
        if (!$r) $this->redirect('/admin/roles');
        // Cuenta a todos los que lo tienen anotado, también desactivados: si regresan no deben quedar con otro permiso
        if ($n = (int) DB::val('SELECT COUNT(*) FROM app_usuarios WHERE rol_id = ?', [$r['id']])) {
            flash("El rol «{$r['nombre']}» lo tienen $n usuario(s), contando los desactivados: cámbiales el rol antes de borrarlo.", 'error'); $this->redirect('/admin/roles');
        }
        DB::run('DELETE FROM app_roles WHERE id = ?', [$r['id']]);
        Auth::evento('rol_permisos', "borró «{$r['nombre']}»");
        flash("Rol «{$r['nombre']}» borrado.");
        $this->redirect('/admin/roles');
    }
}
