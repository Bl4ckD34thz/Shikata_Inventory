<?php
namespace App\Controllers;

use App\Core\{Auth, Controller, Cuenta, Database as DB, Secreto};
use App\Services\{Accesos, Alertas, Avance, AvisoDuenos, Csd, CuentasCambio, Progreso, Sistema, Trabajos, WinModulo};

/** Accesos: cuentas privilegiadas, vigencias y lineamientos de sudo (SFIT). Escaneo de solo lectura. */
class AccesosController extends Controller
{
    private function dias(): int { return max(1, min(3650, (int) ($this->input('dias') ?: Accesos::DIAS_AVISO))); }

    public function index(): void
    {
        $id = Cuenta::id();
        $srv = Csd::medibles($id);
        foreach ($srv as &$s) { $s['sk'] = Csd::sitioClave($s); $s['sitio_n'] = Csd::sitioNombre($s['sk'], $s); } unset($s);
        $ult = Accesos::ultimos($id);
        // Linux y Windows por separado: solo el sistema escogido (lista y números)
        // ?sin=1 (desde el aviso de Autorizadas): solo los Linux que se pueden revisar y no tienen escaneo de cuentas
        $sin = !empty($_GET['sin']) ? array_flip(Accesos::sinEscaneo($id)) : null;
        $srv = array_values(array_filter($srv, fn($s) => $sin !== null ? isset($sin[(int) $s['id']]) : (!$s['motivo'] || isset($ult[$s['id']]))));
        $sisN = Sistema::conteo($srv, $id);
        $srv = Sistema::filtrar($srv, $id);
        $ult = Sistema::filtrarLlaves($ult, $id);
        $ordSfit = ['no_cumple' => 0, 'warnings' => 1, 'error' => 2, 'no_corrido' => 3, 'cumple' => 4];
        $peso = fn($s) => ($u = $ult[$s['id']] ?? null) && $u['estado'] === 'ok' ? [0, -$u['criticos'], -$u['altos'], $ordSfit[$u['sfit_estado'] ?: 'no_corrido'] ?? 9, -$u['vencidas']] : [$u ? 1 : 2, 0, 0, 0, 0];
        usort($srv, fn($a, $b) => [...$peso($a), strtolower($a['hostname'])] <=> [...$peso($b), strtolower($b['hostname'])]);
        $ok = array_filter($ult, fn($e) => $e['estado'] === 'ok');
        $rows = array_values(Sistema::filtrar(Accesos::cuentasFlota($id), $id, null, 'servidor_id'));
        $vig = array_count_values(array_column($rows, 'vig'));
        $kpi = ['escaneados' => count($ok), 'root' => count(array_filter($rows, fn($x) => Accesos::esPrivilegiada($x) && in_array($x['nivel'], ['TOTAL', 'UID0'], true))),
            'autorizadas' => count(array_filter($rows, [Accesos::class, 'esAutorizada'])),
            'escalan' => count(array_filter($rows, fn($x) => Accesos::esPrivilegiada($x) && $x['nivel'] === 'PARCIAL_REVISAR')), 'criticos' => array_sum(array_column($ok, 'criticos')), 'altos' => array_sum(array_column($ok, 'altos')),
            'vencidas' => ($vig['cuenta_vencida'] ?? 0) + ($vig['pass_vencida'] ?? 0), 'por_vencer' => ($vig['por_vencer'] ?? 0) + ($vig['debe_cambiar'] ?? 0),
            'sfit' => array_count_values(array_map(fn($e) => $e['sfit_estado'] ?: 'no_corrido', Sistema::actual() === 'todos' ? Sistema::filtrarLlaves($ok, $id, 'linux') : $ok)),   // SFIT es de sudo: solo Linux
            'sa' => array_count_values(array_map(fn($e) => $e['sa_estado'] ?: 'no_corrido', $ok))];
        $creds = DB::all('SELECT id, nombre, usuario, auth, become FROM credenciales WHERE cuenta_id = ? AND activo = 1 ORDER BY prioridad, nombre', [$id]);
        $this->render('accesos/index', ['avance' => Avance::accesos($id, Sistema::actual()), 'titulo' => 'Cuentas y sudo', 'srv' => $srv, 'sisN' => $sisN,
            'ult' => $ult, 'creds' => $creds, 'kpi' => $kpi, 'sin' => $sin !== null,
            'enCurso' => DB::one("SELECT id FROM corridas WHERE cuenta_id = ? AND tipo = 'acc' AND estado IN ('en_cola','corriendo') ORDER BY id DESC", [$id]),
            'corridas' => DB::all("SELECT c.*, u.usuario FROM corridas c LEFT JOIN app_usuarios u ON u.id = c.usuario_id WHERE c.cuenta_id = ? AND c.tipo = 'acc' ORDER BY c.id DESC LIMIT 8", [$id])]);
    }

