<?php
namespace App\Controllers;

use App\Core\{Auth, Controller, Cuenta};
use App\Services\{Nomenclatura as N, Sistema};

/** Nomenclatura de hostnames (/nomenclatura): esquemas propios, registro de nombres con historial, generador del siguiente libre y cruce con el inventario */
class NomenclaturaController extends Controller
{
    private const FILTROS = ['q', 'estado', 'grupo', 'esquema', 'problema'];

    public function index(): void
    {
        $c = Cuenta::id();
        $f = []; foreach (self::FILTROS as $k) $f[$k] = (string) $this->input($k, '');
        $dec = null; $d = (string) $this->input('d', '');
        if ($d !== '') $dec = ['hostname' => strtoupper($d), 'dec' => N::decodificar($c, $d), 'reg' => \App\Core\Database::one('SELECT * FROM nomen_registros WHERE cuenta_id = ? AND hostname = ?', [$c, $d]), 'inv' => N::inventario($c)[host_clave($d)] ?? null];
        $this->render('nomenclatura/index', ['titulo' => 'Nomenclatura de hostnames', 'tab' => 'registro', 'f' => $f, 'filas' => N::registros($c, $f), 'res' => N::resumen($c),
            'esquemas' => N::esquemas($c), 'decod' => $dec]);
    }

    public function generar(): void
    {
        $c = Cuenta::id();
        $this->render('nomenclatura/generar', ['titulo' => 'Nomenclatura de hostnames', 'tab' => 'generar', 'esquemas' => N::esquemas($c, true), 'res' => N::resumen($c),
            'sel' => (int) $this->input('esquema'), 'grupos' => array_keys(N::resumen($c)['grupos'])]);
    }

    /** JSON: nombre armado y siguiente libre, para la vista previa del generador */
    public function siguiente(): void
    {
        $c = Cuenta::id();
        $e = N::esquema($c, (int) $this->input('esquema'));
        if (!$e) $this->json(['error' => 'Escoge un esquema.']);
        $val = (array) ($_GET['v'] ?? []);
        $r = $this->input('rango', '') === '' ? null : (int) $this->input('rango');
        try {
            if (!N::tieneNumero($e['def'])) { $h = N::componer($e['def'], $val); $this->json(['hostnames' => [$h], 'registrado' => (bool) N::decodificar($c, $h) && (bool) \App\Core\Database::val('SELECT 1 FROM nomen_registros WHERE cuenta_id = ? AND hostname = ?', [$c, $h])]); }
            $s = N::siguiente($c, $e, $val, $r, max(1, min(50, (int) $this->input('cantidad', 1))));
            $s['significado'] = N::significado(N::decodificar($c, $s['hostnames'][0]));
            $this->json($s);
        } catch (\RuntimeException $x) { $this->json(['error' => $x->getMessage()]); }
    }

    public function reservar(): void
    {
        $c = Cuenta::id();
        $r = $this->input('rango', '') === '' ? null : (int) $this->input('rango');
        $estado = $this->input('estado') === 'asignado' ? 'asignado' : 'reservado';
        try {
            $hs = N::reservar($c, (int) $this->input('esquema'), (array) ($_POST['v'] ?? []), $r, (int) $this->input('cantidad', 1), $_POST, $estado);
            flash((count($hs) === 1 ? 'Nombre ' : count($hs) . ' nombres ') . ($estado === 'reservado' ? 'reservado(s)' : 'registrado(s)') . ': ' . implode(', ', $hs));
            $this->redirect('/nomenclatura', ['q' => count($hs) === 1 ? $hs[0] : '']);
        } catch (\RuntimeException $x) { flash($x->getMessage(), 'error'); $this->redirect('/nomenclatura/generar', ['esquema' => (int) $this->input('esquema')]); }
    }

