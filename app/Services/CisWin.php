<?php
namespace App\Services;

use App\Core\Database as DB;

/**
 * CIS / hardening de Windows Server (motor «windows» de Cumplimiento). SOLO LECTURA: ansible/cis/cis_windows.ps1 lee la política
 * de seguridad (secedit), la auditoría avanzada (auditpol), valores del registro, el firewall y SMBv1; aquí se evalúa cada control.
 * Es una selección de las recomendaciones del CIS Benchmark de Windows Server, Nivel 1 (servidor miembro), con IDs propios de
 * Shikata (no la numeración oficial). Se evalúa el valor EFECTIVO: si una directiva no está configurada vale el valor por omisión
 * de Windows (y así se dice en «actual»). Los controladores de dominio usan otro perfil: sus derechos de usuario salen «a revisar».
 * Las filas van a csd_resultados con el mismo formato que OpenSCAP, así que se reusan el % , las exclusiones, las vistas y los reportes.
 */
final class CisWin
{
    public const CLAVE = 'cis-win-l1';
    private const LSA = 'HKLM:\SYSTEM\CurrentControlSet\Control\Lsa';
    private const POL = 'HKLM:\SOFTWARE\Microsoft\Windows\CurrentVersion\Policies\System';
    private const WKS = 'HKLM:\SYSTEM\CurrentControlSet\Services\LanmanWorkstation\Parameters';
    private const SRV = 'HKLM:\SYSTEM\CurrentControlSet\Services\LanmanServer\Parameters';
    private const NETL = 'HKLM:\SYSTEM\CurrentControlSet\Services\Netlogon\Parameters';
    private const TS = 'HKLM:\SOFTWARE\Policies\Microsoft\Windows NT\Terminal Services';
    private const RDP = 'HKLM:\SYSTEM\CurrentControlSet\Control\Terminal Server\WinStations\RDP-Tcp';
    private const WRS = 'HKLM:\SOFTWARE\Policies\Microsoft\Windows\WinRM\Service';
    private const WRC = 'HKLM:\SOFTWARE\Policies\Microsoft\Windows\WinRM\Client';
    private const EVP = 'HKLM:\SOFTWARE\Policies\Microsoft\Windows\EventLog';
    private const EVL = 'HKLM:\SYSTEM\CurrentControlSet\Services\EventLog';

    /** SIDs conocidos → nombre para mostrar */
    public const SIDS = [
        'S-1-5-32-544' => 'Administradores', 'S-1-5-32-545' => 'Usuarios', 'S-1-5-32-546' => 'Invitados', 'S-1-5-32-551' => 'Operadores de copia de seguridad',
        'S-1-5-32-555' => 'Usuarios de Escritorio remoto', 'S-1-5-32-568' => 'IIS_IUSRS', 'S-1-5-19' => 'SERVICIO LOCAL', 'S-1-5-20' => 'SERVICIO DE RED',
        'S-1-5-6' => 'SERVICE', 'S-1-5-11' => 'Usuarios autentificados', 'S-1-1-0' => 'Todos', 'S-1-5-113' => 'Cuenta local',
        'S-1-5-114' => 'Cuenta local y miembro de Administradores', 'S-1-5-80-0' => 'Todos los servicios', 'S-1-5-9' => 'Controladores de dominio de empresa',
    ];

    private const ADM = ['S-1-5-32-544'];
    private const GPO_PW = 'GPO: Configuración del equipo › Directivas › Configuración de Windows › Configuración de seguridad › Directivas de cuenta';
    private const GPO_UR = 'GPO: … › Configuración de seguridad › Directivas locales › Asignación de derechos de usuario › ';
    private const GPO_SO = 'GPO: … › Configuración de seguridad › Directivas locales › Opciones de seguridad › ';
    private const GPO_AU = 'GPO: … › Configuración de seguridad › Configuración de directiva de auditoría avanzada › ';
    private const GPO_AT = 'GPO: Configuración del equipo › Directivas › Plantillas administrativas › ';

