<?php
namespace App\Controllers;

use App\Core\{Controller, Cuenta};
use App\Services\{Mapa, Tarjetas};

/** Mapa de relaciones: grafo de puntos (servidores, hosts ESX, clusters, software, aplicativos) */
class MapaController extends Controller
{
    public function index(): void
    {
        $cuenta = Cuenta::id();
        $vista = array_key_exists((string) $this->input('vista'), Mapa::VISTAS) ? (string) $this->input('vista') : 'infra';
        $f = ['sitio' => (string) $this->input('sitio', ''), 'cat' => (string) $this->input('cat', '')];
        $g = Mapa::datos($cuenta, $vista, $f); $forma = $this->input('forma') === 'tarjetas' ? 'tarjetas' : ''; $busca = $forma ? trim((string) $this->input('q', '')) : '';
        $url = fn(array $x) => '/mapa?' . http_build_query(array_filter($x + ['vista' => $vista, 'forma' => $forma] + $f, fn($v) => $v !== ''));
        $tarjetas = $forma ? Tarjetas::mapa($g, $vista, (string) $this->input('foco', ''), $busca, $url) : null;
        $this->render('mapa', ['titulo' => 'Mapa de relaciones', 'vista' => $vista, 'f' => $f, 'g' => $g, 'forma' => $forma, 'busca' => $busca, 'tarjetas' => $tarjetas]);
    }
}
