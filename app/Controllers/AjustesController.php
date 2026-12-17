<?php
namespace App\Controllers;

use App\Core\{Auth, Controller};
use App\Services\Tema;

/** Administración → Ajustes: tema global, temas que se pueden escoger, temas propios y pie de los reportes */
class AjustesController extends Controller
{
    public function index(): void
    {
        $this->render('admin/ajustes', ['titulo' => 'Ajustes', 'temas' => Tema::todos(), 'propios' => Tema::propios(), 'global' => Tema::global(), 'permitidos' => Tema::permitidos()]);
    }

    private function volver(string $m, string $t = 'error'): never { flash($m, $t); $this->redirect('/admin/ajustes'); }

    public function guardar(): void
    {
        $todos = Tema::todos(); $g = (string) $this->input('tema_global');
        if (!isset($todos[$g])) $this->volver('Escoge el tema global.');
        $ver = array_filter((array) ($_POST['ver'] ?? []), 'is_string');
        $ocultos = array_values(array_diff(array_keys($todos), $ver, [$g]));
        Tema::fijar('tema_global', $g); Tema::fijar('temas_ocultos', json_encode($ocultos));
        Tema::fijar('reporte_pie', mb_substr((string) $this->input('reporte_pie', ''), 0, 120));
        Auth::evento('ajustes', "Tema global: {$todos[$g][0]}" . ($ocultos ? '; ocultos: ' . implode(', ', $ocultos) : ''));
        $this->volver('Ajustes guardados.', 'ok');
    }

    /** Alta o cambio de un tema propio */
    public function tema(): void
    {
        $nuevo = $this->input('nuevo') === '1'; $c = strtolower((string) $this->input('clave')); $nombre = mb_substr((string) $this->input('nombre'), 0, 40);
        if (!Tema::claveValida($c) || isset(Tema::FABRICA[$c])) $this->volver('La clave lleva de 2 a 31 caracteres: minúsculas, números y guion, y empieza con letra.');
        $hay = isset(Tema::propios()[$c]);
        if ($nuevo && $hay) $this->volver('Ya existe un tema con esa clave.');
        if (!$nuevo && !$hay) $this->volver('Ese tema no existe.');
        if ($nombre === '') $this->volver('Escribe el nombre del tema.');
        $col = []; $txt = [];
        foreach (Tema::COLORES as $k => [$n, ]) { $col[$k] = (string) $this->input("color_$k"); if (!preg_match('/^#[0-9a-f]{6}$/i', $col[$k])) $this->volver("$n: color inválido."); }
        foreach (Tema::TEXTOS as $k => [, $max]) $txt[$k] = mb_substr((string) $this->input("texto_$k", ''), 0, $max);
        $menu = (string) $this->input('menu'); Tema::guardar($c, $nombre, $col, $txt, isset(Tema::MENUS[$menu]) ? $menu : 'clasico');
        $err = [];
        foreach (array_keys(Tema::IMAGENES) as $i) {
            $f = $_FILES["img_$i"] ?? null;
            if ($f && !is_array($f['error']) && $f['error'] !== UPLOAD_ERR_NO_FILE) { if ($e = Tema::guardarImagen($c, $i, $f)) $err[] = $e; }
            elseif ($this->input("quitar_$i")) Tema::quitarImagen($c, $i);
        }
        Auth::evento('ajustes', ($nuevo ? 'Alta' : 'Cambio') . " del tema «{$nombre}»");
        $err ? $this->volver('El tema se guardó, pero: ' . implode(' ', $err)) : $this->volver('Tema guardado.', 'ok');
    }

    public function borrarTema(): void
    {
        $c = (string) $this->input('clave');
        if (!isset(Tema::propios()[$c])) $this->volver('Ese tema no existe.');
        if ($c === Tema::global()) $this->volver('Es el tema global: escoge otro antes de borrarlo.');
        $n = Tema::propios()[$c]['nombre']; Tema::borrar($c);
        Auth::evento('ajustes', "Baja del tema «{$n}»"); $this->volver('Tema borrado.', 'ok');
    }

    /** Públicas: el acceso las necesita antes de iniciar sesión */
    public function imagen(): void { Tema::servirImagen((string) $this->input('t'), (string) $this->input('i')); }
    public function css(): void { Tema::servirCss((string) $this->input('t')); }
}