    /**
     * [id, sección, título, fuente, regla, remediación]
     * fuente: ['sa', clave] política de cuenta · ['ur', privilegio] derecho de usuario · ['reg', ruta, valor, omisión|null(, ruta alterna)] ·
     *         ['aud', GUID] auditoría · ['fw', perfil] · ['log', registro] tamaño en KB · ['smb1']
     * regla: ['>=', n] · ['<=', n] · ['=', v] · ['entre', a, b] · ['vacio'] · ['solo', [SID…]] · ['incluye', [SID…]] · ['aud', 'S'|'F'|'SF'] · ['no_es', [nombres]]
     */
    public static function controles(): array
    {
        $pw = self::GPO_PW; $ur = self::GPO_UR; $so = self::GPO_SO; $au = self::GPO_AU; $at = self::GPO_AT;
        $c = [
            // 1 · Directivas de cuenta
            ['W1.01', '1 Directivas de cuenta', 'Exigir historial de contraseñas: 24 o más', ['sa', 'PasswordHistorySize'], ['>=', 24], "$pw › Directiva de contraseñas › Exigir historial de contraseñas = 24"],
            ['W1.02', '1 Directivas de cuenta', 'Vigencia máxima de la contraseña: 365 días o menos (no 0)', ['sa', 'MaximumPasswordAge'], ['entre', 1, 365], "$pw › Directiva de contraseñas › Vigencia máxima = 365 o menos"],
            ['W1.03', '1 Directivas de cuenta', 'Vigencia mínima de la contraseña: 1 día o más', ['sa', 'MinimumPasswordAge'], ['>=', 1], "$pw › Directiva de contraseñas › Vigencia mínima = 1"],
            ['W1.04', '1 Directivas de cuenta', 'Longitud mínima de la contraseña: 14 o más', ['sa', 'MinimumPasswordLength'], ['>=', 14], "$pw › Directiva de contraseñas › Longitud mínima = 14"],
            ['W1.05', '1 Directivas de cuenta', 'La contraseña debe cumplir los requisitos de complejidad', ['sa', 'PasswordComplexity'], ['=', 1], "$pw › Directiva de contraseñas › Requisitos de complejidad = Habilitada"],
            ['W1.06', '1 Directivas de cuenta', 'No almacenar contraseñas con cifrado reversible', ['sa', 'ClearTextPassword'], ['=', 0], "$pw › Directiva de contraseñas › Cifrado reversible = Deshabilitada"],
            ['W1.07', '1 Directivas de cuenta', 'Duración del bloqueo de cuenta: 15 minutos o más', ['sa', 'LockoutDuration'], ['>=', 15], "$pw › Directiva de bloqueo de cuenta › Duración del bloqueo = 15"],
            ['W1.08', '1 Directivas de cuenta', 'Umbral de bloqueo de cuenta: de 1 a 5 intentos', ['sa', 'LockoutBadCount'], ['entre', 1, 5], "$pw › Directiva de bloqueo de cuenta › Umbral = 5 o menos (no 0)"],
            ['W1.09', '1 Directivas de cuenta', 'Restablecer el contador de bloqueo: 15 minutos o más', ['sa', 'ResetLockoutCount'], ['>=', 15], "$pw › Directiva de bloqueo de cuenta › Restablecer contador = 15"],
            ['W1.10', '1 Directivas de cuenta', 'Permitir longitudes mínimas de contraseña mayores a 14 (relajar el límite)', ['reg', 'HKLM:\SYSTEM\CurrentControlSet\Control\SAM', 'RelaxMinimumPasswordLengthLimits', 0], ['=', 1], "$pw › Directiva de contraseñas › Relajar los límites de longitud mínima = Habilitada"],
            // 2.2 · Derechos de usuario
            ['W2.2.01', '2.2 Asignación de derechos de usuario', 'Tener acceso al administrador de credenciales como un llamador de confianza: nadie', ['ur', 'SeTrustedCredManAccessPrivilege'], ['vacio'], "{$ur}Tener acceso al administrador de credenciales… = (nadie)"],
            ['W2.2.02', '2.2 Asignación de derechos de usuario', 'Tener acceso a este equipo desde la red: solo Administradores y Usuarios autentificados', ['ur', 'SeNetworkLogonRight'], ['solo', ['S-1-5-32-544', 'S-1-5-11']], "{$ur}Tener acceso a este equipo desde la red = Administradores, Usuarios autentificados"],
            ['W2.2.03', '2.2 Asignación de derechos de usuario', 'Actuar como parte del sistema operativo: nadie', ['ur', 'SeTcbPrivilege'], ['vacio'], "{$ur}Actuar como parte del sistema operativo = (nadie)"],
            ['W2.2.04', '2.2 Asignación de derechos de usuario', 'Ajustar las cuotas de memoria de un proceso: Administradores, SERVICIO LOCAL, SERVICIO DE RED', ['ur', 'SeIncreaseQuotaPrivilege'], ['solo', ['S-1-5-32-544', 'S-1-5-19', 'S-1-5-20']], "{$ur}Ajustar las cuotas de memoria para un proceso"],
            ['W2.2.05', '2.2 Asignación de derechos de usuario', 'Permitir el inicio de sesión local: solo Administradores', ['ur', 'SeInteractiveLogonRight'], ['solo', self::ADM], "{$ur}Permitir el inicio de sesión local = Administradores"],
            ['W2.2.06', '2.2 Asignación de derechos de usuario', 'Permitir inicio de sesión por Escritorio remoto: Administradores y Usuarios de Escritorio remoto', ['ur', 'SeRemoteInteractiveLogonRight'], ['solo', ['S-1-5-32-544', 'S-1-5-32-555']], "{$ur}Permitir inicio de sesión a través de Servicios de Escritorio remoto"],
            ['W2.2.07', '2.2 Asignación de derechos de usuario', 'Hacer copias de seguridad de archivos y directorios: solo Administradores', ['ur', 'SeBackupPrivilege'], ['solo', self::ADM], "{$ur}Hacer copias de seguridad de archivos y directorios = Administradores"],
            ['W2.2.08', '2.2 Asignación de derechos de usuario', 'Cambiar la hora del sistema: Administradores y SERVICIO LOCAL', ['ur', 'SeSystemtimePrivilege'], ['solo', ['S-1-5-32-544', 'S-1-5-19']], "{$ur}Cambiar la hora del sistema"],
            ['W2.2.09', '2.2 Asignación de derechos de usuario', 'Crear un archivo de paginación: solo Administradores', ['ur', 'SeCreatePagefilePrivilege'], ['solo', self::ADM], "{$ur}Crear un archivo de paginación = Administradores"],
            ['W2.2.10', '2.2 Asignación de derechos de usuario', 'Crear un objeto token: nadie', ['ur', 'SeCreateTokenPrivilege'], ['vacio'], "{$ur}Crear un objeto token = (nadie)"],
            ['W2.2.11', '2.2 Asignación de derechos de usuario', 'Crear objetos compartidos permanentes: nadie', ['ur', 'SeCreatePermanentPrivilege'], ['vacio'], "{$ur}Crear objetos compartidos permanentes = (nadie)"],
            ['W2.2.12', '2.2 Asignación de derechos de usuario', 'Depurar programas: solo Administradores', ['ur', 'SeDebugPrivilege'], ['solo', self::ADM], "{$ur}Depurar programas = Administradores"],
            ['W2.2.13', '2.2 Asignación de derechos de usuario', 'Denegar el acceso desde la red a este equipo: incluye Invitados', ['ur', 'SeDenyNetworkLogonRight'], ['incluye', ['S-1-5-32-546']], "{$ur}Denegar el acceso desde la red a este equipo = Invitados, Cuenta local y miembro de Administradores"],
            ['W2.2.14', '2.2 Asignación de derechos de usuario', 'Denegar el inicio de sesión como trabajo por lotes: incluye Invitados', ['ur', 'SeDenyBatchLogonRight'], ['incluye', ['S-1-5-32-546']], "{$ur}Denegar el inicio de sesión como trabajo por lotes = Invitados"],
            ['W2.2.15', '2.2 Asignación de derechos de usuario', 'Denegar el inicio de sesión como servicio: incluye Invitados', ['ur', 'SeDenyServiceLogonRight'], ['incluye', ['S-1-5-32-546']], "{$ur}Denegar el inicio de sesión como servicio = Invitados"],
            ['W2.2.16', '2.2 Asignación de derechos de usuario', 'Denegar el inicio de sesión local: incluye Invitados', ['ur', 'SeDenyInteractiveLogonRight'], ['incluye', ['S-1-5-32-546']], "{$ur}Denegar el inicio de sesión localmente = Invitados"],
            ['W2.2.17', '2.2 Asignación de derechos de usuario', 'Denegar el inicio de sesión por Escritorio remoto: incluye Invitados', ['ur', 'SeDenyRemoteInteractiveLogonRight'], ['incluye', ['S-1-5-32-546']], "{$ur}Denegar inicio de sesión a través de Servicios de Escritorio remoto = Invitados, Cuenta local"],
            ['W2.2.18', '2.2 Asignación de derechos de usuario', 'Forzar el apagado desde un sistema remoto: solo Administradores', ['ur', 'SeRemoteShutdownPrivilege'], ['solo', self::ADM], "{$ur}Forzar el apagado desde un sistema remoto = Administradores"],
            ['W2.2.19', '2.2 Asignación de derechos de usuario', 'Generar auditorías de seguridad: SERVICIO LOCAL y SERVICIO DE RED', ['ur', 'SeAuditPrivilege'], ['solo', ['S-1-5-19', 'S-1-5-20']], "{$ur}Generar auditorías de seguridad"],
            ['W2.2.20', '2.2 Asignación de derechos de usuario', 'Suplantar a un cliente tras la autenticación: Administradores, SERVICIO LOCAL, SERVICIO DE RED, SERVICE', ['ur', 'SeImpersonatePrivilege'], ['solo', ['S-1-5-32-544', 'S-1-5-19', 'S-1-5-20', 'S-1-5-6', 'S-1-5-32-568']], "{$ur}Suplantar a un cliente tras la autenticación (IIS_IUSRS solo si tiene IIS)"],
            ['W2.2.21', '2.2 Asignación de derechos de usuario', 'Cargar y descargar controladores de dispositivo: solo Administradores', ['ur', 'SeLoadDriverPrivilege'], ['solo', self::ADM], "{$ur}Cargar y descargar controladores de dispositivo = Administradores"],
            ['W2.2.22', '2.2 Asignación de derechos de usuario', 'Bloquear páginas en la memoria: nadie', ['ur', 'SeLockMemoryPrivilege'], ['vacio'], "{$ur}Bloquear páginas en la memoria = (nadie; SQL Server puede requerirlo: exclúyelo si aplica)"],
            ['W2.2.23', '2.2 Asignación de derechos de usuario', 'Administrar registro de seguridad y auditoría: solo Administradores', ['ur', 'SeSecurityPrivilege'], ['solo', self::ADM], "{$ur}Administrar registro de seguridad y auditoría = Administradores"],
            ['W2.2.24', '2.2 Asignación de derechos de usuario', 'Restaurar archivos y directorios: solo Administradores', ['ur', 'SeRestorePrivilege'], ['solo', self::ADM], "{$ur}Restaurar archivos y directorios = Administradores"],
            ['W2.2.25', '2.2 Asignación de derechos de usuario', 'Apagar el sistema: solo Administradores', ['ur', 'SeShutdownPrivilege'], ['solo', self::ADM], "{$ur}Apagar el sistema = Administradores"],
            ['W2.2.26', '2.2 Asignación de derechos de usuario', 'Tomar posesión de archivos y otros objetos: solo Administradores', ['ur', 'SeTakeOwnershipPrivilege'], ['solo', self::ADM], "{$ur}Tomar posesión de archivos y otros objetos = Administradores"],
            // 2.3 · Opciones de seguridad
            ['W2.3.01', '2.3 Opciones de seguridad', 'Cuenta Invitado deshabilitada', ['sa', 'EnableGuestAccount'], ['=', 0], "{$so}Cuentas: estado de la cuenta de invitado = Deshabilitada"],
            ['W2.3.02', '2.3 Opciones de seguridad', 'Cuentas locales con contraseña en blanco: solo inicio de sesión en consola', ['reg', self::LSA, 'LimitBlankPasswordUse', 1], ['=', 1], "{$so}Cuentas: limitar el uso de cuentas locales con contraseña en blanco… = Habilitada"],
            ['W2.3.03', '2.3 Opciones de seguridad', 'Cuenta de administrador renombrada', ['sa', 'NewAdministratorName'], ['no_es', ['Administrator', 'Administrador']], "{$so}Cuentas: cambiar el nombre de la cuenta de administrador"],
            ['W2.3.04', '2.3 Opciones de seguridad', 'Cuenta de invitado renombrada', ['sa', 'NewGuestName'], ['no_es', ['Guest', 'Invitado']], "{$so}Cuentas: cambiar el nombre de la cuenta de invitado"],
            ['W2.3.05', '2.3 Opciones de seguridad', 'Forzar la configuración de subcategorías de auditoría sobre las categorías', ['reg', self::LSA, 'SCENoApplyLegacyAuditPolicy', 1], ['=', 1], "{$so}Auditoría: forzar la configuración de subcategorías… = Habilitada"],
            ['W2.3.06', '2.3 Opciones de seguridad', 'Canal seguro: cifrar o firmar siempre', ['reg', self::NETL, 'RequireSignOrSeal', 1], ['=', 1], "{$so}Miembro de dominio: cifrar o firmar digitalmente datos de un canal seguro (siempre) = Habilitada"],
            ['W2.3.07', '2.3 Opciones de seguridad', 'Canal seguro: cifrar cuando sea posible', ['reg', self::NETL, 'SealSecureChannel', 1], ['=', 1], "{$so}Miembro de dominio: cifrar digitalmente datos de un canal seguro (cuando sea posible) = Habilitada"],
            ['W2.3.08', '2.3 Opciones de seguridad', 'Canal seguro: firmar cuando sea posible', ['reg', self::NETL, 'SignSecureChannel', 1], ['=', 1], "{$so}Miembro de dominio: firmar digitalmente datos de un canal seguro (cuando sea posible) = Habilitada"],
            ['W2.3.09', '2.3 Opciones de seguridad', 'Miembro de dominio: no deshabilitar el cambio de contraseña de la cuenta de equipo', ['reg', self::NETL, 'DisablePasswordChange', 0], ['=', 0], "{$so}Miembro de dominio: deshabilitar los cambios de contraseña de cuentas de equipo = Deshabilitada"],
            ['W2.3.10', '2.3 Opciones de seguridad', 'Miembro de dominio: requerir clave de sesión segura (128 bits)', ['reg', self::NETL, 'RequireStrongKey', 1], ['=', 1], "{$so}Miembro de dominio: requerir clave de sesión segura (Windows 2000 o posterior) = Habilitada"],
            ['W2.3.11', '2.3 Opciones de seguridad', 'Inicio de sesión: no mostrar el último usuario', ['reg', self::POL, 'DontDisplayLastUserName', 0], ['=', 1], "{$so}Inicio de sesión interactivo: no mostrar el último inicio de sesión = Habilitada"],
            ['W2.3.12', '2.3 Opciones de seguridad', 'Límite de inactividad del equipo: 900 segundos o menos (no 0)', ['reg', self::POL, 'InactivityTimeoutSecs', null], ['entre', 1, 900], "{$so}Inicio de sesión interactivo: límite de inactividad de equipo = 900"],
            ['W2.3.13', '2.3 Opciones de seguridad', 'Aviso legal al iniciar sesión (texto)', ['reg', self::POL, 'LegalNoticeText', null], ['no_vacio'], "{$so}Inicio de sesión interactivo: texto del mensaje para los usuarios…"],
            ['W2.3.14', '2.3 Opciones de seguridad', 'Cliente SMB: firmar siempre las comunicaciones', ['reg', self::WKS, 'RequireSecuritySignature', 0], ['=', 1], "{$so}Cliente de redes de Microsoft: firmar digitalmente las comunicaciones (siempre) = Habilitada"],
            ['W2.3.15', '2.3 Opciones de seguridad', 'Cliente SMB: no enviar contraseñas sin cifrar a servidores SMB de terceros', ['reg', self::WKS, 'EnablePlainTextPassword', 0], ['=', 0], "{$so}Cliente de redes de Microsoft: enviar contraseña sin cifrar… = Deshabilitada"],
            ['W2.3.16', '2.3 Opciones de seguridad', 'Servidor SMB: firmar siempre las comunicaciones', ['reg', self::SRV, 'RequireSecuritySignature', 0], ['=', 1], "{$so}Servidor de red de Microsoft: firmar digitalmente las comunicaciones (siempre) = Habilitada"],
            ['W2.3.17', '2.3 Opciones de seguridad', 'Servidor SMB: firmar si el cliente lo permite', ['reg', self::SRV, 'EnableSecuritySignature', 0], ['=', 1], "{$so}Servidor de red de Microsoft: firmar digitalmente las comunicaciones (si el cliente lo permite) = Habilitada"],
            ['W2.3.18', '2.3 Opciones de seguridad', 'No permitir la traducción anónima de SID/nombre', ['sa', 'LSAAnonymousNameLookup'], ['=', 0], "{$so}Acceso de red: permitir traducción SID/nombre anónima = Deshabilitada"],
            ['W2.3.19', '2.3 Opciones de seguridad', 'No permitir la enumeración anónima de cuentas SAM', ['reg', self::LSA, 'RestrictAnonymousSAM', 1], ['=', 1], "{$so}Acceso de red: no permitir enumeraciones anónimas de cuentas SAM = Habilitada"],
            ['W2.3.20', '2.3 Opciones de seguridad', 'No permitir la enumeración anónima de cuentas SAM y recursos compartidos', ['reg', self::LSA, 'RestrictAnonymous', 0], ['=', 1], "{$so}Acceso de red: no permitir enumeraciones anónimas de cuentas y recursos compartidos SAM = Habilitada"],
            ['W2.3.21', '2.3 Opciones de seguridad', 'Los permisos de «Todos» no se aplican a usuarios anónimos', ['reg', self::LSA, 'EveryoneIncludesAnonymous', 0], ['=', 0], "{$so}Acceso de red: permitir la aplicación de los permisos Todos a los usuarios anónimos = Deshabilitada"],
            ['W2.3.22', '2.3 Opciones de seguridad', 'No almacenar el hash LAN Manager', ['reg', self::LSA, 'NoLMHash', 1], ['=', 1], "{$so}Seguridad de red: no almacenar valor de hash de LAN Manager en el próximo cambio de contraseña = Habilitada"],
            ['W2.3.23', '2.3 Opciones de seguridad', 'Nivel de autenticación de LAN Manager: solo NTLMv2, rechazar LM y NTLM', ['reg', self::LSA, 'LmCompatibilityLevel', 3], ['=', 5], "{$so}Seguridad de red: nivel de autenticación de LAN Manager = Enviar solo respuesta NTLMv2. Rechazar LM y NTLM"],
            ['W2.3.24', '2.3 Opciones de seguridad', 'NTLM SSP clientes: exigir NTLMv2 y cifrado de 128 bits', ['reg', self::LSA . '\MSV1_0', 'NTLMMinClientSec', 536870912], ['=', 537395200], "{$so}Seguridad de red: seguridad de sesión mínima para clientes NTLM SSP = Requerir NTLMv2 y cifrado de 128 bits"],
            ['W2.3.25', '2.3 Opciones de seguridad', 'NTLM SSP servidores: exigir NTLMv2 y cifrado de 128 bits', ['reg', self::LSA . '\MSV1_0', 'NTLMMinServerSec', 536870912], ['=', 537395200], "{$so}Seguridad de red: seguridad de sesión mínima para servidores NTLM SSP = Requerir NTLMv2 y cifrado de 128 bits"],
            ['W2.3.26', '2.3 Opciones de seguridad', 'UAC: modo de aprobación de administrador para el Administrador integrado', ['reg', self::POL, 'FilterAdministratorToken', 0], ['=', 1], "{$so}Control de cuentas de usuario: modo de aprobación de administrador para la cuenta predefinida Administrador = Habilitada"],
            ['W2.3.27', '2.3 Opciones de seguridad', 'UAC: pedir consentimiento a administradores en el escritorio seguro', ['reg', self::POL, 'ConsentPromptBehaviorAdmin', 5], ['entre', 1, 2], "{$so}Control de cuentas de usuario: comportamiento de la petición de elevación para administradores = Pedir consentimiento (o credenciales) en el escritorio seguro"],
            ['W2.3.28', '2.3 Opciones de seguridad', 'UAC: rechazar automáticamente la elevación para usuarios estándar', ['reg', self::POL, 'ConsentPromptBehaviorUser', 3], ['=', 0], "{$so}Control de cuentas de usuario: comportamiento de la petición de elevación para usuarios estándar = Rechazar automáticamente"],
            ['W2.3.29', '2.3 Opciones de seguridad', 'UAC: detectar instalaciones de aplicaciones y pedir elevación', ['reg', self::POL, 'EnableInstallerDetection', 1], ['=', 1], "{$so}Control de cuentas de usuario: detectar instalaciones de aplicaciones y pedir confirmación de elevación = Habilitada"],
            ['W2.3.30', '2.3 Opciones de seguridad', 'UAC: elevar solo aplicaciones UIAccess instaladas en ubicaciones seguras', ['reg', self::POL, 'EnableSecureUIAPaths', 1], ['=', 1], "{$so}Control de cuentas de usuario: elevar solo aplicaciones UIAccess instaladas en ubicaciones seguras = Habilitada"],
            ['W2.3.31', '2.3 Opciones de seguridad', 'UAC: ejecutar a todos los administradores en modo de aprobación (UAC encendido)', ['reg', self::POL, 'EnableLUA', 1], ['=', 1], "{$so}Control de cuentas de usuario: ejecutar todos los administradores en modo de aprobación de administrador = Habilitada"],
            ['W2.3.32', '2.3 Opciones de seguridad', 'UAC: cambiar al escritorio seguro al pedir elevación', ['reg', self::POL, 'PromptOnSecureDesktop', 1], ['=', 1], "{$so}Control de cuentas de usuario: cambiar al escritorio seguro cuando se pida confirmación de elevación = Habilitada"],
            ['W2.3.33', '2.3 Opciones de seguridad', 'UAC: virtualizar errores de escritura de archivo y registro', ['reg', self::POL, 'EnableVirtualization', 1], ['=', 1], "{$so}Control de cuentas de usuario: virtualizar los errores de escritura de archivo y del Registro… = Habilitada"],
            // 9 · Firewall
            ['W9.01', '9 Firewall de Windows', 'Firewall encendido en el perfil de dominio', ['fw', 'Domain'], ['=', 1], 'GPO: … › Firewall de Windows Defender con seguridad avanzada › Perfil de dominio › Estado = Activado'],
            ['W9.02', '9 Firewall de Windows', 'Firewall encendido en el perfil privado', ['fw', 'Private'], ['=', 1], 'GPO: … › Firewall de Windows Defender con seguridad avanzada › Perfil privado › Estado = Activado'],
            ['W9.03', '9 Firewall de Windows', 'Firewall encendido en el perfil público', ['fw', 'Public'], ['=', 1], 'GPO: … › Firewall de Windows Defender con seguridad avanzada › Perfil público › Estado = Activado'],
        ];
        // 17 · Auditoría avanzada: [GUID, nombre, S|F|SF, ruta GPO]
        $aud = [
            ['0CCE923F', 'Validación de credenciales', 'SF', 'Inicio de sesión de cuenta'], ['0CCE9239', 'Administración de grupos de aplicaciones', 'SF', 'Administración de cuentas'],
            ['0CCE9237', 'Administración de grupos de seguridad', 'S', 'Administración de cuentas'], ['0CCE9235', 'Administración de cuentas de usuario', 'SF', 'Administración de cuentas'],
            ['0CCE9248', 'Actividad PNP', 'S', 'Seguimiento detallado'], ['0CCE922B', 'Creación del proceso', 'S', 'Seguimiento detallado'],
            ['0CCE9217', 'Bloqueo de cuenta', 'F', 'Inicio y cierre de sesión'], ['0CCE9249', 'Pertenencia a grupos', 'S', 'Inicio y cierre de sesión'],
            ['0CCE9216', 'Cerrar sesión', 'S', 'Inicio y cierre de sesión'], ['0CCE9215', 'Inicio de sesión', 'SF', 'Inicio y cierre de sesión'],
            ['0CCE921C', 'Otros eventos de inicio y cierre de sesión', 'SF', 'Inicio y cierre de sesión'], ['0CCE921B', 'Inicio de sesión especial', 'S', 'Inicio y cierre de sesión'],
            ['0CCE9244', 'Recurso compartido de archivos detallado', 'F', 'Acceso a objetos'], ['0CCE9224', 'Recurso compartido de archivos', 'SF', 'Acceso a objetos'],
            ['0CCE9227', 'Otros eventos de acceso a objetos', 'SF', 'Acceso a objetos'], ['0CCE9245', 'Almacenamiento extraíble', 'SF', 'Acceso a objetos'],
            ['0CCE922F', 'Cambio en la directiva de auditoría', 'S', 'Cambio de directiva'], ['0CCE9230', 'Cambio de la directiva de autenticación', 'S', 'Cambio de directiva'],
            ['0CCE9231', 'Cambio de la directiva de autorización', 'S', 'Cambio de directiva'], ['0CCE9232', 'Cambio de directiva de nivel de regla de MPSSVC', 'SF', 'Cambio de directiva'],
            ['0CCE9234', 'Otros eventos de cambio de directiva', 'F', 'Cambio de directiva'], ['0CCE9228', 'Uso de privilegio confidencial', 'SF', 'Uso de privilegios'],
            ['0CCE9213', 'Controlador IPsec', 'SF', 'Sistema'], ['0CCE9214', 'Otros eventos de sistema', 'SF', 'Sistema'],
            ['0CCE9210', 'Cambio de estado de seguridad', 'S', 'Sistema'], ['0CCE9211', 'Extensión del sistema de seguridad', 'S', 'Sistema'],
            ['0CCE9212', 'Integridad del sistema', 'SF', 'Sistema'],
        ];
        $txt = ['S' => 'correcto', 'F' => 'error', 'SF' => 'correcto y error'];
        foreach ($aud as $i => [$g, $n, $r, $cat])
            $c[] = [sprintf('W17.%02d', $i + 1), '17 Directiva de auditoría avanzada', "Auditar «{$n}»: {$txt[$r]}", ['aud', "{{$g}-69AE-11D9-BED3-505054503030}"], ['aud', $r],
                "{$au}{$cat} › Auditar {$n} = " . ['S' => 'Correcto', 'F' => 'Error', 'SF' => 'Correcto y Error'][$r]];
        // 18 · Plantillas administrativas y registro de eventos
        array_push($c,
            ['W18.01', '18 Plantillas administrativas', 'WDigest: no guardar contraseñas en texto claro en memoria', ['reg', 'HKLM:\SYSTEM\CurrentControlSet\Control\SecurityProviders\WDigest', 'UseLogonCredential', 0], ['=', 0], "{$at}MS Security Guide › Autenticación WDigest = Deshabilitada"],
            ['W18.02', '18 Plantillas administrativas', 'SMBv1 deshabilitado en el servidor', ['smb1'], ['=', 0], "{$at}MS Security Guide › Configurar el servidor SMB v1 = Deshabilitado (o quitar la característica FS-SMB1)"],
            ['W18.03', '18 Plantillas administrativas', 'Controlador cliente SMBv1 deshabilitado', ['reg', 'HKLM:\SYSTEM\CurrentControlSet\Services\mrxsmb10', 'Start', 4], ['=', 4], "{$at}MS Security Guide › Configurar el controlador cliente SMB v1 = Deshabilitar controlador"],
            ['W18.04', '18 Plantillas administrativas', 'Aplicar restricciones de UAC a cuentas locales en inicios de sesión de red', ['reg', self::POL, 'LocalAccountTokenFilterPolicy', 0], ['=', 0], "{$at}MS Security Guide › Aplicar restricciones de UAC a cuentas locales en inicios de sesión de red = Habilitada"],
            ['W18.05', '18 Plantillas administrativas', 'Reproducción automática desactivada en todas las unidades', ['reg', 'HKLM:\SOFTWARE\Microsoft\Windows\CurrentVersion\Policies\Explorer', 'NoDriveTypeAutoRun', 145], ['=', 255], "{$at}Componentes de Windows › Directivas de reproducción automática › Desactivar reproducción automática = Todas las unidades"],
            ['W18.06', '18 Plantillas administrativas', 'Escritorio remoto: pedir siempre la contraseña al conectar', ['reg', self::TS, 'fPromptForPassword', 0], ['=', 1], "{$at}Componentes de Windows › Servicios de Escritorio remoto › Host de sesión › Seguridad › Solicitar siempre la contraseña = Habilitada"],
            ['W18.07', '18 Plantillas administrativas', 'Escritorio remoto: exigir comunicación RPC segura', ['reg', self::TS, 'fEncryptRPCTraffic', 0], ['=', 1], "{$at}… › Host de sesión › Seguridad › Requerir comunicación RPC segura = Habilitada"],
            ['W18.08', '18 Plantillas administrativas', 'Escritorio remoto: nivel de cifrado alto', ['reg', self::TS, 'MinEncryptionLevel', null, self::RDP], ['=', 3], "{$at}… › Host de sesión › Seguridad › Establecer nivel de cifrado de conexión de cliente = Nivel alto"],
            ['W18.09', '18 Plantillas administrativas', 'Escritorio remoto: autenticación a nivel de red (NLA)', ['reg', self::TS, 'UserAuthentication', null, self::RDP], ['=', 1], "{$at}… › Host de sesión › Seguridad › Requerir autenticación de usuario para conexiones remotas mediante NLA = Habilitada"],
            ['W18.10', '18 Plantillas administrativas', 'Escritorio remoto: capa de seguridad SSL (TLS)', ['reg', self::TS, 'SecurityLayer', null, self::RDP], ['=', 2], "{$at}… › Host de sesión › Seguridad › Requerir el uso de una capa de seguridad específica = SSL"],
            ['W18.11', '18 Plantillas administrativas', 'Escritorio remoto: no permitir redirección de unidades', ['reg', self::TS, 'fDisableCdm', 0], ['=', 1], "{$at}… › Host de sesión › Redirección de dispositivo y recursos › No permitir la redirección de unidades = Habilitada"],
            ['W18.12', '18 Plantillas administrativas', 'WinRM servicio: no permitir autenticación básica', ['reg', self::WRS, 'AllowBasic', 0], ['=', 0], "{$at}Componentes de Windows › Administración remota de Windows › Servicio WinRM › Permitir autenticación básica = Deshabilitada"],
            ['W18.13', '18 Plantillas administrativas', 'WinRM servicio: no permitir tráfico sin cifrar', ['reg', self::WRS, 'AllowUnencryptedTraffic', 0], ['=', 0], "{$at}… › Servicio WinRM › Permitir tráfico sin cifrar = Deshabilitada"],
            ['W18.14', '18 Plantillas administrativas', 'WinRM servicio: no guardar credenciales RunAs', ['reg', self::WRS, 'DisableRunAs', 0], ['=', 1], "{$at}… › Servicio WinRM › No permitir que WinRM almacene credenciales RunAs = Habilitada"],
            ['W18.15', '18 Plantillas administrativas', 'WinRM cliente: no permitir autenticación básica', ['reg', self::WRC, 'AllowBasic', 0], ['=', 0], "{$at}… › Cliente WinRM › Permitir autenticación básica = Deshabilitada"],
            ['W18.16', '18 Plantillas administrativas', 'WinRM cliente: no permitir tráfico sin cifrar', ['reg', self::WRC, 'AllowUnencryptedTraffic', 0], ['=', 0], "{$at}… › Cliente WinRM › Permitir tráfico sin cifrar = Deshabilitada"],
            ['W18.17', '18 Plantillas administrativas', 'WinRM cliente: no permitir autenticación Digest', ['reg', self::WRC, 'AllowDigest', 1], ['=', 0], "{$at}… › Cliente WinRM › No permitir autenticación implícita (Digest) = Habilitada"],
            ['W18.18', '18 Plantillas administrativas', 'PowerShell: registro de bloques de script', ['reg', 'HKLM:\SOFTWARE\Policies\Microsoft\Windows\PowerShell\ScriptBlockLogging', 'EnableScriptBlockLogging', 0], ['=', 1], "{$at}Componentes de Windows › Windows PowerShell › Activar el registro de bloques de script de PowerShell = Habilitada"],
            ['W18.19', '18 Registro de eventos', 'Registro Aplicación: 32 768 KB o más', ['log', 'Application'], ['>=', 32768], "{$at}Componentes de Windows › Servicio de registro de eventos › Aplicación › Tamaño máximo = 32768"],
            ['W18.20', '18 Registro de eventos', 'Registro Seguridad: 196 608 KB o más', ['log', 'Security'], ['>=', 196608], "{$at}… › Servicio de registro de eventos › Seguridad › Tamaño máximo = 196608"],
            ['W18.21', '18 Registro de eventos', 'Registro Instalación: 32 768 KB o más', ['log', 'Setup'], ['>=', 32768], "{$at}… › Servicio de registro de eventos › Instalación › Tamaño máximo = 32768"],
            ['W18.22', '18 Registro de eventos', 'Registro Sistema: 32 768 KB o más', ['log', 'System'], ['>=', 32768], "{$at}… › Servicio de registro de eventos › Sistema › Tamaño máximo = 32768"],
        );
        return $c;
    }

