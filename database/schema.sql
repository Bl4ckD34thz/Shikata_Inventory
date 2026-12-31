-- Shikata multicuenta. Todo dato de inventario cuelga de una cuenta (cliente).
PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS app_usuarios (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    usuario TEXT NOT NULL UNIQUE COLLATE NOCASE,
    nombre TEXT NOT NULL,
    correo TEXT,
    rol TEXT NOT NULL DEFAULT 'consulta' CHECK (rol IN ('admin','operador','consulta')),
    pass_hash TEXT NOT NULL,
    activo INTEGER NOT NULL DEFAULT 1,
    cambiar_pass INTEGER NOT NULL DEFAULT 0,
    intentos INTEGER NOT NULL DEFAULT 0,
    bloqueado_hasta TEXT,
    ultimo_acceso TEXT,
    foto TEXT,
    creado_por INTEGER,
    creado_en TEXT DEFAULT (datetime('now','localtime')),
    actualizado_en TEXT DEFAULT (datetime('now','localtime'))
);
-- Roles propios: permisos por módulo (JSON módulo => 0 oculto · 1 ver · 2 ejecutar · 3 cambiar servidores). Ver App\Core\Permisos.
-- El usuario queda con rol = 'consulta' y rol_id = este rol (columna agregada en Database::migrar).
CREATE TABLE IF NOT EXISTS app_roles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL UNIQUE COLLATE NOCASE,
    descripcion TEXT, color TEXT,
    permisos TEXT NOT NULL DEFAULT '{}',
    creado_por TEXT, creado_en TEXT DEFAULT (datetime('now','localtime')),
    actualizado_por TEXT, actualizado_en TEXT
);
CREATE TABLE IF NOT EXISTS app_bitacora (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    usuario_id INTEGER, usuario TEXT, cuenta_id INTEGER,
    evento TEXT NOT NULL, detalle TEXT, ip TEXT,
    fecha TEXT DEFAULT (datetime('now','localtime'))
);
CREATE INDEX IF NOT EXISTS ix_app_bitacora ON app_bitacora(fecha);
-- Sesiones abiertas en la app (quién está conectado y desde cuándo). clave = sha256 de un token propio de la sesión, nunca el ID de sesión de PHP.
CREATE TABLE IF NOT EXISTS app_sesiones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    clave TEXT NOT NULL UNIQUE,
    usuario_id INTEGER NOT NULL,
    inicio TEXT NOT NULL,
    visto TEXT NOT NULL,          -- última petición, también las de fondo (progreso, campanita): la pestaña sigue abierta
    actividad TEXT NOT NULL,      -- última vez que el usuario abrió una página o hizo algo
    ip TEXT, navegador TEXT,
    fin TEXT, motivo TEXT
);
CREATE INDEX IF NOT EXISTS ix_app_sesiones ON app_sesiones(fin, visto);

-- Cuentas (clientes). Un admin ve todas; los demás solo las asignadas.
CREATE TABLE IF NOT EXISTS cuentas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL UNIQUE COLLATE NOCASE,
    descripcion TEXT,
    color TEXT DEFAULT '#0d9488',
    activa INTEGER NOT NULL DEFAULT 1,
    creado_en TEXT DEFAULT (datetime('now','localtime'))
);
CREATE TABLE IF NOT EXISTS usuario_cuenta (
    usuario_id INTEGER NOT NULL REFERENCES app_usuarios(id) ON DELETE CASCADE,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    PRIMARY KEY (usuario_id, cuenta_id)
);

-- Conexiones de la cuenta. Los campos secreto/llave/passphrase/become_pass van CIFRADOS (sodium).
CREATE TABLE IF NOT EXISTS bastiones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    nombre TEXT NOT NULL,
    modo TEXT NOT NULL DEFAULT 'manual' CHECK (modo IN ('manual','alias')),  -- alias = Host de ~/.ssh/config del servidor de Shikata
    alias TEXT, host TEXT, puerto INTEGER DEFAULT 22, usuario TEXT,
    auth TEXT DEFAULT 'llave' CHECK (auth IN ('llave','password')),
    secreto TEXT, llave TEXT, passphrase TEXT,
    creado_en TEXT DEFAULT (datetime('now','localtime'))
);
CREATE TABLE IF NOT EXISTS vcenters (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    nombre TEXT NOT NULL, host TEXT NOT NULL, puerto INTEGER DEFAULT 443,
    usuario TEXT NOT NULL, secreto TEXT,
    verificar_tls INTEGER DEFAULT 0,
    bastion_id INTEGER REFERENCES bastiones(id) ON DELETE SET NULL,
    activo INTEGER DEFAULT 1,
    ultimo_barrido TEXT, ultimo_estado TEXT, ultimo_error TEXT, version TEXT,
    creado_en TEXT DEFAULT (datetime('now','localtime'))
);
CREATE TABLE IF NOT EXISTS credenciales (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    nombre TEXT NOT NULL, usuario TEXT NOT NULL,
    auth TEXT NOT NULL CHECK (auth IN ('password','llave')),
    secreto TEXT, llave TEXT, passphrase TEXT,
    become TEXT DEFAULT 'sudo' CHECK (become IN ('sudo','su','ninguno')),
    sistema TEXT DEFAULT 'linux',     -- linux | windows: una credencial solo se prueba en equipos de su sistema
    become_pass TEXT,
    bastion_id INTEGER REFERENCES bastiones(id) ON DELETE SET NULL,
    prioridad INTEGER DEFAULT 10,
    activo INTEGER DEFAULT 1,
    creado_en TEXT DEFAULT (datetime('now','localtime'))
);

-- Lo que dice VMware (solo lectura, se reemplaza en cada barrido)
CREATE TABLE IF NOT EXISTS vm_vmware (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    vcenter_id INTEGER NOT NULL REFERENCES vcenters(id) ON DELETE CASCADE,
    moref TEXT NOT NULL,
    nombre TEXT, power TEXT, dns_name TEXT, ip_primaria TEXT, ips TEXT,
    datacenter TEXT, cluster TEXT, host_esx TEXT, os_vmware TEXT, os_config TEXT,
    bios_uuid TEXT, instance_uuid TEXT, tools TEXT, es_template INTEGER DEFAULT 0,
    cpu INTEGER, ram_mb INTEGER, hw_version TEXT,
    visto_en TEXT, desaparecida_en TEXT,
    UNIQUE (vcenter_id, moref)
);
CREATE INDEX IF NOT EXISTS ix_vm_uuid ON vm_vmware(cuenta_id, bios_uuid);

-- Inventario: llave única = UUID de la máquina (product_uuid / dmidecode system-uuid)
CREATE TABLE IF NOT EXISTS servidores (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    uuid TEXT NOT NULL,
    vm_id INTEGER REFERENCES vm_vmware(id) ON DELETE SET NULL,
    hostname TEXT, fqdn TEXT, ip_acceso TEXT, ips TEXT,
    so TEXT, so_version TEXT, kernel TEXT, arquitectura TEXT,
    cpu INTEGER, ram_mb INTEGER, swap_mb INTEGER,
    ultimo_reinicio TEXT, ultimo_parche TEXT, python TEXT, selinux TEXT, zona_horaria TEXT,
    fabricante TEXT, modelo TEXT, serie TEXT,
    entorno TEXT, aplicativo TEXT, responsable TEXT, notas TEXT,
    estado TEXT DEFAULT 'activo',
    credencial_id INTEGER REFERENCES credenciales(id) ON DELETE SET NULL,
    conexion TEXT, ultimo_error TEXT, ultima_recoleccion TEXT,
    uuid_fuente TEXT,            -- so (product_uuid) / vmware (si sudo no dejó leerlo)
    cluster_info TEXT,           -- JSON: lo que el SO dice de Pacemaker / Oracle Grid / Veritas
    manual TEXT,                 -- JSON: campos editados a mano que la recolección NO pisa
    creado_en TEXT DEFAULT (datetime('now','localtime')),
    actualizado_en TEXT DEFAULT (datetime('now','localtime')),
    UNIQUE (cuenta_id, uuid)
);
-- VMs que el playbook no pudo abrir (sin UUID todavía): por qué y con qué IPs se intentó
CREATE TABLE IF NOT EXISTS intentos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    corrida_id INTEGER, cuenta_id INTEGER, vm_id INTEGER,
    ip TEXT, credencial_id INTEGER, resultado TEXT, detalle TEXT,
    fecha TEXT DEFAULT (datetime('now','localtime'))
);
CREATE INDEX IF NOT EXISTS ix_intentos_vm ON intentos(vm_id, fecha);