    /** Alta manual de uno o varios nombres ya existentes (uno por línea) */
    public function alta(): void
    {
        $c = Cuenta::id(); $ok = []; $mal = [];
        foreach (preg_split('/[\s,;]+/', (string) $this->input('hostnames')) as $h) {
            if ($h === '') continue;
            try { N::alta($c, $h, (string) $this->input('estado', 'asignado'), $_POST); $ok[] = strtoupper($h); }
            catch (\RuntimeException $x) { $mal[] = $x->getMessage(); }
        }
        if ($ok) { Auth::evento('nomenclatura_alta', implode(', ', array_slice($ok, 0, 30))); flash(count($ok) . ' nombre(s) registrado(s).' . ($mal ? ' No entraron: ' . implode(' ', array_slice($mal, 0, 10)) : ''), $mal ? 'info' : 'ok'); }
        else flash($mal ? implode(' ', array_slice($mal, 0, 10)) : 'Escribe al menos un hostname.', 'error');
        $this->redirect('/nomenclatura', ['q' => count($ok) === 1 ? $ok[0] : '']);
    }

    public function ver(): void
    {
        $c = Cuenta::id();
        $r = N::registro($c, $this->id());
        if (!$r) { flash('Ese registro no existe.', 'error'); $this->redirect('/nomenclatura'); }
        $this->render('nomenclatura/ver', ['titulo' => 'Nomenclatura · ' . $r['hostname'], 'tab' => 'registro', 'r' => $r, 'hist' => N::historial($c, (int) $r['id'], $r['hostname']),
            'inv' => N::inventario($c)[strtoupper($r['hostname'])] ?? null, 'grupos' => array_keys(N::resumen($c)['grupos'])]);
    }

    public function guardar(): void
    {
        try { N::actualizar(Cuenta::id(), $this->id(), $_POST); flash('Cambios guardados.'); }
        catch (\RuntimeException $x) { flash($x->getMessage(), 'error'); }
        $this->redirect('/nomenclatura/ver', ['id' => $this->id()]);
    }

    public function estado(): void
    {
        $ids = (array) ($_POST['ids'] ?? []);
        try {
            $n = $ids ? N::cambiarEstado(Cuenta::id(), $ids, (string) $this->input('nuevo'), (string) $this->input('ticket', ''), (string) $this->input('nota', '')) : 0;
            flash($n ? "{$n} registro(s) actualizado(s)." : 'Marca al menos un nombre.', $n ? 'ok' : 'error');
        } catch (\RuntimeException $x) { flash($x->getMessage(), 'error'); }
        $volver = (string) $this->input('volver', '/nomenclatura');
        $this->redirect(str_starts_with($volver, '/nomenclatura') ? strtok($volver, '?') : '/nomenclatura', []);
    }

    public function borrar(): void
    {
        N::borrar(Cuenta::id(), $this->id(), (string) $this->input('motivo', ''));
        flash('Registro borrado. Queda en el historial.');
        $this->redirect('/nomenclatura');
    }

    public function cruce(): void
    {
        $c = Cuenta::id(); $sis = Sistema::actual();
        $this->render('nomenclatura/cruce', ['titulo' => 'Nomenclatura de hostnames', 'tab' => 'cruce', 'x' => N::cruce($c, $sis), 'sis' => $sis, 'res' => N::resumen($c),
            'grupos' => array_keys(N::resumen($c)['grupos'])]);
    }

    /** Desde el cruce: registrar como asignados los que existen y no estaban, o pasar a asignados los reservados que ya existen */
    public function registrarCruce(): void
    {
        $c = Cuenta::id(); $n = 0;
        $hs = array_filter(array_map('strval', (array) ($_POST['hostnames'] ?? [])));
        $inv = N::inventario($c);
        foreach ($hs as $h) {
            try { N::alta($c, $h, 'asignado', ['grupo' => $this->input('grupo', ''), 'descripcion' => '', 'notas' => 'Registrado desde el cruce con el inventario (' . implode(', ', $inv[strtoupper($h)]['fuentes'] ?? []) . ')']); $n++; }
            catch (\RuntimeException) {}
        }
        if ($n) Auth::evento('nomenclatura_alta', "{$n} desde el cruce");
        flash($n ? "{$n} nombre(s) registrado(s) como asignados." : 'Marca al menos un nombre.', $n ? 'ok' : 'error');
        $this->redirect('/nomenclatura/cruce');
    }