    /** Lista de valores de registro que el PowerShell debe leer (ruta|nombre) */
    public static function registros(): array
    {
        $r = [];
        foreach (self::controles() as $c) {
            $f = $c[3];
            if ($f[0] === 'reg') { $r[] = "{$f[1]}|{$f[2]}"; if (!empty($f[4])) $r[] = "{$f[4]}|{$f[2]}"; }
            if ($f[0] === 'log') { $r[] = self::EVP . "\\{$f[1]}|MaxSize"; $r[] = self::EVL . "\\{$f[1]}|MaxSize"; }
            if ($f[0] === 'smb1') $r[] = self::SRV . '|SMB1';
        }
        return array_values(array_unique($r));
    }

    /**
     * El .ps1 completo: el fijo (secedit; auditpol, firewall y SMB) más los valores del registro en partes de 25, con las rutas abreviadas
     * (Y: = HKLM:\SYSTEM\CurrentControlSet\, W: = HKLM:\SOFTWARE\) para que cada parte quepa en la línea de cmd.exe. La última cierra con ##FIN.
     */
    public static function script(): string
    {
        $t = rtrim((string) file_get_contents(BASE_PATH . '/ansible/cis/cis_windows.ps1')) . "\n";
        $abr = fn($x) => str_replace(['HKLM:\SYSTEM\CurrentControlSet\\', 'HKLM:\SOFTWARE\\'], ['Y:', 'W:'], $x);
        $bloques = array_chunk(self::registros(), 25);
        foreach ($bloques as $i => $b) {
            $lista = implode(",", array_map(fn($x) => "'" . str_replace("'", "''", $abr($x)) . "'", $b));
            $t .= "#--- parte registro " . ($i + 1) . "\n\$ErrorActionPreference='SilentlyContinue'\n"
                . "function c(\$x){ (\"\$x\" -replace '[\\t\\r\\n]',' ').Trim() }\n"
                . ($i === 0 ? "'##REG'\n" : '')
                . "foreach (\$x in @($lista)) {\n"
                . "  \$q=(\$x -replace '^Y:','HKLM:\\SYSTEM\\CurrentControlSet\\' -replace '^W:','HKLM:\\SOFTWARE\\').Split('|'); \$n=\$q[0]+'|'+\$q[1]; \$k=Get-Item -LiteralPath \$q[0]\n"
                . "  if (-not \$k) { \"R`t\$n`t__NOKEY__\"; continue }\n"
                . "  \$v=\$k.GetValue(\$q[1], \$null)\n"
                . "  if (\$v -eq \$null) { \"R`t\$n`t__NOVAL__\" } elseif (\$v -is [array]) { \"R`t\$n`t\$(c (\$v -join ';'))\" } else { \"R`t\$n`t\$(c \$v)\" }\n}\n"
                . ($i === count($bloques) - 1 ? "'##FIN'\n" : '') . "exit 0\n";
        }
        return $t;
    }