-- Trabajos en segundo plano (barrido VMware, recolección por playbook)
CREATE TABLE IF NOT EXISTS corridas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    tipo TEXT NOT NULL,          -- vmware / recoleccion
    estado TEXT NOT NULL DEFAULT 'en_cola',   -- en_cola / corriendo / terminada / fallida
    parametros TEXT, resumen TEXT, usuario_id INTEGER, pid INTEGER,
    inicio TEXT DEFAULT (datetime('now','localtime')), fin TEXT
);

-- Cambios detectados entre un barrido de VMware y el anterior
CREATE TABLE IF NOT EXISTS cambios_vmware (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    vcenter_id INTEGER, corrida_id INTEGER,
    vm_id INTEGER REFERENCES vm_vmware(id) ON DELETE CASCADE,
    vm_nombre TEXT,
    tipo TEXT NOT NULL,        -- nueva, desaparecio, reaparecio, apagada, encendida, suspendida, renombrada, ip, dns, os, cpu, ram, ubicacion, plantilla
    antes TEXT, despues TEXT,
    fecha TEXT DEFAULT (datetime('now','localtime'))
);
CREATE INDEX IF NOT EXISTS ix_cambios_cuenta ON cambios_vmware(cuenta_id, fecha);
CREATE INDEX IF NOT EXISTS ix_cambios_vm ON cambios_vmware(vm_id, fecha);

-- Cambios detectados entre un barrido de GCP y el anterior (mismos tipos que VMware + «maquina»)
CREATE TABLE IF NOT EXISTS cambios_gcp (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    conexion_id INTEGER, corrida_id INTEGER,
    vm_id INTEGER REFERENCES vm_gcp(id) ON DELETE CASCADE,
    vm_nombre TEXT, proyecto TEXT,
    tipo TEXT NOT NULL,
    antes TEXT, despues TEXT,
    fecha TEXT DEFAULT (datetime('now','localtime'))
);
CREATE INDEX IF NOT EXISTS ix_cambios_gcp_cuenta ON cambios_gcp(cuenta_id, fecha);
CREATE INDEX IF NOT EXISTS ix_cambios_gcp_vm ON cambios_gcp(vm_id, fecha);

-- Con qué cambio autorizado (CRQ, WO, ticket) se hizo cada actividad detectada, y una nota.
-- Va aparte: cambios_vmware y cambios_gcp llevan sello de integridad y no se editan.
CREATE TABLE IF NOT EXISTS cambios_notas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    origen TEXT NOT NULL,        -- vmware / gcp
    cambio_id INTEGER NOT NULL,  -- id en cambios_vmware o cambios_gcp
    folio TEXT, nota TEXT,
    por TEXT, en TEXT DEFAULT (datetime('now','localtime')),
    UNIQUE (origen, cambio_id)
);

-- Clusters detectados en la recolección (se recalculan con cada recolección)
CREATE TABLE IF NOT EXISTS clusters (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    clave TEXT NOT NULL, tipo TEXT NOT NULL, nombre TEXT,
    estado TEXT, alertas TEXT, servicios TEXT, vips TEXT,
    actualizado_en TEXT DEFAULT (datetime('now','localtime')),
    UNIQUE (cuenta_id, clave)
);
CREATE TABLE IF NOT EXISTS cluster_nodos (
    cluster_id INTEGER NOT NULL REFERENCES clusters(id) ON DELETE CASCADE,
    nodo TEXT NOT NULL, servidor_id INTEGER REFERENCES servidores(id) ON DELETE SET NULL,
    reporta INTEGER DEFAULT 0, en_linea TEXT,
    estado_nodo TEXT, funcion TEXT, ip TEXT, vips TEXT, servicios TEXT,
    PRIMARY KEY (cluster_id, nodo)
);

-- «Cluster Name»: comentario libre por cluster. Aparte de clusters porque esa tabla se rehace en cada recolección
CREATE TABLE IF NOT EXISTS cluster_comentarios (
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    objeto TEXT NOT NULL,               -- cluster sin su partición (Clusters::objeto); los clones aislados llevan la suya
    nodos TEXT,                         -- JSON: nodos al guardarlo, para seguir al cluster si cambia de nodos
    texto TEXT NOT NULL, por TEXT, en TEXT DEFAULT (datetime('now','localtime')),
    PRIMARY KEY (cuenta_id, objeto)
);

-- Catálogo CSD (global, no depende de la cuenta): definición oficial de controles por plataforma y versión
-- Estándares de cumplimiento: CSD de cada cliente (zip importado) o CIS Nivel 1 / Nivel 2 (OpenSCAP, incluidos)
CREATE TABLE IF NOT EXISTS estandares (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    clave TEXT NOT NULL UNIQUE,
    nombre TEXT NOT NULL, version TEXT, descripcion TEXT,
    motor TEXT NOT NULL DEFAULT 'playbook',   -- playbook (CSD importado) / openscap (CIS)
    perfil TEXT,                              -- openscap: id del perfil XCCDF
    versiones TEXT,                           -- JSON: versiones de RHEL que cubre [8, 9]
    fuentes TEXT,                             -- JSON: {ver: {umbral: control}} de dónde salen los umbrales
    origen TEXT DEFAULT 'zip',                -- incluido / zip
    cuenta_id INTEGER REFERENCES cuentas(id) ON DELETE CASCADE,   -- NULL = para todas las cuentas
    archivo TEXT, importado_por TEXT,
    creado_en TEXT DEFAULT (datetime('now','localtime'))
);

CREATE TABLE IF NOT EXISTS csd_catalogo (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    estandar_id INTEGER REFERENCES estandares(id) ON DELETE CASCADE,
    os TEXT NOT NULL,                 -- RHEL7..RHEL10, AIX72, DB2, ORACLE, PG13, PG15, NGINX, TOMCAT, WILDFLY
    section_id TEXT NOT NULL,
    tipo TEXT,                        -- S health check / B baseline / I informativo / P proceso
    heading TEXT, parametro TEXT, descripcion TEXT,
    recomendado TEXT, acordado TEXT, rationale TEXT,
    validar TEXT, configurar TEXT, notas TEXT, cis_id TEXT,
    version TEXT,
    cargado_en TEXT DEFAULT (datetime('now','localtime')),
    UNIQUE(estandar_id, os, section_id, version)
);
CREATE INDEX IF NOT EXISTS ix_csd_catalogo_os ON csd_catalogo(estandar_id, os, section_id);

-- Equipos que no vienen de VMware (físicos, otras plataformas): se dan de alta por IP y se recolectan igual
CREATE TABLE IF NOT EXISTS equipos_ip (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    ip TEXT NOT NULL,
    nombre TEXT,                      -- como lo conoces (hostname esperado); el real lo dice el SO
    entorno TEXT,                     -- se copia al servidor la primera vez (si no tiene)
    sitio TEXT,                       -- ídem (p. ej. DC-Principal, GCP…); en VMs manda el datacenter
    nota TEXT,
    sistema TEXT DEFAULT 'linux',     -- linux | windows: qué credenciales se le prueban
    credencial_id INTEGER REFERENCES credenciales(id) ON DELETE SET NULL,   -- NULL = probar todas por prioridad
    servidor_id INTEGER REFERENCES servidores(id) ON DELETE SET NULL,
    ultimo_resultado TEXT, ultimo_detalle TEXT, ultimo_intento TEXT,
    origen TEXT DEFAULT 'manual',     -- manual | inventario Ansible
    creado_por TEXT, creado_en TEXT DEFAULT (datetime('now','localtime')),
    UNIQUE (cuenta_id, ip)
);

