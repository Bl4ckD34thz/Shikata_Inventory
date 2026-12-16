<?php
namespace App\Controllers;

use App\Core\{Auth, Controller, Cuenta, Database as DB};
use App\Services\{Accesos, Descubrimiento, Firmas, Progreso, Sistema, Software, Trabajos};

/** Software instalado (/software): todo lo que tiene cada servidor contra la política de permitido / no permitido. Los escaneos son de solo lectura */
class SoftwareController extends Controller
{
    /** Servidores del sistema que se está viendo */
    private function sids(): array { return Sistema::ids(Cuenta::id()); }

    public function index(): void
    {
        $id = Cuenta::id(); $ult = Software::ultimos($id);
        $srv = array_values(array_filter(Descubrimiento::escaneables($id), fn($s) => !$s['motivo'] || isset($ult[$s['id']])));
        $sisN = Sistema::conteo($srv, $id);
        $srv = Sistema::filtrar($srv, $id);
        $sids = $this->sids(); $por = Software::porServidor($sids);
        usort($srv, fn($a, $b) => [-($por[$a['id']]['no_permitido'] ?? 0), isset($ult[$a['id']]) ? 0 : 1, strtolower($a['hostname'])] <=> [-($por[$b['id']]['no_permitido'] ?? 0), isset($ult[$b['id']]) ? 0 : 1, strtolower($b['hostname'])]);
        $this->render('software/index', ['titulo' => 'Software instalado', 'srv' => $srv, 'sisN' => $sisN, 'ult' => $ult, 'por' => $por, 'cat' => Software::catalogo($sids),
            'nReglas' => (int) DB::val('SELECT COUNT(*) FROM sw_reglas WHERE cuenta_id = ?', [$id]),
            'creds' => DB::all('SELECT id, nombre, usuario FROM credenciales WHERE cuenta_id = ? AND activo = 1 ORDER BY prioridad, nombre', [$id]),
            'enCurso' => DB::one("SELECT id FROM corridas WHERE cuenta_id = ? AND tipo = 'sw' AND estado IN ('en_cola','corriendo') ORDER BY id DESC", [$id]),
            'corridas' => DB::all("SELECT c.*, u.usuario FROM corridas c LEFT JOIN app_usuarios u ON u.id = c.usuario_id WHERE c.cuenta_id = ? AND c.tipo = 'sw' ORDER BY c.id DESC LIMIT 8", [$id])]);
    }

    /** Cada software distinto, con su clasificación; aquí se decide qué se permite */
    public function catalogo(): void
    {
        $est = (string) $this->input('estado'); if (!isset(Software::ESTADOS[$est])) $est = '';
        $todo = Software::catalogo($this->sids());
        $n = ['no_permitido' => 0, 'excepcion' => 0, 'revisar' => 0, 'permitido' => 0];
        foreach ($todo as $c) { if ($c['estado'] !== 'no_permitido' || $c['srv'] > $c['exc']) $n[$c['estado']]++; if ($c['exc']) $n['excepcion']++; }
        $rows = $est ? Software::catalogo($this->sids(), $est) : $todo;
        $this->render('software/catalogo', ['titulo' => 'Software instalado · Catálogo', 'rows' => $rows, 'est' => $est, 'n' => $n, 'total' => count($todo)]);
    }

    /** Un software: en qué servidores está y en qué versión */
    public function producto(): void
    {
        $cuenta = Cuenta::id();
        $c = DB::one('SELECT c.*, r.patron, r.editor r_editor, r.motivo, r.creado_por FROM sw_catalogo c LEFT JOIN sw_reglas r ON r.id = c.regla_id WHERE c.id = ? AND c.cuenta_id = ?', [$this->id(), $cuenta]);
        if (!$c) { flash('Ese software no existe en esta cuenta.', 'error'); $this->redirect('/software/catalogo'); }
        $this->render('software/producto', ['titulo' => 'Software · ' . $c['nombre'], 'c' => $c, 'rows' => iterator_to_array(Software::detalle(Sistema::ids($cuenta, 'todos'), null, (int) $c['id']), false), 'map' => Descubrimiento::mapa($cuenta)]);
    }