    /** Salida cruda → [info, sa, ur, reg, aud, fw, smb] */
    public static function parsear(string $t): array
    {
        $d = ['h' => [], 'sa' => [], 'ur' => [], 'reg' => [], 'aud' => [], 'fw' => [], 'smb' => [], 'nom' => []];
        foreach (preg_split('/\r?\n/', $t) as $l) {
            $c = explode("\t", rtrim($l, "\r"));
            switch ($c[0]) {
                case 'H': $d['h'][$c[1] ?? ''] = $c[2] ?? ''; break;
                case 'S': if (($c[1] ?? '') === 'System Access') $d['sa'][$c[2]] = trim((string) ($c[3] ?? ''), '"'); elseif (($c[1] ?? '') === 'Privilege Rights') $d['ur'][$c[2]] = (string) ($c[3] ?? ''); break;
                case 'R': $d['reg'][$c[1] ?? ''] = $c[2] ?? ''; break;
                case 'A': $d['aud'][strtoupper($c[1] ?? '')] = [$c[2] ?? '', $c[3] ?? '']; break;
                case 'F': $d['fw'][$c[1] ?? ''] = [$c[2] ?? '', $c[3] ?? '', $c[4] ?? '']; break;
                case 'B': $d['smb'][$c[1] ?? ''] = $c[2] ?? ''; break;
                case 'N': $d['nom'][$c[1] ?? ''] = $c[2] ?? ''; break;
            }
        }
        return $d;
    }