-- Google Cloud: de dónde sale la lista de VMs (Cloud Asset Inventory, solo lectura). Una conexión = un alcance.
CREATE TABLE IF NOT EXISTS gcp_conexiones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    nombre TEXT NOT NULL,
    alcance TEXT NOT NULL,            -- organizations/N | folders/N | projects/ID
    auth TEXT DEFAULT 'gcloud' CHECK (auth IN ('gcloud','service_account')),   -- gcloud = cuenta de Google con sesión propia de la conexión (storage/gcloud/conexion_N)
    llave_sa TEXT,                    -- JSON de la service account, cifrado
    activo INTEGER DEFAULT 1,
    ultimo_barrido TEXT, ultimo_estado TEXT, ultimo_error TEXT, ultimo_total INTEGER,
    creado_en TEXT DEFAULT (datetime('now','localtime'))
);
CREATE TABLE IF NOT EXISTS vm_gcp (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    conexion_id INTEGER NOT NULL REFERENCES gcp_conexiones(id) ON DELETE CASCADE,
    instance_id TEXT NOT NULL,        -- id numérico de la instancia (no cambia aunque la renombren)
    nombre TEXT, proyecto TEXT, zona TEXT, estado TEXT, tipo_maquina TEXT,
    ip_primaria TEXT, ips TEXT, ip_publica TEXT,
    so TEXT,                          -- licencias del disco de arranque (rhel-8-sap, windows-server-2022-dc…)
    familia TEXT,                     -- linux | windows | otro
    gke INTEGER DEFAULT 0,            -- nodo de Kubernetes (no se escanea)
    ambiente TEXT,                    -- PRD, PRD-DR, QAS, DEV… deducido del proyecto
    labels TEXT, creada_en TEXT,
    visto_en TEXT, desaparecida_en TEXT,
    UNIQUE (conexion_id, instance_id)
);
CREATE INDEX IF NOT EXISTS ix_vm_gcp_cuenta ON vm_gcp(cuenta_id, proyecto);

-- ── Cumplimiento CSD (motor ReporteCsd v5 dentro de Shikata) ──────────────────────────
-- Playbook editable desde la app: cada guardado es una versión nueva (la vigente = la de id mayor por archivo)
CREATE TABLE IF NOT EXISTS csd_playbook (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    estandar_id INTEGER REFERENCES estandares(id) ON DELETE CASCADE,
    archivo TEXT NOT NULL,            -- site.yml, tasks/ssh.yml, files/csd_normalize.py, templates/report.html.j2
    contenido TEXT NOT NULL,
    nota TEXT, autor TEXT,
    creado_en TEXT DEFAULT (datetime('now','localtime'))
);
CREATE INDEX IF NOT EXISTS ix_csd_playbook ON csd_playbook(archivo, id);
-- Umbrales acordados por versión de RHEL (salen del catálogo; se pueden fijar a mano)
CREATE TABLE IF NOT EXISTS csd_parametros (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    estandar_id INTEGER REFERENCES estandares(id) ON DELETE CASCADE,
    ver INTEGER NOT NULL, clave TEXT NOT NULL,
    valor TEXT,                       -- JSON (número o lista)
    section_id TEXT, origen TEXT,     -- catalogo / manual / v5
    texto TEXT,                       -- texto del Agreed del que se sacó
    actualizado_en TEXT, actualizado_por TEXT,
    UNIQUE(estandar_id, ver, clave)
);
-- Una medición por servidor y corrida
CREATE TABLE IF NOT EXISTS csd_mediciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    estandar_id INTEGER REFERENCES estandares(id) ON DELETE CASCADE,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    corrida_id INTEGER, servidor_id INTEGER, host TEXT, ip TEXT,
    so TEXT, ver INTEGER, provisional INTEGER DEFAULT 0,
    estado TEXT,                      -- ok / error
    error TEXT,
    pct REAL, pass INTEGER, fail INTEGER, na INTEGER, manual INTEGER, skip INTEGER, errores INTEGER, extra INTEGER, evaluables INTEGER,
    doc TEXT, avisos TEXT, playbook_version INTEGER, parametros TEXT,
    crudo TEXT,                       -- resultados crudos (para re-evaluar sin volver a escanear)
    reevaluada_en TEXT,
    fecha TEXT DEFAULT (datetime('now','localtime'))
);
CREATE INDEX IF NOT EXISTS ix_csd_med ON csd_mediciones(cuenta_id, servidor_id, id);
CREATE TABLE IF NOT EXISTS csd_resultados (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    medicion_id INTEGER NOT NULL REFERENCES csd_mediciones(id) ON DELETE CASCADE,
    control_id TEXT, csd INTEGER, estado TEXT, seccion TEXT, titulo TEXT, actual TEXT, esperado TEXT, acordado TEXT, remediacion TEXT
);
CREATE INDEX IF NOT EXISTS ix_csd_res ON csd_resultados(medicion_id);

-- Exclusiones del CSD (igual que la app anterior): el control deja de contar en el %, para un servidor o para toda la cuenta
CREATE TABLE IF NOT EXISTS csd_exclusiones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    estandar_id INTEGER REFERENCES estandares(id) ON DELETE CASCADE,
    cuenta_id INTEGER NOT NULL,
    control TEXT NOT NULL,
    servidor_id INTEGER REFERENCES servidores(id) ON DELETE CASCADE,   -- NULL = toda la flota
    hostname TEXT,
    motivo TEXT NOT NULL,
    aprobado_por TEXT, wo TEXT,
    vigencia TEXT,                     -- último día en que cuenta; NULL = sin vencimiento
    origen TEXT,                       -- app anterior / manual
    creado_por TEXT,
    creado_en TEXT DEFAULT (datetime('now','localtime'))
);
CREATE INDEX IF NOT EXISTS ix_csd_excl ON csd_exclusiones(cuenta_id, control);

-- Aplicar CIS: perfiles personalizados (base Nivel 1/2 menos las reglas excluidas) y bitácora por servidor
CREATE TABLE IF NOT EXISTS cis_perfiles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    nombre TEXT NOT NULL,
    base TEXT NOT NULL DEFAULT 'l1',   -- l1 / l2
    excluidas TEXT NOT NULL DEFAULT '[]',  -- ids cortos de reglas SSG que NO se aplican
    notas TEXT,
    creado_por TEXT, creado_en TEXT DEFAULT (datetime('now','localtime')), actualizado_en TEXT
);
CREATE TABLE IF NOT EXISTS cis_aplicaciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    corrida_id INTEGER, cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    servidor_id INTEGER, host TEXT, ver INTEGER,
    perfil TEXT, perfil_nombre TEXT, base TEXT, firma TEXT,   -- firma = base + reglas excluidas (una simulación vale para aplicar solo con la misma firma)
    modo TEXT,                         -- simular / aplicar
    estado TEXT,                       -- ok / error / restaurado
    por_corregir TEXT, corregidas TEXT, fallidas TEXT,
    pct_antes REAL, pct_despues REAL, medicion_id INTEGER,
    respaldo TEXT, crq TEXT, avisos TEXT, error TEXT,
    fecha TEXT DEFAULT (datetime('now','localtime'))
);
CREATE INDEX IF NOT EXISTS ix_cis_apl ON cis_aplicaciones(cuenta_id, servidor_id, id);

