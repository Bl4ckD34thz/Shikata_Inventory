<?php
namespace App\Core;

use App\Core\Database as DB;

/**
 * Permisos por módulo. Los roles incluidos (admin, operador, consulta) valen igual en todos los módulos; los roles propios
 * (tabla app_roles, Administración → Roles y permisos) dicen módulo por módulo si se oculta, se ve, se ejecuta o se cambia.
 *
 * Tres candados, todos en el servidor:
 *  1. Auth::proteger(): cada ruta pertenece a un módulo (RUTAS). Una ruta sin módulo se niega a los roles propios.
 *  2. Trabajos::lanzar(): ningún playbook arranca sin el nivel de su módulo, venga de la pantalla que venga.
 *  3. Las vistas solo pintan los botones que se pueden usar (puede() y puede_en()).
 */
class Permisos
{
    public const OCULTO = 0, VER = 1, EJECUTAR = 2, CAMBIAR = 3;

    /** nivel => [nombre, icono, qué permite] */
    public const NIVELES = [
        0 => ['Oculto', 'eye-slash', 'No sale en su menú y no puede abrir sus pantallas ni sus reportes.'],
        1 => ['Ver', 'eye', 'Consulta resultados y descarga reportes. No lanza nada.'],
        2 => ['Ejecutar', 'play-circle', 'Además lanza los playbooks que no modifican servidores y edita los datos del módulo en Shikata.'],
        3 => ['Cambiar servidores', 'exclamation-triangle', 'Además lanza los playbooks que sí modifican servidores.'],
    ];

    /** clave => [nombre, icono, grupo, qué se puede con «Ejecutar», qué se puede con «Cambiar servidores» (null = no tiene), nivel mínimo] */
    public const MODULOS = [
        'inventario'     => ['Inventario', 'server', 'Inventario', 'Editar fichas, grupos de aplicación y marcas; anotar CRQ en los cambios', null, 1],
        'nomenclatura'   => ['Nomenclatura de hostnames', 'input-cursor-text', 'Inventario', 'Reservar y registrar nombres', null, 0],
        'conexiones'     => ['Conexiones y credenciales', 'plug', 'Descubrimiento', 'Agregar vCenters, bastiones y usuarios SSH; iniciar sesión en Google Cloud', null, 0],
        'recoleccion'    => ['Barridos y recolección', 'arrow-repeat', 'Descubrimiento', 'Barrer VMware y GCP, recolectar el sistema operativo y escanear equipos por IP', null, 0],
        'descubrimiento' => ['Software descubierto', 'radar', 'Descubrimiento', 'Descubrir qué corre en cada servidor', null, 0],
        'software'       => ['Software instalado', 'box-seam', 'Descubrimiento', 'Escanear los paquetes instalados', null, 0],
        'dependencias'   => ['Dependencias de aplicaciones', 'diagram-2', 'Descubrimiento', 'Tomar fotos de las conexiones', null, 0],
        'salud'          => ['Healthcheck', 'heart-pulse', 'Salud', 'Revisar la salud de servidores y clusters', null, 0],
        'programaciones' => ['Programaciones', 'calendar-check', 'Automatización', 'Programar corridas, solo de los módulos que puede ejecutar', null, 0],
        'parches'        => ['Parches', 'shield-plus', 'Automatización', 'Armar ventanas, validar, descargar y verificar', 'Tomar y borrar snapshots, parchar y reiniciar', 0],
        'csd'            => ['Cumplimiento (CSD / CIS)', 'shield-check', 'Seguridad', 'Medir el cumplimiento y registrar exclusiones', null, 0],
        'cis'            => ['Aplicar CIS', 'tools', 'Seguridad', 'Armar perfiles y simular', 'Aplicar el endurecimiento en los servidores', 0],
        'cve'            => ['Vulnerabilidades y obsolescencia', 'bug', 'Seguridad', 'Escanear CVE', null, 0],
        'accesos'        => ['Cuentas y sudo', 'person-lock', 'Seguridad', 'Auditar cuentas, vencimientos, sudo y SFIT', 'Extender vigencias y poner contraseñas nuevas', 0],
        'postcuantico'   => ['Preparación postcuántica', 'shield-lock', 'Seguridad', 'Revisar SSH postcuántico', null, 0],
        'reportes'       => ['Centro de reportes', 'file-earmark-bar-graph', 'Reportes', 'Lo mismo que «Ver»: solo incluye los módulos que el rol puede ver', null, 0],
        'ambientes'      => ['Ambientes', 'layers', 'Administración', 'Etiquetar servidores (Producción, Desarrollo…) y poner reglas; no puede quitar la protección de producción ni tocar el catálogo', null, 0],
    ];
    /** Módulos de Administración que solo se abren con un rol propio: los roles incluidos Operador y Consulta no los tienen */
    private const SOLO_PROPIOS = ['ambientes'];