    /** Nombres de SID del servidor que se está evaluando (cuentas y grupos de dominio o locales) */
    private static array $nom = [];

    private static function nombres(array $sids): string
    {
        return $sids ? implode(', ', array_map(fn($s) => self::SIDS[$s] ?? self::$nom[$s] ?? $s, $sids)) : '(nadie)';
    }

    /** Lista de SIDs de un derecho de usuario de secedit («*S-1-5-32-544,*S-1-5-19» o nombres sin resolver) */
    private static function sids(?string $v): array
    {
        if ($v === null || trim($v) === '') return [];
        return array_values(array_filter(array_map(fn($x) => ltrim(trim($x), '*'), explode(',', $v)), 'strlen'));
    }

    private static function aud(string $txt): string
    {
        $t = mb_strtolower($txt); $r = '';
        if (preg_match('/success|acierto|correct/u', $t)) $r .= 'S';
        if (preg_match('/failure|error|fallo/u', $t)) $r .= 'F';
        return $r;
    }

    /** Evalúa todos los controles → filas de csd_resultados (formato de oscap_resultados.py) */
    public static function evaluar(array $d): array
    {
        $dc = in_array((int) ($d['h']['rol'] ?? 0), [4, 5], true);
        self::$nom = $d['nom'] ?? [];
        $filas = [];
        foreach (self::controles() as [$id, $sec, $tit, $f, $r, $rem]) {
            $st = 'FAIL'; $act = ''; $nota = '';
            $val = null;
            switch ($f[0]) {
                case 'sa':
                    $val = $d['sa'][$f[1]] ?? null;
                    $act = $val === null ? 'no viene en la política exportada' : "{$f[1]} = $val";
                    break;
                case 'ur':
                    $val = self::sids($d['ur'][$f[1]] ?? null);
                    $act = self::nombres($val);
                    break;
                case 'reg':
                    $v = $d['reg']["{$f[1]}|{$f[2]}"] ?? '__NOKEY__';
                    if (in_array($v, ['__NOKEY__', '__NOVAL__'], true) && !empty($f[4])) {
                        $v2 = $d['reg']["{$f[4]}|{$f[2]}"] ?? '__NOKEY__';
                        if (!in_array($v2, ['__NOKEY__', '__NOVAL__'], true)) { $v = $v2; $nota = ' (configuración local, sin directiva)'; }
                    }
                    if (in_array($v, ['__NOKEY__', '__NOVAL__'], true)) {
                        if ($f[3] === null) { $act = 'no configurado'; $val = null; }
                        else { $val = (string) $f[3]; $act = "no configurado: vale el valor por omisión de Windows ({$f[3]})"; }
                    } else { $val = $v; $act = "{$f[2]} = " . mb_strimwidth($v, 0, 120, '…') . $nota; }
                    break;
                case 'aud':
                    [$nom, $inc] = $d['aud'][strtoupper($f[1])] ?? [null, null];
                    $val = $nom === null ? null : self::aud((string) $inc);
                    $act = $nom === null ? 'auditpol no reporta esta subcategoría' : "$nom: " . ($inc ?: 'sin auditoría');
                    break;
                case 'fw':
                    [$gp, $lc, $nf] = $d['fw'][$f[1]] ?? ['', '', ''];
                    $val = $gp !== '' ? (int) $gp : ($nf !== '' ? (strcasecmp($nf, 'True') === 0 ? 1 : 0) : ($lc !== '' ? (int) $lc : null));
                    $act = $val === null ? 'no se pudo leer' : ($val ? 'encendido' : 'apagado') . ($gp !== '' ? ' (por directiva)' : ' (configuración local)');
                    break;
                case 'log':
                    $p = $d['reg'][self::EVP . "\\{$f[1]}|MaxSize"] ?? '__NOKEY__'; $l = $d['reg'][self::EVL . "\\{$f[1]}|MaxSize"] ?? '__NOKEY__';
                    if (ctype_digit((string) $p)) { $val = (int) $p; $act = number_format($val) . ' KB (por directiva)'; }
                    elseif (ctype_digit((string) $l)) { $val = intdiv((int) $l, 1024); $act = number_format($val) . ' KB (configuración local)'; }
                    else { $val = null; $act = 'no se pudo leer'; }
                    break;
                case 'smb1':
                    $s = $d['smb']['servidor'] ?? ''; $ft = $d['smb']['caracteristica'] ?? '';
                    if (strcasecmp($ft, 'Available') === 0 || strcasecmp($ft, 'Removed') === 0) { $val = 0; $act = "característica FS-SMB1 no instalada ($ft)"; }
                    elseif ($s !== '') { $val = strcasecmp($s, 'True') === 0 ? 1 : 0; $act = 'EnableSMB1Protocol = ' . $s; }
                    else { $v = $d['reg'][self::SRV . '|SMB1'] ?? '__NOVAL__'; $val = ctype_digit($v) ? (int) $v : null; $act = $val === null ? 'no se pudo leer' : "SMB1 = $v"; }
                    break;
            }
            // Regla
            $ok = null;
            if ($r[0] === 'vacio') $ok = $val === [];
            elseif ($r[0] === 'solo') { $fuera = array_diff($val, $r[1]); $ok = !$fuera; if ($fuera) $act .= ' · de más: ' . self::nombres(array_values($fuera)); }
            elseif ($r[0] === 'incluye') { $faltan = array_diff($r[1], $val); $ok = !$faltan; if ($faltan) $act .= ' · falta: ' . self::nombres(array_values($faltan)); }
            elseif ($r[0] === 'aud') $ok = $val !== null && !array_diff(str_split($r[1]), str_split($val ?: '-'));
            elseif ($r[0] === 'no_es') $ok = $val !== null && $val !== '' && !in_array(mb_strtolower($val), array_map('mb_strtolower', $r[1]), true);
            elseif ($r[0] === 'no_vacio') $ok = $val !== null && trim(preg_replace('/^\d+,/', '', $val)) !== '';
            elseif ($val === null || !is_numeric($val)) $ok = null;
            else {
                $n = (float) $val;
                $ok = match ($r[0]) { '>=' => $n >= $r[1], '<=' => $n <= $r[1], '=' => $n == $r[1], 'entre' => $n >= $r[1] && $n <= $r[2], default => null };
            }
            if ($f[0] === 'ur' && $dc) { $st = 'MANUAL'; $act .= ' · controlador de dominio: revisar contra el perfil de DC'; }
            else $st = $ok === null ? ($val === null ? 'FAIL' : 'MANUAL') : ($ok ? 'PASS' : 'FAIL');
            $esp = match ($r[0]) {
                'vacio' => '(nadie)', 'solo' => 'solo: ' . self::nombres($r[1]), 'incluye' => 'incluye: ' . self::nombres($r[1]),
                'aud' => ['S' => 'Correcto', 'F' => 'Error', 'SF' => 'Correcto y Error'][$r[1]], 'no_es' => 'distinto de ' . implode(' / ', $r[1]),
                'no_vacio' => 'texto configurado', '>=' => ">= {$r[1]}", '<=' => "<= {$r[1]}", '=' => "= {$r[1]}", 'entre' => "{$r[1]} a {$r[2]}", default => '',
            };
            $filas[] = ['id' => $id, 'csd' => true, 'status' => $st, 'section' => $sec, 'title' => $tit, 'current' => $act, 'expected' => $esp, 'agreed' => $esp, 'remediation' => $rem];
        }
        return $filas;
    }