-- 2026-12-06 · Escaneo de CVE: el servidor solo entrega su lista de paquetes; Shikata la compara contra las fuentes (OVAL de Red Hat…)
CREATE TABLE IF NOT EXISTS cve_escaneos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    corrida_id INTEGER, cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    servidor_id INTEGER, host TEXT, ip TEXT,
    familia TEXT, ver TEXT, fuente TEXT, fuente_fecha TEXT,   -- familia: rhel / ubuntu / debian / suse…; fuente: rhel9…
    estado TEXT,                       -- ok / error / sin_fuente
    error TEXT,
    paquetes INTEGER, kernel_corre TEXT, kernel_instalado TEXT, reinicio INTEGER DEFAULT 0,
    criticos INTEGER DEFAULT 0, importantes INTEGER DEFAULT 0, moderados INTEGER DEFAULT 0, bajos INTEGER DEFAULT 0,
    avisos INTEGER DEFAULT 0, cves INTEGER DEFAULT 0, cvss_max REAL,
    crudo TEXT,                        -- base64(gzip) de la salida (SO + paquetes) del último escaneo, para re-evaluar sin volver a entrar
    fecha TEXT DEFAULT (datetime('now','localtime'))
);
CREATE INDEX IF NOT EXISTS ix_cve_esc ON cve_escaneos(cuenta_id, servidor_id, id);
CREATE TABLE IF NOT EXISTS cve_hallazgos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    escaneo_id INTEGER NOT NULL REFERENCES cve_escaneos(id) ON DELETE CASCADE,
    aviso TEXT NOT NULL, severidad TEXT, titulo TEXT, fecha_aviso TEXT, url TEXT,
    cves TEXT,                         -- JSON [[CVE, cvss3, impacto]…]
    n_cves INTEGER, cvss_max REAL,
    paquetes TEXT,                     -- JSON [[paquete, instalado, corrige]…]
    reinicio INTEGER DEFAULT 0         -- 1 = el paquete ya está actualizado pero el kernel que corre es viejo
);
CREATE INDEX IF NOT EXISTS ix_cve_hal ON cve_hallazgos(escaneo_id);
CREATE INDEX IF NOT EXISTS ix_cve_hal_aviso ON cve_hallazgos(aviso);

-- 2026-12-06 · Accesos: cuentas privilegiadas (escalan a root), vigencias y lineamientos de sudo (SFIT). Solo lectura.
CREATE TABLE IF NOT EXISTS acc_escaneos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    corrida_id INTEGER, cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    servidor_id INTEGER, host TEXT, ip TEXT,
    estado TEXT, error TEXT,                       -- ok / error
    hoy_dias INTEGER,                              -- día (desde 1970) en el servidor al escanear: base de las vigencias
    info TEXT,                                     -- JSON de las líneas H (sudo, visudo -c, permitrootlogin, epm, plantillas…)
    archivos TEXT, versiones TEXT, reglas TEXT,    -- JSON: archivos de sudoers, línea de versión de cada plantilla, reglas crudas
    cuentas INTEGER DEFAULT 0, root_total INTEGER DEFAULT 0, criticos INTEGER DEFAULT 0, altos INTEGER DEFAULT 0, revisar INTEGER DEFAULT 0,
    vencidas INTEGER DEFAULT 0, por_vencer INTEGER DEFAULT 0,
    sfit_estado TEXT,                              -- cumple / warnings / no_cumple / error / no_corrido
    sfit_error INTEGER, sfit_warning INTEGER, sfit_attention INTEGER,  -- errores y warnings que QUEDAN tras el filtro (el veredicto); attention = avisos ATTENTION + entradas del cliente (CUST)
    sfit_version TEXT, sfit_filtros TEXT, sfit_detalle TEXT, sfit_meta TEXT,   -- meta: JSON con los conteos crudos, filtro, versiones mínimas…
    sa_estado TEXT, sa_error INTEGER, sa_warning INTEGER, sa_info INTEGER, sa_excepciones INTEGER, sa_version TEXT, sa_detalle TEXT,   -- sudo-auditor (herramientas/sudo-auditor, GPL-3.0)
    sa_hallazgos TEXT, sa_privilegiados TEXT,      -- JSON tal cual lo entrega sudo-auditor
    fecha TEXT DEFAULT (datetime('now','localtime'))
);
CREATE INDEX IF NOT EXISTS ix_acc_esc ON acc_escaneos(cuenta_id, servidor_id, id);
CREATE TABLE IF NOT EXISTS acc_cuentas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    escaneo_id INTEGER NOT NULL REFERENCES acc_escaneos(id) ON DELETE CASCADE,
    usuario TEXT, uid TEXT, gid TEXT, shell TEXT, shell_valida TEXT, origen TEXT,
    contrasena TEXT,                               -- ACTIVA / BLOQUEADA / VACIA / SIN_SHADOW (nunca el hash)
    ult_cambio INTEGER, max_dias INTEGER, min_dias INTEGER, aviso_dias INTEGER, inactivo INTEGER, expira INTEGER,
    pass_vence TEXT, cuenta_vence TEXT, dias_pass INTEGER, dias_cuenta INTEGER, vigencia TEXT,   -- vigencia: vencida / por_vencer / debe_cambiar / ok / sin_vencimiento
    grupos TEXT, llaves INTEGER, ultimo_login TEXT, via TEXT, gecos TEXT,
    reglas TEXT,                                   -- JSON de las reglas de sudo -l (o evaluadas desde los sudoers)
    fuente_reglas TEXT,                            -- sudo_l / sudoers / ninguna
    nivel TEXT, nopasswd INTEGER, revisar_cmds TEXT, otros TEXT,
    rol_esperado TEXT, nivel_esperado TEXT, plantilla TEXT,
    severidad TEXT, hallazgo TEXT
);
CREATE INDEX IF NOT EXISTS ix_acc_cta ON acc_cuentas(escaneo_id);
CREATE TABLE IF NOT EXISTS acc_sfit (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    escaneo_id INTEGER NOT NULL REFERENCES acc_escaneos(id) ON DELETE CASCADE,
    severidad TEXT, codigo TEXT, archivo TEXT, linea TEXT, mensaje TEXT, entrada TEXT
);
CREATE INDEX IF NOT EXISTS ix_acc_sfit ON acc_sfit(escaneo_id);
CREATE TABLE IF NOT EXISTS acc_roles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    tipo TEXT NOT NULL DEFAULT 'cuenta',           -- cuenta (nombre exacto) / patron (expresión regular)
    clave TEXT NOT NULL, rol TEXT, nivel TEXT NOT NULL DEFAULT 'REVISAR', plantilla TEXT, orden INTEGER DEFAULT 0,
    actualizado_por TEXT, actualizado_en TEXT DEFAULT (datetime('now','localtime')),
    UNIQUE (cuenta_id, tipo, clave)
);

-- 2026-12-16 · Cuentas autorizadas a tener root: salen de la lista general y se ven en su propia pestaña. servidor_id NULL = todos los servidores.
CREATE TABLE IF NOT EXISTS acc_excepciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    usuario TEXT NOT NULL, servidor_id INTEGER REFERENCES servidores(id) ON DELETE CASCADE,
    nivel TEXT NOT NULL DEFAULT 'TOTAL',           -- TOTAL = puede llegar a root / PARCIAL = solo comandos acotados
    motivo TEXT NOT NULL, folio TEXT, vence TEXT,  -- vence NULL = sin vencimiento
    vencida INTEGER NOT NULL DEFAULT 0,            -- 1 = ya venció y sus cuentas ya se regresaron a la lista general
    creado_por TEXT, creado_en TEXT DEFAULT (datetime('now','localtime'))
);
CREATE UNIQUE INDEX IF NOT EXISTS ux_acc_exc ON acc_excepciones(cuenta_id, usuario, IFNULL(servidor_id, 0));
-- 2026-12-18 · Dueño responsable de cada permiso (acc_excepciones.dueno / dueno_correo, en Database::migrar) y aviso por correo:
-- cuando la contraseña o la cuenta del dueño está por vencer (o ya venció) y cuando el permiso está por vencer. Tiene su propio servidor SMTP.
CREATE TABLE IF NOT EXISTS acc_aviso_cfg (
    cuenta_id INTEGER PRIMARY KEY REFERENCES cuentas(id) ON DELETE CASCADE,
    activo INTEGER NOT NULL DEFAULT 0,
    smtp TEXT,                                -- JSON: smtp_host, smtp_puerto, smtp_tls, smtp_usuario, remitente, smtp_sin_verificar
    secreto TEXT,                             -- contraseña SMTP cifrada (Secreto)
    dias TEXT NOT NULL DEFAULT '15,7,1',      -- umbrales: un aviso al cruzar cada uno
    hora INTEGER NOT NULL DEFAULT 8,          -- hora del día en que se revisa
    copia TEXT,                               -- correos en copia (opcional)
    ultima_revision TEXT, cambiado_por TEXT, cambiado_en TEXT
);
CREATE TABLE IF NOT EXISTS acc_avisos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    clave TEXT NOT NULL,                      -- tipo|permiso|servidor|usuario|fecha objetivo|umbral: el mismo aviso no se repite
    excepcion_id INTEGER, usuario TEXT, host TEXT,
    tipo TEXT,                                -- pass / cuenta / permiso
    objetivo TEXT, umbral TEXT, para TEXT, ok INTEGER, error TEXT,
    fecha TEXT DEFAULT (datetime('now','localtime')),
    UNIQUE (cuenta_id, clave)
);