    /** Prefijo de ruta => módulo (gana el más largo). Lista = basta con uno. '*' = cualquiera con sesión. */
    private const RUTAS = [
        '/servidores' => 'inventario', '/mapa' => 'inventario', '/grupos' => 'inventario', '/vmware' => 'inventario', '/gcp' => 'inventario', '/cambios' => 'inventario',
        '/marcas' => ['inventario', 'recoleccion'], '/nomenclatura' => 'nomenclatura',
        '/conexiones' => 'conexiones', '/gcp/sesion/iniciar' => 'conexiones', '/gcp/sesion/codigo' => 'conexiones', '/gcp/sesion/cancelar' => 'conexiones',
        '/corridas' => 'recoleccion', '/equipos' => 'recoleccion', '/sin-acceso' => 'recoleccion',
        '/corridas/ver' => '*', '/corridas/cancelar' => '*', '/corridas/en-curso' => '*',   // cada corrida pide el nivel del módulo de su tipo (InventarioController)
        '/descubrimiento' => 'descubrimiento', '/software' => 'software', '/dependencias' => 'dependencias', '/salud' => 'salud',
        '/programaciones' => 'programaciones', '/parches' => 'parches', '/csd' => 'csd', '/cis' => 'cis', '/cve' => 'cve', '/obsolescencia' => 'cve',
        '/accesos' => 'accesos', '/postcuantico' => 'postcuantico', '/reportes' => 'reportes', '/reportes/descargar' => 'inventario',
        '/ayuda' => '*', '/perfil' => '*', '/avatar' => '*', '/alcance' => '*', '/verificar' => '*', '/notificaciones' => '*', '/logout' => '*', '/cuenta/cambiar' => '*',
    ];
    /** Rutas de /admin que también puede usar un rol propio con «Cambiar servidores» en el módulo. Todo lo demás de /admin es solo del administrador. */
    private const ADMIN_DELEGADAS = ['/admin/accesos/cambio/lanzar' => 'accesos'];

    /** Pantallas de /admin que se dan con Ver / Ejecutar en su módulo. /admin/ambientes/catalogo y /quitar no están: siguen siendo del administrador */
    private const ADMIN_MODULO = ['/admin/ambientes' => 'ambientes', '/admin/ambientes/regla' => 'ambientes', '/admin/ambientes/patron' => 'ambientes', '/admin/ambientes/servidores' => 'ambientes'];

    /** Tipo de corrida => módulo */
    private const CORRIDAS = ['vmware' => 'recoleccion', 'recoleccion' => 'recoleccion', 'completo' => 'recoleccion', 'barrido' => 'recoleccion', 'equipos' => 'recoleccion', 'gcp' => 'recoleccion',
        'sal' => 'salud', 'dsc' => 'descubrimiento', 'sw' => 'software', 'dep' => 'dependencias', 'csd' => 'csd', 'cis' => 'cis', 'cve' => 'cve', 'acc' => 'accesos', 'cta' => 'accesos',
        'pqc' => 'postcuantico', 'par' => 'parches', 'respaldo' => 'programaciones'];

    /** Reporte del Centro de reportes => módulo que hay que poder ver */
    private const REPORTES = ['inventario' => 'inventario', 'windows' => 'inventario', 'grupos' => 'inventario', 'cambios' => 'inventario', 'cumplimiento' => 'csd', 'vulnerabilidades' => 'cve',
        'obsolescencia' => 'cve', 'accesos' => 'accesos', 'salud' => 'salud', 'software' => 'descubrimiento', 'instalado' => 'software', 'postcuantico' => 'postcuantico', 'cis' => 'cis', 'actividad' => 'recoleccion'];

    public const COLORES = ['#0284c7', '#7c3aed', '#059669', '#d97706', '#db2777', '#4f46e5', '#0891b2', '#64748b'];
    public const ICONOS = ['admin' => 'shield-fill-check', 'operador' => 'tools', 'consulta' => 'eye'];

