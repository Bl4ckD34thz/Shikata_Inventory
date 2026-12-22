<?php
namespace App\Controllers;

use App\Core\{Auth, Controller, Cuenta, Database as DB};
use App\Services\{Csd, Firmas, GruposApp, Parches, ParchesReporte, Progreso, Trabajos};

/** Ventanas de parches: validar → snapshot → descargar → parchar → reiniciar → verificar, con registro */
class ParchesController extends Controller
{
    private function ventana(): array
    {
        $v = Parches::ventana(Cuenta::id(), (int) ($this->input('ventana') ?? $this->id()));
        if (!$v) { flash('Esa ventana no existe en esta cuenta.', 'error'); $this->redirect('/parches'); }
        return $v;
    }
    private function volver(array $v, ?string $error = null): never
    {
        if ($error !== null) flash($error, 'error');
        $this->redirect('/parches/ver', ['id' => $v['id']]);
    }
    /** Servidores marcados que sí son de la ventana */
    private function marcados(array $v): array
    {
        $ids = array_flip(array_map('intval', (array) ($_POST['servidores'] ?? [])));
        return array_intersect_key(Parches::servidores(Cuenta::id(), (int) $v['id']), $ids);
    }

    public function index(): void
    {
        $id = Cuenta::id();
        $this->render('parches/index', ['titulo' => 'Parches',
            'ventanas' => DB::all("SELECT v.*, COUNT(s.id) n, SUM(s.val_estado IN ('ok','aviso')) val, SUM(s.snap_estado IN ('ok','manual','exento','borrado')) snap, SUM(s.par_estado IN ('ok','nada')) par, SUM(s.par_estado IN ('error','atorado') OR s.rei_estado IN ('error','no_volvio')) mal,
                SUM(s.rei_estado = 'ok') rei, SUM(s.ver_estado = 'ok') ver FROM parches_ventanas v LEFT JOIN parches_servidores s ON s.ventana_id = v.id WHERE v.cuenta_id = ? GROUP BY v.id ORDER BY v.estado, v.id DESC LIMIT 300", [$id]),
            'grupos' => DB::all('SELECT id, nombre FROM grupos_app WHERE cuenta_id = ? ORDER BY nombre COLLATE NOCASE', [$id]),
            'snaps' => DB::all("SELECT s.host, s.snap_nombre, s.snap_en, s.ventana_id FROM parches_servidores s JOIN parches_ventanas v ON v.id = s.ventana_id WHERE v.cuenta_id = ? AND s.snap_estado = 'ok' AND s.snap_en < datetime('now','localtime','-3 days') ORDER BY s.snap_en", [$id])]);
    }

    public function ver(): void
    {
        $v = $this->ventana(); $id = Cuenta::id();
        $c = DB::one("SELECT * FROM corridas WHERE cuenta_id = ? AND tipo = 'par' AND json_extract(parametros, '$.ventana_id') = ? AND json_extract(parametros, '$.accion') NOT IN ('diagnostico','detener') ORDER BY id DESC LIMIT 1", [$id, (int) $v['id']]);
        // Diagnóstico y «detener» van aparte: no tapan el avance de la corrida principal
        $aux = DB::one("SELECT * FROM corridas WHERE cuenta_id = ? AND tipo = 'par' AND json_extract(parametros, '$.ventana_id') = ? AND json_extract(parametros, '$.accion') IN ('diagnostico','detener') AND inicio > datetime('now','localtime','-30 minutes') ORDER BY id DESC LIMIT 1", [$id, (int) $v['id']]);
        $this->render('parches/ver', ['aux' => $aux, 'reps' => DB::all('SELECT * FROM parches_reportes WHERE cuenta_id = ? AND ventana_id = ? ORDER BY id DESC LIMIT 3', [$id, $v['id']]),'titulo' => $v['nombre'], 'v' => $v, 'srv' => Parches::servidores($id, (int) $v['id']), 'c' => $c,
            'grupos' => DB::all('SELECT id, nombre FROM grupos_app WHERE cuenta_id = ? ORDER BY nombre COLLATE NOCASE', [$id]),
            'creds' => DB::all("SELECT id, nombre, usuario FROM credenciales WHERE cuenta_id = ? AND activo = 1 AND become <> 'ninguno' AND COALESCE(sistema, 'linux') = 'linux' ORDER BY prioridad, nombre", [$id]),
            'reg' => DB::all('SELECT * FROM parches_registro WHERE cuenta_id = ? AND ventana_id = ? ORDER BY id DESC LIMIT 200', [$id, $v['id']])]);
    }

    /** Crear o editar la ventana */
    public function guardar(): void
    {
        $cuenta = Cuenta::id(); $id = $this->id();
        $volver = fn(string $m) => [flash($m, 'error'), $this->redirect($id ? '/parches/ver' : '/parches', $id ? ['id' => $id] : [])];
        if ($id) { $v = $this->ventana(); if ($v['estado'] !== 'abierta') $volver('La ventana está cerrada.'); }
        $nombre = mb_substr((string) $this->input('nombre', ''), 0, 120); $folio = mb_substr(strtoupper((string) $this->input('folio', '')), 0, 60);
        if ($nombre === '') $volver('Ponle nombre a la ventana.');
        if ($folio !== '' && !Parches::folioValido($folio)) $volver('El folio no parece un CRQ o WO (letras y número, p. ej. CRQ000000012345).');
        $f = function (string $k) use ($volver) { $t = (string) $this->input($k, ''); if ($t === '') return null; $x = strtotime($t); if (!$x) $volver('Fecha inválida.'); return date('Y-m-d H:i:s', $x); };
        [$ini, $fin] = [$f('inicio'), $f('fin')];
        if ($ini && $fin && $fin <= $ini) $volver('La hora de fin debe ser después de la de inicio.');
        $d = ['nombre' => $nombre, 'folio' => $folio ?: null, 'inicio' => $ini, 'fin' => $fin, 'notas' => mb_substr((string) $this->input('notas', ''), 0, 2000) ?: null,
            'opciones' => json_encode(['seguridad' => $this->input('seguridad') ? 1 : 0, 'saltar' => $this->input('saltar') ? 1 : 0, 'excluir' => Parches::excluir((string) $this->input('excluir', ''))])];
        if ($id) { DB::update('parches_ventanas', $id, $d); flash('Ventana guardada.'); }
        else $id = DB::insert('parches_ventanas', $d + ['cuenta_id' => $cuenta, 'creado_por' => Auth::usuario()['usuario'] ?? null]);
        Auth::evento('parches_ventana', "#$id «{$nombre}»" . ($folio ? " $folio" : '') . ($ini ? " $ini a $fin" : ''));
        if (!$this->id()) $this->meter(Parches::ventana($cuenta, $id));
        $this->redirect('/parches/ver', ['id' => $id]);
    }

    /** Buscador del inventario para armar la ventana: varias palabras = todas deben aparecer */
    public function buscar(): void
    {
        if (!puede('operador')) $this->json(['ok' => false, 'filas' => [], 'total' => 0]);
        $cuenta = Cuenta::id(); $pal = preg_split('/\s+/', mb_strtolower((string) $this->input('q', '')), -1, PREG_SPLIT_NO_EMPTY);
        $ver = (int) $this->input('ver'); $amb = (string) $this->input('amb', ''); $orden = (string) $this->input('orden', '');
        $ya = array_flip(array_column(DB::all('SELECT s.servidor_id FROM parches_servidores s JOIN parches_ventanas v ON v.id = s.ventana_id WHERE v.id = ? AND v.cuenta_id = ?', [(int) $this->input('ventana'), $cuenta]), 'servidor_id'));
        $otra = array_column(DB::all("SELECT s.servidor_id, MAX(v.nombre) nombre FROM parches_servidores s JOIN parches_ventanas v ON v.id = s.ventana_id WHERE v.cuenta_id = ? AND v.estado = 'abierta' AND v.id <> ? GROUP BY s.servidor_id", [$cuenta, (int) $this->input('ventana')]), 'nombre', 'servidor_id');
        $r = [];
        foreach (Csd::medibles($cuenta) as $s) {
            if ($s['motivo'] || ($ver && $s['ver'] !== $ver) || ($amb === 'prod' && !$s['prod']) || ($amb === 'noprod' && $s['prod'])) continue;
            $t = mb_strtolower(implode(' ', [$s['hostname'], $s['fqdn'], $s['ip_acceso'], $s['ips'], $s['vm'], $s['g_nombre'], $s['g_proyecto'], $s['aplicativo'], $s['responsable'], $s['sitio_ef'], $s['cluster'], $s['so'], 'rhel ' . $s['ver']]));
            foreach ($pal as $p) if (!str_contains($t, $p)) continue 2;
            $r[] = ['id' => (int) $s['id'], 'host' => $s['hostname'] ?: $s['ip_acceso'], 'ip' => $s['ip_acceso'], 'ver' => $s['ver'], 'prod' => $s['prod'] ? 1 : 0, 'sitio' => (string) $s['sitio_ef'], 'app' => (string) $s['aplicativo'],
                'reinicio' => substr((string) $s['ultimo_reinicio'], 0, 10), 'parche' => substr((string) $s['ultimo_parche'], 0, 10), 'ya' => isset($ya[$s['id']]) ? 1 : 0, 'otra' => $otra[$s['id']] ?? null];
        }
        // Primero el más viejo; los que no tienen el dato van al final
        if (in_array($orden, ['reinicio', 'parche'], true)) usort($r, fn($a, $b) => [$a[$orden] === '', $a[$orden], $a['host']] <=> [$b[$orden] === '', $b[$orden], $b['host']]);
        $this->json(['ok' => true, 'total' => count($r), 'filas' => array_slice($r, 0, 100)]);
    }

    /** Agrega servidores escogidos en el buscador, pegados (hostname o IP) y los de un grupo de aplicación */
    private function meter(array $v): void
    {
        $cuenta = Cuenta::id(); [$ids, $faltan] = GruposApp::resolverLista($cuenta, (string) $this->input('lista', ''));
        $ids = array_merge($ids, array_map('intval', (array) ($_POST['elegidos'] ?? [])));
        if ($g = (int) $this->input('grupo')) $ids = array_merge($ids, array_map(fn($s) => (int) $s['id'], GruposApp::uno($cuenta, $g) ? GruposApp::miembros($cuenta, $g) : []));
        $inv = array_column(Csd::medibles($cuenta), null, 'id'); $n = 0; $no = [];
        foreach (array_unique($ids) as $i) {
            $s = $inv[$i] ?? null;
            if (!$s && !DB::one('SELECT id FROM servidores WHERE id = ? AND cuenta_id = ?', [$i, $cuenta])) continue;   // de otra cuenta: ni se menciona
            if (!$s || $s['motivo']) { $no[] = ($s['hostname'] ?? DB::val('SELECT COALESCE(hostname, ip_acceso) FROM servidores WHERE id = ?', [$i])) . ' (' . ($s['motivo'] ?? 'sin recolectar') . ')'; continue; }
            $n += DB::run('INSERT OR IGNORE INTO parches_servidores (ventana_id, servidor_id, host) VALUES (?, ?, ?)', [$v['id'], $i, $s['hostname'] ?: $s['ip_acceso']]);
        }
        if ($n) { flash("$n servidor(es) agregados."); Auth::evento('parches_servidores', "Ventana #{$v['id']}: $n agregados"); }
        if ($faltan) flash('No están en el inventario: ' . implode(', ', array_slice($faltan, 0, 30)), 'error');
        if ($no) flash('No se agregaron: ' . implode(', ', array_slice($no, 0, 20)), 'error');
    }

    public function agregar(): void
    {
        $v = $this->ventana(); if ($v['estado'] !== 'abierta') $this->volver($v, 'La ventana está cerrada.');
        $this->meter($v); $this->volver($v);
    }

    /** Saca servidores de la ventana: solo los que todavía no se tocan (los demás son parte del registro) */
    public function quitar(): void
    {
        $v = $this->ventana(); $s = $this->marcados($v);
        $si = array_filter($s, fn($x) => !in_array($x['snap_estado'], ['ok'], true) && !$x['par_en'] && !$x['rei_en']);
        foreach ($si as $x) DB::run('DELETE FROM parches_servidores WHERE id = ?', [$x['id']]);
        if ($si) { flash(count($si) . ' servidor(es) fuera de la ventana.'); Auth::evento('parches_servidores', "Ventana #{$v['id']}: salen " . implode(', ', array_column($si, 'host'))); }
        if (count($si) < count($s)) flash((count($s) - count($si)) . ' no se quitaron: ya tienen snapshot o parche de esta ventana.', 'error');
        $this->volver($v);
    }

    public function lanzar(): void
    {
        $v = $this->ventana(); $accion = (string) $this->input('accion'); $a = Parches::ACCIONES[$accion] ?? null;
        if (!$a) $this->volver($v, 'Acción no válida.');
        if (!puede_en('parches', $a[2] === 'admin' ? 3 : 2)) $this->volver($v, 'Tu rol no permite esa acción en Parches.');
        $srv = $accion === 'reporte' ? Parches::servidores(Cuenta::id(), (int) $v['id']) : $this->marcados($v);
        if (!$srv) $this->volver($v, 'Marca al menos un servidor.');
        $prod = count(array_filter($srv, fn($s) => !empty($s['inv']['prod'])));
        if ($prod && $accion !== 'reporte' && !$this->input('prod')) $this->volver($v, "$prod servidor(es) de producción: confirma la autorización o quítalos.");
        if ($a[4] && strtoupper((string) $this->input('confirmar')) !== $a[4]) $this->volver($v, "Para continuar escribe {$a[4]} en la confirmación.");
        $cred = (int) $this->input('credencial_id');
        if ($cred && !DB::one("SELECT id FROM credenciales WHERE id = ? AND cuenta_id = ? AND activo = 1 AND become <> 'ninguno'", [$cred, Cuenta::id()])) $this->volver($v, 'Esa credencial no existe, está inactiva o no tiene sudo.');
        $b = fn($k) => $this->input($k) ? 1 : 0;
        $par = ['ventana_id' => (int) $v['id'], 'accion' => $accion, 'servidores' => array_keys($srv), 'credencial_id' => $cred ?: null, 'bloque' => max(1, min(10, (int) $this->input('bloque', 5))),
            'canario' => $b('canario'), 'detener' => $b('detener'), 'cluster' => $b('cluster'), 'quitar' => $b('quitar'), 'fstab' => $b('fstab'), 'kernels' => $b('kernels'), 'texto' => $b('texto'), 'por' => Auth::usuario()['usuario'] ?? null];
        if ($no = Parches::candados($v, $srv, $accion, $par)) $this->volver($v, 'Todavía no se puede: ' . implode(' · ', array_slice($no, 0, 8)) . (count($no) > 8 ? ' … y ' . (count($no) - 8) . ' más' : ''));
        try { $c = Trabajos::lanzar(Cuenta::id(), 'par', $par); } catch (\RuntimeException $e) { $this->volver($v, $e->getMessage()); }
        Auth::evento('parches_' . $accion, "Ventana #{$v['id']} «{$v['nombre']}»" . ($v['folio'] ? " {$v['folio']}" : '') . ', corrida #' . $c . ': ' . mb_strimwidth(implode(', ', array_column($srv, 'host')), 0, 600, '…') . ($prod ? " ($prod de producción)" : ''));
        $this->volver($v);
    }

    /** Snapshot tomado por fuera (manual) o servidor que va sin snapshot (exento), siempre con nota */
    public function snapshotManual(): void
    {
        $v = $this->ventana(); $e = $this->input('tipo') === 'exento' ? 'exento' : 'manual'; $nota = mb_substr((string) $this->input('nota', ''), 0, 300);
        if (!puede_en('parches', 3)) $this->volver($v, 'Tu rol no permite esa acción en Parches.');
        if ($v['estado'] !== 'abierta') $this->volver($v, 'La ventana está cerrada.');
        if (mb_strlen($nota) < 5) $this->volver($v, $e === 'exento' ? 'Escribe por qué va sin snapshot.' : 'Escribe el nombre del snapshot o quién lo tomó.');
        $n = 0;
        foreach ($this->marcados($v) as $s) {
            if ($s['snap_estado'] === 'ok') continue;   // ya tiene uno de Shikata
            DB::update('parches_servidores', (int) $s['id'], ['snap_estado' => $e, 'snap_nota' => $nota, 'snap_en' => date('Y-m-d H:i:s')]);
            DB::insert('parches_registro', ['cuenta_id' => Cuenta::id(), 'ventana_id' => $v['id'], 'ventana' => $v['nombre'], 'folio' => $v['folio'], 'servidor_id' => $s['servidor_id'], 'host' => $s['host'], 'accion' => 'snapshot', 'estado' => $e,
                'resumen' => ($e === 'manual' ? 'snapshot manual: ' : 'sin snapshot: ') . $nota, 'por' => Auth::usuario()['usuario'] ?? null]); $n++;
        }
        if ($n) { flash("$n servidor(es) anotados."); Auth::evento('parches_snapshot_' . $e, "Ventana #{$v['id']}: $n servidor(es) · $nota"); } else flash('Marca al menos un servidor sin snapshot de Shikata.', 'error');
        $this->volver($v);
    }

    public function estado(): void
    {
        $v = $this->ventana(); $cerrar = $v['estado'] === 'abierta';
        if (DB::val("SELECT 1 FROM corridas WHERE cuenta_id = ? AND tipo = 'par' AND estado IN ('en_cola','corriendo') AND json_extract(parametros, '$.ventana_id') = ?", [Cuenta::id(), (int) $v['id']])) $this->volver($v, 'Hay una corrida en curso en esta ventana.');
        $srv = Parches::servidores(Cuenta::id(), (int) $v['id']);
        $vivos = array_column(array_filter($srv, fn($s) => in_array('corriendo', [$s['des_estado'], $s['par_estado']], true) || $s['rei_estado'] === 'no_volvio'), 'host');
        if ($cerrar && $vivos) $this->volver($v, 'Todavía no se sabe cómo terminaron: ' . implode(', ', array_slice($vivos, 0, 10)) . '. Shikata los está revisando solo.');
        DB::update('parches_ventanas', (int) $v['id'], $cerrar ? ['pred_estado' => in_array($v['pred_estado'], ['pendiente', 'validando', 'descargando'], true) ? null : $v['pred_estado'], 'estado' => 'cerrada', 'cerrado_por' => Auth::usuario()['usuario'] ?? null, 'cerrado_en' => date('Y-m-d H:i:s')] : ['estado' => 'abierta', 'cerrado_por' => null, 'cerrado_en' => null]);
        Auth::evento('parches_ventana', "#{$v['id']} " . ($cerrar ? 'cerrada' : 'reabierta'));
        $n = (int) DB::val("SELECT COUNT(*) FROM parches_servidores WHERE ventana_id = ? AND snap_estado = 'ok'", [$v['id']]);
        $rep = '';
        if ($cerrar && array_filter($srv, fn($s) => $s['par_en'])) {
            try { Trabajos::lanzar(Cuenta::id(), 'par', ['ventana_id' => (int) $v['id'], 'accion' => 'reporte', 'servidores' => array_keys($srv), 'por' => Auth::usuario()['usuario'] ?? null]); $rep = ' Se está generando su reporte PDF.'; }
            catch (\RuntimeException $e) { $rep = ' El reporte PDF no se lanzó: ' . $e->getMessage(); }
        }
        flash(($cerrar ? 'Ventana cerrada.' : 'Ventana abierta de nuevo.') . $rep . ($cerrar && $n ? " Quedan $n snapshot(s) por borrar: desde aquí mismo se pueden borrar." : ''));
        $this->volver($v);
    }

    public function progreso(): void
    {
        Trabajos::limpiarHuerfanas();
        $c = DB::one("SELECT * FROM corridas WHERE id = ? AND cuenta_id = ? AND tipo = 'par'", [$this->id(), Cuenta::id()]);
        if (!$c) $this->json(['ok' => false]);
        $this->json(['ok' => true, 'estado' => $c['estado'], 'resumen' => error_humano($c['resumen']), 'p' => Progreso::leer($c), 'log' => (string) @file_get_contents(BASE_PATH . "/storage/corridas/{$c['id']}.log")]);
    }

    /** Detalle de un servidor en la ventana: validación, paquetes que cambiaron, comparación y final del log de yum/dnf */
    public function log(): void
    {
        $v = $this->ventana(); $s = Parches::servidores(Cuenta::id(), (int) $v['id'])[(int) $this->input('s')] ?? null;
        if (!$s) $this->volver($v, 'Ese servidor no está en la ventana.');
        $e = fn(string $m) => ParchesReporte::evidencia((int) $v['id'], (int) $s['servidor_id'], $m); $a = $e('antes'); $d = $e('despues');
        $dg = DB::one("SELECT * FROM parches_evidencias WHERE ventana_id = ? AND servidor_id = ? AND momento = 'diagnostico'", [$v['id'], $s['servidor_id']]);
        $this->render('parches/log', ['titulo' => $s['host'] . ' · ' . $v['nombre'], 'v' => $v, 's' => $s, 'ea' => $a, 'ed' => $d, 'cmp' => $a && $d ? ParchesReporte::comparar($a, $d) : [],
            'dg' => $dg ? (json_decode((string) @gzdecode((string) base64_decode($dg['datos'])), true) ?: []) : null, 'dgf' => $dg['fecha'] ?? null]);
    }

    public function reporte(): void
    {
        $v = $this->ventana();
        Parches::reporte(Cuenta::id(), $v)->descargar('shikata_parches_' . trim(preg_replace('/[^A-Za-z0-9]+/', '_', $v['folio'] ?: $v['nombre']), '_') . '_' . date('Ymd_Hi') . '.xlsx');
    }

    /** Descarga programada antes de la ventana (la lanza el programador) */
    public function programar(): void
    {
        $v = $this->ventana();
        if (!puede('operador')) $this->volver($v, 'No tienes permiso para esa acción.');
        if ($v['estado'] !== 'abierta') $this->volver($v, 'La ventana está cerrada.');
        if ($this->input('cancelar')) {
            DB::update('parches_ventanas', (int) $v['id'], ['pred_en' => null, 'pred_estado' => null, 'pred_nota' => null]);
            Auth::evento('parches_predescarga', "Ventana #{$v['id']}: cancelada"); flash('Descarga programada cancelada.'); $this->volver($v);
        }
        $t = strtotime((string) $this->input('cuando', ''));
        if (!$t || $t < time() - 60) $this->volver($v, 'Escoge una fecha y hora que no haya pasado.');
        if ($v['inicio'] && $t >= strtotime($v['inicio'])) $this->volver($v, 'La descarga debe ser antes de que empiece la ventana (' . fecha($v['inicio'], true) . ').');
        $srv = Parches::servidores(Cuenta::id(), (int) $v['id']); if (!$srv) $this->volver($v, 'La ventana no tiene servidores.');
        $prod = count(array_filter($srv, fn($s) => !empty($s['inv']['prod']))); $ok = $prod && $this->input('prod') ? 1 : 0;
        if ($ok && !Parches::folioValido($v['folio'])) $this->volver($v, 'Para descargar en producción la ventana necesita su CRQ o WO.');
        $cred = (int) $this->input('credencial_id');
        if ($cred && !DB::one("SELECT id FROM credenciales WHERE id = ? AND cuenta_id = ? AND activo = 1 AND become <> 'ninguno'", [$cred, Cuenta::id()])) $this->volver($v, 'Esa credencial no existe, está inactiva o no tiene sudo.');
        DB::update('parches_ventanas', (int) $v['id'], ['pred_en' => date('Y-m-d H:i:s', $t), 'pred_estado' => 'pendiente', 'pred_nota' => null, 'pred_prod' => $ok, 'pred_cred' => $cred ?: null, 'pred_por' => Auth::usuario()['usuario'] ?? null]);
        Auth::evento('parches_predescarga', "Ventana #{$v['id']}: " . date('Y-m-d H:i', $t) . ($ok ? " (incluye $prod de producción)" : ''));
        flash('Descarga programada para el ' . fecha(date('Y-m-d H:i:s', $t), true) . '.' . ($prod && !$ok ? " Los $prod de producción no se incluyen." : '')); $this->volver($v);
    }

    // ------------------------------------------------------------------ reportes

    private function unReporte(): array
    {
        $r = DB::one('SELECT * FROM parches_reportes WHERE id = ? AND cuenta_id = ?', [$this->id(), Cuenta::id()]);
        if (!$r) { flash('Ese reporte no existe en esta cuenta.', 'error'); $this->redirect('/parches/reportes'); }
        return $r;
    }

    public function reportes(): void
    {
        $q = (string) $this->input('q', ''); $w = 'cuenta_id = ?'; $p = [Cuenta::id()];
        if ($q !== '') { $w .= ' AND (folio LIKE ? OR cambio LIKE ? OR ventana LIKE ? OR por LIKE ? OR sha256 LIKE ?)'; array_push($p, ...array_fill(0, 5, "%$q%")); }
        $d = ParchesReporte::dir(); $mal = ParchesReporte::problema();
        $this->render('parches/reportes', ['titulo' => 'Reportes de parches', 'filas' => DB::all("SELECT * FROM parches_reportes WHERE $w ORDER BY id DESC LIMIT 500", $p), 'q' => $q, 'problema' => $mal, 'aj' => ParchesReporte::ajustes(Cuenta::id()),
            'disco' => is_dir($d) ? [(float) disk_total_space($d), (float) disk_free_space($d)] : null, 'bytes' => (int) DB::val('SELECT SUM(bytes) FROM parches_reportes WHERE cuenta_id = ?', [Cuenta::id()])]);
    }

    /** Ver o bajar el PDF. Antes de entregarlo se comprueba: uno alterado no sale como bueno. */
    public function pdf(): void
    {
        $r = $this->unReporte(); $x = ParchesReporte::revisar($r);
        if (!$x['ok']) { Auth::evento('parches_reporte_alterado', "{$r['folio']}: {$x['motivo']}"); flash("{$r['folio']}: {$x['motivo']}.", 'error'); $this->redirect('/parches/reportes'); }
        Auth::evento('parches_reporte_ver', $r['folio']);
        header('Content-Type: application/pdf'); header('Content-Disposition: ' . ($this->input('bajar') ? 'attachment' : 'inline') . '; filename="' . $r['archivo'] . '"');
        header('Content-Length: ' . strlen($x['pdf'])); header('X-Shikata-Firma: ' . $r['firma_id'] . ' sha256=' . $r['sha256']); echo $x['pdf']; exit;
    }

    /** Firma suelta, para comprobar el PDF sin entrar a Shikata */
    public function firmaPdf(): void
    {
        $r = $this->unReporte(); $f = DB::one('SELECT * FROM firmas WHERE id = ?', [$r['firma_id']]);
        if (!$f) { flash('No se encontró la firma de ese reporte.', 'error'); $this->redirect('/parches/reportes'); }
        header('Content-Type: application/json'); header('Content-Disposition: attachment; filename="' . $r['archivo'] . '.firma.json"');
        echo json_encode(Firmas::paquete($f), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit;
    }

    public function comprobar(): void
    {
        $r = $this->unReporte(); $x = ParchesReporte::revisar($r);
        flash("{$r['folio']}: {$x['motivo']}." . ($x['ok'] ? ' SHA-256 ' . $x['sha256'] : ''), $x['ok'] ? 'ok' : 'error');
        Auth::evento('parches_reporte_comprobar', "{$r['folio']}: {$x['motivo']}"); $this->redirect('/parches/reportes');
    }

    /** Formato del reporte de esta cuenta: empresa, cliente, color, pie y qué renglones no se imprimen */
    public function ajustes(): void
    {
        if (!puede('admin')) { flash('Esa acción solo la puede hacer un administrador.', 'error'); $this->redirect('/parches/reportes'); }
        $t = fn(string $k, int $n) => mb_substr(trim((string) $this->input($k, '')), 0, $n); $c = $t('color', 7);
        if ($t('empresa', 60) === '' || !preg_match('/^#[0-9A-Fa-f]{6}$/', $c)) { flash('Escribe la empresa y un color válido.', 'error'); $this->redirect('/parches/reportes'); }
        $d = ['empresa' => $t('empresa', 60), 'area' => $t('area', 80), 'cliente' => $t('cliente', 80), 'color' => $c, 'pie' => $t('pie', 120), 'ocultar' => array_slice(preg_split('/[\s,;]+/', $t('ocultar', 500), -1, PREG_SPLIT_NO_EMPTY), 0, 30)];
        DB::run('INSERT INTO parches_ajustes (cuenta_id, datos) VALUES (?, ?) ON CONFLICT (cuenta_id) DO UPDATE SET datos = excluded.datos', [Cuenta::id(), json_encode($d, JSON_UNESCAPED_UNICODE)]);
        Auth::evento('parches_ajustes', 'Formato del reporte de parches'); flash('Formato guardado. Aplica a los reportes nuevos; los emitidos no cambian.'); $this->redirect('/parches/reportes');
    }

    /** Registro histórico de todas las ventanas */
    public function registro(): void
    {
        $q = (string) $this->input('q', ''); $ac = (string) $this->input('accion', ''); $w = 'cuenta_id = ?'; $p = [Cuenta::id()];
        if (isset(Parches::ACCIONES[$ac])) { $w .= ' AND accion = ?'; $p[] = $ac; }
        if ($q !== '') { $w .= ' AND (host LIKE ? OR folio LIKE ? OR ventana LIKE ? OR por LIKE ? OR cambios LIKE ?)'; array_push($p, ...array_fill(0, 5, "%$q%")); }
        $f = DB::all("SELECT * FROM parches_registro WHERE $w ORDER BY id DESC LIMIT 3000", $p);
        if ($this->input('exportar')) $this->csv('shikata_parches_registro_' . date('Ymd_His') . '.csv', ['Fecha', 'Ventana', 'CRQ / WO', 'Servidor', 'Acción', 'Estado', 'Resumen', 'Paquetes', 'Quién', 'Corrida'],
            array_map(fn($r) => [$r['fecha'], $r['ventana'], $r['folio'], $r['host'], Parches::ACCIONES[$r['accion']][0] ?? $r['accion'], $r['estado'], $r['resumen'], count(json_decode((string) $r['cambios'], true) ?: []) ?: '', $r['por'], $r['corrida_id']], $f));
        $this->render('parches/registro', ['titulo' => 'Registro de parches', 'filas' => $f, 'q' => $q, 'ac' => $ac]);
    }
}