-- 2026-12-18 · Cambios en cuentas desde Shikata (pestaña Autorizadas): extender vigencia (chage) y contraseña nueva (chpasswd -e).
-- Un renglón por cuenta y servidor en cada corrida «cta». Nunca se guarda la contraseña ni el hash: solo el estado y las fechas.
CREATE TABLE IF NOT EXISTS acc_cambios (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    corrida_id INTEGER, servidor_id INTEGER, host TEXT, usuario TEXT,
    accion TEXT NOT NULL,                     -- vigencia / contrasena
    modo TEXT NOT NULL,                       -- simular / aplicar
    estado TEXT NOT NULL,                     -- ok / sin_cambio / no_existe / no_local / error
    antes TEXT, despues TEXT,                 -- JSON: contrasena (estado), ult_cambio, max_dias, expira (días desde 1970) y fechas
    detalle TEXT, parametros TEXT, crq TEXT, por TEXT,
    fecha TEXT DEFAULT (datetime('now','localtime'))
);
CREATE INDEX IF NOT EXISTS ix_acc_cambios ON acc_cambios(cuenta_id, servidor_id, usuario, accion, modo);

-- 2026-12-06 · Ambientes: qué es Producción, Calidad, Performance, Desarrollo, Sandbox… por vCenter, cluster, proyecto GCP, nombre o servidor.
-- «protegido» = lo que antes era «producción»: pide autorización en CVE, Accesos, Cumplimiento y CIS. servidores.ambiente = ajuste manual.
CREATE TABLE IF NOT EXISTS ambientes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    clave TEXT NOT NULL, nombre TEXT NOT NULL, color TEXT DEFAULT 'secondary', protegido INTEGER NOT NULL DEFAULT 0, orden INTEGER DEFAULT 0,
    UNIQUE (cuenta_id, clave)
);
CREATE TABLE IF NOT EXISTS ambiente_reglas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    tipo TEXT NOT NULL,                 -- patron | cluster | datacenter | vcenter | gcp_proyecto | gcp_ambiente
    vcenter_id INTEGER NOT NULL DEFAULT 0,   -- para cluster/datacenter/vcenter (0 en los demás)
    valor TEXT NOT NULL,                -- nombre del cluster/datacenter, id del vCenter, proyecto, ambiente GCP o expresión regular
    ambiente TEXT NOT NULL,             -- clave del ambiente
    orden INTEGER DEFAULT 0, nota TEXT,
    actualizado_por TEXT, actualizado_en TEXT DEFAULT (datetime('now','localtime')),
    UNIQUE (cuenta_id, tipo, vcenter_id, valor)
);

-- Descubrimiento de software (2026-12-06): qué corre y qué está instalado en cada servidor. Solo lectura, sin sudo.
CREATE TABLE IF NOT EXISTS dsc_escaneos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    servidor_id INTEGER NOT NULL REFERENCES servidores(id) ON DELETE CASCADE,
    corrida_id INTEGER,
    host TEXT, fecha TEXT DEFAULT (datetime('now','localtime')),
    estado TEXT NOT NULL DEFAULT 'ok',            -- ok | error
    error TEXT, so TEXT, kernel TEXT,
    componentes INTEGER DEFAULT 0, sin_clasificar INTEGER DEFAULT 0, puertos TEXT,
    crudo TEXT                                    -- salida completa (gzip+base64), solo del último por servidor
);
CREATE INDEX IF NOT EXISTS ix_dsc_esc_srv ON dsc_escaneos (cuenta_id, servidor_id, id);
CREATE TABLE IF NOT EXISTS dsc_componentes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    escaneo_id INTEGER NOT NULL REFERENCES dsc_escaneos(id) ON DELETE CASCADE,
    servidor_id INTEGER NOT NULL,
    categoria TEXT NOT NULL, producto TEXT NOT NULL, version TEXT, instancia TEXT, usuario TEXT, ruta TEXT, puertos TEXT,
    estado TEXT, detalle TEXT, procesos INTEGER DEFAULT 1
);
CREATE INDEX IF NOT EXISTS ix_dsc_comp_esc ON dsc_componentes (escaneo_id);
CREATE INDEX IF NOT EXISTS ix_dsc_comp_prod ON dsc_componentes (categoria, producto);

-- Healthcheck: una revisión por servidor y corrida (modo todo | general | cluster) y sus resultados
CREATE TABLE IF NOT EXISTS sal_escaneos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    servidor_id INTEGER NOT NULL REFERENCES servidores(id) ON DELETE CASCADE,
    corrida_id INTEGER, host TEXT, fecha TEXT DEFAULT (datetime('now','localtime')),
    modo TEXT NOT NULL DEFAULT 'todo', estado TEXT NOT NULL, error TEXT, root INTEGER DEFAULT 0,
    so TEXT, kernel TEXT, uptime INTEGER, crit INTEGER DEFAULT 0, warn INTEGER DEFAULT 0, na INTEGER DEFAULT 0, peor TEXT,
    cluster INTEGER DEFAULT 0, cluster_info TEXT, crudo TEXT
);
CREATE INDEX IF NOT EXISTS ix_sal_esc_srv ON sal_escaneos (cuenta_id, servidor_id, id);
CREATE INDEX IF NOT EXISTS ix_sal_esc_corrida ON sal_escaneos (corrida_id);
CREATE TABLE IF NOT EXISTS sal_resultados (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    escaneo_id INTEGER NOT NULL REFERENCES sal_escaneos(id) ON DELETE CASCADE,
    servidor_id INTEGER NOT NULL, grupo TEXT, clave TEXT, revision TEXT, estado TEXT, valor TEXT, detalle TEXT
);
CREATE INDEX IF NOT EXISTS ix_sal_res_esc ON sal_resultados (escaneo_id);
CREATE INDEX IF NOT EXISTS ix_sal_res_srv ON sal_resultados (servidor_id, clave);
-- Notas de seguimiento de las alertas de cluster. objeto = tipo:nombre:huella de los nodos (clusters.id cambia en cada recolección).
-- Solo una abierta por alerta; se cierra sola cuando un healthcheck comprueba que la alerta ya no está.
CREATE TABLE IF NOT EXISTS sal_notas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    objeto TEXT NOT NULL, clave TEXT NOT NULL,
    nombre TEXT, sede TEXT, revision TEXT, estado TEXT,
    nodos TEXT,                         -- JSON: servidores que han tenido la alerta
    folio TEXT, nota TEXT, por TEXT,
    creado_en TEXT DEFAULT (datetime('now','localtime')), en TEXT DEFAULT (datetime('now','localtime')),
    cerrada_en TEXT, corrida_id INTEGER
);
CREATE UNIQUE INDEX IF NOT EXISTS ux_sal_notas_abierta ON sal_notas (cuenta_id, objeto, clave) WHERE cerrada_en IS NULL;