    public function historial(): void
    {
        $c = Cuenta::id();
        $this->render('nomenclatura/historial', ['titulo' => 'Nomenclatura de hostnames', 'tab' => 'historial', 'hist' => N::historial($c, null, null, 2000), 'res' => N::resumen($c)]);
    }

    // ── Esquemas ──

    public function esquemas(): void
    {
        $c = Cuenta::id();
        $this->render('nomenclatura/esquemas', ['titulo' => 'Nomenclatura de hostnames', 'tab' => 'esquemas', 'esquemas' => N::esquemas($c), 'res' => N::resumen($c),
            'uso' => array_column(\App\Core\Database::all('SELECT esquema_id, COUNT(*) n FROM nomen_registros WHERE cuenta_id = ? GROUP BY esquema_id', [$c]), 'n', 'esquema_id')]);
    }

    public function esquema(): void
    {
        $c = Cuenta::id();
        $id = $this->id();
        $e = $id ? N::esquema($c, $id) : null;
        if ($id && !$e) $this->redirect('/nomenclatura/esquemas');
        if (!$e) $e = ['id' => 0, 'nombre' => $this->input('ejemplo') ? 'Ejemplo' : '', 'descripcion' => '', 'activo' => 1,
                       'def' => $this->input('ejemplo') ? N::EJEMPLO : ['segmentos' => [['clave' => '', 'nombre' => '', 'tipo' => 'lista', 'valores' => []]], 'alcance' => []]];
        $this->render('nomenclatura/esquema', ['titulo' => $e['id'] ? 'Esquema · ' . $e['nombre'] : 'Nuevo esquema', 'tab' => 'esquemas', 'e' => $e, 'res' => N::resumen($c)]);
    }

    public function esquemaGuardar(): void
    {
        $id = $this->id() ?: null;
        try {
            $id = N::guardarEsquema(Cuenta::id(), $id, (string) $this->input('nombre'), (string) $this->input('descripcion', ''), N::desdeFormulario($_POST), (bool) $this->input('activo'));
            flash('Esquema guardado. Los nombres del registro se volvieron a leer con él.');
            $this->redirect('/nomenclatura/esquemas');
        } catch (\RuntimeException $x) { flash($x->getMessage(), 'error'); $this->redirect('/nomenclatura/esquema', $id ? ['id' => $id] : []); }
    }

    public function esquemaBorrar(): void
    {
        $c = Cuenta::id();
        $e = N::esquema($c, $this->id());
        if ($e) {
            \App\Core\Database::run('DELETE FROM nomen_esquemas WHERE id = ? AND cuenta_id = ?', [$e['id'], $c]);
            N::releer($c);
            Auth::evento('nomenclatura_esquema', "borrado: {$e['nombre']}");
            flash("Esquema «{$e['nombre']}» borrado. Los nombres del registro no se tocaron.");
        }
        $this->redirect('/nomenclatura/esquemas');
    }

    /** Descarga el esquema en JSON (para llevarlo a otra instancia o compartirlo) */
    public function esquemaExportar(): void
    {
        $e = N::esquema(Cuenta::id(), $this->id());
        if (!$e) $this->redirect('/nomenclatura/esquemas');
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="esquema_' . preg_replace('/[^A-Za-z0-9_-]+/', '_', $e['nombre']) . '.json"');
        echo json_encode(['shikata_nomenclatura' => 1, 'nombre' => $e['nombre'], 'descripcion' => $e['descripcion'], 'activo' => (bool) $e['activo'], 'definicion' => $e['def']], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit;
    }

    public function esquemaImportar(): void
    {
        $f = $_FILES['archivo'] ?? null;
        try {
            if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || $f['size'] > 512 * 1024) throw new \RuntimeException('Sube el .json de un esquema (máximo 512 KB).');
            $j = json_decode((string) file_get_contents($f['tmp_name']), true);
            $lista = isset($j['definicion']) ? [$j] : (array) ($j['esquemas'] ?? []);
            if (!$lista) throw new \RuntimeException('Ese JSON no trae un esquema de nomenclatura.');
            $n = 0;
            foreach ($lista as $e) { N::guardarEsquema(Cuenta::id(), null, (string) ($e['nombre'] ?? 'Importado'), (string) ($e['descripcion'] ?? ''), (array) ($e['definicion'] ?? []), (bool) ($e['activo'] ?? true)); $n++; }
            flash("{$n} esquema(s) importado(s).");
        } catch (\RuntimeException $x) { flash($x->getMessage(), 'error'); }
        $this->redirect('/nomenclatura/esquemas');
    }