    public function servidor(): void
    {
        $cuenta = Cuenta::id(); $sid = $this->id();
        $s = DB::one('SELECT * FROM servidores WHERE id = ? AND cuenta_id = ?', [$sid, $cuenta]);
        if (!$s) { flash('Ese servidor no existe en esta cuenta.', 'error'); $this->redirect('/software'); }
        $this->render('software/servidor', ['titulo' => 'Software instalado · ' . $s['hostname'], 's' => $s, 'rows' => iterator_to_array(Software::detalle([$sid]), false),
            'hist' => DB::all('SELECT * FROM sw_escaneos WHERE cuenta_id = ? AND servidor_id = ? ORDER BY id DESC LIMIT 20', [$cuenta, $sid]),
            'cambios' => Software::cambios([], 365, 500, $sid), 'amb' => Descubrimiento::mapa($cuenta)[$sid] ?? null]);
    }

    public function cambios(): void
    {
        $dias = in_array((int) $this->input('dias'), [7, 30, 90, 365], true) ? (int) $this->input('dias') : 30;
        $this->render('software/cambios', ['titulo' => 'Software instalado · Cambios', 'dias' => $dias, 'rows' => Software::cambios($this->sids(), $dias), 'map' => Descubrimiento::mapa(Cuenta::id())]);
    }