-- Programaciones: corridas que se lanzan solas según un horario tipo cron (bin/programador.php, cada minuto desde el crontab)
CREATE TABLE IF NOT EXISTS programaciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    nombre TEXT NOT NULL,
    tipo TEXT NOT NULL,                 -- completo / sal / dsc / csd / acc / cve (ver Programador::TIPOS)
    parametros TEXT,                    -- JSON propio del tipo (modo, sudo, estándar…)
    alcance TEXT,                       -- JSON: {"modo":"todos|sitios|ambientes|lista","valores":[...]}
    incluir_prod INTEGER NOT NULL DEFAULT 0,
    credencial_id INTEGER REFERENCES credenciales(id) ON DELETE SET NULL,
    cron TEXT NOT NULL,                 -- minuto hora día-del-mes mes día-de-la-semana
    activo INTEGER NOT NULL DEFAULT 1,
    proxima TEXT, pendiente_desde TEXT, -- si a la hora había otra corrida en la cuenta, se reintenta cada minuto (máx. 6 h)
    ultima_ejecucion TEXT, ultima_corrida_id INTEGER, ultimo_resultado TEXT,
    notas TEXT, creado_por INTEGER, creado_en TEXT DEFAULT (datetime('now','localtime')), actualizado_en TEXT
);
CREATE INDEX IF NOT EXISTS ix_prog_cuenta ON programaciones (cuenta_id, activo, proxima);

-- Preparación postcuántica: lo que anuncia el SSH de cada servidor antes de pedir usuario (bin/ssh_pq.py, solo lectura)
CREATE TABLE IF NOT EXISTS pqc_escaneos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    servidor_id INTEGER NOT NULL, corrida_id INTEGER, host TEXT, ip TEXT,
    fecha TEXT DEFAULT (datetime('now','localtime')),
    estado TEXT NOT NULL,            -- ok / error
    error TEXT, banner TEXT, version TEXT,
    nivel TEXT,                      -- hibrido (ofrece ML-KEM/sntrup + clásico) / clasico
    negociado TEXT,                  -- el intercambio que elige el cliente de Shikata con este servidor
    kex TEXT, hostkey TEXT, cifrados TEXT, macs TEXT,   -- JSON: listas tal cual las anuncia el servidor
    debiles TEXT                     -- JSON: [[tipo, algoritmo], …]
);
CREATE INDEX IF NOT EXISTS ix_pqc_srv ON pqc_escaneos (cuenta_id, servidor_id, id);

-- Respaldos cifrados híbridos (ML-KEM-768 + X25519): llaves públicas de quienes pueden descifrarlos (la privada nunca se guarda)
CREATE TABLE IF NOT EXISTS pq_destinatarios (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL, huella TEXT NOT NULL UNIQUE, alg TEXT NOT NULL,
    mlkem_pub TEXT, x25519_pub TEXT NOT NULL,
    activo INTEGER NOT NULL DEFAULT 1, protegida INTEGER NOT NULL DEFAULT 0,
    creado_por TEXT, creado_en TEXT DEFAULT (datetime('now','localtime'))
);
CREATE TABLE IF NOT EXISTS respaldos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    archivo TEXT NOT NULL, bytes INTEGER, sha256 TEXT, alg TEXT, destinatarios TEXT, contenido TEXT,
    corrida_id INTEGER, creado_por TEXT, creado_en TEXT DEFAULT (datetime('now','localtime'))
);
-- Firma híbrida (ML-DSA-65 + Ed25519) de cada reporte que sale de Shikata
CREATE TABLE IF NOT EXISTS firmas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    sha256 TEXT NOT NULL, archivo TEXT, bytes INTEGER, cuenta_id INTEGER, usuario TEXT,
    fecha TEXT NOT NULL, mensaje TEXT NOT NULL, firma_mldsa TEXT, firma_ed25519 TEXT NOT NULL, llave TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_firmas_sha ON firmas (sha256);

-- Grupos de aplicación: servidores que forman un mismo aplicativo (web, app, BD…). Un servidor puede estar en varios grupos.
CREATE TABLE IF NOT EXISTS grupos_app (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    nombre TEXT NOT NULL,
    descripcion TEXT,
    responsable TEXT,                 -- dueño o equipo del aplicativo
    criticidad TEXT,                  -- alta / media / baja
    color TEXT,
    creado_por TEXT,
    creado_en TEXT DEFAULT (datetime('now','localtime')),
    actualizado_en TEXT,
    UNIQUE (cuenta_id, nombre)
);
CREATE TABLE IF NOT EXISTS grupo_app_servidores (
    grupo_id INTEGER NOT NULL REFERENCES grupos_app(id) ON DELETE CASCADE,
    servidor_id INTEGER NOT NULL REFERENCES servidores(id) ON DELETE CASCADE,
    rol TEXT,                         -- web / app / bd / batch / otro (libre)
    agregado_por TEXT,
    agregado_en TEXT DEFAULT (datetime('now','localtime')),
    PRIMARY KEY (grupo_id, servidor_id)
);
CREATE INDEX IF NOT EXISTS ix_grupo_app_srv ON grupo_app_servidores (servidor_id);

-- 2026-12-08: eventos de VMs leídos del vCenter en cada barrido (quién hizo qué, también entre dos barridos)
CREATE TABLE IF NOT EXISTS eventos_vmware (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    vcenter_id INTEGER NOT NULL, corrida_id INTEGER,
    evento_key INTEGER NOT NULL, tipo TEXT NOT NULL, fecha TEXT NOT NULL,   -- fecha local
    usuario TEXT, vm_moref TEXT, vm_id INTEGER, vm_nombre TEXT, antes TEXT, despues TEXT, mensaje TEXT,
    sello TEXT,
    UNIQUE (vcenter_id, evento_key)
);
CREATE INDEX IF NOT EXISTS ix_ev_vm_cuenta ON eventos_vmware (cuenta_id, fecha);
CREATE INDEX IF NOT EXISTS ix_ev_vm_vm ON eventos_vmware (vcenter_id, vm_moref, fecha);

-- 2026-12-08: alertas de cambios por correo (SMTP) o webhook (Teams / genérico)
CREATE TABLE IF NOT EXISTS alertas_canales (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    nombre TEXT NOT NULL, tipo TEXT NOT NULL,          -- teams / webhook / correo
    destino TEXT,                                       -- correos separados por coma (correo)
    secreto TEXT,                                       -- cifrado: URL del webhook o contraseña SMTP
    config TEXT,                                        -- JSON: smtp_host, smtp_puerto, smtp_tls, smtp_usuario, remitente, proxy
    tipos TEXT,                                         -- JSON: tipos de cambio que avisan
    apagadas_solo_prod INTEGER NOT NULL DEFAULT 1,
    activo INTEGER NOT NULL DEFAULT 1,
    ultimo_envio TEXT, ultimo_error TEXT,
    creado_por TEXT, creado_en TEXT DEFAULT (datetime('now','localtime'))
);
CREATE TABLE IF NOT EXISTS alertas_envios (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    canal_id INTEGER REFERENCES alertas_canales(id) ON DELETE CASCADE,
    cuenta_id INTEGER, corrida_id INTEGER, n_cambios INTEGER, ok INTEGER, error TEXT,
    fecha TEXT DEFAULT (datetime('now','localtime'))
);

-- Inicio de sesión único (OpenID Connect). Una sola fila (id = 1). Viene deshabilitado. client_secret va CIFRADO (sodium).
CREATE TABLE IF NOT EXISTS sso_config (
    id INTEGER PRIMARY KEY CHECK (id = 1),
    habilitado INTEGER NOT NULL DEFAULT 0,
    nombre_boton TEXT, emisor TEXT, client_id TEXT, client_secret TEXT, scopes TEXT,
    claim_usuario TEXT, claim_nombre TEXT, claim_correo TEXT, claim_grupos TEXT,
    grupos_admin TEXT, grupos_operador TEXT, grupos_consulta TEXT, rol_defecto TEXT,
    crear_usuarios INTEGER NOT NULL DEFAULT 1, cuentas TEXT, dominios TEXT, url_base TEXT, proxy TEXT, ca_pem TEXT,
    actualizado_por TEXT, actualizado_en TEXT
);