    /** Corrida de medición (desde Csd::medir cuando el estándar es de motor «windows») */
    public static function medir(int $corrida, int $cuenta, array $sel, array $saltados, callable $log, ?int $credForzada): string
    {
        $est = Csd::est();
        $log("{$est['nombre']}: " . count($sel) . ' Windows · solo lectura (secedit, auditpol, registro y firewall con PowerShell; no cambia nada)');
        $dir = BASE_PATH . "/storage/corridas/{$corrida}_ciswin"; @mkdir($dir, 0700, true);
        $ps1 = "$dir/cis_windows.ps1"; file_put_contents($ps1, self::script());
        Progreso::escribir($corrida, ['tipo' => 'csd', 'fase' => 'Leyendo la configuración de seguridad de Windows…', 'total' => count($sel)]);
        $ok = 0; $err = 0;
        try {
            $w = WinModulo::correr($sel, $cuenta, $credForzada, $ps1, "$dir/w", $log);
            foreach ($sel as $id => $s) {
                $base = ['estandar_id' => $est['id'], 'cuenta_id' => $cuenta, 'corrida_id' => $corrida, 'servidor_id' => $id, 'host' => $s['hostname'], 'ip' => $s['ip_acceso'], 'so' => $s['so'], 'ver' => null];
                $t = $w['salida'][$id] ?? null;
                if ($t === null || !str_contains($t, '##FIN')) {
                    $msg = $w['fallos'][$id] ?? 'La salida de PowerShell vino incompleta';
                    DB::insert('csd_mediciones', $base + ['estado' => 'error', 'error' => mb_substr($msg, 0, 1000)]);
                    $err++; $log("  ✖ {$s['hostname']}: " . mb_substr($msg, 0, 300)); continue;
                }
                $d = self::parsear($t);
                $filas = self::evaluar($d);
                $n = array_count_values(array_column($filas, 'status'));
                $avisos = [];
                if ((int) ($d['h']['secedit'] ?? 0) < 5) $avisos[] = 'secedit no devolvió la política de seguridad (¿la credencial no es administradora?): las políticas de cuenta y los derechos de usuario salen sin dato';
                if (in_array((int) ($d['h']['rol'] ?? 0), [4, 5], true)) $avisos[] = 'Es controlador de dominio: los derechos de usuario salen «a revisar» (el perfil CIS de DC es distinto)';
                if (!empty($d['h']['temporal'])) $avisos[] = 'No se pudo borrar el temporal de secedit: ' . $d['h']['temporal'];
                $mid = DB::insert('csd_mediciones', $base + ['estado' => 'ok', 'parametros' => json_encode(['motor' => 'windows', 'rol' => $d['h']['rol'] ?? null, 'controles' => count($filas)]), 'crudo' => $t]);
                $ev = ($n['PASS'] ?? 0) + ($n['FAIL'] ?? 0);
                Csd::cargarFilas($mid, ['pct' => $ev ? round(($n['PASS'] ?? 0) * 100 / $ev, 2) : null, 'pass' => $n['PASS'] ?? 0, 'fail' => $n['FAIL'] ?? 0, 'na' => $n['N/A'] ?? 0,
                    'manual' => $n['MANUAL'] ?? 0, 'skip' => 0, 'error' => 0, 'extra' => 0, 'evaluables' => $ev, 'doc' => "{$est['nombre']} · " . count($filas) . ' controles', 'avisos' => $avisos, 'provisional' => false], $filas);
                $m = DB::one('SELECT pct, pass, evaluables FROM csd_mediciones WHERE id = ?', [$mid]);
                $ok++; $log("  ✔ {$s['hostname']}: {$m['pct']} % ({$m['pass']} de {$m['evaluables']} controles)" . ($avisos ? ' · ' . implode(' · ', $avisos) : ''));
            }
        } finally { Csd::borrarDir($dir); }
        return "{$est['nombre']}: $ok de " . count($sel) . ' servidor(es) medidos' . ($err ? ", $err con error" : '') . ($saltados ? ', ' . count($saltados) . ' saltados' : '');
    }
}