    /** Puntos de partida del formulario: nombre => [descripción, módulo => nivel ('*' = los que no se mencionan)] */
    public const PLANTILLAS = [
        'Solo consulta' => ['Ve todos los módulos, no lanza nada', ['*' => 1]],
        'Operador' => ['Ejecuta en todos los módulos sin cambiar servidores', ['*' => 2, 'ambientes' => 0]],
        'Monitoreo' => ['Healthcheck y nada más', ['*' => 0, 'inventario' => 1, 'salud' => 2, 'reportes' => 1]],
        'Auditor de seguridad' => ['Mide cumplimiento, CVE y cuentas; no cambia servidores', ['*' => 0, 'inventario' => 1, 'csd' => 2, 'cve' => 2, 'accesos' => 2, 'postcuantico' => 2, 'software' => 1, 'reportes' => 1]],
        'Ventanas de parches' => ['Parcha y reinicia; lo demás solo lo ve', ['*' => 1, 'ambientes' => 0, 'conexiones' => 0, 'salud' => 2, 'parches' => 3]],
    ];

    private static ?array $propios = null;
    private static ?string $contexto = null;   // ruta de la petición: de ella sale el módulo de puede('operador')

    public static function contexto(string $ruta): void { self::$contexto = $ruta; }

    /** Roles propios: id => fila con 'niveles' */
    public static function propios(bool $releer = false): array
    {
        if (self::$propios !== null && !$releer) return self::$propios;
        self::$propios = [];
        foreach (DB::all('SELECT * FROM app_roles ORDER BY nombre') as $r)
            self::$propios[(int) $r['id']] = $r + ['niveles' => self::normalizar((array) json_decode((string) $r['permisos'], true))];
        return self::$propios;
    }

    /** Deja un nivel válido para cada módulo. Lo que falte (p. ej. un módulo nuevo de Shikata) queda en su mínimo. */
    public static function normalizar(array $n): array
    {
        $o = [];
        foreach (self::MODULOS as $k => $m) $o[$k] = max($m[5], min($m[4] !== null ? self::CAMBIAR : self::EJECUTAR, is_numeric($n[$k] ?? null) ? (int) $n[$k] : 0));
        if ($o['conexiones'] === self::VER) $o['conexiones'] = self::OCULTO;   // sus pantallas son para editar: no hay nada que solo ver
        return $o;
    }

    public static function plantilla(array $p): array
    {
        $n = []; foreach (self::MODULOS as $k => $_) $n[$k] = $p[$k] ?? $p['*'] ?? 0;
        return self::normalizar($n);
    }

    /** ¿Tiene un rol propio? Solo cuenta si su rol base es «consulta» (así lo guarda el formulario): si el SSO lo sube a operador, manda el SSO. */
    public static function esPropio(?array $u): bool { return $u && ($u['rol'] ?? '') === 'consulta' && !empty($u['rol_id']); }

    /** Nivel de cada módulo en un rol incluido (admin, operador, consulta) */
    public static function nivelesBase(string $rol): array
    {
        $n = array_fill_keys(array_keys(self::MODULOS), min(self::CAMBIAR, Auth::nivel($rol)));
        if ($rol !== 'admin') foreach (self::SOLO_PROPIOS as $m) $n[$m] = self::OCULTO;
        return $n;
    }

    /** Cómo se muestra el rol de un usuario: ['nombre','desc','color' (null = incluido),'icono','clave'] */
    public static function rolDe(?array $u): array
    {
        if (self::esPropio($u)) {
            $r = self::propios()[(int) $u['rol_id']] ?? null;
            return ['nombre' => $r['nombre'] ?? 'Rol borrado', 'desc' => (string) ($r['descripcion'] ?? ''), 'color' => $r['color'] ?? '#64748b', 'icono' => 'person-gear', 'clave' => 'r' . (int) $u['rol_id']];
        }
        $k = isset(Auth::ROLES[$u['rol'] ?? '']) ? $u['rol'] : 'consulta';
        return ['nombre' => Auth::ROLES[$k][0], 'desc' => Auth::ROLES[$k][1], 'color' => null, 'icono' => self::ICONOS[$k], 'clave' => $k];
    }

    /** Nivel del usuario en un módulo */
    public static function nivel(string $modulo, ?array $u = null): int
    {
        $u ??= Auth::usuario();
        if (!$u) return 0;
        if (!self::esPropio($u)) return self::nivelesBase((string) ($u['rol'] ?? ''))[$modulo] ?? min(self::CAMBIAR, Auth::nivel($u['rol'] ?? null));
        return self::propios()[(int) $u['rol_id']]['niveles'][$modulo] ?? 0;   // rol borrado o módulo desconocido: nada
    }