-- Dependencias de aplicaciones: conexiones TCP establecidas vistas en cada servidor (ss, solo lectura), acumuladas entre corridas.
--   dir = in  → alguien se conecta a un puerto en escucha de este servidor (puerto_local = el servicio, puerto_remoto = 0)
--   dir = out → este servidor se conecta a ip_remota:puerto_remoto (puerto_local = 0)
CREATE TABLE IF NOT EXISTS dep_escaneos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    servidor_id INTEGER NOT NULL REFERENCES servidores(id) ON DELETE CASCADE,
    corrida_id INTEGER, host TEXT, fecha TEXT DEFAULT (datetime('now','localtime')),
    estado TEXT NOT NULL DEFAULT 'ok', error TEXT,
    muestras INTEGER DEFAULT 0, flujos INTEGER DEFAULT 0, nuevos INTEGER DEFAULT 0, con_proceso INTEGER DEFAULT 0, escucha TEXT
);
CREATE INDEX IF NOT EXISTS ix_dep_esc_srv ON dep_escaneos (cuenta_id, servidor_id, id);
CREATE TABLE IF NOT EXISTS dep_flujos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    servidor_id INTEGER NOT NULL REFERENCES servidores(id) ON DELETE CASCADE,
    dir TEXT NOT NULL, puerto_local INTEGER NOT NULL DEFAULT 0, ip_remota TEXT NOT NULL, puerto_remoto INTEGER NOT NULL DEFAULT 0,
    proceso TEXT, vistas INTEGER DEFAULT 0, primera TEXT, ultima TEXT,
    UNIQUE (cuenta_id, servidor_id, dir, puerto_local, ip_remota, puerto_remoto)
);
CREATE INDEX IF NOT EXISTS ix_dep_flujos_ip ON dep_flujos (cuenta_id, ip_remota);
-- Nombre que un operador le da a un puerto (manda sobre lo descubierto); gestion = 1 lo oculta con SSH/monitoreo/agentes
CREATE TABLE IF NOT EXISTS dep_puertos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    puerto INTEGER NOT NULL, nombre TEXT NOT NULL, gestion INTEGER NOT NULL DEFAULT 0, nota TEXT,
    usuario TEXT, fecha TEXT DEFAULT (datetime('now','localtime')),
    UNIQUE (cuenta_id, puerto)
);
-- Hallazgos revisados y aceptados (cruce PROD/no PROD, protocolo en claro, red fuera del inventario) con su motivo
CREATE TABLE IF NOT EXISTS dep_aceptados (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    clave TEXT NOT NULL, tipo TEXT NOT NULL, titulo TEXT, motivo TEXT NOT NULL,
    usuario TEXT, fecha TEXT DEFAULT (datetime('now','localtime')),
    UNIQUE (cuenta_id, clave)
);

-- Servidores que salieron de operación (apagados, por dar de baja, baja) o regresaron: quién, cuándo y por qué
CREATE TABLE IF NOT EXISTS operacion_eventos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    servidor_id INTEGER, corrida_id INTEGER, hostname TEXT,
    de TEXT, a TEXT, motivo TEXT, por TEXT, prod INTEGER DEFAULT 0,
    fecha TEXT DEFAULT (datetime('now','localtime'))
);
CREATE INDEX IF NOT EXISTS ix_oper_ev ON operacion_eventos(cuenta_id, fecha);

-- 2026-12-15 · Parches: ventanas (CRQ/WO + servidores), estado de cada paso por servidor y registro de todo lo que se hizo
CREATE TABLE IF NOT EXISTS parches_ventanas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    nombre TEXT NOT NULL, folio TEXT, inicio TEXT, fin TEXT, notas TEXT,
    opciones TEXT,                     -- JSON: seguridad, saltar, excluir[]
    estado TEXT NOT NULL DEFAULT 'abierta',   -- abierta / cerrada
    creado_por TEXT, creado_en TEXT DEFAULT (datetime('now','localtime')), cerrado_por TEXT, cerrado_en TEXT
);
CREATE INDEX IF NOT EXISTS ix_par_ven ON parches_ventanas(cuenta_id, estado, id);
CREATE TABLE IF NOT EXISTS parches_servidores (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    ventana_id INTEGER NOT NULL REFERENCES parches_ventanas(id) ON DELETE CASCADE,
    servidor_id INTEGER NOT NULL, host TEXT,
    val_estado TEXT, val TEXT, val_en TEXT,          -- ok / aviso / bloqueo / error
    snap_estado TEXT, snap_nombre TEXT, snap_ref TEXT, snap_vcenter INTEGER, snap_moref TEXT, snap_nota TEXT, snap_en TEXT,   -- ok / manual / exento / error / borrado
    des_estado TEXT, des TEXT, des_en TEXT,          -- ok / nada / error / corriendo
    par_estado TEXT, par TEXT, par_en TEXT,
    rei_estado TEXT, rei TEXT, rei_en TEXT,          -- ok / error
    ver_estado TEXT, ver TEXT, ver_en TEXT,          -- ok / diferencias / error
    antes TEXT,                                      -- foto de montajes, servicios y puertos de antes de parchar
    UNIQUE (ventana_id, servidor_id)
);
CREATE TABLE IF NOT EXISTS parches_registro (        -- solo se agrega; sobrevive al servidor y a la ventana
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    ventana_id INTEGER, ventana TEXT, folio TEXT, servidor_id INTEGER, host TEXT, corrida_id INTEGER,
    accion TEXT NOT NULL, estado TEXT NOT NULL, resumen TEXT, cambios TEXT,   -- cambios: JSON de paquetes [nombre, antes, después]
    por TEXT, fecha TEXT DEFAULT (datetime('now','localtime'))
);
CREATE INDEX IF NOT EXISTS ix_par_reg ON parches_registro(cuenta_id, fecha);
CREATE TABLE IF NOT EXISTS parches_evidencias (      -- foto completa de la configuración: antes / despues / diagnostico
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    ventana_id INTEGER NOT NULL REFERENCES parches_ventanas(id) ON DELETE CASCADE, servidor_id INTEGER NOT NULL,
    momento TEXT NOT NULL, datos TEXT NOT NULL, sha256 TEXT NOT NULL, fecha TEXT NOT NULL,      -- datos: gzip en base64
    UNIQUE (ventana_id, servidor_id, momento)
);
CREATE TABLE IF NOT EXISTS parches_reportes (        -- solo se agrega; el PDF vive en storage/reportes y esta fila va en la cadena de integridad
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    ventana_id INTEGER, corrida_id INTEGER, folio TEXT NOT NULL UNIQUE, ventana TEXT, cambio TEXT,
    archivo TEXT NOT NULL, ruta TEXT NOT NULL, bytes INTEGER, sha256 TEXT NOT NULL, huella_datos TEXT, firma_id INTEGER,
    servidores INTEGER, resultado TEXT, por TEXT, fecha TEXT NOT NULL, sello TEXT
);
CREATE TABLE IF NOT EXISTS parches_ajustes (cuenta_id INTEGER PRIMARY KEY REFERENCES cuentas(id) ON DELETE CASCADE, datos TEXT NOT NULL);   -- JSON: formato del reporte