    public function politica(): void
    {
        $id = Cuenta::id();
        $this->render('software/politica', ['titulo' => 'Software instalado · Política', 'reglas' => Software::reglas($id),
            'exc' => DB::all("SELECT x.*, s.hostname, c.nombre, c.estado, x.vence >= date('now','localtime') vigente FROM sw_excepciones x JOIN servidores s ON s.id = x.servidor_id JOIN sw_catalogo c ON c.id = x.catalogo_id
                WHERE x.cuenta_id = ? ORDER BY x.vence", [$id])]);
    }

    // ------------------------------------------------------------------ cambios de la política (solo administrador: rutas /admin/software/…)

    private function por(): string { return (string) (Auth::usuario()['usuario'] ?? 'sistema'); }

    /** Regresa a la página de donde vino el formulario (solo rutas de este módulo) */
    private function volver(string $def): never
    {
        $v = (string) $this->input('volver');
        $this->redirect2(preg_match('#^/software(/[a-z]+)?(\?[A-Za-z0-9_=&%.-]*)?$#', $v) ? $v : $def);
    }
    private function redirect2(string $u): never { header('Location: ' . $u, true, 303); exit; }

    /** Alta de reglas a mano: uno o varios nombres (uno por línea), con o sin editor */
    public function regla(): void
    {
        $cuenta = Cuenta::id(); $n = 0; $rep = 0;
        $dec = (string) $this->input('decision'); $sis = (string) $this->input('sis'); $ed = (string) $this->input('editor'); $mot = (string) $this->input('motivo');
        $pat = array_values(array_unique(array_filter(array_map('trim', preg_split('/\r?\n/', (string) $this->input('patrones'))), 'strlen'))) ?: [''];
        if (count($pat) > 2000) { flash('Son demasiadas líneas: pega hasta 2000 por vez.', 'error'); $this->volver('/software/politica'); }
        try { DB::transaccion(function () use ($pat, $cuenta, $dec, $sis, $ed, $mot, &$n, &$rep) { foreach ($pat as $p) Software::agregarRegla($cuenta, $dec, $sis, $p, $ed, $mot, $this->por()) ? $n++ : $rep++; }); }
        catch (\InvalidArgumentException $e) { flash($e->getMessage(), 'error'); $this->volver('/software/politica'); }
        $c = Software::clasificar($cuenta);
        Auth::evento('sw_politica', "$n regla(s) «" . ($dec === 'permitido' ? 'permitido' : 'no permitido') . '»: ' . mb_strimwidth(implode(', ', array_filter($pat)) . ($ed ? " · editor $ed" : ''), 0, 300, '…'));
        flash("$n regla(s) agregada(s)" . ($rep ? ", $rep ya existían" : '') . ". $c software cambiaron de clasificación.");
        $this->volver('/software/politica');
    }

    public function reglaBorrar(): void
    {
        $cuenta = Cuenta::id(); $r = DB::one('SELECT * FROM sw_reglas WHERE id = ? AND cuenta_id = ?', [$this->id(), $cuenta]);
        if ($r) {
            DB::run('DELETE FROM sw_reglas WHERE id = ?', [$r['id']]); $c = Software::clasificar($cuenta);
            Auth::evento('sw_politica', "Regla quitada: {$r['decision']} · {$r['patron']} · {$r['editor']}");
            flash("Regla quitada. $c software cambiaron de clasificación.");
        }
        $this->volver('/software/politica');
    }

    public function sugeridas(): void
    {
        $cuenta = Cuenta::id(); $n = 0;
        DB::transaccion(function () use ($cuenta, &$n) { foreach (Software::SUGERIDAS as [$d, $s, $p, $e, $m]) if (Software::agregarRegla($cuenta, $d, $s, $p, $e, $m, $this->por())) $n++; });
        $c = Software::clasificar($cuenta);
        Auth::evento('sw_politica', "$n reglas sugeridas cargadas");
        flash("$n reglas sugeridas cargadas. $c software cambiaron de clasificación. Revísalas y quita las que no apliquen.");
        $this->volver('/software/politica');
    }

    /** Desde el catálogo: permitir, prohibir o dejar por revisar lo marcado (crea reglas con el nombre y el editor exactos) */
    public function marcar(): void
    {
        $cuenta = Cuenta::id(); $dec = (string) $this->input('decision');
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['cats'] ?? []))))), 0, 5000);
        if (!$ids || !in_array($dec, ['permitido', 'no_permitido', 'revisar'], true)) { flash('Marca al menos un software.', 'error'); $this->volver('/software/catalogo'); }
        $mot = (string) $this->input('motivo'); $in = implode(',', $ids);
        DB::transaccion(function () use ($cuenta, $in, $dec, $mot) {
            foreach (DB::all("SELECT * FROM sw_catalogo WHERE cuenta_id = ? AND id IN ($in)", [$cuenta]) as $c) {
                // La decisión anterior sobre este mismo software se reemplaza
                DB::run('DELETE FROM sw_reglas WHERE cuenta_id = ? AND sistema = ? AND patron = ? AND editor = ?', [$cuenta, $c['sistema'], $c['nombre'], $c['editor']]);
                if ($dec !== 'revisar') Software::agregarRegla($cuenta, $dec, $c['sistema'], $c['nombre'], $c['editor'], $mot, $this->por());
            }
        });
        Software::clasificar($cuenta);
        $q = (int) DB::val("SELECT COUNT(*) FROM sw_catalogo WHERE cuenta_id = ? AND id IN ($in) AND estado <> ?", [$cuenta, $dec]);
        Auth::evento('sw_politica', count($ids) . " software marcados «{$dec}» desde el catálogo");
        flash(count($ids) . ' software marcados.' . ($q ? " $q conservan otra clasificación porque los abarca otra regla: revísala en Política." : ''), $q ? 'info' : 'ok');
        $this->volver('/software/catalogo');
    }

    public function excepcion(): void
    {
        $cuenta = Cuenta::id(); $sid = (int) $this->input('servidor'); $cat = (int) $this->input('cat');
        $s = DB::one('SELECT hostname FROM servidores WHERE id = ? AND cuenta_id = ?', [$sid, $cuenta]);
        $c = DB::one('SELECT nombre FROM sw_catalogo WHERE id = ? AND cuenta_id = ?', [$cat, $cuenta]);
        $mot = mb_substr((string) $this->input('motivo'), 0, 500); $fol = mb_substr((string) $this->input('folio'), 0, 60); $ven = (string) $this->input('vence');
        $f = \DateTimeImmutable::createFromFormat('!Y-m-d', $ven);
        $err = match (true) {
            !$s || !$c => 'Ese servidor o software no existe en esta cuenta.',
            $mot === '' => 'Escribe el motivo de la excepción.',
            !$f || $f->format('Y-m-d') !== $ven || $ven < date('Y-m-d') || $ven > date('Y-m-d', strtotime('+1 year')) => 'La excepción debe vencer entre hoy y un año.',
            default => null };
        if ($err) { flash($err, 'error'); $this->volver('/software/politica'); }
        DB::transaccion(function () use ($cuenta, $sid, $cat, $mot, $fol, $ven) {
            DB::run('DELETE FROM sw_excepciones WHERE servidor_id = ? AND catalogo_id = ?', [$sid, $cat]);
            DB::insert('sw_excepciones', ['cuenta_id' => $cuenta, 'servidor_id' => $sid, 'catalogo_id' => $cat, 'motivo' => $mot, 'folio' => $fol ?: null, 'vence' => $ven, 'creado_por' => $this->por()]);
        });
        Auth::evento('sw_excepcion', "{$c['nombre']} en {$s['hostname']} hasta $ven" . ($fol ? " · $fol" : '') . " · $mot");
        flash("Excepción guardada: {$c['nombre']} en {$s['hostname']} hasta el " . $f->format('d/m/Y') . '.');
        $this->volver('/software/politica');
    }

    public function excepcionBorrar(): void
    {
        $x = DB::one('SELECT x.id, s.hostname, c.nombre FROM sw_excepciones x JOIN servidores s ON s.id = x.servidor_id JOIN sw_catalogo c ON c.id = x.catalogo_id WHERE x.id = ? AND x.cuenta_id = ?', [$this->id(), Cuenta::id()]);
        if ($x) { DB::run('DELETE FROM sw_excepciones WHERE id = ?', [$x['id']]); Auth::evento('sw_excepcion', "Quitada: {$x['nombre']} en {$x['hostname']}"); flash('Excepción quitada.'); }
        $this->volver('/software/politica');
    }

    // ------------------------------------------------------------------ corridas

    public function lanzar(): void
    {
        $cuenta = Cuenta::id();
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['servidores'] ?? [])))));
        $prod = (bool) $this->input('prod'); $cred = (int) $this->input('credencial_id');
        $volver = fn($m) => [flash($m, 'error'), $this->redirect('/software')];
        if (!$ids) $volver('Marca al menos un servidor.');
        if ($cred && !DB::one('SELECT id FROM credenciales WHERE id = ? AND cuenta_id = ? AND activo = 1', [$cred, $cuenta])) $volver('Esa credencial no existe o está inactiva.');
        $esc = array_column(Descubrimiento::escaneables($cuenta), null, 'id');
        $hayProd = array_filter($ids, fn($i) => !empty($esc[$i]['prod']));
        if ($hayProd && !$prod) $volver(count($hayProd) . ' servidor(es) de producción: confirma que tienes autorización (aunque sea solo lectura) o quítalos.');
        try { $c = Trabajos::lanzar($cuenta, 'sw', ['servidores' => $ids, 'prod' => $prod ? 1 : 0, 'credencial_id' => $cred ?: null]); }
        catch (\RuntimeException $e) { $volver($e->getMessage()); }
        $this->redirect('/software/corrida', ['id' => $c]);
    }

    public function corrida(): void
    {
        $c = DB::one("SELECT c.*, u.usuario FROM corridas c LEFT JOIN app_usuarios u ON u.id = c.usuario_id WHERE c.id = ? AND c.cuenta_id = ? AND c.tipo = 'sw'", [$this->id(), Cuenta::id()]);
        if (!$c) { flash('Esa corrida no existe en esta cuenta.', 'error'); $this->redirect('/software'); }
        $par = json_decode((string) $c['parametros'], true) ?: [];
        $esc = DB::all('SELECT * FROM sw_escaneos WHERE corrida_id = ? ORDER BY estado, host COLLATE NOCASE', [$c['id']]);
        $this->render('software/corrida', ['titulo' => "Software instalado #{$c['id']}", 'c' => $c, 'esc' => $esc, 'por' => Software::porServidor(array_column($esc, 'servidor_id')),
            'cred' => !empty($par['credencial_id']) ? DB::one('SELECT nombre, usuario FROM credenciales WHERE id = ?', [(int) $par['credencial_id']]) : null]);
    }

    public function progreso(): void
    {
        Trabajos::limpiarHuerfanas();
        $c = DB::one("SELECT * FROM corridas WHERE id = ? AND cuenta_id = ? AND tipo = 'sw'", [$this->id(), Cuenta::id()]);
        if (!$c) $this->json(['ok' => false]);
        $this->json(['ok' => true, 'estado' => $c['estado'], 'resumen' => error_humano($c['resumen']), 'p' => Progreso::leer($c), 'log' => (string) @file_get_contents(BASE_PATH . "/storage/corridas/{$c['id']}.log")]);
    }

    // ------------------------------------------------------------------ reportes

    /** Excel, PDF o CSV, de lo que se está viendo (Linux, Windows o todos) o de un servidor */
    public function reporte(): void
    {
        $cuenta = Cuenta::id();
        $tipo = (string) $this->input('tipo'); if (!isset(Software::REPORTES[$tipo])) $tipo = 'no_permitido';
        $f = in_array($this->input('f'), ['pdf', 'csv'], true) ? $this->input('f') : 'xlsx';
        $srv = $this->id() ? DB::one('SELECT id, hostname FROM servidores WHERE id = ? AND cuenta_id = ?', [$this->id(), $cuenta]) : null;
        if ($this->id() && !$srv) { flash('Ese servidor no existe en esta cuenta.', 'error'); $this->redirect('/software'); }
        $sis = Sistema::actual();
        $sids = $srv ? [(int) $srv['id']] : $this->sids();
        $alcance = $srv ? $srv['hostname'] : ($sis === 'todos' ? 'Linux y Windows' : Sistema::NOMBRES[$sis][0]);
        $nombreCta = (string) DB::val('SELECT nombre FROM cuentas WHERE id = ?', [$cuenta]);
        soltar_sesion();
        $slug = fn($t) => trim(preg_replace('/[^a-z0-9]+/', '_', strtolower((string) iconv('UTF-8', 'ASCII//TRANSLIT', $t))), '_');
        $nombre = 'shikata_' . $slug($nombreCta) . "_software_{$tipo}_" . $slug($srv ? $srv['hostname'] : $sis) . '_' . date('Ymd_Hi');
        Auth::evento('sw_reporte', "$tipo $f · $alcance");
        if ($f === 'csv') {   // sin límite de filas: se va escribiendo conforme se lee
            $map = Descubrimiento::mapa($cuenta);
            if ($tipo === 'cambios') $this->csv("$nombre.csv", ['Servidor', 'Sitio', 'Detectado', 'Cambio', 'Software', 'Editor', 'Antes', 'Después', 'Clasificación'],
                array_map(fn($x) => [$x['host'], $map[$x['servidor_id']]['sitio'] ?? '', $x['fecha'], Software::CAMBIOS[$x['tipo']][0], $x['nombre'], $x['editor'], $x['antes'], $x['despues'], Software::ESTADOS[$x['estado']][0]], Software::cambios($sids, 30, 1000000)));
            $filas = (function () use ($sids, $tipo, $map) {
                foreach (Software::detalle($sids, in_array($tipo, ['no_permitido', 'revisar'], true) ? $tipo : null) as $x)
                    yield [$x['host'], $map[$x['servidor_id']]['sitio'] ?? '', !empty($map[$x['servidor_id']]['prod']) ? 'Sí' : 'No', $x['sistema'], $x['nombre'], $x['version'], $x['arch'], $x['editor'], $x['instalado_en'], Software::origen($x['origen']), $x['ruta'],
                        Software::ESTADOS[$x['estado']][0], $x['estado'] === 'excepcion' ? $x['exc_motivo'] : $x['motivo'], $x['exc_folio'], $x['exc_vence']];
            })();
            $this->csv("$nombre.csv", ['Servidor', 'Sitio', 'Producción', 'Sistema', 'Software', 'Versión', 'Arquitectura', 'Editor', 'Instalado el', 'Origen', 'Ruta', 'Clasificación', 'Motivo', 'Folio', 'Vence'], $filas);
        }
        $rep = Software::reporte($tipo, $cuenta, $sids, $alcance, $f === 'pdf');
        if ($f === 'xlsx') Accesos::xlsx($rep, $nombreCta)->descargar("$nombre.xlsx");
        try { $pdf = Accesos::pdf($rep, $nombreCta); }
        catch (\RuntimeException $e) { session_start(); flash($e->getMessage(), 'error'); $this->redirect('/software'); }
        Firmas::registrar($pdf, "$nombre.pdf");
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $nombre . '.pdf"');
        header('Content-Length: ' . filesize($pdf));
        readfile($pdf); @unlink($pdf);
        exit;
    }
}