    public function lanzar(): void
    {
        $cuenta = Cuenta::id();
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['servidores'] ?? [])))));
        $prod = (bool) $this->input('prod');
        $cred = (int) $this->input('credencial_id');
        $volver = fn($m) => [flash($m, 'error'), $this->redirect('/accesos')];
        if (!$ids) $volver('Marca al menos un servidor.');
        if ($cred && !DB::one('SELECT id FROM credenciales WHERE id = ? AND cuenta_id = ? AND activo = 1', [$cred, $cuenta])) $volver('Esa credencial no existe o está inactiva.');
        $med = array_column(Csd::medibles($cuenta), null, 'id');
        $hayProd = array_filter($ids, fn($i) => !empty($med[$i]['prod']));
        if ($hayProd && !$prod) $volver(count($hayProd) . ' servidor(es) de producción: confirma que tienes autorización (aunque sea solo lectura) o quítalos.');
        try { $c = Trabajos::lanzar($cuenta, 'acc', ['servidores' => $ids, 'prod' => $prod ? 1 : 0, 'credencial_id' => $cred ?: null, 'sfit' => $this->input('sfit') ? 1 : 0, 'auditor' => $this->input('auditor') ? 1 : 0]); }
        catch (\RuntimeException $e) { $volver($e->getMessage()); }
        if ($hayProd) Auth::evento('acc_produccion', 'Auditoría de accesos (solo lectura) en ' . count($hayProd) . " servidor(es) de producción, corrida #$c");
        $this->redirect('/accesos/corrida', ['id' => $c]);
    }

    public function corrida(): void
    {
        $c = DB::one("SELECT c.*, u.usuario FROM corridas c LEFT JOIN app_usuarios u ON u.id = c.usuario_id WHERE c.id = ? AND c.cuenta_id = ? AND c.tipo = 'acc'", [$this->id(), Cuenta::id()]);
        if (!$c) { flash('Esa corrida no existe en esta cuenta.', 'error'); $this->redirect('/accesos'); }
        $par = json_decode((string) $c['parametros'], true) ?: [];
        $cred = !empty($par['credencial_id']) ? DB::one('SELECT nombre, usuario FROM credenciales WHERE id = ?', [(int) $par['credencial_id']]) : null;
        $this->render('accesos/corrida', ['titulo' => "Auditoría de accesos #{$c['id']}", 'c' => $c, 'par' => $par, 'cred' => $cred,
            'esc' => DB::all('SELECT id, servidor_id, host, estado, error, cuentas, root_total, criticos, altos, revisar, vencidas, por_vencer, sa_estado, sa_error, sa_warning, sa_detalle, sfit_estado, sfit_error, sfit_warning, sfit_detalle
                              FROM acc_escaneos WHERE corrida_id = ? ORDER BY criticos DESC, altos DESC, host', [$c['id']])]);
    }

    public function progreso(): void
    {
        Trabajos::limpiarHuerfanas();
        $c = DB::one("SELECT * FROM corridas WHERE id = ? AND cuenta_id = ? AND tipo = 'acc'", [$this->id(), Cuenta::id()]);
        if (!$c) $this->json(['ok' => false]);
        $this->json(['ok' => true, 'estado' => $c['estado'], 'resumen' => error_humano($c['resumen']), 'p' => Progreso::leer($c),
            'log' => (string) @file_get_contents(BASE_PATH . "/storage/corridas/{$c['id']}.log")]);
    }

    /** Un servidor: cuentas, SFIT, plantillas. ?e= otro escaneo */
    public function servidor(): void
    {
        $cuenta = Cuenta::id(); $sid = $this->id();
        $s = DB::one('SELECT * FROM servidores WHERE id = ? AND cuenta_id = ?', [$sid, $cuenta]);
        if (!$s) { flash('Ese servidor no existe en esta cuenta.', 'error'); $this->redirect('/accesos'); }
        $hist = DB::all('SELECT id, fecha, estado, cuentas, root_total, criticos, altos, vencidas, por_vencer, sfit_estado, sa_estado FROM acc_escaneos WHERE cuenta_id = ? AND servidor_id = ? ORDER BY id DESC LIMIT 20', [$cuenta, $sid]);
        $eid = (int) $this->input('e') ?: (int) ($hist[0]['id'] ?? 0);
        $e = DB::one('SELECT * FROM acc_escaneos WHERE id = ? AND cuenta_id = ? AND servidor_id = ?', [$eid, $cuenta, $sid]);
        $dias = $this->dias();
        $this->render('accesos/servidor', ['titulo' => 'Accesos · ' . $s['hostname'], 's' => $s, 'e' => $e, 'hist' => $hist, 'dias' => $dias,
            'cuentas' => $e ? Accesos::cuentasFlota($cuenta, $dias, null, (int) $e['id']) : [],
            'sfit' => $e ? DB::all("SELECT * FROM acc_sfit WHERE escaneo_id = ? ORDER BY CASE severidad WHEN 'ERROR' THEN 0 WHEN 'WARNING' THEN 1 WHEN 'ATTENTION' THEN 2 ELSE 3 END, archivo, linea + 0", [$e['id']]) : []]);
    }

    /** Flota: cuentas privilegiadas (o todas con ?todas=1) */
    public function cuentas(): void
    {
        $id = Cuenta::id(); $todas = (bool) $this->input('todas');
        $rows = array_values(Sistema::filtrar(Accesos::cuentasFlota($id), $id, null, 'servidor_id'));
        $nAut = count(array_filter($rows, [Accesos::class, 'esAutorizada']));
        if (!$todas) $rows = array_values(array_filter($rows, [Accesos::class, 'esPrivilegiada']));
        $this->render('accesos/cuentas', ['nAut' => $nAut, 'titulo' => 'Cuentas privilegiadas', 'rows' => $rows, 'todas' => $todas, 'map' => Accesos::mapaServidores($id), 'escaneados' => count(array_filter(Sistema::filtrarLlaves(Accesos::ultimos($id), $id), fn($e) => $e['estado'] === 'ok'))]);
    }

    /** Flota: vencidas y por vencer en los próximos ?dias= */
    public function vigencias(): void
    {
        $id = Cuenta::id(); $dias = $this->dias();
        $rows = array_values(array_filter(Sistema::filtrar(Accesos::cuentasFlota($id, $dias), $id, null, 'servidor_id'), fn($x) => in_array($x['vig'], ['cuenta_vencida', 'pass_vencida', 'debe_cambiar', 'por_vencer'], true) && $x['origen'] !== 'NO_EXISTE'));
        usort($rows, fn($a, $b) => [min($a['dias_pass'] ?? PHP_INT_MAX, $a['dias_cuenta'] ?? PHP_INT_MAX), strtolower($a['host'])] <=> [min($b['dias_pass'] ?? PHP_INT_MAX, $b['dias_cuenta'] ?? PHP_INT_MAX), strtolower($b['host'])]);
        $this->render('accesos/vigencias', ['titulo' => 'Vigencia de cuentas', 'rows' => $rows, 'dias' => $dias, 'map' => Accesos::mapaServidores($id)]);
    }

    /** Flota: veredicto SFIT por servidor y hallazgos más comunes */
    public function sfit(): void
    {
        $id = Cuenta::id();
        $ult = array_filter(Sistema::filtrarLlaves(Accesos::ultimos($id), $id, 'linux'), fn($e) => $e['estado'] === 'ok');   // SFIT es de sudo: solo Linux
        $ids = implode(',', array_map('intval', array_column($ult, 'id')) ?: [0]);
        $codigos = DB::all("SELECT codigo, severidad, MIN(mensaje) mensaje, COUNT(*) n, COUNT(DISTINCT escaneo_id) servidores FROM acc_sfit WHERE escaneo_id IN ($ids)
            GROUP BY codigo, severidad ORDER BY CASE severidad WHEN 'ERROR' THEN 0 WHEN 'WARNING' THEN 1 WHEN 'ATTENTION' THEN 2 ELSE 3 END, servidores DESC");
        $this->render('accesos/sfit', ['avance' => Avance::accesos($id, 'linux'), 'titulo' => 'Lineamientos de sudo (SFIT)', 'ult' => $ult, 'codigos' => $codigos, 'map' => Accesos::mapaServidores($id)]);
    }

    /** Cuentas con permiso para tener root: salen de la lista general y viven aquí */
    public function autorizadas(): void
    {
        $id = Cuenta::id(); CuentasCambio::limpiarSecretos($id); $todas = Accesos::cuentasFlota($id); $exc = Accesos::excepciones($id); $en = [];
        $rows = array_values(array_filter(Sistema::filtrar($todas, $id, null, 'servidor_id'), [Accesos::class, 'esAutorizada']));
        foreach (array_filter($todas, [Accesos::class, 'esAutorizada']) as $x) if ($z = Accesos::excepcionDe($exc, $x, (int) $x['servidor_id'])) $en[$z['id']] = ($en[$z['id']] ?? 0) + 1;
        foreach ($rows as &$x) $x['exc'] = Accesos::excepcionDe($exc, $x, (int) $x['servidor_id']); unset($x);
        $this->render('accesos/autorizadas', ['titulo' => 'Cuentas autorizadas', 'rows' => $rows, 'en' => $en, 'map' => Accesos::mapaServidores($id),
            'permisos' => DB::all('SELECT x.*, s.hostname FROM acc_excepciones x LEFT JOIN servidores s ON s.id = x.servidor_id WHERE x.cuenta_id = ? ORDER BY x.vence IS NULL, x.vence, x.usuario, s.hostname', [$id]),
            'usuarios' => array_values(array_unique(array_column(array_filter($todas, [Accesos::class, 'esPrivilegiada']), 'usuario'))),
            'aviso' => AvisoDuenos::cfg($id),
            'proximos' => AvisoDuenos::agrupar(AvisoDuenos::pendientes($id)),
            'avisos' => DB::all('SELECT * FROM acc_avisos WHERE cuenta_id = ? ORDER BY id DESC LIMIT 30', [$id]),
            'win' => array_flip(array_map(fn($s) => (int) $s['id'], array_filter(Csd::medibles($id), [WinModulo::class, 'es']))),
            'cambiosUlt' => CuentasCambio::ultimos($id),
            'dondeCta' => CuentasCambio::donde($id, $todas),
            'sinEscaneo' => count(Accesos::sinEscaneo($id, $todas)),
            'creds' => DB::all("SELECT id, nombre, usuario FROM credenciales WHERE cuenta_id = ? AND activo = 1 AND become <> 'ninguno' AND COALESCE(sistema, 'linux') = 'linux' ORDER BY prioridad, nombre", [$id]),
            'cambios' => DB::all("SELECT c.*, u.usuario FROM corridas c LEFT JOIN app_usuarios u ON u.id = c.usuario_id WHERE c.cuenta_id = ? AND c.tipo = 'cta' ORDER BY c.id DESC LIMIT 8", [$id])]);
    }

    /**
     * Extender vigencia o contraseña nueva en cuentas de «Dónde están hoy» (solo administrador). Simular por omisión;
     * aplicar pide simulación vigente, canario, APLICAR y, en producción, autorización y CRQ.
     */
    public function lanzarCambio(): void
    {
        $cuenta = Cuenta::id(); $volver = function (string $m): never { flash($m, 'error'); $this->redirect('/accesos/autorizadas'); exit; };
        $accion = (string) $this->input('accion');
        if (!isset(CuentasCambio::ACCIONES[$accion])) $volver('Escoge qué hacer.');
        $obj = CuentasCambio::objetivos($cuenta, isset($_POST['pares']) ? (array) $_POST['pares'] : explode(',', (string) ($_POST['pares_txt'] ?? '')));
        if (!$obj) $volver('Marca al menos una cuenta (root y las cuentas con UID 0 no se cambian aquí).');
        $aplicar = $this->input('modo') === 'aplicar';
        $prod = (bool) $this->input('prod'); $crq = trim((string) $this->input('crq')); $cred = (int) $this->input('credencial_id');
        if ($cred && !DB::one("SELECT id FROM credenciales WHERE id = ? AND cuenta_id = ? AND activo = 1 AND become <> 'ninguno'", [$cred, $cuenta])) $volver('Esa credencial no existe, está inactiva o no tiene sudo.');
        $med = array_column(Csd::medibles($cuenta), null, 'id');
        foreach (array_keys($obj) as $sid) if (isset($med[$sid]) && WinModulo::es($med[$sid])) $volver(($med[$sid]['hostname'] ?? "#$sid") . ' es Windows: por ahora esto es solo para Linux. Quítalo de la selección.');
        $hayProd = array_filter(array_keys($obj), fn($i) => !empty($med[$i]['prod']));
        if ($hayProd && !$prod) $volver(count($hayProd) . ' servidor(es) de producción: confirma que tienes autorización o quítalos.');
        // CRQ / WO opcional (decisión del usuario, 18-dic): si se escribe, queda en la corrida, en cada cambio y en la bitácora
        if (mb_strlen($crq) > 40 || ($crq !== '' && !preg_match('/^[\w.\/ -]+$/u', $crq))) $volver('El CRQ / WO solo lleva letras, números, guiones o diagonales (máximo 40).');
        $par = ['accion' => $accion, 'modo' => $aplicar ? 'aplicar' : 'simular', 'objetivos' => $obj, 'prod' => $prod ? 1 : 0, 'credencial_id' => $cred ?: null,
            'crq' => $crq ?: null, 'bloque' => max(1, min(CuentasCambio::BLOQUE_MAX, (int) $this->input('bloque', 5)))];
        if ($accion === 'vigencia') {
            $dias = (int) $this->input('dias');
            if ($dias < 1 || $dias > CuentasCambio::DIAS_MAX) $volver('Los días deben ir de 1 a ' . CuentasCambio::DIAS_MAX . '.');
            $par += ['dias' => $dias, 'fecha' => date('Y-m-d', strtotime("+$dias days")), 'cuenta' => $this->input('cuenta') ? 1 : 0, 'pass' => $this->input('pass') ? 1 : 0, 'poner' => $this->input('poner') ? 1 : 0, 'homologar' => $this->input('homologar') ? 1 : 0];
            if (!$par['cuenta'] && !$par['pass']) $volver('Marca qué se extiende: la cuenta, la contraseña o las dos.');
        } else {
            $par += ['forzar' => $this->input('forzar') ? 1 : 0, 'desbloquear' => $this->input('desbloquear') ? 1 : 0, 'bloqueadas' => $this->input('bloqueadas') ? 1 : 0];
            if ($aplicar) {
                $pw = (string) ($_POST['password'] ?? '');
                if ($pw !== (string) ($_POST['password2'] ?? '')) $volver('Las dos contraseñas no coinciden.');
                if ($m = CuentasCambio::validarPass($pw, array_merge(...array_values($obj)))) $volver($m);
                $par['hash_c'] = Secreto::cifrar(CuentasCambio::hash($pw)); $pw = '';
            }
        }
        if ($aplicar && ($no = CuentasCambio::candados($cuenta, $accion, $obj, $par))) $volver('No se aplica todavía: ' . implode(' · ', array_slice($no, 0, 6)) . (count($no) > 6 ? ' …' : ''));
        if ($aplicar && !in_array(strtoupper(trim((string) $this->input('confirmar'))), ['APLICAR', 'APPLY'], true)) $volver('Para aplicar escribe APLICAR en la confirmación.');
        try { $c = Trabajos::lanzar($cuenta, 'cta', $par); }
        catch (\RuntimeException $e) { $volver($e->getMessage()); }
        if ($hayProd) Auth::evento('cta_produccion', ($aplicar ? 'APLICAR' : 'simular') . ' «' . CuentasCambio::ACCIONES[$accion] . '» en ' . count($hayProd) . " servidor(es) de producción, corrida #$c" . ($crq ? " CRQ $crq" : ''));
        $this->redirect('/accesos/cambio', ['id' => $c]);
    }

    public function cambio(): void
    {
        $c = DB::one("SELECT c.*, u.usuario FROM corridas c LEFT JOIN app_usuarios u ON u.id = c.usuario_id WHERE c.id = ? AND c.cuenta_id = ? AND c.tipo = 'cta'", [$this->id(), Cuenta::id()]);
        if (!$c) { flash('Esa corrida no existe en esta cuenta.', 'error'); $this->redirect('/accesos/autorizadas'); }
        $par = json_decode((string) $c['parametros'], true) ?: []; unset($par['hash_c']);
        $this->render('accesos/cambio', ['titulo' => (($par['modo'] ?? '') === 'aplicar' ? 'Aplicar' : 'Simular') . ' · ' . (CuentasCambio::ACCIONES[$par['accion'] ?? ''] ?? 'Cambio de cuentas') . " #{$c['id']}",
            'c' => $c, 'par' => $par, 'filas' => DB::all('SELECT * FROM acc_cambios WHERE corrida_id = ? ORDER BY estado = \'ok\', host, usuario', [$c['id']])]);
    }

    public function cambioProgreso(): void
    {
        Trabajos::limpiarHuerfanas();
        $c = DB::one("SELECT * FROM corridas WHERE id = ? AND cuenta_id = ? AND tipo = 'cta'", [$this->id(), Cuenta::id()]);
        if (!$c) $this->json(['ok' => false]);
        $this->json(['ok' => true, 'estado' => $c['estado'], 'resumen' => error_humano($c['resumen']), 'p' => Progreso::leer($c),
            'log' => (string) @file_get_contents(BASE_PATH . "/storage/corridas/{$c['id']}.log")]);
    }

    /** Aviso a dueños: servidor SMTP propio, umbrales, hora y copia. Solo administrador. */
    public function guardarAviso(): void
    {
        $id = Cuenta::id(); $mal = function (string $m): never { flash($m, 'error'); $this->redirect('/accesos/autorizadas'); exit; };
        $antes = AvisoDuenos::cfg($id);
        $smtp = ['smtp_host' => trim((string) $this->input('smtp_host')), 'smtp_puerto' => (int) $this->input('smtp_puerto') ?: 587,
                 'smtp_tls' => in_array($t = (string) $this->input('smtp_tls'), ['starttls', 'ssl', 'ninguno'], true) ? $t : 'starttls',
                 'smtp_usuario' => trim((string) $this->input('smtp_usuario')) ?: null, 'remitente' => trim((string) $this->input('remitente')),
                 'smtp_sin_verificar' => (int) (bool) $this->input('smtp_sin_verificar')];
        if ($smtp['smtp_host'] !== '' && !preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $smtp['smtp_host'])) $mal('El servidor SMTP no es válido.');
        if ($smtp['smtp_puerto'] < 1 || $smtp['smtp_puerto'] > 65535) $mal('El puerto SMTP no es válido.');
        if ($smtp['remitente'] !== '' && !filter_var($smtp['remitente'], FILTER_VALIDATE_EMAIL)) $mal('El remitente no es un correo válido.');
        $hay = $smtp['smtp_host'] !== '' && $smtp['remitente'] !== '';
        $activo = (int) (bool) $this->input('activo');
        if ($activo && !$hay) $mal('Para activar los avisos llena el servidor SMTP y el remitente.');
        $copia = (string) $this->input('copia'); $cc = AvisoDuenos::correos($copia);
        if (count($cc) !== count(preg_split('/[\s,;]+/', $copia, -1, PREG_SPLIT_NO_EMPTY))) $mal('Hay un correo inválido en «Con copia a».');
        $dias = implode(', ', AvisoDuenos::umbrales((string) $this->input('dias'))); $hora = max(0, min(23, (int) $this->input('hora')));
        $d = ['activo' => $activo, 'smtp' => $hay ? json_encode($smtp) : null, 'dias' => $dias, 'hora' => $hora, 'copia' => $cc ? implode(', ', $cc) : null,
              'cambiado_por' => Auth::usuario()['usuario'] ?? null, 'cambiado_en' => date('Y-m-d H:i:s')];
        $pass = (string) ($_POST['secreto'] ?? '');   // vacía = se conserva; «quitar» la borra
        if ($this->input('quitar_secreto')) $d['secreto'] = null; elseif ($pass !== '') $d['secreto'] = Secreto::cifrar($pass);
        if ($smtp['smtp_usuario'] && !($d['secreto'] ?? $antes['secreto'])) $mal('Con usuario SMTP hace falta la contraseña.');
        if (DB::val('SELECT 1 FROM acc_aviso_cfg WHERE cuenta_id = ?', [$id])) DB::run('UPDATE acc_aviso_cfg SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($d))) . ' WHERE cuenta_id = ?', [...array_values($d), $id]);
        else DB::insert('acc_aviso_cfg', $d + ['cuenta_id' => $id]);
        Auth::evento('acc_aviso', ($activo ? 'Activó' : 'Dejó apagados') . ' los avisos a dueños · SMTP ' . ($hay ? "{$smtp['smtp_host']}:{$smtp['smtp_puerto']} ({$smtp['smtp_tls']}) de {$smtp['remitente']}" : 'sin configurar')
            . ($pass !== '' ? ' · cambió la contraseña SMTP' : '') . " · días $dias · {$hora}:00" . ($cc ? ' · copia ' . implode(', ', $cc) : ''));
        flash($activo ? "Avisos activos: se revisa una vez al día a partir de las {$hora}:00. Usa «Mandar prueba» para confirmar el SMTP." : 'Ajustes guardados. Los avisos están apagados.', 'success');
        $this->redirect('/accesos/autorizadas');
    }

    /** Manda ya los avisos pendientes (sin esperar a la revisión del día) */
    public function enviarAviso(): void
    {
        try {
            [$ok, $mal, $n] = AvisoDuenos::enviar(Cuenta::id());
            Auth::evento('acc_aviso', "Mandó los avisos a dueños a mano: $ok correo(s)" . ($mal ? ", $mal con error" : ''));
            flash(!$n ? 'No hay avisos pendientes: ninguna cuenta con dueño está por vencer.' : "$ok correo(s) enviado(s)" . ($mal ? ", $mal con error (ver Últimos avisos)" : '') . " · $n aviso(s).", $mal ? 'error' : 'success');
        } catch (\Throwable $e) { flash('No se pudo: ' . $e->getMessage(), 'error'); }
        $this->redirect('/accesos/autorizadas');
    }

    /** Correo de ejemplo a una dirección, con el SMTP de los avisos */
    public function probarAviso(): void
    {
        $id = Cuenta::id(); $a = trim((string) $this->input('para')); $cfg = AvisoDuenos::cfg($id);
        $canal = AvisoDuenos::canal($cfg);
        if (!$canal) { flash('Primero guarda el servidor SMTP y el remitente.', 'error'); $this->redirect('/accesos/autorizadas'); }
        if (!filter_var($a, FILTER_VALIDATE_EMAIL)) { flash('Escribe un correo válido para la prueba.', 'error'); $this->redirect('/accesos/autorizadas'); }
        [$asunto, $cuerpo] = AvisoDuenos::mensaje($id, 'Dueño de ejemplo', [['usuario' => 'svc_ejemplo', 'tipo' => 'pass', 'objetivo' => date('Y-m-d', strtotime('+7 days')), 'umbral' => '7', 'dias' => 7, 'hosts' => ['servidor-ejemplo']]]);
        try { Alertas::correo($canal, [$a], '[PRUEBA] ' . $asunto, $cuerpo); flash("Prueba enviada a $a. Revisa que haya llegado.", 'success'); }
        catch (\Throwable $e) { flash('No se pudo enviar: ' . $e->getMessage(), 'error'); }
        Auth::evento('acc_aviso', "Probó el aviso a dueños con $a");
        $this->redirect('/accesos/autorizadas');
    }

    /** Alta (marcando cuentas de la lista o escribiendo el nombre) o edición de un permiso. Solo administrador. */
    public function guardarAutorizada(): void
    {
        $id = Cuenta::id(); $eid = (int) $this->input('id');
        $vuelta = $this->input('de') === 'cuentas' ? '/accesos/cuentas' : '/accesos/autorizadas';
        $mal = function (string $m) use ($vuelta): never { flash($m, 'error'); $this->redirect($vuelta); exit; };
        $mot = mb_substr((string) $this->input('motivo'), 0, 500); $fol = mb_substr((string) $this->input('folio'), 0, 60) ?: null; $ven = (string) $this->input('vence') ?: null;
        $niv = $this->input('nivel') === 'PARCIAL' ? 'PARCIAL' : 'TOTAL';
        $dueno = mb_substr(trim((string) $this->input('dueno')), 0, 120) ?: null; $dc = (string) $this->input('dueno_correo'); $dcs = AvisoDuenos::correos($dc);
        if (count($dcs) !== count(preg_split('/[\s,;]+/', $dc, -1, PREG_SPLIT_NO_EMPTY))) $mal('Hay un correo inválido en el correo del dueño.');
        if ($mot === '') $mal('Escribe el motivo del permiso.');
        if ($ven !== null && (!($f = \DateTimeImmutable::createFromFormat('!Y-m-d', $ven)) || $f->format('Y-m-d') !== $ven || $ven < date('Y-m-d'))) $mal('La fecha de vencimiento no es válida o ya pasó.');
        $d = ['nivel' => $niv, 'motivo' => $mot, 'folio' => $fol, 'vence' => $ven, 'vencida' => 0, 'dueno' => $dueno, 'dueno_correo' => $dcs ? implode(', ', $dcs) : null];
        $por = Auth::usuario()['usuario'] ?? ''; $hasta = ($ven ? "hasta $ven" : 'sin vencimiento') . ($fol ? " · $fol" : '') . " · $mot" . ($dueno || $dcs ? ' · dueño ' . trim($dueno . ($dcs ? ' <' . implode(', ', $dcs) . '>' : '')) : '');
        if ($eid) {
            $x = DB::one('SELECT x.*, s.hostname FROM acc_excepciones x LEFT JOIN servidores s ON s.id = x.servidor_id WHERE x.id = ? AND x.cuenta_id = ?', [$eid, $id]);
            if (!$x) $mal('Ese permiso ya no existe.');
            DB::update('acc_excepciones', $eid, $d + ['creado_por' => $por, 'creado_en' => date('Y-m-d H:i:s')]);
            Auth::evento('acc_autorizada', "Editada: {$x['usuario']} en " . ($x['hostname'] ?? 'todos los servidores') . " · $niv · $hasta · antes: {$x['nivel']}, " . ($x['vence'] ?: 'sin vencimiento') . ', ' . ($x['folio'] ? "{$x['folio']}, " : '') . $x['motivo']);
            $n = 1;
        } else {
            $pares = [];   // «usuario|servidor» => [usuario, servidor o null]
            $todos = $this->input('alcance') === 'todos';
            $sel = array_slice(array_unique(array_filter(array_map('intval', explode(',', (string) $this->input('cuentas'))))), 0, 20000);
            foreach (array_chunk($sel, 500) as $t)   // solo cuentas de esta cuenta de Shikata
                foreach (DB::all('SELECT c.usuario, e.servidor_id FROM acc_cuentas c JOIN acc_escaneos e ON e.id = c.escaneo_id WHERE e.cuenta_id = ? AND c.id IN (' . implode(',', $t) . ')', [$id]) as $c)
                    $pares[$c['usuario'] . '|' . ($todos ? 0 : $c['servidor_id'])] = [$c['usuario'], $todos ? null : (int) $c['servidor_id']];
            if (!$sel && ($u = mb_substr((string) $this->input('usuario'), 0, 200)) !== '') {
                if ($todos) $pares["$u|0"] = [$u, null];
                else {
                    $no = [];
                    foreach (array_unique(preg_split('/[\s,;]+/', (string) $this->input('servidores'), -1, PREG_SPLIT_NO_EMPTY)) as $h) {
                        $s = DB::one('SELECT id FROM servidores WHERE cuenta_id = ? AND (hostname = ? COLLATE NOCASE OR ip_acceso = ?) ORDER BY id DESC', [$id, $h, $h]);
                        if ($s) $pares["$u|{$s['id']}"] = [$u, (int) $s['id']]; else $no[] = $h;
                    }
                    if ($no) $mal('No están en el inventario: ' . implode(', ', array_slice($no, 0, 10)) . '. No se guardó nada.');
                }
            }
            unset($pares['root|0']); $pares = array_filter($pares, fn($p) => $p[0] !== 'root');   // root no necesita permiso
            if (!$pares) $mal('Marca al menos una cuenta, o escribe la cuenta y sus servidores.');
            DB::transaccion(function () use ($pares, $id, $d, $por) {
                foreach ($pares as [$u, $s]) {
                    DB::run('DELETE FROM acc_excepciones WHERE cuenta_id = ? AND usuario = ? AND IFNULL(servidor_id, 0) = CAST(? AS INTEGER)', [$id, $u, (int) $s]);
                    DB::insert('acc_excepciones', $d + ['cuenta_id' => $id, 'usuario' => $u, 'servidor_id' => $s, 'creado_por' => $por]);
                }
            });
            $n = count($pares); $us = array_unique(array_column($pares, 0)); $hs = count(array_unique(array_column($pares, 1)));
            Auth::evento('acc_autorizada', implode(', ', array_slice($us, 0, 20)) . (count($us) > 20 ? ' … (' . count($us) . ' cuentas)' : '') . ' en ' . ($todos ? 'todos los servidores' : "$hs servidor(es)") . " · $niv · $hasta");
        }
        Accesos::reclasificar($id);
        flash("Permiso guardado ($n). Esas cuentas pasan a la pestaña Autorizadas.", 'success');
        $this->redirect($vuelta);
    }

    public function borrarAutorizada(): void
    {
        $id = Cuenta::id(); $x = DB::one('SELECT x.*, s.hostname FROM acc_excepciones x LEFT JOIN servidores s ON s.id = x.servidor_id WHERE x.id = ? AND x.cuenta_id = ?', [$this->id(), $id]);
        if ($x) {
            DB::run('DELETE FROM acc_excepciones WHERE id = ?', [$x['id']]);
            Auth::evento('acc_autorizada', "Quitada: {$x['usuario']} en " . ($x['hostname'] ?? 'todos los servidores') . " · {$x['motivo']}");
            Accesos::reclasificar($id); flash("Se quitó el permiso de {$x['usuario']}. Vuelve a salir en la lista general.", 'success');
        }
        $this->redirect('/accesos/autorizadas');
    }

    /** Roles esperados: qué nivel de acceso a root debería tener cada cuenta */
    public function roles(): void
    {
        $id = Cuenta::id();
        $this->render('accesos/roles', ['titulo' => 'Roles esperados', 'roles' => DB::all("SELECT * FROM acc_roles WHERE cuenta_id = ? AND tipo IN ('cuenta','patron') ORDER BY tipo, orden, clave", [$id]),
            'uidMax' => Accesos::roles($id)['uid_sistema_max'],
            'sinDefinir' => array_values(array_unique(array_column(array_filter(Accesos::cuentasFlota($id), fn($x) => in_array($x['nivel_esperado'], ['SIN_DEFINIR', 'REVISAR'], true) && Accesos::esPrivilegiada($x)), 'usuario')))]);
    }

    public function guardarRol(): void
    {
        $id = Cuenta::id();
        $tipo = $this->input('tipo') === 'patron' ? 'patron' : 'cuenta';
        $clave = trim((string) $this->input('clave'));
        $nivel = (string) $this->input('nivel');
        if ($clave === '' || !isset(Accesos::NIVELES_ESPERADOS[$nivel])) { flash('Falta la cuenta o el nivel.', 'error'); $this->redirect('/accesos/roles'); }
        if ($tipo === 'patron' && @preg_match('~' . str_replace('~', '\~', $clave) . '~', '') === false) { flash('La expresión regular no es válida.', 'error'); $this->redirect('/accesos/roles'); }
        $d = ['rol' => trim((string) $this->input('rol')), 'nivel' => $nivel, 'plantilla' => trim((string) $this->input('plantilla')), 'actualizado_por' => Auth::usuario()['usuario'] ?? '', 'actualizado_en' => date('Y-m-d H:i:s')];
        if ($rid = (int) $this->input('id')) DB::run('UPDATE acc_roles SET clave = ?, tipo = ?, rol = ?, nivel = ?, plantilla = ?, actualizado_por = ?, actualizado_en = ? WHERE id = ? AND cuenta_id = ?',
            [$clave, $tipo, $d['rol'], $d['nivel'], $d['plantilla'], $d['actualizado_por'], $d['actualizado_en'], $rid, $id]);
        else DB::run('INSERT INTO acc_roles (cuenta_id, tipo, clave, rol, nivel, plantilla, orden, actualizado_por, actualizado_en) VALUES (?,?,?,?,?,?,?,?,?)
            ON CONFLICT (cuenta_id, tipo, clave) DO UPDATE SET rol = excluded.rol, nivel = excluded.nivel, plantilla = excluded.plantilla, actualizado_por = excluded.actualizado_por, actualizado_en = excluded.actualizado_en',
            [$id, $tipo, $clave, $d['rol'], $d['nivel'], $d['plantilla'], (int) DB::val('SELECT COALESCE(MAX(orden),0) + 1 FROM acc_roles WHERE cuenta_id = ?', [$id]), $d['actualizado_por'], $d['actualizado_en']]);
        Auth::evento('acc_rol', "$tipo $clave → $nivel");
        $n = Accesos::reclasificar($id);
        flash("Guardado. Se reclasificaron $n cuenta(s) de los últimos escaneos.", 'success');
        $this->redirect('/accesos/roles');
    }

    public function borrarRol(): void
    {
        $id = Cuenta::id();
        $r = DB::one('SELECT * FROM acc_roles WHERE id = ? AND cuenta_id = ?', [(int) $this->input('id'), $id]);
        if ($r) { DB::run('DELETE FROM acc_roles WHERE id = ?', [$r['id']]); Auth::evento('acc_rol', "borrado {$r['tipo']} {$r['clave']}"); Accesos::reclasificar($id); flash("Se quitó «{$r['clave']}».", 'success'); }
        $this->redirect('/accesos/roles');
    }

    /** Reporte en Excel o PDF: ?tipo=privilegiadas|vigencias|sfit|completo &f=xlsx|pdf &dias= &id=servidor */
    public function reporte(): void
    {
        $cuenta = Cuenta::id();
        $tipo = (string) $this->input('tipo'); if (!isset(Accesos::REPORTES[$tipo])) $tipo = 'completo';
        $f = $this->input('f') === 'pdf' ? 'pdf' : 'xlsx';
        $srv = (int) $this->input('id') ?: null;
        $nombreCta = (string) DB::val('SELECT nombre FROM cuentas WHERE id = ?', [$cuenta]);
        soltar_sesion();
        $rep = Accesos::reporte($tipo, $cuenta, $this->dias(), $srv, Sistema::actual());
        $slug = fn($t) => trim(preg_replace('/[^a-z0-9]+/', '_', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $t))), '_');
        $nombre = 'shikata_' . $slug($nombreCta) . '_accesos_' . $tipo . ($srv ? '_' . $slug((string) DB::val('SELECT hostname FROM servidores WHERE id = ? AND cuenta_id = ?', [$srv, $cuenta])) : '') . '_' . date('Ymd_Hi');
        Auth::evento('acc_reporte', "$tipo $f" . ($srv ? " servidor $srv" : ''));
        if ($f === 'xlsx') Accesos::xlsx($rep, $nombreCta)->descargar("$nombre.xlsx");
        try { $pdf = Accesos::pdf($rep, $nombreCta); }
        catch (\RuntimeException $e) { session_start(); flash($e->getMessage(), 'error'); $this->redirect('/accesos'); }
        \App\Services\Firmas::registrar($pdf, "$nombre.pdf");   // firma híbrida ML-DSA-65 + Ed25519
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $nombre . '.pdf"');
        header('Content-Length: ' . filesize($pdf));
        readfile($pdf); @unlink($pdf);
        exit;
    }
}