    // ── Importar el Excel de siempre ──

    public function importar(): void
    {
        $c = Cuenta::id();
        $f = $_FILES['archivo'] ?? null;
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || $f['size'] > 2 * 1024 * 1024) { flash('Sube un Excel (.xlsx) o CSV de máximo 2 MB.', 'error'); $this->redirect('/nomenclatura'); }
        $nombre = basename((string) $f['name']);
        if (!preg_match('/\.(xlsx|xlsm|csv|txt)$/i', $nombre)) { flash('Solo .xlsx o .csv (un .xls viejo guárdalo antes como .xlsx).', 'error'); $this->redirect('/nomenclatura'); }
        try { $plan = N::planImportar($c, $f['tmp_name'], $nombre, (string) $this->input('grupo', '')); }
        catch (\Throwable $x) { flash('No pude leer el archivo: ' . $x->getMessage(), 'error'); $this->redirect('/nomenclatura'); }
        // El plan se guarda para confirmar sin volver a subir; vence en una hora
        $dir = BASE_PATH . '/storage/tmp'; @mkdir($dir, 0750, true);
        foreach (glob($dir . '/nomen_*.json') ?: [] as $v) if (filemtime($v) < time() - 3600) @unlink($v);
        $tok = bin2hex(random_bytes(12));
        file_put_contents($dir . "/nomen_{$tok}.json", json_encode(['cuenta' => $c, 'uid' => Auth::usuario()['id'] ?? 0, 'archivo' => $nombre, 'filas' => $plan['filas']], JSON_UNESCAPED_UNICODE));
        $this->render('nomenclatura/importar', ['titulo' => 'Importar nombres', 'tab' => 'registro', 'plan' => $plan, 'tok' => $tok, 'archivo' => $nombre, 'res' => N::resumen($c)]);
    }

    public function importarConfirmar(): void
    {
        $tok = preg_replace('/[^a-f0-9]/', '', (string) $this->input('tok'));
        $p = BASE_PATH . "/storage/tmp/nomen_{$tok}.json";
        $j = is_file($p) ? json_decode((string) file_get_contents($p), true) : null;
        @unlink($p);
        if (!$j || (int) $j['cuenta'] !== Cuenta::id() || (int) $j['uid'] !== (int) (Auth::usuario()['id'] ?? -1)) { flash('La vista previa venció. Sube el archivo otra vez.', 'error'); $this->redirect('/nomenclatura'); }
        $n = N::aplicarImportacion(Cuenta::id(), $j['filas'], $j['archivo']);
        flash("{$n} nombre(s) importado(s) de {$j['archivo']}.");
        $this->redirect('/nomenclatura');
    }

    public function reporte(): void
    {
        $c = Cuenta::id();
        $f = []; foreach (self::FILTROS as $k) $f[$k] = (string) $this->input($k, '');
        $filas = N::registros($c, $f);
        $nom = 'Nomenclatura_hostnames_' . date('Ymd');
        if ($this->input('f') === 'csv') $this->csv("{$nom}.csv", ['Hostname', 'Estado', 'Grupo', 'Descripción', 'Folio', 'Solicitante', 'Esquema', 'Significado', 'Alta', 'Alta por', 'Notas'],
            array_map(fn($r) => [$r['hostname'], N::ESTADOS[$r['estado']][0], $r['grupo'], $r['descripcion'], $r['ticket'], $r['solicitante'], $r['dec']['esquema']['nombre'] ?? '', N::significado($r['dec']), $r['creado_en'], $r['creado_por'], $r['notas']], $filas));
        N::excel($c, $filas)->descargar("{$nom}.xlsx");
    }
}