    public static function puedeEn(string|array $modulo, int $nivel): bool
    {
        foreach ((array) $modulo as $m) if (self::nivel($m) >= $nivel) return true;
        return false;
    }

    /** Módulo de una ruta: clave, lista, '*' o null si no está mapeada */
    public static function modulo(string $ruta): string|array|null
    {
        if ($ruta === '/') return '*';
        for ($r = $ruta; $r !== ''; $r = (string) substr($r, 0, (int) strrpos($r, '/'))) if (isset(self::RUTAS[$r])) return self::RUTAS[$r];
        return null;
    }

    /** Qué pide una ruta a un rol propio: [módulo|lista|'*'|null, nivel]. null = solo administrador. */
    public static function pide(string $metodo, string $ruta, bool $paraTodos = false): array
    {
        if (isset(self::ADMIN_DELEGADAS[$ruta])) return [self::ADMIN_DELEGADAS[$ruta], self::CAMBIAR];
        if (isset(self::ADMIN_MODULO[$ruta])) return [self::ADMIN_MODULO[$ruta], $metodo === 'POST' ? self::EJECUTAR : self::VER];
        if ($ruta === '/admin' || str_starts_with($ruta, '/admin/')) return [null, self::CAMBIAR];
        $m = self::modulo($ruta);
        // Conexiones no tiene nada que «ver» sin poder editar: sus pantallas piden Ejecutar
        return [$m, ($metodo === 'POST' && !$paraTodos) || $m === 'conexiones' ? self::EJECUTAR : self::VER];
    }

    public static function permitida(string $metodo, string $ruta, bool $paraTodos = false): bool
    {
        [$m, $n] = self::pide($metodo, $ruta, $paraTodos);
        return $m === '*' || ($m !== null && self::puedeEn($m, $n));
    }

    /** puede('operador') en una vista: ¿puede ejecutar en el módulo de la pantalla que está viendo? */
    public static function ejecutaAqui(): bool
    {
        $m = self::$contexto === null ? null : self::modulo(self::$contexto);
        return $m !== null && $m !== '*' && self::puedeEn($m, self::EJECUTAR);
    }

    /** ¿La opción sale en el menú? */
    public static function menu(string $ruta, string $rolMinimo): bool
    {
        return self::esPropio(Auth::usuario()) ? self::permitida('GET', $ruta) : Auth::puede($rolMinimo);
    }

    // ------------------------------------------------------------------ corridas y reportes

    public static function moduloCorrida(string $tipo): ?string { return self::CORRIDAS[$tipo] ?? null; }

    public static function verCorrida(string $tipo): bool { $m = self::moduloCorrida($tipo); return $m ? self::puedeEn($m, self::VER) : Auth::puede('admin'); }

    public static function ejecutaTipo(string $tipo): bool { $m = self::moduloCorrida($tipo); return $m ? self::puedeEn($m, self::EJECUTAR) : Auth::puede('admin'); }

    /** Nivel que pide lanzar una corrida según lo que hace */
    public static function nivelCorrida(string $tipo, array $par): int
    {
        return $tipo === 'cta' || ($tipo === 'cis' && ($par['modo'] ?? '') === 'aplicar')
            || ($tipo === 'par' && (\App\Services\Parches::ACCIONES[$par['accion'] ?? ''][2] ?? 'admin') === 'admin') ? self::CAMBIAR : self::EJECUTAR;
    }

    /** Candado de Trabajos::lanzar(). Los trabajos del programador (CLI) no tienen usuario: su permiso se revisó al programarlos. */
    public static function exigirCorrida(string $tipo, array $par): void
    {
        if (PHP_SAPI === 'cli') return;
        $m = self::moduloCorrida($tipo); $n = self::nivelCorrida($tipo, $par);
        if ($m ? self::puedeEn($m, $n) : Auth::puede('admin')) return;
        Auth::evento('sin_permiso', "corrida $tipo" . ($m ? " · {$m} nivel $n" : ''));
        throw new \RuntimeException('Tu rol no puede lanzar esto: necesita «' . self::NIVELES[$n][0] . '» en ' . (self::MODULOS[$m][0] ?? $tipo) . '.');
    }

    public static function verReporte(string $clave): bool { return isset(self::REPORTES[$clave]) ? self::puedeEn(self::REPORTES[$clave], self::VER) : Auth::puede('admin'); }
}