-- Software instalado (2026-12-16): la lista completa de paquetes y programas de cada servidor, contra la política (permitido / no permitido)
CREATE TABLE IF NOT EXISTS sw_escaneos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    servidor_id INTEGER NOT NULL REFERENCES servidores(id) ON DELETE CASCADE,
    corrida_id INTEGER, host TEXT, fecha TEXT DEFAULT (datetime('now','localtime')),
    estado TEXT NOT NULL DEFAULT 'ok', error TEXT, so TEXT, gestor TEXT,       -- gestor: rpm | dpkg | windows
    total INTEGER DEFAULT 0, altas INTEGER DEFAULT 0, bajas INTEGER DEFAULT 0, versiones INTEGER DEFAULT 0
);
CREATE INDEX IF NOT EXISTS ix_sw_esc ON sw_escaneos (cuenta_id, servidor_id, id);
CREATE TABLE IF NOT EXISTS sw_catalogo (             -- cada software distinto de la cuenta, una sola vez, con su clasificación
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    sistema TEXT NOT NULL, nombre TEXT NOT NULL, editor TEXT NOT NULL DEFAULT '',
    estado TEXT NOT NULL DEFAULT 'revisar', regla_id INTEGER,                  -- revisar | permitido | no_permitido
    UNIQUE (cuenta_id, sistema, nombre, editor)
);
CREATE TABLE IF NOT EXISTS sw_instalado (            -- lo instalado HOY (último escaneo bueno de cada servidor)
    servidor_id INTEGER NOT NULL REFERENCES servidores(id) ON DELETE CASCADE,
    catalogo_id INTEGER NOT NULL REFERENCES sw_catalogo(id) ON DELETE CASCADE,
    version TEXT, arch TEXT, instalado_en TEXT, origen TEXT, ruta TEXT
);
CREATE INDEX IF NOT EXISTS ix_sw_ins_srv ON sw_instalado (servidor_id, catalogo_id);
CREATE INDEX IF NOT EXISTS ix_sw_ins_cat ON sw_instalado (catalogo_id, servidor_id);
CREATE TABLE IF NOT EXISTS sw_cambios (              -- qué se instaló, se quitó o cambió de versión entre escaneos
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    servidor_id INTEGER NOT NULL REFERENCES servidores(id) ON DELETE CASCADE,
    escaneo_id INTEGER, catalogo_id INTEGER, fecha TEXT DEFAULT (datetime('now','localtime')),
    tipo TEXT NOT NULL, nombre TEXT NOT NULL, editor TEXT, antes TEXT, despues TEXT          -- tipo: alta | baja | version
);
CREATE INDEX IF NOT EXISTS ix_sw_cam ON sw_cambios (cuenta_id, fecha);
CREATE INDEX IF NOT EXISTS ix_sw_cam_srv ON sw_cambios (servidor_id, id);
CREATE TABLE IF NOT EXISTS sw_reglas (               -- la política. Si chocan dos reglas, gana «no permitido»
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    decision TEXT NOT NULL, sistema TEXT NOT NULL DEFAULT 'todos', patron TEXT NOT NULL DEFAULT '', editor TEXT NOT NULL DEFAULT '', motivo TEXT,
    creado_por TEXT, creado_en TEXT DEFAULT (datetime('now','localtime')),
    UNIQUE (cuenta_id, decision, sistema, patron, editor)
);
CREATE TABLE IF NOT EXISTS sw_excepciones (          -- software no permitido que se acepta en un servidor hasta una fecha
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    servidor_id INTEGER NOT NULL REFERENCES servidores(id) ON DELETE CASCADE,
    catalogo_id INTEGER NOT NULL REFERENCES sw_catalogo(id) ON DELETE CASCADE,
    motivo TEXT NOT NULL, folio TEXT, vence TEXT NOT NULL, creado_por TEXT, creado_en TEXT DEFAULT (datetime('now','localtime')),
    UNIQUE (servidor_id, catalogo_id)
);

-- Ajustes generales de la aplicación (tema global, temas ocultos, pie de los reportes)
CREATE TABLE IF NOT EXISTS app_ajustes (clave TEXT PRIMARY KEY, valor TEXT NOT NULL, cambiado_por TEXT, cambiado_en TEXT DEFAULT (datetime('now','localtime')));

-- Nomenclatura de hostnames (2026-12-17): esquemas editables por cuenta, registro de nombres reservados/asignados/dados de baja e historial
CREATE TABLE IF NOT EXISTS nomen_esquemas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    nombre TEXT NOT NULL,
    descripcion TEXT,
    definicion TEXT NOT NULL,         -- JSON: {segmentos:[{clave,nombre,tipo:lista|numero|texto,valores:[{c,d}],ancho,rangos:[{desde,hasta,d}]}], alcance:[claves]}
    activo INTEGER NOT NULL DEFAULT 1, -- inactivo = solo sirve para leer nombres viejos; el generador no lo ofrece
    orden INTEGER NOT NULL DEFAULT 0,
    creado_en TEXT DEFAULT (datetime('now','localtime')),
    actualizado_en TEXT, actualizado_por TEXT,
    UNIQUE (cuenta_id, nombre)
);
CREATE TABLE IF NOT EXISTS nomen_registros (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    hostname TEXT NOT NULL COLLATE NOCASE,
    esquema_id INTEGER REFERENCES nomen_esquemas(id) ON DELETE SET NULL,
    valores TEXT,                     -- JSON clave => código, como se leyó del nombre
    estado TEXT NOT NULL DEFAULT 'asignado' CHECK (estado IN ('reservado','asignado','baja')),
    grupo TEXT,                       -- sitio, hoja o como se quieran agrupar
    descripcion TEXT, ticket TEXT, solicitante TEXT, notas TEXT,
    creado_en TEXT DEFAULT (datetime('now','localtime')), creado_por TEXT,
    actualizado_en TEXT, actualizado_por TEXT,
    UNIQUE (cuenta_id, hostname)
);
CREATE INDEX IF NOT EXISTS ix_nomen_reg_cuenta ON nomen_registros(cuenta_id, estado);
CREATE TABLE IF NOT EXISTS nomen_historial (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    registro_id INTEGER,              -- sin FK: el historial se queda aunque se borre el registro
    hostname TEXT NOT NULL,
    accion TEXT NOT NULL,             -- alta, reserva, cambio, baja, reactivado, borrado, importado
    detalle TEXT,
    usuario TEXT,
    en TEXT DEFAULT (datetime('now','localtime'))
);
CREATE INDEX IF NOT EXISTS ix_nomen_hist ON nomen_historial(cuenta_id, id);

-- 2026-12-19: hosts ESXi con su arranque (runtime.bootTime). Si cambia entre barridos, el host se reinició (PSOD, reinicio ordenado…)
CREATE TABLE IF NOT EXISTS hosts_esx (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    vcenter_id INTEGER NOT NULL REFERENCES vcenters(id) ON DELETE CASCADE,
    moref TEXT NOT NULL, nombre TEXT, cluster TEXT,
    arranque TEXT,                    -- fecha local del último arranque
    conexion TEXT, power TEXT, mantenimiento INTEGER DEFAULT 0, estado TEXT,
    fabricante TEXT, modelo TEXT, version TEXT,
    visto_en TEXT, desaparecido_en TEXT,
    UNIQUE (vcenter_id, moref)
);
CREATE TABLE IF NOT EXISTS reinicios_esx (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL REFERENCES cuentas(id) ON DELETE CASCADE,
    vcenter_id INTEGER NOT NULL REFERENCES vcenters(id) ON DELETE CASCADE,
    host_id INTEGER REFERENCES hosts_esx(id) ON DELETE SET NULL,
    host_nombre TEXT, cluster TEXT,
    arranque_antes TEXT, arranque TEXT NOT NULL,   -- fechas locales
    caida_en TEXT,                    -- primer aviso (no responde / apagado / mantenimiento) antes del arranque
    causa TEXT,                       -- psod | ordenado | sin_aviso | sin_dato
    usuario TEXT,                     -- quién lo pidió (reinicio ordenado)
    vms_ha INTEGER DEFAULT 0, vms_ha_lista TEXT,   -- VMs que vSphere HA reinició en otro host (JSON)
    eventos TEXT,                     -- JSON con los eventos que lo explican
    corrida_id INTEGER, detectado_en TEXT,
    UNIQUE (vcenter_id, host_nombre, arranque)
);
CREATE INDEX IF NOT EXISTS ix_reinicios_esx ON reinicios_esx (cuenta_id, arranque);
