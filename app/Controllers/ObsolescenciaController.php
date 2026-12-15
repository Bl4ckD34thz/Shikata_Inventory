<?php
namespace App\Controllers;

use App\Core\{Controller, Cuenta};
use App\Services\{Obsolescencia, Sistema};

/** Obsolescencia (/obsolescencia): sistemas operativos fuera de soporte, por vencer y qué tan urgente es actualizarlos. Solo lectura */
class ObsolescenciaController extends Controller
{
    public function index(): void
    {
        $id = Cuenta::id(); $sis = Sistema::actual();
        $todas = Obsolescencia::lista($id, 'todos');
        $n = ['linux' => 0, 'windows' => 0]; foreach ($todas as $x) $n[$x['sistema']]++;
        $filas = $sis === 'todos' ? $todas : array_values(array_filter($todas, fn($x) => $x['sistema'] === $sis));
        $this->render('obsolescencia/index', ['titulo' => 'Obsolescencia', 'sis' => $sis, 'sisN' => $n + ['todos' => array_sum($n)], 'filas' => $filas, 'res' => Obsolescencia::resumen($filas)]);
    }
}
