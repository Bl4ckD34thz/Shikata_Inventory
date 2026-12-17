<?php $paso = fn($n, $t, $x) => "<div class=\"paso\"><div class=\"n\">$n</div><div><b>$t</b><div class=\"text-body-secondary\">$x</div></div></div>"; ?>
<div class="row g-3">
<div class="col-lg-3 d-none d-lg-block"><div class="atl-card p-3 atl-manual-toc position-sticky" style="top:80px">
  <b class="small text-uppercase text-body-secondary">Contenido</b>
  <a href="#que">Qué hace Shikata</a><a href="#pasos">Primeros pasos</a><a href="#menu">Menú lateral</a><a href="#comando">Centro de comando (Ctrl+K)</a><a href="#bastion">Bastión: alias o manual</a><a href="#credenciales">Credenciales</a>
  <a href="#windows">Servidores Windows</a><a href="#uuid">Cómo se arma cada servidor</a><a href="#editar">Editar y fijar datos</a><a href="#sinacceso">Sin acceso</a><a href="#clasificar">Appliances, templates y no administradas</a>
  <a href="#gcp">Google Cloud: conexión</a><a href="#gcpscan">Google Cloud: escaneo por IAP</a><a href="#gcpvms">VMs en GCP</a><a href="#centro">Centro de reportes</a><a href="#reportes">Reportes Excel</a><a href="#grupos">Grupos de aplicación</a><a href="#alcance">Alcance: dónde correr</a><a href="#vigilancia">Vigilancia de cambios</a><a href="#campanita">Notificaciones</a><a href="#csd">Cumplimiento CSD</a><a href="#tablero">Tablero y gráficas</a><a href="#mapa">Mapa de relaciones</a><a href="#estandares">Estándares CSD / CIS</a><a href="#openscap">OpenSCAP</a><a href="#cis">Aplicar CIS</a><a href="#cve">Vulnerabilidades (CVE)</a><a href="#obsolescencia">Obsolescencia</a><a href="#accesos">Cuentas y sudo</a><a href="#sudoauditor">sudo-auditor</a><a href="#postcuantico">Preparación postcuántica</a><a href="#respaldos">Respaldos cifrados</a><a href="#firmas">Firma de reportes</a><a href="#descubrimiento">Software descubierto</a><a href="#software">Software instalado</a><a href="#dependencias">Dependencias de aplicaciones</a><a href="#salud">Healthcheck</a><a href="#programaciones">Programaciones</a><a href="#ambientes">Ambientes</a>
  <a href="#errores">Errores comunes</a><a href="#roles">Cuentas y roles</a>
  <a href="#seguridad">Seguridad</a><a href="#sso">Inicio de sesión único (SSO)</a><a href="#instalar">Instalación y sin internet</a><a href="#librerias">Librerías y vulnerabilidades</a><a href="#tls">HTTPS postcuántico</a>
  <hr><button class="btn btn-outline-primary btn-sm w-100" onclick="Object.keys(localStorage).filter(k=>k.startsWith('atl-tour:')).forEach(k=>localStorage.removeItem(k));location.href='/'"><i class="bi bi-arrow-counterclockwise me-1"></i>Volver a ver los recorridos</button>
</div></div>
<div class="col-lg-9"><div class="atl-card p-4 atl-manual">

<h5 id="que"><i class="bi bi-binoculars me-2"></i>Qué hace Shikata</h5>
<p>Arma el inventario de servidores Linux <b>sin capturar nada a mano</b>:</p>
<ol><li>Lee del <b>vCenter</b> todas las VMs: Power, nombre, DNS Name, Primary IP y <b>todas</b> las IPs, Datacenter, SO según VMware y UUID.</li>
<li>Con esas IPs, entra por SSH a cada VM Linux encendida con un <b>playbook de Ansible de solo lectura</b> y saca hostname, SO, kernel, CPU, RAM, swap, último reinicio, último parche, Python, SELinux y el <b>UUID de la máquina</b>.</li>
<li>Une las dos cosas por el UUID. Tú solo das usuario, contraseña, llave o passphrase.</li></ol>
<p>Con <b>Google Cloud</b> hace lo mismo: lista todas las VMs de la organización o del proyecto con Cloud Asset Inventory (solo lectura) y entra a las Linux por <b>IAP</b> con la credencial del SO para sacar los datos reales (ver <a href="#gcp">Google Cloud</a>).</p>
<p>Además <b>mide el cumplimiento</b> de seguridad (CSD importados y CIS Nivel 1/2 con OpenSCAP, ver <a href="#estandares">Estándares</a>), <b>aplica CIS</b> con simulación, canario y bloques (ver <a href="#cis">Aplicar CIS</a>), <b>escanea las CVE</b> pendientes de cada servidor (ver <a href="#cve">Vulnerabilidades</a>), revisa <b>quién llega a root</b>, qué cuentas vencen y si sudo cumple los lineamientos con SFIT (ver <a href="#accesos">Cuentas y sudo</a>) y lo resume todo en las <a href="#tablero">gráficas del Tablero</a>.</p>

<h5 id="pasos"><i class="bi bi-signpost-split me-2"></i>Primeros pasos</h5>
<?= $paso(1, 'Cuenta', 'Un administrador crea la cuenta (el cliente) y te asigna. Arriba a la izquierda eliges en qué cuenta trabajas. En <b>Administración → Cuentas</b> se le puede subir una <b>imagen</b> (logo del cliente o proyecto: PNG, JPG, WebP o GIF). El navegador la reduce sola a 128 px y al guardar sale como ícono chiquito arriba, junto al nombre de la cuenta, y en el menú para cambiar de cuenta. Con <b>Quitar imagen</b> vuelve el ícono de color.') ?>
<?= $paso(2, 'Bastión (solo si hace falta)', 'Si desde la máquina de Shikata no llegas directo al vCenter o a los servidores, da de alta el jump en Conexiones → Bastiones.') ?>
<?= $paso(3, 'vCenter', 'Conexiones → Agregar vCenter: host, usuario, contraseña y, si aplica, el bastión. Luego pulsa <b>Probar</b>. La primera conexión buena guarda la <b>huella del certificado</b> del vCenter (SHA-256).') ?>
<?= $paso(4, 'Barrido VMware', 'Barridos y recolección → <b>Barrer</b>. En menos de un minuto verás las VMs en «VMs en VMware».') ?>
<?= $paso(5, 'Credencial SSH', 'Conexiones → Agregar credencial: usuario + contraseña, o usuario + llave (+ passphrase), sudo y el mismo bastión.') ?>
<?= $paso(6, 'Recolección', 'Empieza chico: en <b>Sin acceso</b> marca unas cuantas VMs y pulsa Recolectar. Si sale bien, lanza la recolección completa.') ?>
<p class="small text-body-secondary"><i class="bi bi-magic me-1"></i>La barra «Paso N de 6» arriba de cada pantalla te dice siempre cuál sigue. El botón <i class="bi bi-question-circle"></i> del encabezado te da el recorrido de la pantalla donde estás.</p>

<h5 id="menu"><i class="bi bi-layout-sidebar me-2"></i>Menú lateral</h5>
<ul class="small">
<li><b>Buscador:</b> escribe parte del nombre (sin importar acentos) y el menú deja solo lo que coincide, con la parte encontrada resaltada. <kbd>Alt</kbd>+<kbd>M</kbd> lo enfoca desde cualquier pantalla, <kbd>Enter</kbd> abre la primera coincidencia, <kbd>↓</kbd> pasa a la lista y <kbd>Esc</kbd> limpia.</li>
<li><b>Secciones plegables:</b> clic en el nombre de la sección (Inventario, Seguridad…) para plegarla o desplegarla; Shikata recuerda en este navegador cuáles dejaste cerradas. La sección de la pantalla actual siempre queda abierta y marcada con un punto. El botón <i class="bi bi-arrows-collapse"></i> del pie pliega o despliega todas.</li>
<li><b>Contadores:</b> junto a algunas opciones sale un número que se actualiza cada 2 minutos: servidores activos, cambios de VMware/GCP en las últimas 24 h (ámbar), servidores con avisos críticos de CVE (rojo) y trabajos en curso en Barridos y recolección (verde con pulso). Si no hay nada, no sale.</li>
<li><b>Pie:</b> la cuenta en la que trabajas y cuántos servidores activos tiene.</li>
</ul>

<h5 id="comando"><i class="bi bi-command me-2"></i>Centro de comando (Ctrl+K)</h5>
<ul class="small">
<li><b>Abrirlo:</b> <kbd>Ctrl</kbd>+<kbd>K</kbd> (<kbd>⌘</kbd>+<kbd>K</kbd> en Mac), la tecla <kbd>/</kbd> o un clic en el buscador de la barra superior.</li>
<li><b>Servidores:</b> escribe al menos 2 letras de un hostname, una IP, un FQDN, un UUID o un aplicativo y salen hasta 8 servidores de la cuenta actual (primero los activos), con su IP y sistema. <kbd>Enter</kbd> abre la ficha; <kbd>Ctrl</kbd>+<kbd>Enter</kbd>, en otra pestaña. La última opción, «Ver todos los resultados en Servidores», abre la lista filtrada como el buscador de antes.</li>
<li><b>Ir a:</b> cualquier pantalla del menú que puedas ver con tu rol.</li>
<li><b>Acciones:</b> cambiar el tema, la cuenta o el idioma, abrir el recorrido guiado de la pantalla o tu perfil.</li>
<li><b>Visitados hace poco:</b> con el cuadro vacío salen las últimas 6 pantallas que abriste en este navegador.</li>
<li>Solo consulta: no cambia nada en los servidores. Muévete con <kbd>↑</kbd> <kbd>↓</kbd> y cierra con <kbd>Esc</kbd>.</li>
</ul>

<h5 id="bastion"><i class="bi bi-signpost me-2"></i>Bastión: alias o manual</h5>
<ul><li><b>Alias</b>: si en la máquina donde corre Shikata ya entras con <code>ssh nombre</code> (definido en <code>~/.ssh/config</code>, con sus saltos y llaves), pon solo ese <i>nombre</i>. Shikata no puede contestar preguntas, así que la llave no debe pedir passphrase al vuelo: deja una sesión abierta (<code>ssh nombre</code>) o usa ssh-agent.</li>
<li><b>Manual</b>: host, puerto, usuario y llave o contraseña del jump. Para la recolección con Ansible, por ahora usa llave sin passphrase.</li>
<li><b>Huella del certificado (fijado):</b> desde la primera conexión buena, cada barrido y cada «Probar» comparan el certificado del vCenter contra la huella guardada, dentro de la misma conexión y antes de mandar usuario y contraseña. Si no coincide, Shikata <b>no se conecta</b> y avisa «la huella del certificado cambió»: puede ser un ataque de intermediario o que se renovó el certificado. Si fue una renovación legítima, en la conexión marca <b>Olvidar huella</b> y guarda; la siguiente conexión guarda la nueva. Cambiar el host o el puerto también la olvida.</li>
<li>El bastión se elige <b>en el vCenter y en cada credencial</b>. Si se te olvida en el vCenter sale «Connection timed out»; si se olvida en la credencial, todas las VMs salen «sin red».</li></ul>

<h5 id="credenciales"><i class="bi bi-key me-2"></i>Credenciales</h5>
<ul><li>Puedes tener varias. Por cada VM, Shikata prueba la credencial de <b>menor prioridad</b> contra la primera IP, luego la segunda IP, etc.; si ninguna entra, pasa a la siguiente credencial.</li>
<li><b>sudo</b> se usa solo para leer el UUID y el último parche. Si sudo falla, igual se recolecta y el UUID se toma de VMware (queda marcado).</li>
<li>Aunque haya bastión, el inicio de sesión final lo hace Shikata: la contraseña o la llave se capturan aquí, no se usan las que estén guardadas en el jump.</li></ul>

<h5 id="windows"><i class="bi bi-windows me-2"></i>Servidores Windows</h5>
<p>Shikata recolecta Windows igual que Linux: las VMs Windows encendidas de VMware y los equipos de <b>Equipos por IP</b> marcados como Windows. En <b>Servidores</b> hay dos inventarios, <b>Linux</b> y <b>Windows</b>, cada uno con sus columnas y su CSV.</p>
<ul><li><b>Cómo entra:</b> primero por <b>OpenSSH</b> (puerto 22, el servicio sshd de Windows Server 2019 o posterior). Si en esa IP el 22 está cerrado o no contesta, en la misma IP lo intenta por <b>WinRM</b> (puerto 5985, la administración remota que Windows trae de fábrica, con NTLM y el mensaje cifrado). Por las dos vías corre el mismo comando de PowerShell, de solo lectura, y no deja archivos en el servidor. En <b>Sin acceso</b>, el motivo dice qué pasó con cada vía, y el intento que entró dice «por WinRM». Por las dos vías el script de PowerShell va <b>en pedazos</b> de menos de 8,000 caracteres: tanto OpenSSH (cmd.exe) como WinRM lo corren como «powershell -EncodedCommand …», que no acepta líneas de más de 8,191. Si un pedazo falla, el motivo dice cuál y con qué error (por ejemplo «pedazo 2 (rc 1): …»).</li>
<li><b>WinRM por un salto:</b> si la credencial de Windows tiene <b>bastión</b>, WinRM pasa por un túnel SSH (SOCKS) a través de él, que se abre al empezar cada lote y se cierra al terminar. El bastión debe ser un alias o entrar con llave sin passphrase. El túnel respeta la configuración SSH del usuario de Shikata, así que si ese usuario sale por otro salto, el túnel también. Elige como bastión el servidor desde el que más Windows abren el 5985.</li>
<li><b>Requisito de WinRM:</b> el Python de Ansible necesita <b>pywinrm</b> <span>(lo instala</span> <code>bin/instalar_ansible.sh</code><span>, también sin internet desde</span> <code>vendor/wheels/</code><span>). Si falta, Shikata solo usa OpenSSH y el registro de la corrida dice «WinRM no se intentó».</span></li>
<li><b>Credencial de Windows:</b> en <a href="/conexiones">Conexiones</a> crea una credencial con <b>Sistema: Windows</b>. No lleva sudo. <span>El usuario puede ser local o de dominio, en cualquiera de estas formas:</span> <code>usuario</code> · <code>DOMINIO\usuario</code> · <code>usuario@dominio</code></li>
<li><b>Cada credencial solo se prueba en su sistema:</b> las de Linux en Linux y las de Windows en Windows. Así una cuenta de dominio no se bloquea por intentos fallidos en servidores Linux. Además, como en Linux, se prueba primero en 3 equipos (canario): si los 3 la rechazan, no se usa en los demás. Y si un equipo la rechaza en una IP, ya no se prueba en sus otras IPs (es el mismo equipo: cada intento fallido suma al bloqueo de la cuenta).</li>
<li><b>Qué se lee:</b> nombre, FQDN y dominio, IPs, sistema operativo, versión (21H2…), compilación (como 10.0.20348), CPU, RAM, archivo de paginación, último reinicio, último parche (el hotfix más reciente), zona horaria, fabricante, modelo, serie y UUID.</li>
<li><b>IPs que no son de la VM:</b> VMware Tools a veces reporta en muchas VMs las mismas IPs (DNS o controladores de dominio, VIPs, redes de clones). Si una IP aparece en 3 o más VMs, no se usa para entrar. Y si en una IP contesta un equipo cuyo UUID no es el de la VM, no se guarda nada y el intento queda como error en <b>Sin acceso</b>.</li>
<li><b>Módulos en Windows:</b> software descubierto, dependencias, healthcheck, cuentas privilegiadas, CVE (boletines de Microsoft) y preparación postcuántica también corren en Windows, con PowerShell de solo lectura (ver cada sección). La medición <b>CIS Windows Server · Nivel 1</b> también (ver <a href="#estandares">Estándares</a>). <b>Lo que no se hace en Windows:</b> el CSD importado, el CIS con OpenSCAP, Aplicar CIS y el healthcheck de clusters son de Linux; esos módulos dicen <i>«Windows: este módulo es solo para Linux»</i> y nunca le mandan un playbook.</li>
<li><b>Linux, Windows o Todos:</b> arriba del tablero, del inventario y de cada sección está el selector con cuántos servidores hay de cada uno. La lista, los números, las gráficas y los reportes de flota salen de lo que escojas, y Shikata recuerda la elección al pasar de una sección a otra. <b>Todos</b> junta los dos sistemas. En <b>Cumplimiento</b> cada estándar es de un solo sistema: al cambiar el selector se escoge uno de ese sistema, y en «Todos» cada servidor sale con el estándar del suyo, solo para consultar (para medir escoge Linux o Windows). SFIT es de sudo: en «Todos» sus números cuentan solo los Linux.</li>
<li>En <b>Equipos por IP</b>, el selector <b>Sistema</b> dice qué credenciales probar. Si escoges una credencial, el sistema lo pone ella.</li>
<li><b>Sin acceso</b> tiene el mismo selector: marca las VMs y usa «Reintentar las marcadas»; a cada VM solo se le prueban credenciales de su sistema.</li>
<li><b>Tablero:</b> la sección <b>Windows</b> muestra la cobertura (VMs Windows encendidas contra las que ya están en el inventario), las versiones según VMware (en rojo las que ya no tienen soporte de Microsoft: 2003, 2008 y 2012), cuántas hay por datacenter y la antigüedad del último hotfix y del último reinicio. Los mosaicos de arriba y las gráficas de parches y reinicios de la flota quedan solo para Linux.</li>
<li><b>Reportes:</b> en el Centro de reportes está el módulo <b>Servidores Windows</b> (Excel y PDF, también dentro del reporte general), y en el botón «Reportes Excel» del inventario de Windows hay dos: <i>Servidores Windows conectados</i> (datos del sistema operativo) e <i>Inventario global Windows</i> (todas las VMs Windows con su versión, si tiene soporte y su estado de inventario). El módulo <b>Inventario Linux</b> y el reporte de VMware conectadas por SSH ya no mezclan Windows.</li></ul>

<h5 id="uuid"><i class="bi bi-fingerprint me-2"></i>Cómo se arma cada servidor</h5>
<p>La llave única es el <b>UUID de la máquina</b> (<code>/sys/class/dmi/id/product_uuid</code>). VMware guarda el mismo número con los tres primeros bloques al revés (<code>423eb3ae-9720-8505-…</code> ⇄ <code>aeb33e42-2097-0585-…</code>); Shikata entiende ambas formas. Por eso, aunque una VM cambie de nombre o de IP, sigue siendo el mismo servidor y no se duplica.</p>
<p><b>Clones y VMs restauradas:</b> conservan el UUID de la original. Si las dos siguen vivas en vCenter, cada una tiene su propia ficha: la segunda se guarda como <code>uuid+vmN</code> y la ficha avisa con cuál comparte UUID. Si las dos reportan la misma IP, esa IP no se usa para entrar, porque no se sabe cuál contestó.</p>

<h5 id="editar"><i class="bi bi-pin-angle me-2"></i>Editar y fijar datos</h5>
<p>Todo se puede editar. Entorno, aplicativo, responsable, estado y notas son tuyos (la recolección nunca los toca). Si editas algo que viene del SO, queda <b>fijado</b> <i class="bi bi-pin-angle-fill text-primary"></i> y la recolección lo respeta; para que vuelva a ser automático, marca «volver a automático».</p>

<h5 id="sinacceso"><i class="bi bi-shield-exclamation me-2"></i>Sin acceso</h5>
<p>Las VMs Linux y Windows de VMware encendidas en las que todavía no entra ninguna credencial. La tabla tiene búsqueda, orden y paginación; los chips de arriba filtran por resultado (<i>credencial rechazada</i>, <i>sin red</i>, <i>error</i>, <i>sin intentar</i>).</p>
<ul><li>Las casillas <b>recuerdan lo marcado aunque cambies de página o de filtro</b>. La casilla del encabezado marca todas las que coinciden con el filtro, en todas las páginas.</li>
<li>Con lo marcado puedes <b>Recolectar</b> (solo esas) o mandarlas a <a href="#clasificar">Appliances o Templates</a>.</li></ul>

<h5 id="clasificar"><i class="bi bi-tags me-2"></i>Appliances, templates y no administradas</h5>
<p>Hay máquinas que nunca van a dejar entrar a tu credencial: equipos cerrados del fabricante (F5, Veeam, Envoy/Apigee, firewalls, escáneres…), plantillas o VMs de otra área. Para que no se intenten en cada barrido (y no gasten intentos de faillock) se <b>clasifican</b>:</p>
<div class="table-responsive"><table class="table table-sm small">
<thead><tr><th>Dónde</th><th>Clasificaciones</th><th>Cómo</th></tr></thead><tbody>
<tr><td>VMware</td><td><span class="badge text-bg-warning">Appliances</span> <span class="badge text-bg-info">Templates</span></td><td>En <b>Sin acceso</b> (las que nunca dejaron entrar) o en <b>Servidores</b> (las que ya se inventariaron, p. ej. un clon que en realidad es plantilla): marca las VMs → «Enviar a…». Se consultan en Servidores → Appliances / Templates.</td></tr>
<tr><td>GCP</td><td><span class="badge text-bg-secondary">No administradas</span> <span class="badge text-bg-warning">Appliances GCP</span></td><td>En <b>VMs en GCP → Inventario</b>: marca las VMs → «Enviar a No administradas / Appliances GCP». Se consultan con el chip <b>Clasificación</b>.</td></tr>
</tbody></table></div>
<ul><li>Al clasificar puedes poner un <b>tipo</b> (con sugerencias) y una <b>nota</b> (de quién es, ticket…). Quién y cuándo queda guardado y en la bitácora.</li>
<li><b>Se respeta en cada barrido</b>: aunque el vCenter o GCP la vuelvan a reportar, sigue clasificada. No se escanea, no aparece como pendiente ni en el Reporte Linux.</li>
<li>Si ya tenía datos del SO, <b>sale de la lista de Servidores</b> (y de su CSV) y ninguna recolección, medición de cumplimiento, CVE, healthcheck ni programación la vuelve a tocar. Sus datos no se borran.</li>
<li>En Servidores las casillas solo salen para quien tiene rol Operador o Administrador, y solo en servidores que vienen de VMware (los físicos o por IP no tienen VM que clasificar).</li>
<li>Para deshacerlo: entra a la clasificación, marca las VMs y pulsa <b>Regresar</b>; vuelven al inventario normal (a Servidores si ya tenían datos, si no a Sin acceso) y al siguiente escaneo.</li>
<li>La clasificación va por VM (en GCP, por instancia). Si un grupo administrado de GCP <b>recrea</b> la VM, la nueva llega sin clasificar.</li></ul>

<h5 id="gcp"><i class="bi bi-google me-2"></i>Google Cloud: conexión</h5>
<?= $paso(1, 'Alcance', 'Conexiones → Google Cloud → Agregar: una <b>organización</b> (<code>organizations/NNN</code>) o un <b>proyecto</b>. No des de alta dos conexiones que se traslapen.') ?>
<?= $paso(2, 'Identidad', 'Elige <b>Cuenta de Google</b> (tu correo; cada conexión guarda su propia sesión, no usa el gcloud del servidor) o <b>Service account</b> (pegas la llave JSON; se guarda cifrada). Roles necesarios: <i>Cloud Asset Viewer</i>, <i>Compute Viewer</i> y, para escanear, <i>IAP-secured Tunnel User</i>.') ?>
<?= $paso(3, 'Iniciar sesión', 'Con Cuenta de Google pulsa <b>Iniciar sesión</b>: abre la liga, entra con ese correo, copia el código que te da Google y pégalo en el modal. Si entras con otro correo, Shikata la rechaza.') ?>
<?= $paso(4, 'Certificado (si hay inspección SSL)', 'Si sale <code>SSLError</code> / <code>CERTIFICATE_VERIFY_FAILED</code>, la red cambia los certificados. En la conexión carga el certificado raíz de la red (archivo .crt/.pem/.cer o pegado). Se usa solo en esa conexión, junto con los del sistema.') ?>
<?= $paso(5, 'Probar conexión', 'El botón <b>Probar conexión</b> revisa en orden: gcloud instalado, sesión vigente, permiso para listar VMs y el túnel IAP a una Linux. No manda contraseñas (no cuenta para faillock). Si algo falla, el paso en rojo dice qué corregir.') ?>
<p class="small text-body-secondary"><i class="bi bi-info-circle me-1"></i>Con cuenta de Google, la política de la organización puede vencer la sesión cada pocas horas; el estado se ve junto a la conexión (<i>Sesión vigente</i> / <i>vencida</i>) y se renueva con el mismo botón. Para barridos desatendidos conviene una <b>service account</b>.</p>

<h5 id="gcpscan"><i class="bi bi-terminal me-2"></i>Google Cloud: escaneo por IAP</h5>
<p>Para tener los datos reales del SO (hostname, SO exacto, kernel, RAM, swap, uuid, último parche), Shikata entra a cada Linux por el <b>túnel IAP</b> de Google con una <b>credencial del sistema operativo</b> (p. ej. tu cuenta de operación) y corre el mismo playbook de solo lectura que en VMware.</p>
<ul><li>En la conexión eliges la <b>credencial</b> y los <b>ambientes</b> a escanear. Por omisión van todos menos producción (PRD, PRD-DR y PCI, marcados en rojo): habilítalos solo con autorización.</li>
<li><b>Protección de faillock</b>: 1 solo intento de contraseña por VM y por escaneo. Si una VM rechaza la contraseña, no se vuelve a intentar en 24 h, salvo que uses «…y reintentar rechazadas».</li>
<li><b>Escanear una sola VM</b>: en VMs en GCP, botón <i class="bi bi-arrow-repeat"></i> de la columna Escaneo. Se abre un modal con la VM, su proyecto, IP y último intento; en <b>«Entrar con»</b> puedes cambiar la credencial <b>solo para ese escaneo</b> (la conexión sigue con la suya). Si es producción, el modal lo avisa en rojo. Este botón ignora el filtro de ambientes y la espera de 24 h.</li>
<li>Una VM escaneada se da de alta en <b>Servidores</b> (plataforma GCP) y queda ligada a su instancia.</li></ul>

<h5 id="gcpvms"><i class="bi bi-hdd-network me-2"></i>VMs en GCP</h5>
<ul><li><b>Inventario</b>: todas las instancias que trae el barrido, con chips para filtrar por clasificación, ambiente, SO, estado y SSH. Las que ya se conectaron por SSH salen en <b class="text-success">verde</b> con <i class="bi bi-link-45deg text-success"></i>, y la columna Escaneo dice qué pasó (recolectada, contraseña rechazada, sin conexión IAP) con el detalle al pasar el mouse.</li>
<li><b>IPs (interfaces y alias)</b>: una línea por interfaz (<code>nic0</code>, <code>nic1</code>…) y, debajo, sus <b>IPs alias</b>. Se guardan del barrido de GCP (<i>aliasIpRanges</i> de cada interfaz), así que crecen solas: no hay columnas fijas «IP alias.1/.2».</li>
<li><b>Reporte Linux</b>: solo las Linux en las que ya entró un usuario SSH, con las columnas del reporte de operación (Servidor, Estado GCP, Último parche, Proyecto, Nombre de máquina, Nombre interna, SO, Entorno, IPs, Kernel, RAM, Swap, uuid). Arriba dice cuántas faltan y por qué.</li>
<li>Los nodos de Kubernetes (GKE) se ocultan; «Ver nodos GKE» los muestra. Las que GCP ya no reporta se ven en «Ya no existen».</li>
<li>En <b>Servidores</b>, el filtro de plataforma <b>GCP</b> muestra las mismas columnas del reporte con los datos del SO.</li></ul>

<h5 id="centro"><i class="bi bi-file-earmark-bar-graph me-2"></i>Centro de reportes</h5>
<p>Menú <b>Reportes → Centro de reportes</b> (<code>/reportes</code>). Aquí se sacan los reportes detallados de cada módulo y un <b>reporte general</b> que los junta. Todo sale de la última medición o escaneo válido de cada servidor que ya tiene Shikata: <b>no entra a los servidores</b> ni cambia nada.</p>
<?= $paso(1, 'Elige el alcance', 'Arriba: plataforma, datacenter o sitio (solo los de la plataforma elegida), ambiente, producción y grupo de aplicación. Los indicadores de las tarjetas y todos los reportes usan ese alcance.') ?>
<?= $paso(2, 'Un módulo', 'Cada tarjeta muestra los tres indicadores principales y el hallazgo más importante. <b>Excel</b> baja todas las tablas del módulo; <b>PDF</b> baja la versión ejecutiva y en la flechita está el <b>PDF completo</b>.') ?>
<?= $paso(3, 'Reporte general', 'En el panel de la izquierda marca qué módulos entran (<i>todos</i> o <i>con datos</i>), el detalle del PDF y presiona Generar PDF o Generar Excel. Los botones del encabezado bajan el general con los módulos que tienen datos.') ?>
<div class="table-responsive mt-2"><table class="table table-sm small">
<thead><tr><th>Formato</th><th>Qué trae</th></tr></thead><tbody>
<tr><td><b>PDF ejecutivo</b></td><td>Portada con los indicadores principales, índice con ligas y número de página, <b>resumen ejecutivo</b> (indicadores, medidor de cumplimiento, donas, hallazgos clave de todos los módulos ordenados de crítico a informativo y un semáforo por módulo) y un capítulo por módulo con su franja de color, indicadores, hallazgos, gráficas (donas, barras, columnas, evolución) y tablas con hasta 25 filas. Los módulos sin datos no entran al PDF general.</td></tr>
<tr><td><b>PDF completo</b></td><td>Lo mismo con todas las filas de cada tabla. Con toda la flota puede tener cientos de páginas y tardar un poco.</td></tr>
<tr><td><b>Excel</b></td><td>Hoja <b>Portada</b> con los indicadores, hoja <b>Índice</b> con ligas a cada hoja, hoja <b>Resumen ejecutivo</b> (indicadores y hallazgos de cada módulo con semáforo) y una hoja por tabla con pestaña del color del módulo, encabezado fijo, filtros, <b>escala de colores</b> en los porcentajes (rojo &lt; 60, amarillo, verde ≥ 95) y <b>barras de datos</b> en los conteos. Trae todas las filas y columnas que no caben en el PDF (kernel, vCenter, sección del control, etc.).</td></tr>
</tbody></table></div>
<div class="table-responsive"><table class="table table-sm small">
<thead><tr><th>Módulo</th><th>Qué trae</th></tr></thead><tbody>
<tr><td>Inventario de servidores</td><td>Servidores, producción, vCPU/RAM, RHEL 7 o anterior, antigüedad del último parche y del último reinicio, resumen por plataforma y sitio y el <b>detalle por servidor con su ficha completa</b>: hostname interno y nombre de la VM, todo lo de VMware (powerstate, DNS name, IPs, datacenter, cluster, host ESXi, SO según VMware, vCPU/RAM, BIOS UUID, Tools, último barrido) o de GCP (estado, zona, tipo de máquina, Instance ID), todo lo del sistema operativo (FQDN, IPs, kernel, arquitectura, swap, Python, SELinux, zona horaria, fabricante, serie, UUID, última recolección y error), los datos de la cuenta, el último intento de conexión y los <b>cambios detectados en VMware o GCP</b> para esa máquina (cuántos, el último y el detalle: fecha, tipo, antes → después y quién lo hizo, hasta 40 por servidor). En el Excel van las 56 columnas; el PDF muestra las principales. De la credencial solo sale el nombre, nunca el usuario.</td></tr>
<tr><td>Cumplimiento CSD / CIS</td><td>Promedio por estándar con medidor y meta, tramos, promedio por sitio, evolución de 180 días, controles que más fallan (en cuántos servidores, dónde y cómo se corrige) y exclusiones vigentes.</td></tr>
<tr><td>Vulnerabilidades (CVE)</td><td>Avisos por severidad, servidores más expuestos, avisos más extendidos, servidores que requieren reinicio y el detalle de cada aviso con paquetes y CVE.</td></tr>
<tr><td>Obsolescencia</td><td>Servidores fuera de soporte y por vencer con su urgencia, sus vulnerabilidades críticas y por qué hay que actualizarlos, versiones con sus fechas y cómo crece el problema cada año.</td></tr>
<tr><td>Cuentas y sudo</td><td>Cuentas que llegan a root o pueden escalar, NOPASSWD, vigencia de contraseñas y el veredicto de los lineamientos de sudo (SFIT) por servidor.</td></tr>
<tr><td>Healthcheck</td><td>Críticos y advertencias por servidor, las revisiones que más se repiten y el tiempo encendido.</td></tr>
<tr><td>Software descubierto</td><td>Servidores por categoría, productos más comunes, estado de las instancias, productos con muchas versiones y el detalle por servidor.</td></tr>
<tr><td>Preparación postcuántica</td><td>Nivel del SSH (híbrido / solo clásico), versiones de OpenSSH, algoritmos débiles anunciados y qué hacer en cada servidor.</td></tr>
<tr><td>Grupos de aplicación</td><td>Cada grupo con servidores, criticidad, cumplimiento y vulnerabilidades.</td></tr>
<tr><td>Cambios VMware / GCP</td><td>Cambios de los últimos 90 días por semana, tipo y usuario, con el antes y el después.</td></tr>
<tr><td>Aplicación de CIS</td><td>Simulaciones y aplicaciones del endurecimiento CIS con el % antes y después.</td></tr>
<tr><td>Actividad de Shikata</td><td>Corridas de los últimos 90 días por tipo y estado, quién las lanzó y su duración.</td></tr>
</tbody></table></div>
<ul><li>Los PDF salen <b>firmados</b> (ver <a href="#firmas">Firma de reportes</a>) y cada descarga queda en la bitácora; las últimas se ven en «Descargados recientemente».</li>
<li>Mientras se genera aparece «Generando el reporte…»; se quita solo cuando empieza la descarga.</li>
<li>Los archivos se llaman <code>shikata_&lt;cuenta&gt;_reporte_&lt;módulo o general&gt;_&lt;fecha&gt;</code>. Los hallazgos se escriben en español porque se calculan con los datos.</li>
<li>Lo puede usar cualquier rol (consulta en adelante).</li></ul>

<h5 id="reportes"><i class="bi bi-file-earmark-excel me-2"></i>Reportes Excel</h5>
<p>Botón <b>Reportes Excel</b> en Servidores, VMs en VMware y VMs en GCP. Son de toda la cuenta (no dependen de los filtros de la pantalla; para eso está el botón CSV):</p>
<div class="table-responsive"><table class="table table-sm small">
<thead><tr><th>Reporte</th><th>Qué trae</th></tr></thead><tbody>
<tr><td><b>VMware · Solo conectadas por SSH</b></td><td>Un renglón por servidor con los datos reales del SO (hostname, FQDN, sitio, SO, kernel, vCPU, RAM y swap en GB, IPs, último reinicio y parche, Python, SELinux, zona horaria, UUID) más los de VMware (VM, vCenter, cluster, host ESXi) y la credencial que entró.</td></tr>
<tr><td><b>VMware · Global</b></td><td>Todas las VMs vigentes con su <b>estado de inventario</b> y el motivo: Conectada por SSH, Credencial rechazada, Sin conexión de red, Sin IP en VMware Tools, Apagada, No Linux, Appliance/Template (clasificada) o Sin intentar. Si está conectada, también trae los datos del SO.</td></tr>
<tr><td><b>GCP · Solo conectadas por SSH</b></td><td>Las columnas del Reporte Linux (en el mismo orden) más zona, tipo de máquina, vCPU, IPs alias, último reinicio y la credencial que entró.</td></tr>
<tr><td><b>GCP · Global</b></td><td>Todas las VMs vigentes (sin nodos GKE) con su estado de inventario: Conectada por SSH, Credencial rechazada, Sin conexión IAP, Apagada, Windows u otro SO (fuera de alcance), Sin escanear (ambiente no habilitado o sin credencial), No administrada/Appliance (clasificada). Incluye IPs por interfaz y alias, etiquetas e Instance ID.</td></tr>
</tbody></table></div>
<ul><li>Cada libro trae una hoja <b>Resumen</b> (cuenta, fecha, totales por estado, sitio o ambiente) y la hoja de datos con <b>encabezado fijo y filtros</b>.</li>
<li>Coherencia: una fila por máquina (en GCP sin duplicados entre conexiones), RAM y swap en <b>GB como número</b> (se pueden sumar y ordenar), fechas <code>AAAA-MM-DD HH:MM</code>, IPs y UUID como texto, y celdas vacías cuando no hay dato (nunca «—» ni «pendiente»).</li>
<li>Un mismo hostname puede salir dos veces en VMware si hay <b>clones</b> (p. ej. con nombre de producción en otro sitio): la columna «VM (VMware)» y el sitio los distinguen.</li></ul>

<h5 id="vigilancia"><i class="bi bi-binoculars me-2"></i>Vigilancia de cambios (VMs nuevas, borradas, renombradas, apagadas)</h5>
<p>Shikata detecta cambios comparando cada barrido de VMware o GCP contra el anterior, y además lee los <b>eventos del vCenter</b> para saber <b>quién</b> hizo cada cambio. Son seis piezas:</p>
<ol>
  <li><b>Barrido programado.</b> En <a href="/programaciones">Programaciones</a>, el tipo «Barrido de cambios (VMware + GCP)» solo consulta el vCenter y Google Cloud, no entra a ningún servidor y tarda uno o dos minutos. Cada una o dos horas es lo recomendado.</li>
  <li><b>Alertas.</b> En <a href="/admin/alertas">Administración → Alertas de cambios</a> eliges a dónde avisar (Teams, webhook o correo) y qué tipos de cambio. Llega un mensaje por barrido, con <code>[PROD]</code> en las VMs de producción. «Se apagó» puede avisar solo las de producción.</li>
  <li><b>Quién lo hizo.</b> Cada barrido lee los eventos de VMs del vCenter desde el barrido anterior (máximo 7 días hacia atrás): creación, clonado, borrado, encendido, apagado, renombre, reconfiguración y migración. En <a href="/cambios">Cambios</a> aparece la columna <i>Quién</i>, y en <a href="/cambios/eventos">Eventos del vCenter</a> está todo, incluido lo que pasó entre dos barridos. Una VM que se creó y se borró entre dos barridos aparece como «Creada y borrada entre barridos». Las migraciones automáticas de DRS no se leen.</li>
  <li><b>Movimientos entre vCenters.</b> Si una VM deja un vCenter y aparece en otro de la misma cuenta con el mismo BIOS UUID o instanceUuid, se registra como «Se movió de vCenter» en lugar de «borrada» más «nueva».</li>
  <li><b>Cuenta de solo lectura.</b> En cada barrido Shikata revisa los privilegios de la cuenta con la que se conecta al vCenter. Si tiene permisos de escritura, lo avisa en <a href="/conexiones">Conexiones</a> y en Cambios. Lo recomendable es una cuenta de servicio dedicada con el rol <b>Read-only</b> del vCenter, asignado en la raíz con «Propagate to children». Con ese rol también se pueden leer los eventos.</li>
  <li><b>Integridad.</b> La bitácora, los cambios y los eventos llevan un sello encadenado (HMAC-SHA256 con una llave fuera de la base). Si alguien edita o borra un registro, <a href="/admin/integridad">Administración → Integridad de registros</a> dice cuál. El programador lo verifica una vez al día y, si algo no cuadra, avisa por los canales de alertas.</li>
</ol>
<p><b>En la página Cambios</b>: la columna <i>Origen</i> dice si fue VMware (con el <b>datacenter</b> de la VM debajo; si la VM ya no existe, el vCenter) o GCP (con el proyecto). El CSV trae la columna Datacenter y la de Quién.</p>
<p><b>Con qué cambio se hizo.</b> El lápiz de la columna <i>Cambio / nota</i> guarda el folio (CRQ, WO, ticket) y una nota para esa actividad. Lo pueden editar operadores y administradores; todos lo ven. Se puede buscar por folio o por nota, y sale en el CSV. El registro del cambio no se modifica, y cada edición queda en la bitácora con lo que decía antes.</p>
<h5 id="parches" class="mt-4"><i class="bi bi-shield-plus me-2"></i>Parches (ventanas de actualización)</h5>
<p>En <a href="/parches">Automatización → Parches</a> armas una ventana con su CRQ o WO, buscas los servidores en el inventario y los marcas (también puedes pegar una lista o escoger un grupo de aplicación) y sigues los pasos en orden. El buscador filtra por versión y ambiente, y ordena por los que llevan más tiempo sin parches o sin reiniciar. En la ventana se marcan los servidores y se usa el botón del paso.</p>
<ol>
  <li><b>Validar</b> (solo lectura): suscripción y repositorios, espacio, conflictos, paquetes que se quitarían, cluster, fstab y kernel. Un bloqueo en rojo impide parchar. Vale 3 días.</li>
  <li><b>Tomar snapshot</b>: uno por VM, sin memoria, después de confirmar por UUID que es la VM correcta. Si la cuenta del vCenter es de solo lectura, o es un físico o una VM de Google Cloud, usa «Anotar snapshot» para registrar el que se tomó por fuera o por qué va sin él.</li>
  <li><b>Descargar parches</b>: baja los paquetes al servidor sin instalarlos. Es opcional; si lo haces, la instalación usa exactamente esos paquetes. Con <b>Programar descarga</b> escoges el día y la hora (antes de que empiece la ventana): Shikata valida lo que falte, descarga y avisa si a algún servidor le faltó. Producción solo se incluye si lo marcas y la ventana tiene CRQ o WO.</li>
  <li><b>Parchar</b>: instala en bloques, primero en un solo servidor, y se detiene si uno falla. Corre dentro del servidor: si se corta la conexión termina solo, y con «Revisar si terminó» se recupera el resultado. No reinicia.</li>
  <li><b>Reiniciar</b>: antes revisa que el kernel nuevo esté completo, el fstab y el cluster. Al volver compara la configuración contra la foto de antes de parchar: montajes, fstab, LVM, swap, red, rutas, DNS, puertos, servicios, usuarios, parámetros del kernel y archivos de /etc. No cuentan como diferencia los puertos que cambian en cada arranque (los de RPC de NFS, lockd, avahi, los procesos ora_* de Oracle y el reenvío X11 de ssh) ni pasar en el fstab una fuente CIFS de \\SRV\recurso a //SRV/recurso, que es la corrección que pide cifs-utils 7.</li>
  <li><b>Verificar</b> (solo lectura): repite esa comparación cuando quieras, por ejemplo cuando ya subieron las aplicaciones.</li>
</ol>
<h6 id="parches-reportes" class="mt-3"><i class="bi bi-file-earmark-pdf me-1"></i>Reportes PDF con evidencias</h6>
<ul>
  <li>Se generan solos <b>al cerrar la ventana</b>, o con «Generar reporte PDF» cuando quieras. Llevan resumen, línea de tiempo y, por servidor, la configuración antes y después, la validación posterior al parche (kernel, reinicio, parches pendientes, montajes, red, servicios, hora), las vulnerabilidades corregidas, las evidencias, el final de la instalación y los paquetes que cambiaron. Genéralo <b>después de reiniciar y verificar</b>: si faltan pasos sale marcado como preliminar.</li>
  <li><b>Van cifrados en el disco</b> <span>(XChaCha20-Poly1305). Al verlos o descargarlos desde aquí salen como PDF normal, sin contraseña, y la huella y la firma son las de ese PDF. La llave sale de</span> <code>storage/llaves/maestra.key</code><span>: si se pierde, los reportes ya no se pueden abrir. Esa llave va en los respaldos cifrados de Shikata.</span></li>
  <li><b>Qué no cubre:</b> quien sea administrador del servidor, o tenga una copia completa de la máquina con la llave incluida, sí puede abrirlos.</li>
  <li><b>Sin entrar a la página:</b> <code>php bin/reportes_parches.php abrir FOLIO salida.pdf</code> <span>en el servidor, con la cuenta de Shikata.</span></li>
  <li>Se consultan en <a href="/parches/reportes">Parches → Reportes</a> <span>y se guardan en</span> <code>storage/reportes</code><span>, de solo lectura. Conviene que esa carpeta sea un filesystem propio; si no está montado, Shikata no emite el reporte y dice por qué.</span> <b>No van en el respaldo de la base</b>: respalda esa carpeta aparte.</li>
  <li><b>¿Lo emitió Shikata?</b> Cada PDF tiene folio, huella SHA-256 y firma ML-DSA-65 + Ed25519. «Comprobar» revisa el guardado; para uno que te mandaron, súbelo en <a href="/verificar">Verificar documento</a>. Con un solo byte distinto deja de ser válido. Shikata los revisa todos una vez al día y avisa si uno cambió.</li>
  <li>En <b>Formato</b> un administrador pone empresa, cliente, color y pie de página, y qué renglones no se imprimen (cuentas o equipos de administración). El reporte dice cuántos se omitieron.</li>
</ul>
<h6 id="parches-cuelgues" class="mt-3"><i class="bi bi-life-preserver me-1"></i>Si algo se atora</h6>
<ul>
  <li><b>Se cortó la red o se reinició Shikata:</b> la instalación sigue dentro del servidor. Shikata rescata lo que alcanzó a llegar y lo vuelve a revisar solo cada 10 minutos, hasta 6 horas. Después lo marca como <b>atorado</b> y avisa por los canales de Alertas.</li>
  <li><b>No avanza:</b> a los 5 minutos sin movimiento lo dice en la barra. Si a los 30 minutos todavía no empezaba a instalar (repositorio o red), se detiene solo y no cambia nada. Si ya está instalando, <b>nunca se corta</b>, porque dañaría la base de paquetes.</li>
  <li><b>Diagnóstico</b> (solo lectura, con la corrida andando): fase, procesos, final del log, disco, carga, procesos bloqueados y errores del kernel. Queda en el detalle del servidor.</li>
  <li><b>Detener la tarea</b> (administrador): la congela, revisa en qué va y solo la corta si no ha empezado a instalar.</li>
  <li><b>No regresó del reinicio:</b> sale en rojo, se sigue buscando solo y se avisa. Si vuelve, se compara la configuración; si no, hay que entrar por su consola o regresar el snapshot.</li>
  <li>Una ventana no se puede cerrar mientras no se sepa cómo terminó alguno de sus servidores.</li>
</ul>
<p>Snapshot, parchar, reiniciar y borrar snapshots son solo para administradores. Con servidores de producción, la ventana necesita CRQ o WO y horario, y solo se parcha y reinicia dentro de él. En <a href="/parches/registro">Registro</a> queda quién hizo qué, con qué folio y qué paquetes cambiaron en cada servidor; el botón Excel saca la evidencia de la ventana. Shikata avisa de los snapshots con más de 3 días sin borrar.</p>
<h6 id="operacion" class="mt-3"><i class="bi bi-power me-1"></i>Fuera de operación: apagadas, por dar de baja y bajas</h6>
<p>Cada barrido de VMware o GCP compara el inventario contra lo que hay de verdad. Lo que ya no está en operación deja de escanearse y de contar en el tablero, los módulos, los pendientes y los reportes de flota. Se ve en <a href="/servidores?vista=fuera">Servidores → Fuera de operación</a> con el motivo, desde cuándo, quién lo hizo y su último resultado. <b>No se borra nada.</b></p>
<ul>
  <li><b>Apagado:</b> la máquina está apagada o suspendida.</li>
  <li><b>Por dar de baja:</b> está apagada y la renombraron como baja (por ejemplo con <code>_TBD</code>), lleva más de 15 días apagada o ya no existe.</li>
  <li><b>Baja definitiva:</b> la confirma una persona con el número de cambio que la autoriza. Es la única que ya no regresa sola.</li>
  <li><b>Si la encienden</b>, vuelve sola a operación y Shikata avisa que hay que volver a medirla.</li>
  <li><b>Producción apagada nunca se esconde:</b> sale en rojo en el tablero y en Servidores, y en la campanita.</li>
  <li><b>Candado:</b> si un barrido falla o queda incompleto no se cambia ningún estado. Y si de un jalón saldrían demasiados servidores (más de 20 y más de 10 % de ese vCenter o conexión), no se cambia ninguno: un administrador lo revisa y lo aplica si es correcto.</li>
  <li>Los servidores físicos no dependen del vCenter. Y si alguien pone un estado a mano en «Editar», el barrido lo respeta.</li>
</ul>
<h6 id="campanita" class="mt-3"><i class="bi bi-bell me-1"></i>Campanita de notificaciones</h6>
<ul>
  <li>Arriba a la derecha. Muestra lo de los <b>últimos 7 días</b>: cambios importantes de VMware y GCP (nueva, borrada, renombrada, movida de vCenter, creada y borrada entre barridos, convertida en plantilla; «se apagó» solo si es de producción), agrupados por barrido; <b>servidores del inventario que salieron de operación o volvieron</b>, de cualquier ambiente; <b>corridas que fallaron</b>; y, para administradores, <b>registros alterados o borrados</b>.</li>
  <li>El número rojo cuenta lo que llegó desde la última vez que <b>tú</b> la abriste. Al abrirla se borra el número; lo nuevo se ve resaltado.</li>
  <li><b>Limpiar</b> vacía la lista <b>solo para ti</b>: a los demás usuarios les sigue saliendo. No borra nada: todo sigue en Cambios y en la bitácora.</li>
  <li>Cada aviso lleva directo a lo que pasó (Cambios ya filtrado o la corrida). Se actualiza al cambiar de página.</li>
</ul>
<p class="small text-body-secondary">Límites: si nadie barre, nada se compara, aunque los eventos del vCenter cubren los huecos de hasta 7 días. Los cambios de IP no tienen evento en vCenter, así que no se sabe quién los hizo. Quien tenga la llave maestra y la base podría rehacer la cadena de sellos; por eso conviene que las alertas lleguen a otro sistema.</p>

<h5 id="grupos"><i class="bi bi-grid-1x2 me-2"></i>Grupos de aplicación</h5>
<p>Junta los servidores que forman un mismo aplicativo (por ejemplo 2 web, 3 de aplicación y 2 de base de datos) para verlos y reportarlos <b>como uno solo</b>. Menú <b>Inventario → Grupos de aplicación</b>.</p>
<ul><li><b>Crear</b>: «Nuevo grupo» con nombre, descripción, responsable y criticidad. Si el inventario ya trae la columna «Aplicativo», «Crear desde Aplicativo» arma un grupo por cada valor y mete ahí sus servidores.</li>
<li><b>Agregar servidores</b>: márcalos del inventario (con filtro) o pega una lista de hostnames, FQDN o IPs; lo que no se encuentre se avisa. Un servidor puede estar en varios grupos (p. ej. una base de datos compartida). A cada uno le puedes poner su <b>rol</b> (web, app, bd…).</li>
<li><b>Pestañas</b>: <i>Servidores</i> (cumplimiento por estándar, CVE, software, healthcheck y sudo de cada miembro), <i>Cumplimiento CSD / CIS</i> (promedio por estándar, avance por servidor y los controles que fallan en el grupo, con dónde fallan), <i>Vulnerabilidades</i> (un renglón por aviso con cuántos y cuáles servidores lo tienen) y <i>Software</i> (producto y versión, dónde está y si corre).</li>
<li><b>Escanear el grupo</b>: lanza sobre los miembros (o solo los marcados) la medición CSD / CIS Nivel 1 o 2, CVE, software, healthcheck, cuentas y sudo o postcuántico. Todo es <b>solo lectura</b> y usa los mismos lanzadores de cada módulo, incluida la autorización para producción.</li>
<li><b>Reporte Excel</b>: Resumen, Servidores, Vulnerabilidades, una hoja de controles que fallan por estándar, Tendencia y Software. Usa la <b>última medición válida</b> de cada servidor: no vuelve a escanear.</li>
<li><b>Reporte PDF</b>: tarjetas de resumen, la gráfica de tendencia, la tabla de servidores y los 40 avisos y controles más graves (lo completo va en el Excel). Lleva la firma híbrida de los demás PDF.</li>
<li><b>Tendencia</b>: arriba de las pestañas, una línea por estándar con el % del grupo en el tiempo (12 meses). En cada fecha en que se midió algún miembro se promedia la <b>última medición de cada servidor hasta ese día</b>, para que el % no brinque porque un día solo se midió un servidor. La línea punteada es la meta de 90 %.</li>
<li>Probado con grupos grandes (60 servidores): la pantalla y el Excel tardan menos de un segundo y el PDF alrededor de uno.</li>
<li>Borrar un grupo o quitar servidores <b>no</b> borra nada del inventario.</li></ul>

<h5 id="alcance"><i class="bi bi-bullseye me-2"></i>Alcance: dónde correr</h5>
<p>En todas las pantallas que lanzan algo sobre servidores (Cumplimiento, Aplicar CIS, Vulnerabilidades, Cuentas y sudo, Postcuántico, Software descubierto, Dependencias, Healthcheck y Ambientes), arriba de la tabla está la barra <b>Alcance</b>:</p>
<ul><li><b>Dónde corre</b>: VMware, Físicos, GCP u Otra virtual, con cuántos servidores hay de cada uno.</li>
<li>Al elegir uno sale el segundo nivel: el <b>datacenter</b> en VMware (el vCenter sale al pasar el mouse), el <b>sitio</b> en físicos o el <b>ambiente de GCP</b> y la lista de <b>proyectos</b>. Puedes elegir varios a la vez.</li>
<li><b>Ambiente</b>: Producción, Desarrollo, etc. (los de producción llevan el escudo rojo).</li>
<li><b>Marcar los del alcance</b> marca todos los servidores filtrados, en todas las páginas de la tabla; luego usas el botón de siempre (Medir, Escanear, Revisar…). Las validaciones no cambian: producción sigue pidiendo autorización.</li>
<li>Al <b>cambiar el alcance se quitan todas las marcas</b>, para no lanzar sin querer sobre servidores que ya no se ven. El alcance elegido se recuerda mientras la pestaña esté abierta.</li></ul>
<p>En <a href="/corridas">Barridos y recolección</a>, el paso 2 y «Todo» tienen <b>Qué recolectar</b>: todo, solo VMware, un datacenter de un vCenter o solo los equipos por IP (físicos). Con un datacenter, las VMs se toman del inventario de VMware al momento de correr (en «Todo», justo después del barrido). GCP se escanea desde <a href="/gcp">VMs en GCP</a>, porque va por IAP.</p>

<h5 id="csd"><i class="bi bi-shield-check me-2"></i>Cumplimiento CSD</h5>
<p>Mide el cumplimiento del estándar de seguridad (CSD, basado en CIS Benchmark) en los servidores Linux con el motor <b>ReporteCsd v5</b> dentro de Shikata. Menú <b>Seguridad → Cumplimiento CSD</b>.</p>
<?= $paso(1, 'Catálogo (Excel)', 'En <b>Catálogo CSD</b> se importa el Excel oficial por versión (RHEL7_v5.0_….xlsx). Lo que diga el Excel manda: qué controles existen (tipo S), el <b>valor acordado</b> y los <b>N/A del cliente</b>.') ?>
<?= $paso(2, 'Cobertura y umbrales', 'La pestaña <b>Cobertura</b> muestra cada control como <span class="badge text-bg-success">Automático</span> (el playbook lo revisa), <span class="badge text-bg-info">N/A cliente</span> o <span class="badge text-bg-secondary">N/A (sin revisión)</span> (ninguna tarea lo revisa; en los resultados sale como N/A, igual que v5). Los <b>umbrales</b> (PASS_MAX_DAYS, INACTIVE, MaxAuthTries, LoginGraceTime, ClientAliveCountMax, SELinux, LogLevel, hash) salen del «Agreed to Value» del control indicado y se recalculan solos al importar un Excel nuevo; un administrador puede fijarlos a mano.') ?>
<?= $paso(3, 'Medir', 'En <b>Resultados y medición</b> marca los servidores (la selección sobrevive a la paginación) y pulsa <b>Medir seleccionados</b>. Se abre la pantalla de avance con una barra general y <b>una barra por servidor</b> con la tarea que va revisando, y la bitácora en vivo.') ?>
<?= $paso(4, 'Resultados', 'Por servidor: % de cumplimiento, controles que cumplen y no cumplen con su valor actual contra el esperado, remediación sugerida, historial, <b>Excel</b> y el <b>reporte HTML original de v5</b>.') ?>
<ul>
<li><b>Cómo se calcula:</b> un resultado por control (si alguna de sus revisiones falla, no cumple; si el playbook no lo revisa, N/A) y <b>% = cumple ÷ (total − excluidos − N/A)</b>. «Revisar» cuenta como no cumplido.</li>
<li><b>Parámetros excluidos</b> (botón en Resultados o «Excluir» en cada control): una exclusión saca el control del %, para un servidor o para toda la flota, con motivo, WO, quién aprobó y vigencia (vacío = sin vencimiento; vencida deja de contar). Al agregar o quitar una se recalculan todos los porcentajes. Un administrador puede <b>importarlas</b> en lote.</li>
<li><b>Filtros</b>: por sitio (cada datacenter de VMware o sitio del servidor, más Físicos y GCP) y por tramo (≥ 90 %, 75–90 %, &lt; 75 %, sin evaluación), con la tabla de promedios por sitio. En el detalle, las tarjetas Cumple / No cumple / Revisar / Excluidos / N/A filtran los controles.</li>
<li><b>Solo lectura</b>: no cambia nada ni deja archivos en los servidores. GCP entra por su túnel IAP.</li>
<li><b>¿Con qué usuario?</b> En <b>Medir seleccionados</b> y en <b>Re-evaluar → Volver a medir</b> escoges la credencial: <i>automático</i> (la que ya entró a cada servidor) o una para todos. Siempre usa sudo.
  <b>Ojo:</b> si el sudo de ese usuario es «ALL salvo shells», Ansible no puede elevar, porque siempre lo hace con <code>/bin/sh</code>. El modal avisa cuáles se saltarían; para esos escoge una credencial con root real (p. ej. la de tu herramienta de automatización).</li>
<li><b>Producción</b> sale marcada <span class="badge text-bg-danger">PROD</span>: para medirla hay que confirmar en el modal que se tiene autorización; queda en la bitácora. Es producción si el servidor tiene entorno «Producción», si su sitio está en <b>Administración → Cuentas → Sitios de producción</b>, o si es una VM de GCP con ambiente PRD/PRD-DR/PCI.</li>
<li><b>RHEL 10</b> tiene su propio CSD (RHEL10_v5.0_20260224, sin TBD desde el 2026-12-03). Sus valores acordados son los de RHEL 9 donde el control es equivalente, incluidas las N/A del cliente. Donde no hay equivalente se usa CIS RHEL 10 Level 1 Server. Lo que solo existe en RHEL 10 se revisa en <code>tasks/rhel10.yml</code>: módulos, sysctl, firewalld, algoritmos SSH, PAM y crypto-policy.</li>
<li>El Excel de RHEL 8 trae el «Agreed to Value» <b>recorrido</b> en 6 controles de opciones de montaje; Shikata lo detecta y usa «Recommended» (lo marca en Cobertura).</li>
<li><b>Re-evaluar</b> tiene dos modos: <b>Solo recalcular</b> (tras importar un Excel nuevo, recalcula las últimas mediciones con los resultados guardados, <b>sin entrar a los servidores</b>; si cambió un <b>umbral</b>, esos servidores salen con «volver a medir») y <b>Volver a medir</b> (entra otra vez a los servidores ya medidos con el usuario que elijas).</li>
<li>Cada tarea tiene un tiempo máximo (15 min) para que un filesystem enorme no atore la medición. La búsqueda de permisos de archivos (world-writable, sin dueño y directorios sin sticky bit) se corta a los 10 min; si no termina, esos 3 controles quedan <b>sin evaluar</b>, nunca como cumplidos.</li>
<li><b>Permisos de archivos en segundo plano</b> (servidores grandes: físicos, HANA, RAC). En <b>Medir seleccionados</b> y en <b>Escanear el grupo</b> está el interruptor «Permisos de archivos en segundo plano»: la medición normal corta esa búsqueda al minuto (ajustable con <code>csd_find_rapido</code>) y, donde no terminó, Shikata lanza sola <b>otra corrida en segundo plano</b> que solo hace esa búsqueda, con prioridad baja, hasta 3 h por servidor (<code>csd_permisos_lim</code>). Esa corrida no bloquea las demás (puedes seguir midiendo o escaneando; solo va una de segundo plano a la vez) y al terminar actualiza el resultado y el % de esos servidores, con el antes → después en la bitácora.
  Si ya hay servidores con esos controles sin evaluar, arriba de Resultados sale el aviso con el botón <b>Terminar en segundo plano</b> (producción pide la autorización igual que al medir). Es solo lectura: corre con <code>async</code> y borra su rastro al acabar.</li>
</ul>
<p><b>Playbook editable</b> (pestaña Playbook): los archivos de v5 (site.yml, las 25 tareas, csd_normalize.py y la plantilla del reporte) se ven y, un administrador, se editan desde la app:</p>
<ul>
<li>Antes de guardar se revisa la sintaxis (<code>ansible-playbook --syntax-check</code>, <code>py_compile</code> o Jinja2). Si falla, no se guarda y el texto se conserva como borrador.</li>
<li>Cada guardado es una <b>versión</b> con nota, autor y fecha; se ven los cambios contra la anterior (verde agregado, rojo quitado) y se puede <b>regresar</b> a cualquiera.</li>
<li>Los valores no se editan en el playbook: salen del catálogo. Edítalo solo para cambiar <b>cómo</b> se revisa algo o para automatizar un control que hoy sale N/A porque nadie lo revisa; recuerda que el ID del control debe quedar mapeado en <code>csd_normalize.py</code>.</li>
<li>Cada medición guarda qué versión del playbook usó.</li>
</ul>

<h5 id="tablero"><i class="bi bi-graph-up-arrow me-2"></i>Tablero y gráficas</h5>
<p>El <b>Tablero</b> es la primera pantalla. Debajo de los contadores está el <b>Panorama</b>: gráficas que se calculan en vivo con lo que ya hay en Shikata. No hay que configurar nada; <b>se llenan solas</b> conforme agregas datos (cada barrido, recolección, medición o aplicación de CIS suma).</p>
<p>Los contadores de arriba traen una <b>barra de proporción</b>: qué % de las VMs están encendidas, qué % de las encendidas son Linux candidatas, cuántas de esas ya están en inventario y cuántas siguen sin acceso.</p>
<p><b>Linux, Windows o Todos.</b> Arriba está el selector (el mismo de las demás secciones). Los contadores, el Pulso y cada gráfica se calculan con los servidores de lo que escojas; en <b>Todos</b> salen juntos, más las gráficas propias de cada sistema. Lo de VMware (cambios, VMs por datacenter, capacidad) y la actividad de Shikata son de toda la cuenta y salen siempre igual.</p>
<p><b>Avance por semanas y por meses.</b> Dos gráficas muestran cómo va el trabajo del equipo: <b>Avance del cumplimiento</b> (servidores que llegan a 90 %) y <b>Avance de Cuentas y sudo</b> (servidores que cumplen SFIT; en Windows, los que no tienen hallazgos críticos ni altos). También salen en Cumplimiento y en Cuentas y sudo.</p>
<ul>
<li>Cada columna es una foto al cierre de esa semana o mes: cada servidor cuenta con su última medición hasta ese día, y los que no tenían salen en gris. El % de arriba es lo que ya cumple.</li>
<li>Junto al número de hoy está cuántos se ganaron o perdieron contra el periodo anterior y desde que se mide.</li>
<li>Cuenta con los servidores que hoy están en operación, para que una baja no parezca un retroceso. La gráfica empieza con la primera medición que hay en Shikata: no inventa lo anterior.</li>
</ul>
<p>En <b>Windows</b> el tablero cambia así:</p>
<ul>
<li>Los contadores son de las VMs Windows: candidatas, en inventario y sin acceso.</li>
<li><b>Cumplimiento</b> usa el CIS Windows Server · Nivel 1 (y «Los 10 más bajos» también, si en Cumplimiento tienes escogido un estándar de Linux).</li>
<li><b>Versiones de Windows</b> de los servidores en inventario (Server 2012 R2, 2016, 2019, 2022…).</li>
<li><b>Vulnerabilidades:</b> servidores por su actualización pendiente más grave y las <b>KB</b> críticas e importantes que faltan en más servidores (fuente de Microsoft, MSRC).</li>
<li><b>Cuentas y administradores:</b> servidores por su peor hallazgo de cuentas (en Windows no hay SFIT) y las cuentas o grupos que están en el grupo Administradores de más servidores, sin contar el Administrador integrado (RID 500).</li>
<li><b>Cobertura, versiones según VMware y datacenter</b> de todas las VMs Windows encendidas, recolectadas o no (en rojo las que ya no tienen soporte de Microsoft).</li>
<li><b>Endurecimiento del acceso:</b> cuántos Windows tienen RDP sin NLA, no tienen LAPS, tienen UAC apagado, WDigest en texto claro o el token completo para administradores locales por red. Sale del último escaneo de Cuentas de cada servidor.</li>
<li><b>Parches</b> es por días desde el último <b>hotfix</b>; Reinicios, Software descubierto, Healthcheck y Postcuántico son los mismos, con los Windows.</li>
<li>OpenSCAP, Aplicar CIS y Clusters son de Linux y no salen en Windows (el healthcheck de Failover Cluster todavía no existe).</li>
</ul>
<p>Luego viene el <b>Pulso</b> de la cuenta: seis mosaicos con lo más importante de un vistazo. Clic en uno para ir al detalle.</p>
<ul>
<li><b>Cumplimiento:</b> promedio del estándar principal, con su tendencia (chispa) y cuántos puntos subió o bajó en los últimos 30 días.</li>
<li><b>Parchados:</b> % de servidores con algún paquete instalado en los últimos 90 días (meta 90 %), con anillo.</li>
<li><b>Con aviso crítico:</b> servidores cuyo último escaneo de vulnerabilidades tiene al menos un aviso crítico.</li>
<li><b>SSH híbrido PQC:</b> % de servidores que ya negocian SSH con un algoritmo postcuántico híbrido.</li>
<li><b>Cambios esta semana</b> (VMware y GCP, 12 semanas de tendencia) y <b>Corridas (30 días)</b>, con su comparación contra la semana anterior o los últimos 7 días.</li>
</ul>
<p>El color del mosaico dice su estado (verde cumple, amarillo cerca, rojo lejos) y siempre va con un ícono; los de cambios y corridas son informativos y van en azul.</p>
<p>Las gráficas se animan al aparecer en pantalla (las de abajo esperan a que llegues con el scroll). Si en tu equipo tienes activado <b>reducir movimiento</b>, salen sin animación. En la dona, pasa el mouse sobre un segmento: se separa y el centro muestra su número y su %. En la evolución, el punto que late es la medición más reciente.</p>
<ul>
<li><b>Cumplimiento por estándar:</b> un medidor por estándar (CSD, CIS N1, CIS N2…) con el promedio de la <b>última medición de cada servidor</b> contra la meta de 90 %, y debajo cuántos servidores están en ≥ 90 %, 75–90 % y &lt; 75 %.</li>
<li><b>Evolución del cumplimiento:</b> promedio diario de los últimos 120 días de los 3 estándares con más mediciones. Cada día que mides aparece un punto nuevo; la línea punteada es la meta.</li>
<li><b>Servidores por SO</b> (RHEL 7/8/9/10…; si hay más de 5 grupos, el resto se junta en «Otros») y <b>Servidores por sitio</b> (producción marcada <span class="badge text-bg-danger">PROD</span>).</li>
<li><b>Los 10 más bajos</b> del estándar que tengas escogido en Cumplimiento. Clic en uno para abrir su detalle.</li>
<li><b>Cambios en la infraestructura:</b> por semana (12 semanas), lo que detectaron los barridos de VMware y GCP: VMs nuevas, borradas, apagadas/encendidas, cambios de CPU/RAM y otros (nombre, IP, SO).</li>
<li><b>Actividad de Shikata:</b> corridas por día (30 días): recolecciones, barridos, mediciones y aplicaciones de CIS.</li>
<li><b>OpenSCAP en los servidores:</b> cuántos están listos, cuántos no tienen OpenSCAP o les falta otro requisito, y cuántos no se han validado.</li>
<li><b>Aplicar CIS:</b> simulaciones, aplicaciones, servidores endurecidos y reglas corregidas.</li>
<li><b>Vulnerabilidades (CVE)</b> y <b>Cuentas y sudo:</b> servidores por su aviso más grave, los avisos más comunes, cumplimiento de sudo y las cuentas que llegan a root en más servidores.</li>
</ul>
<p>Más abajo, <b>Operación de la flota</b> junta lo de otros menús:</p>
<ul>
<li><b>Parches:</b> servidores por días desde el último paquete instalado (≤ 30, 31–90, 91–180, más de 180 días). Al centro, el % parchado en los últimos 90 días.</li>
<li><b>Reinicios:</b> los mismos tramos, por días desde el último arranque, más cuántos llevan más de 180 días y cuántos tienen un kernel nuevo instalado que aún no corre (dato de Vulnerabilidades).</li>
<li><b>Ambientes:</b> servidores por ambiente (los define cada cuenta en <a href="#ambientes">Ambientes</a>); los que no tienen, en gris.</li>
<li><b>Software descubierto:</b> servidores por tipo de software (bases de datos, SAP, servidores web…) y los productos en más servidores, del último escaneo de <a href="#descubrimiento">Software descubierto</a>. No cuenta los agentes que están en casi todos (monitoreo, seguridad, gestión) ni lo no clasificado.</li>
<li><b>Healthcheck, Clusters y Preparación postcuántica:</b> el peor resultado del último healthcheck de cada servidor, los clusters por estado (sano, con alertas, detenido, aislado) y cuántos SSH ya negocian algoritmos híbridos. Clic en una rebanada para ir al menú.</li>
<li><b>VMware:</b> VMs vigentes por datacenter (encendidas y apagadas, sin plantillas) y la capacidad asignada: vCPU, RAM y VMs encendidas sin VMware Tools.</li>
</ul>
<p class="small text-body-secondary">Pasa el mouse sobre cualquier gráfica para ver el detalle. El botón <i class="bi bi-table"></i> de cada tarjeta la cambia a <b>tabla</b> (útil para copiar números o si se te dificulta distinguir colores). Los colores están probados para daltonismo y cambian con el tema claro u oscuro.</p>

<h5 id="mapa"><i class="bi bi-share me-2"></i>Mapa de relaciones</h5>
<p>Menú <b>Inventario → Mapa de relaciones</b>. Es un <b>grafo de puntos</b>: cada cosa es un punto y cada relación es una línea. Los puntos se acomodan solos, como si las líneas fueran resortes, así que lo que está relacionado queda junto. Se arma con lo que ya juntaron los otros menús; no se conecta a ningún servidor.</p>
<ul>
<li><b>Infraestructura:</b> sitio → clúster vSphere → host ESX → servidor (barrido de VMware). Cada «flor» es un host ESX con sus VMs alrededor. Los servidores que no son VMware cuelgan directo de su sitio.</li>
<li><b>Clusters:</b> cada cluster (Pacemaker, Oracle RAC…) con sus nodos y el host ESX donde corre cada nodo. Si dos nodos del mismo cluster van al mismo host ESX, una caída de ese host tira el cluster completo.</li>
<li><b>Software:</b> cada producto descubierto (Db2, SAP ABAP, Tomcat…) unido a los servidores donde está, del último escaneo de <a href="#descubrimiento">Software descubierto</a>. Sin filtro no cuenta los agentes que están en casi todos (monitoreo, seguridad, gestión); con el filtro de tipo ves solo esa categoría, agentes incluidos.</li>
<li><b>Aplicativos:</b> cada <a href="#grupos">grupo de aplicación</a> o aplicativo capturado en el servidor, con sus servidores.</li>
</ul>
<p><b>Cómo se usa:</b> rueda del mouse = zoom; arrastrar el fondo = moverte; arrastrar un punto = acomodarlo (con <kbd>Shift</kbd> se queda fijo donde lo sueltes); pasar el mouse = resalta sus vecinos; <b>clic</b> = lo fija y en <b>Detalle</b> lista sus relaciones (clic en una para saltar a ella); <b>doble clic</b> = abre el servidor, cluster o producto. El buscador resalta lo que coincide y centra el mapa ahí.</p>
<p><b>Color:</b> por tipo de punto (servidor, host ESX, cluster, software, sitio/aplicativo), o solo los servidores por su <b>peor aviso de vulnerabilidades</b> o por su <b>último healthcheck</b>. El borde oscuro marca producción. El filtro de sitio y el botón <i class="bi bi-table"></i> (tabla con los puntos que no son servidores y cuántas relaciones tiene cada uno) sirven si se te dificulta distinguir colores.</p>

<p><b>Pantalla completa:</b> el botón <i class="bi bi-fullscreen"></i> (a la derecha de la barra del mapa) pone el diagrama en toda la pantalla, junto con su leyenda y el panel de Detalle. Sales con <kbd>Esc</kbd> o con el mismo botón. Funciona igual en el mapa de <a href="#dependencias">Dependencias</a> (general y de cada servidor). El botón <i class="bi bi-aspect-ratio"></i> <b>Ajustar</b> acomoda el zoom para ver todo el diagrama.</p>

<h5 id="estandares"><i class="bi bi-collection me-2"></i>Estándares: CSD, CIS Nivel 1, CIS Nivel 2 y CIS Windows</h5>
<p>Shikata mide contra varios estándares. Menú <b>Seguridad → Estándares (CSD / CIS)</b>:</p>
<ul>
<li><b>CIS Nivel 1 y CIS Nivel 2</b> vienen incluidos y se miden con <b>OpenSCAP</b> (ver abajo).</li>
<li><b>CIS Windows Server · Nivel 1</b> viene incluido y mide los <b>Windows</b> (ver abajo); los Linux se saltan con este estándar y los Windows se saltan con los demás.</li>
<li><b>CSD importados</b> (p. ej. «Sabadell CSD v3.0»): se suben como <b>.zip</b> con su playbook, catálogo y umbrales. Cada CSD es independiente: sus exclusiones, umbrales y resultados no se mezclan con los de otro.</li>
<li><b>Exportar</b> descarga el .zip de un estándar (para respaldarlo o llevarlo a otra instalación). <b>Eliminar</b> pide escribir el nombre para confirmar y borra también sus mediciones.</li>
<li>En <b>Cumplimiento</b>, el selector de arriba escoge con qué estándar ves los resultados. Al <b>Medir</b> escoges el estándar en el modal.</li>
</ul>

<div class="alert alert-secondary small"><b><i class="bi bi-windows me-1"></i>CIS Windows Server · Nivel 1:</b> una selección de 121 recomendaciones del CIS Benchmark de Windows Server
Nivel 1 para servidor miembro (2012 a 2025): directivas de cuenta (contraseñas y bloqueo), derechos de usuario, opciones de seguridad (SMB firmado, NTLMv2, UAC, anónimos, canal seguro),
firewall en los 3 perfiles, 27 subcategorías de auditoría avanzada y plantillas administrativas (WDigest, SMBv1, Escritorio remoto, WinRM, PowerShell, tamaño de los registros de eventos).
Los IDs (W1.01, W2.2.05…) son de Shikata, no la numeración oficial del CIS. Se mide con un PowerShell de <b>solo lectura</b> por OpenSSH o WinRM y una credencial de Windows administradora:
<code>secedit /export</code> a un temporal que se borra al momento, <code>auditpol</code>, el registro y el firewall. Se evalúa el valor <b>efectivo</b>: si una directiva no está configurada,
cuenta el valor por omisión de Windows (y así lo dice la columna de detalle). En un controlador de dominio los derechos de usuario salen «a revisar» (el perfil de DC es otro).
Las exclusiones, el %, el detalle por servidor y los reportes funcionan igual que en los CIS de Linux. <b>Aplicar CIS</b> (corregir) todavía es solo para Linux: en Windows se corrige por GPO.</div>
<h5 id="openscap"><i class="bi bi-search me-2"></i>OpenSCAP: qué necesita cada servidor</h5>
<p>Para CIS, <b>cada servidor</b> que vas a revisar o corregir necesita OpenSCAP instalado. Shikata <b>no instala nada</b>; solo te dice quién lo tiene.</p>
<?= $paso(1, 'Paquetes en el servidor', '<code>dnf install openscap-scanner scap-security-guide</code> (repos normales de RHEL o Satellite). <b>openscap-scanner</b> es el programa <code>oscap</code>; <b>scap-security-guide</b> (SSG) trae las reglas y los perfiles CIS de cada versión de RHEL.') ?>
<?= $paso(2, 'Validar requisitos', 'En <b>Cumplimiento → Medir</b>, escoge CIS y <b>Solo validar requisitos</b>. Revisa, sin cambiar nada: que esté <code>oscap</code>, que el SSG traiga el datastream y el perfil CIS de su RHEL, espacio en <code>/dev/shm</code> y sudo. Cada servidor queda como <span class="badge text-bg-success">Listo</span>, <span class="badge text-bg-danger">Falta OpenSCAP</span>, etc.') ?>
<?= $paso(3, 'Medir', 'Con <b>Validar y medir</b> corre <code>oscap xccdf eval</code> con prioridad baja, se trae el resultado y el reporte HTML, y <b>borra sus temporales</b> de <code>/dev/shm</code>.') ?>
<ul>
<li><b>Credencial:</b> necesita sudo con root real. Un usuario «ALL salvo shells» no sirve, porque Ansible eleva con <code>/bin/sh</code>.</li>
<li><b>Versión del SSG:</b> cada servidor usa las reglas de <i>su</i> scap-security-guide. Versiones distintas pueden variar en alguna regla; por eso cada servidor se simula por separado.</li>
<li><b>RHEL 7 y 10:</b> para <i>aplicar</i> CIS, Shikata necesita una copia del datastream de esa versión (<code>ssg-rhel10-ds.xml</code>) en <code>storage/oscap/ds/</code>; con eso arma el catálogo solo. Hoy trae RHEL 8 y 9.</li>
</ul>

<h5 id="cis"><i class="bi bi-lightning-charge me-2"></i>Aplicar CIS</h5>
<p>Corrige los servidores con OpenSCAP para que cumplan CIS Nivel 1 o 2, escogiendo <b>qué reglas sí y cuáles no</b>. Menú <b>Seguridad → Aplicar CIS</b>.</p>
<?= $paso(1, 'Perfil', 'Pestaña <b>Perfiles</b>: los incluidos son CIS N1 y N2 <b>sin las reglas de riesgo alto</b>. Para escoger tú, crea uno propio desde N1 o N2: cada regla tiene su interruptor, agrupadas por sección CIS, con filtros (riesgo alto/medio, excluidas, sin remediación), búsqueda, la descripción y <b>el bash que ejecutaría</b>. <b>Recomendado</b> deja todo menos lo de riesgo alto. Al <b>Guardar</b>, Shikata arma el <i>tailoring</i> (XML que le dice a oscap «este perfil, sin estas reglas»).') ?>
<?= $paso(2, 'Simular (solo lectura)', 'Marca servidores, escoge perfil y <b>Simular</b>. Te dice por servidor qué reglas <b>se corregirían</b>, cuáles ya cumplen y cuáles fallan pero <b>no tienen arreglo automático</b> (se hacen a mano).') ?>
<?= $paso(3, 'Canario', '<b>Aplicar</b> en <b>un solo servidor</b> (de pruebas o que nadie use). Requiere rol administrador y escribir <code>APLICAR</code> (o <code>APPLY</code> con la app en inglés).') ?>
<?= $paso(4, 'Bloques', 'Con el canario bueno, aplica al resto en <b>bloques</b> (cuántos servidores a la vez). Si un servidor falla, los demás del bloque siguen.') ?>
<p><b>Qué hace al aplicar, en cada servidor:</b></p>
<ol class="small">
<li>Respalda <code>/etc</code> completo y lo trae a Shikata (se descarga desde la corrida, solo administradores; se guarda con permisos restringidos porque incluye <code>/etc/shadow</code>).</li>
<li>Corre <code>oscap xccdf eval --remediate</code> con tu tailoring: solo toca las reglas que fallan.</li>
<li>Valida <code>sshd -t</code>, <code>visudo -c</code> y <code>findmnt --verify</code>. Si alguno quedó mal, <b>regresa ese archivo</b> del respaldo y marca el servidor como <span class="badge text-bg-warning">restaurado</span>.</li>
<li>Vuelve a medir con el CIS <b>completo</b> y guarda el % en Cumplimiento (y en las gráficas del Tablero).</li>
<li>Borra sus temporales. <b>No reinicia nada</b>: algunos cambios (sshd, módulos, montajes, GRUB, SELinux) toman efecto al reiniciar el servicio o el servidor; la corrida lo avisa.</li>
</ol>
<p><b>Candados</b> (no se pueden saltar desde la web):</p>
<ul>
<li>Sin una <b>simulación correcta del mismo perfil en los últimos 7 días</b>, no aplica. Si cambias el perfil, cambia su «firma» y hay que simular otra vez.</li>
<li>Para aplicar en <b>más de un servidor</b>, ese perfil ya debe haber pasado en un <b>canario</b>.</li>
<li><b>Producción</b>: hay que marcar que se tiene autorización y, para aplicar, capturar el <b>CRQ</b>. Queda en la bitácora.</li>
</ul>
<p class="small text-body-secondary"><b>¿Por qué el % de la simulación y el de después no coinciden?</b> La simulación cuenta contra <i>tu perfil</i> (sin las reglas excluidas); la medición de después cuenta contra el CIS <i>completo</i>. Lo que falta para el 100 % son justamente las reglas que dejaste fuera a propósito.</p>
<p class="small text-body-secondary"><b>Reglas de riesgo alto</b> (excluidas por defecto): opciones de montaje (<code>noexec</code> en <code>/dev/shm</code> o <code>/tmp</code> rompe SAP), firewalld/nftables, <code>rp_filter</code> e IP forwarding (rompen RAC, clústeres y Docker), bloqueo de overlayfs, login de root por SSH y AllowUsers, crypto-policy, contraseña de GRUB, SELinux, auditoría inmutable, quitar paquetes. Actívalas solo sabiendo qué corre en el servidor.</p>

<h5 id="cve"><i class="bi bi-bug me-2"></i>Vulnerabilidades (CVE)</h5>
<p>Dice qué <b>avisos de seguridad</b> (RHSA) y qué <b>CVE</b> tiene pendientes cada servidor, con el paquete instalado y la versión que lo corrige. Menú <b>Seguridad → Vulnerabilidades</b>.</p>
<?= $paso(1, 'Escanear', 'Marca servidores y usa <b>Escanear CVE</b>. Escoge el <b>usuario para entrar</b> (o «automático»: la credencial que ya entró a cada uno). <b>No necesita sudo</b>: solo lee <code>rpm -qa</code>, <code>/etc/os-release</code> y <code>uname -r</code>. No instala nada ni deja archivos. Los de producción piden confirmar la autorización. La corrida muestra una <b>barra de avance</b> general y una por servidor.') ?>
<?= $paso(2, 'Cómo decide', 'La comparación se hace en Shikata contra el <b>OVAL oficial de Red Hat</b> de cada versión (RHEL 7, 8 y 9). Si la versión instalada de un paquete es menor a la que corrige un aviso, el aviso queda pendiente con todos sus CVE. Respeta los streams de módulos (nodejs:18, php:8.1…) y los paquetes hermanos del mismo RPM fuente. Probado contra <code>dnf updateinfo --security</code> en un servidor de prueba: 257 de 257 avisos iguales.') ?>
<?= $paso(3, 'Kernel y reinicio', 'Cuenta el kernel más nuevo <b>instalado</b>. Si ya está instalado pero el que <b>corre</b> es viejo, el servidor sale con «<b>falta reiniciar</b>» y esos avisos como «solo reiniciar».') ?>
<?= $paso(4, 'Ver resultados', '<b>Servidores</b>: críticos, importantes, moderados, bajos, CVE y CVSS máximo, ordenados de más a menos riesgo. Clic en un servidor: sus avisos con filtros por severidad, búsqueda, CVE con liga a Red Hat, paquetes «instalado → corrige» y CSV. <b>Avisos y CVE en la flota</b>: busca un CVE (p. ej. <code>CVE-2024-6387</code>), un paquete o un RHSA y ve <b>quién más lo tiene</b>.') ?>
<?= $paso(5, 'Fuentes y re-evaluar', 'Las fuentes se bajan solas cada 24 h al escanear (pestaña <b>Fuentes</b>; un admin puede forzarlo o <b>subir el archivo</b> si Shikata no tiene internet). La descarga usa <code>curl</code> y respeta <code>https_proxy</code>; si Shikata corre en WSL y curl no sale, reintenta por Windows (PowerShell). Si una fuente no baja por red, las demás no se intentan en esa corrida y el escaneo sigue con la copia local, sin esperar. Con <b>Re-evaluar</b> se comparan los paquetes guardados contra las fuentes nuevas <b>sin entrar a los servidores</b>.') ?>
<div class="alert alert-info small"><b>Límites:</b> RHEL 10 todavía no tiene OVAL (Red Hat lo publica solo en CSAF/VEX): se leen sus paquetes y queda «sin fuente». Ubuntu/Debian/SUSE: se recogen los paquetes, falta su fuente. Servidores en EUS/E4S (versión menor fija) pueden salir con avisos que en su canal ya están corregidos con otra versión. Corregir: <code>dnf update --security</code> o <code>dnf update --advisory=RHSA-…</code>, revisando antes con <code>--assumeno</code>; en desarrollo con simulación → canario → bloques, y en producción con control de cambios.</div>
<div class="alert alert-secondary small"><b><i class="bi bi-windows me-1"></i>Windows Server:</b> también se escanea Windows (OpenSSH o WinRM, credencial de Windows, solo lectura con PowerShell). Se leen el producto
(2012, 2012 R2, 2016, 2019, 2022 o 2025, completo o Server Core), el <b>build</b> (<code>10.0.20348.UBR</code>; en 2012/2012 R2 la versión de <code>ntoskrnl.exe</code>) y las actualizaciones instaladas (<code>Get-HotFix</code>).
La fuente son los <b>boletines mensuales de Microsoft</b> (MSRC, formato CVRF, los últimos 24 meses): por cada actualización (KB) traen sus CVE, su severidad y el build que los corrige.
Como las actualizaciones de Windows son <b>acumulativas</b>, el servidor tiene pendiente cada KB cuyo build es mayor que el suyo; cada CVE se cuenta una sola vez (en la KB más nueva). Si la KB ya está instalada pero el build sigue viejo, sale «falta reiniciar».
Sin internet, en <b>Fuentes</b> se sube el boletín <code>.json</code> de cada mes (o un <code>.zip</code> con varios). Windows Server 2008 R2 y anteriores salen «sin fuente»: Microsoft ya no los parcha.
Por ahora cubre Windows; los programas instalados aparte (SQL Server, Exchange, .NET suelto, navegadores) todavía no.</div>

<h5 id="obsolescencia"><i class="bi bi-hourglass-bottom me-2"></i>Obsolescencia</h5>
<p>Dice qué servidores corren un <b>sistema operativo fuera de soporte</b>, cuáles están <b>por vencer</b> y <b>por qué urge</b> actualizar cada uno según sus vulnerabilidades. Menú <a href="/obsolescencia">Seguridad → Obsolescencia</a>, con el selector Linux | Windows | Todos. Es solo lectura y no entra a ningún servidor: usa el inventario, el último barrido de VMware y el último escaneo de vulnerabilidades.</p>
<ul>
<li><b>Sin ningún soporte:</b> ya terminó el soporte normal y también el extendido. No salen parches nuevos.</li>
<li><b>Solo soporte extendido de pago:</b> ya terminó el normal; hay parches únicamente si se contrata el extendido (ELS de Red Hat, ESU de Microsoft, LTSS de SUSE…). Shikata no sabe si lo tienes contratado.</li>
<li><b>Por vencer:</b> le quedan 12 meses o menos. <b>Versión atrasada:</b> la versión mayor tiene soporte, pero los parches normales ya solo salen para la última menor (por ejemplo, RHEL 8 solo en 8.10). No considera los contratos especiales para SAP (E4S).</li>
<li><b>Urgencia:</b> <b>Urgente</b> es obsoleto con avisos críticos, o producción sin ningún soporte; <b>Alta</b>, obsoleto con avisos importantes, sin escanear o sin ningún soporte; <b>Media</b>, los demás obsoletos; <b>Planear</b>, los que están por vencer.</li>
<li><b>Gráficas:</b> el nivel de toda la flota, los servidores por versión, cuántos obsoletos habría cada año si no se actualiza nada y las CVE críticas que siguen abiertas en más servidores obsoletos.</li>
<li><b>También salen las VMs encendidas a las que aún no se entra</b>, con la versión que dice VMware y la marca «sin acceso». VMware a veces no dice la versión exacta (por ejemplo «2016 or later»): esas quedan en «Sin identificar». Los appliances no cuentan: los actualiza su fabricante.</li>
<li><b>Sin escaneo:</b> si un obsoleto sale «sin escaneo de vulnerabilidades», córrelo en <a href="/cve">Vulnerabilidades</a>. En Windows primero hay que cargar la fuente de Microsoft (MSRC) en la pestaña Fuentes.</li>
<li><b>Reporte:</b> el botón de arriba saca Excel o PDF de lo que estás viendo; también está como módulo en el <a href="#centro">Centro de reportes</a> y en el reporte general.</li>
</ul>
<p class="small text-body-secondary">Las fechas vienen incluidas en Shikata (no necesita internet) y se comparan contra el día de hoy, así que un servidor cambia de nivel solo. Si un fabricante mueve una fecha, se corrige en <code>app/Services/Obsolescencia.php</code>.</p>

<h5 id="accesos"><i class="bi bi-person-lock me-2"></i>Cuentas y sudo</h5>
<p>Reporta las <b>cuentas privilegiadas</b> (las que llegan a root o pueden escalar), las <b>cuentas y contraseñas vencidas o por vencer</b>, y mide si sudo <b>cumple los lineamientos</b> con <b>SFIT</b>. Menú <b>Seguridad → Cuentas y sudo</b>.</p>
<?= $paso(1, 'Revisar', 'Marca servidores y usa <b>Revisar accesos</b>. Escoge un usuario <b>con root</b> (sudo que permita shell): <code>/etc/shadow</code> y el sudo de las demás cuentas solo los lee root. Deja prendido <b>SFIT</b> para medir los lineamientos (necesita <code>perl</code> en el servidor). Entra también donde sudo exige terminal (<code>Defaults requiretty</code>). Producción pide confirmar la autorización. La corrida tiene barra de avance general y por servidor.') ?>
<?= $paso(2, 'Qué se lee', 'Cuentas con shell válida, UID 0 o nombradas en sudo: lo que les deja hacer <code>sudo -l</code> (si se cuelga o falla, se evalúa leyendo los sudoers), grupos, llaves SSH, último acceso y las <b>fechas</b> de <code>/etc/shadow</code>. <b>Nunca se leen ni guardan contraseñas</b>: de shadow solo sale si está activa, bloqueada o vacía y las fechas. También: versión de sudo, <code>visudo -c</code>, PermitRootLogin, su solo para wheel, logging secundario, CyberArk EPM y la cabecera (versión) de cada plantilla.') ?>
<?= $paso(3, 'Cómo clasifica', '<b>Llega a root</b>: ALL, una shell o <code>su</code> a root. <b>Puede escalar</b>: comandos como root que permiten abrir una shell o escribir cualquier archivo (editores, intérpretes, <code>systemctl</code>, <code>find</code>, <code>tar</code>…). Luego compara contra su <a href="/accesos/roles">rol esperado</a> y da la severidad: <b>Crítico</b> (UID 0 que no es root, sin contraseña, o escala sin deber), <b>Alto</b>, <b>Medio</b>, <b>Revisar</b> (rol sin definir) u OK.') ?>
<?= $paso(4, 'Veredicto de sudo: sudo-auditor y SFIT', 'Puedes medir sudo con la herramienta propia <b>sudo-auditor</b> (ver <a href="#sudoauditor">su sección</a>) y/o con <b>SFIT</b> si tienes <code>sfit.pl</code>. Salen en columnas separadas para compararlas.') ?>
<?= $paso('4.1', 'SFIT', 'SFIT corre con el filtro global y las versiones mínimas de plantillas. Si el servidor ya tiene <code>/etc/sfit</code> usa sus filtros; si no, pone los de Shikata solo mientras corre. Cuenta lo que <b>queda después del filtro</b>: sin errores ni warnings = <b>Cumple</b>; solo warnings = <b>Cumple con avisos</b>; con errores = <b>No cumple</b>. Las entradas del cliente (CUST) se listan aparte. No deja archivos: borra su temporal de <code>/dev/shm</code>, su CSV, y regresa los reportes viejos que SFIT purga (deja solo 15).') ?>
<?= $paso(5, 'Ver y reportar', '<b>Cuentas privilegiadas</b>, <b>Por vencer</b> (escoge los días, 30 por omisión) y <b>Lineamientos de sudo</b> para toda la flota; clic en un servidor para su detalle. El botón <b>Reporte</b> saca <b>Excel o PDF</b>: privilegiadas, vigencias, SFIT o el completo; dentro de un servidor, solo de ese servidor.') ?>
<?= $paso('5.1', 'Cuentas autorizadas', 'Si una cuenta sí puede tener root, un administrador la marca en <b>Cuentas privilegiadas</b> y le da <b>Autorizar</b>: pide motivo, folio y vencimiento, y vale para los servidores marcados o para todos. Sale de la lista general, de los contadores, del tablero y de los hallazgos, y se ve en la pestaña <a href="/accesos/autorizadas">Autorizadas</a> y en su propia sección de los reportes. Al vencer o quitar el permiso vuelve a la lista general. <b>Nunca se esconden</b>: una cuenta sin contraseña, otra cuenta con UID 0, el Invitado de Windows, ni una autorizada solo para comandos acotados que ya llega a root. El permiso no cambia nada en los servidores, ni el veredicto de SFIT, ni quita la cuenta de <b>Por vencer</b>.') ?>
<?= $paso(6, 'Roles esperados', 'En <b>Roles esperados</b> un administrador dice qué nivel debe tener cada cuenta (llega a root, solo comandos acotados, ninguno) o un patrón (p. ej. <code>^s-</code>). Al guardar se <b>reclasifican</b> los últimos escaneos sin entrar a los servidores.') ?>
<div class="alert alert-info small"><b>Solo lectura:</b> no cambia cuentas, contraseñas ni sudo. Corregir lo que salga (quitar un NOPASSWD ALL, renovar una vigencia) se hace aparte: en desarrollo con simulación → canario → bloques; en producción con control de cambios.</div>

<div class="alert alert-secondary small"><b><i class="bi bi-windows me-1"></i>Windows:</b> también se revisa Windows (OpenSSH o WinRM, credencial de Windows, solo lectura con PowerShell). Ahí el «sudo» es pertenecer a grupos locales con privilegio,
que se reconocen por su SID (igual en Windows en español o en inglés): <b>Administradores</b> = acceso total (como root); Operadores de copia de seguridad, de servidores, de cuentas, de impresión y Administradores de Hyper-V = parcial con escape conocido
(pueden llegar a administrador); Usuarios avanzados = parcial; Escritorio remoto y Administración remota = acceso sin privilegio. Salen todas las cuentas locales y las cuentas y <b>grupos de dominio</b> que están en esos grupos
(un grupo de dominio en Administradores hace administradores a todos sus miembros). El Administrador integrado (RID 500, aunque esté renombrado) cuenta como root; el Invitado habilitado es crítico.
Vigencia: edad y vencimiento de la contraseña (o «nunca vence»), cuenta deshabilitada o bloqueada por intentos y último inicio de sesión. Arriba se ven UAC, Escritorio remoto y NLA, LAPS, WDigest, token completo para administradores locales remotos,
OpenSSH, dominio y la política de contraseñas (longitud mínima, vigencia y bloqueo). SFIT y sudo-auditor son solo para Linux.</div>
<h5 id="sudoauditor"><i class="bi bi-shield-check me-2"></i>sudo-auditor (<code>sudo_shikata_auditor.py</code>)</h5>
<p><b>Qué es:</b> un <b>auditor de sudo</b> de solo lectura, hecho desde cero y libre (<b>GPL-3.0</b>). Es un solo archivo de Python que está en <code>herramientas/sudo-auditor/</code>. Lee <code>/etc/sudoers</code>, <code>/etc/sudoers.d/*</code> y cualquier <code>#include</code>; entiende alias, <code>Defaults</code>, etiquetas (<code>NOPASSWD</code>, <code>NOEXEC</code>…) y usuarios <i>runas</i>; y revisa cada regla contra <b>20 controles</b> y contra tu política. Al final dice <b>Cumple</b> o <b>No cumple</b>.</p>
<p><b>Para qué sirve:</b></p>
<ul class="small">
  <li><b>Saber quién puede ser root de verdad</b>, no solo quién tiene <code>ALL</code>: también quien corre como root <code>vi</code>, <code>less</code>, <code>find</code>, <code>tar</code>, <code>python</code>…, porque desde ahí se abre una shell. Usa los datos de <b>GTFOBins</b> (455 programas), incluidos en el archivo: no necesita internet.</li>
  <li><b>Encontrar huecos típicos</b>: <code>NOPASSWD: ALL</code>, listas negras (<code>ALL, !/bin/su</code>) que se brincan copiando el programa, comodines, comandos sin ruta completa, scripts que otro usuario puede modificar, <code>env_keep</code> con <code>LD_PRELOAD</code>, archivos de sudoers con permisos malos o que sudo ignora.</li>
  <li><b>Medir cumplimiento</b> contra tu propio estándar (CIS, PCI, ISO 27001): quién puede tener root, qué <code>Defaults</code> son obligatorios y qué excepciones están aprobadas, con su motivo.</li>
  <li><b>Revisar una plantilla o un respaldo antes de aplicarlo</b>, con <code>--raiz</code>, sin tocar ningún servidor.</li>
</ul>
<?= $paso(1, 'Desde Shikata', 'En <b>Seguridad → Cuentas y sudo → Revisar accesos</b> prende <b>sudo-auditor</b>. Viaja por stdin con el Python del servidor (2.7 o 3) y no deja archivos. Sale como columna en la lista y en la corrida, y como tarjeta con los hallazgos en el detalle del servidor (cada regla con su archivo, línea, quién, comando y enlace a GTFOBins).') ?>
<?= $paso(2, 'Política', 'Opcional: <code>storage/accesos/sudo_auditor_politica.json</code>, con el formato de <code>herramientas/sudo-auditor/politica.ejemplo.json</code>. Ahí van <code>root_completo_permitido</code>, <code>defaults_requeridos</code>, <code>excepciones</code> (regla, usuario, comando, archivo y motivo), <code>severidad</code>, <code>ignorar_reglas</code> y <code>estricto</code>. Sin política se usa la base: solo <code>root</code> puede tener root completo; cualquier otro <code>ALL</code> sale como hallazgo.') ?>
<?= $paso(3, 'Veredicto', '<b>Cumple</b> si no queda ningún hallazgo ERROR (con <code>estricto</code>, tampoco WARN). Los hallazgos que coinciden con una excepción salen como <b>EXCEPCIÓN</b> y no cuentan. Los programas que no existen en el servidor y los alias sin usar se juntan en un solo aviso informativo por línea o por archivo.') ?>
<?= $paso(4, 'Sola, sin Shikata', 'Copia el archivo a cualquier Linux y córrelo con root:<br>'
  . '<code>sudo python3 sudo_shikata_auditor.py</code> reporte en texto<br>'
  . '<code>sudo python3 sudo_shikata_auditor.py --json</code> · <code>--csv hallazgos.csv</code> para juntar resultados<br>'
  . '<code>sudo python3 sudo_shikata_auditor.py --politica mi_politica.json</code> contra tu estándar<br>'
  . '<code>python3 sudo_shikata_auditor.py --raiz /copia</code> audita una copia (carpeta con <code>etc/sudoers</code>), sin root<br>'
  . '<code>python3 sudo_shikata_auditor.py --reglas</code> catálogo de las 20 reglas · <code>--help</code> ayuda<br>'
  . '<code>ssh srv \'sudo python3 - --json\' &lt; sudo_shikata_auditor.py</code> sin copiar nada al servidor<br>'
  . 'Código de salida: 0 cumple · 1 no cumple · 2 no se pudo revisar. Más detalle en el <code>README.md</code> de la carpeta.') ?>
<?= $paso(5, 'Actualizar GTFOBins', '<code>python3 herramientas/sudo-auditor/actualizar_gtfobins.py</code> baja la lista nueva de GitHub y la mete al script. Sin red: <code>--local</code> con una copia del repositorio. Las pruebas se corren con <code>python3 herramientas/sudo-auditor/pruebas/correr.py</code>.') ?>
<div class="alert alert-warning small"><b>Apagada por omisión.</b> En una prueba, algunos servidores dejaron de contestar SSH después de correrla, posiblemente por un control de seguridad que vigila código de Python mandado por stdin como root. Antes de usarla en la flota, pide el visto bueno de seguridad. No intentes esquivar el control.</div>

<h5 id="descubrimiento"><i class="bi bi-radar me-2"></i>Software descubierto</h5>
<p>Shikata encuentra qué corre y qué está instalado en cada servidor: servidores de aplicaciones (Tomcat, JBoss/WildFly, WebSphere, Liberty, WebLogic), servidores web (Apache, IBM HTTP Server, Nginx),
bases de datos (Oracle, Db2, PostgreSQL, MySQL/MariaDB, HANA, MongoDB, Redis), instancias SAP, mensajería (Kafka, ActiveMQ, IBM MQ, RabbitMQ), integración, planificadores (Control-M, Redwood),
contenedores, clusters, agentes de monitoreo, seguridad y respaldo, y las versiones de Java que usan. Lo que no reconoce sale como <b>sin clasificar</b>, para que no se escape nada.</p>
<?= $paso(1, 'Descubrir', 'En <b>Descubrimiento → Software descubierto</b> marca servidores y dale <b>Descubrir software</b>. Escoge el usuario o deja el automático (la credencial que ya entró a cada servidor).') ?>
<?= $paso(2, 'Ver la flota', '«Qué hay en la flota» agrupa por categoría; el número es en cuántos servidores está cada producto y al darle clic ves dónde, en qué versión, con qué usuario, ruta y puertos. «Todo lo encontrado» tiene la tabla completa con filtros y búsqueda.') ?>
<?= $paso(3, 'Por servidor', 'Cada servidor muestra todo lo encontrado por categoría y, si ya tenía un descubrimiento anterior, <b>qué apareció y qué desapareció</b> desde entonces.') ?>
<?= $paso(4, 'Reportes', 'Botón <b>Reporte</b>: inventario de software (sin agentes), descubrimiento completo o solo agentes, en Excel o PDF, de toda la flota o de un servidor.') ?>
<div class="alert alert-info small"><b>Solo lectura y sin sudo:</b> el descubridor viaja dentro del comando (no se copia ni se deja nada en el servidor), lee <code>/proc</code>, los paquetes y los archivos de versión,
y ejecuta solo <code>--version</code> de lo que encuentra. Lo que parezca contraseña en una línea de comando se oculta en el servidor antes de salir. Sin sudo hay datos que no siempre se pueden leer
(por ejemplo los puertos de un Tomcat cuyo <code>server.xml</code> es privado, o qué proceso abrió cada puerto): en ese caso la columna queda vacía.</div>
<div class="alert alert-secondary small"><b><i class="bi bi-windows me-1"></i>Windows:</b> también se descubre en Windows, por la misma conexión de la recolección (OpenSSH o, si no hay, WinRM) y con una credencial de Windows.
Un PowerShell de solo lectura lee los servicios, los programas instalados, los roles, los puertos en escucha (<code>netstat -ano</code>) y los procesos, más SQL Server, .NET e IIS del registro; no instala ni deja nada.
Shikata lo clasifica en las mismas categorías (SQL Server, Oracle, IIS, Tomcat, IBM MQ, Control-M, SAP, agentes de monitoreo, seguridad, respaldo y gestión…) y agrega <b>Infraestructura Windows</b>:
Active Directory, DNS, DHCP, Certificate Services, AD FS, NPS, WSUS y Escritorio remoto. Los servicios que no son de Windows y no reconoce salen como <b>sin clasificar</b>.</div>

<h5 id="software"><i class="bi bi-box-seam me-2"></i>Software instalado</h5>
<p>La lista completa de lo que tiene instalado cada servidor, Linux y Windows, comparada contra la política de software de la cuenta. Software descubierto dice qué corre; aquí está todo lo instalado, corra o no.</p>
<?= $paso(1, 'Escanear', 'En <b>Descubrimiento → Software instalado</b> marca servidores y dale <b>Escanear software</b>. También se puede dejar en <a href="/programaciones">Programaciones</a>.') ?>
<?= $paso(2, 'Definir la política', 'En <b>Política</b> un administrador agrega reglas de permitido o no permitido por nombre, por editor o por ambos. Se puede pegar una lista, un nombre por línea, y <code>*</code> abarca cualquier texto. Hay reglas sugeridas para empezar. Si dos reglas chocan, gana no permitido.') ?>
<?= $paso(3, 'Decidir lo que falta', 'Lo que ninguna regla cubre sale <b>por revisar</b>. En <b>Catálogo</b> cada software aparece una sola vez: marca varios y dale <b>Permitir</b> o <b>No permitir</b>.') ?>
<?= $paso(4, 'Excepciones', 'Si un servidor sí necesita algo no permitido, abre el servidor y dale <b>Excepción</b>: pide motivo y fecha de vencimiento (máximo un año). Al vencer vuelve a salir como no permitido.') ?>
<?= $paso(5, 'Cambios', 'Desde el segundo escaneo, <b>Cambios</b> muestra qué se instaló, qué se quitó y qué cambió de versión.') ?>
<?= $paso(6, 'Reportes', 'Botón <b>Reporte</b>: no permitido, por revisar, inventario y cambios, en Excel, PDF o CSV, de la flota o de un servidor. El detalle de una flota grande se baja en CSV. También es un capítulo del <a href="#centro">Centro de reportes</a>.') ?>
<div class="alert alert-info small"><b>Solo lectura y sin sudo.</b> En Linux lee los paquetes RPM o DEB, snap y flatpak; en Windows, el registro de programas y los roles. La política clasifica y reporta: Shikata no bloquea ni desinstala nada.</div>
<div class="alert alert-secondary small"><b>Lo que no se ve:</b> un programa copiado a mano, sin instalador ni paquete, no aparece en la lista. En Linux se agregan las aplicaciones en carpetas propias (por ejemplo <code>/opt</code>) si el servidor ya tiene <a href="#descubrimiento">Software descubierto</a>. En Windows, lo instalado para un solo usuario se ve cuando ese usuario tiene sesión abierta. El editor es el que declara el propio paquete.</div>

<h5 id="dependencias"><i class="bi bi-diagram-2 me-2"></i>Dependencias de aplicaciones</h5>
<p>Menú <b>Descubrimiento → Dependencias de aplicaciones</b>. Responde <b>quién se comunica con quién, por qué puerto y con qué servicio</b>: «el SAP de A llama al gateway RFC de B por el 3300», «estos 6 servidores montan NFS de C», «estos clientes consumen la API de D por el 8443». Sirve para saber <b>a quién le pegas si reinicias o apagas un servidor</b> (ventanas de parches, cambios, decomisos, migraciones).</p>
<p><b>Cómo se obtiene (solo lectura).</b> En <b>Servidores y corridas</b> marcas servidores y das <b>Tomar fotos de las conexiones</b>. En cada servidor se corre <code>ss</code> varias veces, una cada 30 s: conexiones TCP establecidas y puertos en escucha. Solo se leen direcciones, puertos y el nombre del proceso, <b>nunca el contenido</b> de lo que viaja. No se instala ni se deja nada. Sin sudo se ven todas las conexiones; con la opción de sudo (si la credencial lo tiene) también sale qué proceso abrió cada una. <b>En Windows</b> se hace lo mismo con PowerShell (<code>Get-NetTCPConnection</code>; en Windows viejos, <code>netstat -ano</code>) por OpenSSH o WinRM; con una cuenta administradora se ve el proceso de todas las conexiones, sin sudo.</p>
<p><b>Cómo se arma.</b> Si el puerto local está en escucha, es alguien consumiendo un servicio de ese servidor (entra); si no, es el servidor consumiendo algo de otro (sale). Cada IP se cruza con el inventario (IP de acceso, IPs del SO y de VMware) y cada puerto con lo que <a href="#descubrimiento">Software descubierto</a> vio escuchando ahí: así sale «SAP NetWeaver AS ABAP · gateway 00» en lugar de «puerto 3300». Si no hay descubrimiento, se usa una tabla de puertos conocidos (Db2, Oracle, NFS, HTTPS, rangos SAP…). Si el mismo flujo lo ven los dos lados, se cuenta una vez («visto desde origen y destino»).</p>
<p><b>Se acumula.</b> Cada corrida suma sus fotos a lo que ya había: cada flujo guarda primera vez, última vez y en cuántas fotos se vio. Una sola corrida se pierde lo que no estaba conectado en ese momento (un batch nocturno, una interfaz que corre cada hora): <b>prográmala</b> varias veces al día durante una o dos semanas en <a href="#programaciones">Programaciones</a> (tipo «Dependencias de aplicaciones»). Lo que no se vuelve a ver en 90 días se olvida solo.</p>
<ul>
<li><b>Mapa de comunicación:</b> grafo de puntos con flechas, de quien abre la conexión (cliente) a quien la atiende (servicio). Más gruesa = vista en más fotos. Lo que está fuera del inventario se agrupa por red (/24). Con el botón <b>Flujo</b> (encendido por omisión) unos puntitos viajan por cada flecha en el sentido de la comunicación; más rápidos y más seguidos entre más veces se vio. Clic en un punto = lo que consume y quién lo consume, con puertos, y dos botones: <b>Seguir el flujo</b> (lo que consume, luego lo que eso consume… hasta 6 saltos) y <b>¿De dónde le llega?</b> (el camino al revés). Cada salto se va llenando como barra de progreso, el servidor alcanzado hace un pulso y el panel narra el recorrido salto por salto con puertos y servicios (<b>Repetir</b> lo vuelve a reproducir). Si tu equipo tiene activado «reducir movimiento», los puntitos arrancan apagados. En <a href="/programaciones">Programaciones</a> puedes dejarla corriendo sola (tipo «Dependencias de aplicaciones»), con el número de fotos y si usa sudo; conviene en la madrugada, para ver los procesos nocturnos. Con <b>Color: por función</b> cada servidor se pinta según lo que Software descubierto vio corriendo en él: SAP ABAP, SAP Java, base de datos, web y aplicaciones, archivos (también si atiende NFS o SMB aunque no tenga descubrimiento) u otro; lo de fuera del inventario va en gris. El botón <b>Futuro / Clásico</b> cambia el estilo del mapa (aquí y en el Mapa de relaciones) y se recuerda en tu navegador: el modo futuro es un tablero tipo HUD con fondo oscuro, servidores de neón con anillo de radar, conexiones de luz con el color del origen al destino, datos que viajan como cometas, el recorrido de «Seguir el flujo» en magenta y producción con anillo blanco punteado. Filtros: sitio, fotos mínimas (para quitar lo esporádico) e «Incluir SSH, monitoreo y agentes» (apagado por omisión: monitoreo, syslog, gestión y SSH tapan la aplicación).</li>
<li><b>Pulso</b> (arriba del mapa): seis mosaicos. <b>Cobertura</b> (% de servidores activos con fotos), <b>Dependencias</b> (flujos con los filtros actuales y cuántos se descubrieron por día), <b>Servicios en uso</b> y el más consumido, <b>Fuera del inventario</b> (IPs, redes y % de flujos con un extremo que no está en Shikata), <b>PROD ↔ no PROD</b> (conexiones entre producción y no producción; si hay, sale en rojo y abajo su tabla) y <b>De quién más se depende</b>.</li>
<li><b>Cadena de consumo</b> (abajo del mapa): diagrama de flujo de 3 columnas: quién consume (por su función), qué servicio y quién lo atiende (los 9 más consumidos; el resto en «Otros»). El ancho de cada banda es el número de flujos. Pasa el mouse por un punto para iluminar toda su cadena; clic en un servidor abre su impacto. A un lado, <b>Servicios más consumidos</b> y <b>De quién más se depende</b> (clientes distintos).</li>
<li><b>Hallazgos:</b> lo que conviene revisar, agrupado para trabajarlo. <b>Conexiones entre producción y no producción</b> (por par de servidores), <b>servicios sin cifrar</b> (Telnet, FTP, HTTP, LDAP 389, rsync, VNC, Redis, Memcached, Docker sin TLS…), <b>fuera del inventario</b> agrupado por red (con «Dar de alta», que pasa esas IPs a Equipos por IP), <b>puertos sin identificar</b> y <b>dependencias nuevas</b> de los últimos 7 días. Un operador puede <b>Aceptar</b> un hallazgo escribiendo el motivo: deja de contar como abierto, pero queda visible con quién, cuándo y por qué, y en la Bitácora; «Quitar» lo regresa.</li>
<li><b>Cómo se nombra cada puerto:</b> primero el <b>nombre que le puso un operador</b> (en Hallazgos → Puertos sin identificar; se puede marcar como gestión/monitoreo para que se oculte con SSH y agentes), luego el producto que Software descubierto vio escuchando ahí, luego los puertos conocidos (y rangos SAP), y por último el <b>proceso que escucha</b> (db2sysc = IBM Db2, oracle = Oracle, gwrd = SAP gateway, ms.sap = SAP message server, icman = SAP ICM, hdb* = SAP HANA, httpd/nginx, postgres…). Si nada lo dice, sale «proceso · puerto» o «puerto N».</li>
<li><b>IPs de cada servidor:</b> además de la IP de acceso y las que reporta el inventario, Shikata aprende las <b>IPs locales que el servidor usó en las fotos</b> (su segunda red, por ejemplo), así esas conexiones ya no salen como «fuera del inventario». Una IP que aparece en dos o más servidores (el bridge de Docker, el de libvirt, una VIP que se mueve) no se le asigna a ninguno.</li>
<li><b>Flujos:</b> la tabla completa (origen, destino, puerto, servicio, proceso, fotos, primera y última vez) con descarga en CSV. Cada punto lleva el color de su función y la columna Fotos una barra de <b>persistencia</b>: más llena = se vio en más fotos (conexión constante).</li>
<li><b>Análisis de impacto</b> (clic en un servidor): mosaicos con cuántos lo consumen, de cuántos depende, qué puertos atiende, cuántos extremos están fuera del inventario y cuántas fotos tiene. Luego el <b>moño de impacto</b>: a la izquierda quién lo consume y por qué servicio entra, al centro el servidor, a la derecha por qué servicio sale y de quién depende. Debajo, las tablas <b>quién depende de él</b> y <b>de qué depende él</b>, y su mapa directo o a 2 saltos.</li>
</ul>
<p class="small text-body-secondary">Límites: detrás de un balanceador o NAT se ve la IP del balanceador, no la del servidor real. Solo se ve lo que pasa por los servidores Linux escaneados. UDP no se registra. Las conexiones de segundos que caen entre dos fotos pueden no salir; para eso son las corridas programadas.</p>

<h5 id="salud"><i class="bi bi-heart-pulse me-2"></i>Healthcheck y healthcheck de clusters</h5>
<p>Revisa la salud de cada servidor: CPU, I/O wait, carga, memoria disponible, swap, OOM killer y errores de disco o hardware de las últimas 24 h, espacio e inodos de cada disco,
sistemas de archivos que el kernel pasó a solo lectura, montajes de <code>/etc/fstab</code> que no están montados, montajes de red que no responden, hora sincronizada (chrony/ntpd),
unidades systemd en falla, reinicio pendiente, gateway (por ping o, si filtra ICMP, por ARP), que se resuelva su nombre, procesos zombie y bloqueados en disco.</p>
<p><span>Además valida el fstab con</span> <code>findmnt --verify</code><span> (RHEL 8 en adelante): errores de sintaxis, dispositivos que no existen y puntos de montaje repetidos salen como advertencia (si son errores) o como aviso, con el detalle, antes de que un reinicio deje el servidor en modo de emergencia. Un punto de montaje escrito en el fstab con diagonal al final (</span><code>/opt/app/</code><span>) cuenta como montado.</span></p>
<p>Si el servidor es nodo de un cluster revisa además: servicios corosync/pacemaker, quórum, coordinador (DC), nodos en línea / fuera / standby / UNCLEAN, recursos fallidos y detenidos
(los deshabilitados a propósito no cuentan), acciones fallidas, fencing (STONITH deshabilitado, sin dispositivo o caído), modo mantenimiento, restricciones que dejó un <code>pcs resource move/ban</code>
y enlaces de corosync. En Oracle RAC: clusterware, nodos y recursos fuera de su estado. En Veritas VCS: sistemas y grupos de servicio.</p>
<div class="alert alert-secondary small"><b><i class="bi bi-windows me-1"></i>Windows:</b> el healthcheck general también corre en Windows (OpenSSH o WinRM, credencial de Windows, solo lectura con PowerShell)
y califica con los mismos umbrales: tiempo encendido, uso de CPU y cola del procesador, memoria disponible, memoria comprometida, archivo de paginación, espacio de cada disco, unidades de red,
hora (<code>w32tm</code>: fuente, desfase y última sincronización), servicios automáticos detenidos (sin contar los de inicio retrasado o por desencadenador que ya terminaron, ni los que Windows deja
detenidos a propósito), reinicio pendiente (actualizaciones que esperan reinicio = advertencia; solo archivos por reemplazar = aviso), errores de disco o hardware y apagados inesperados de las últimas 24 h
(visor de eventos), adaptadores de red desconectados, gateway (ping o ARP) y que se resuelva su nombre. El healthcheck de clusters de Windows (Failover Cluster) todavía no.</div>
<?= $paso(1, 'Revisar', 'En <b>Salud → Healthcheck</b> marca servidores y dale <b>Revisar salud</b>. En <b>Healthcheck de clusters</b> hay un botón por cluster y uno para todos (solo revisa la parte de cluster de sus nodos).') ?>
<?= $paso(2, 'Ver', 'Las tarjetas de arriba filtran por estado y «Qué falla más» filtra por revisión. Los críticos que no estaban en el healthcheck anterior salen como <b>nuevos</b>. En cada servidor se marca qué empeoró y qué mejoró.') ?>
<?= $paso(3, 'Clusters', 'Cada cluster muestra una tabla revisión × nodo y avisa si los nodos no ven lo mismo (partición / split-brain). Las copias de VM que corren pacemaker solas salen aparte como «aisladas».') ?>
<?= $paso(4, 'Reportes', 'Botón <b>Reporte</b>: hallazgos de servidores o de clusters en Excel o PDF.') ?>
<div class="alert alert-info small"><b>Solo lectura.</b> El script viaja dentro del comando y no deja nada en el servidor. Con <b>sudo</b> (si la credencial lo tiene) se ven el estado del cluster y los mensajes del kernel;
si sudo falla se repite sin sudo y lo que no se pudo leer sale como <b>sin permiso</b>. Los umbrales (85/95 % de disco, 10/5 % de memoria libre, 50/80 % de swap…) se cambian en la configuración (<code>salud_umbrales</code>).</div>

<h5 id="postcuantico"><i class="bi bi-shield-lock me-2"></i>Preparación postcuántica (SSH)</h5>
<p>Una computadora cuántica suficientemente grande podría romper el intercambio de llaves clásico (curve25519, ECDH, Diffie-Hellman) con el que hoy se protege cada sesión SSH.
El riesgo ya existe: alguien puede <b>guardar hoy</b> el tráfico cifrado y <b>descifrarlo mañana</b>. La defensa es el intercambio <b>híbrido</b>, que combina el clásico con uno
postcuántico (<b>ML-KEM-768</b>, estándar NIST FIPS 203, o <b>sntrup761</b>): si alguno de los dos se rompe, el otro sigue protegiendo la sesión.</p>
<?= $paso(1, 'Revisar', 'En <b>Seguridad → Preparación postcuántica</b> marca servidores y dale <b>Revisar</b>. Escoge cómo llegar: por el bastión de la credencial de cada servidor (automático), por un bastión fijo o directo.') ?>
<?= $paso(2, 'Leer', 'Cada servidor queda como <b>Híbrido postcuántico</b>, <b>Solo clásico</b> o <b>Sin respuesta</b>, con su versión de OpenSSH, el intercambio que negocia el cliente SSH de Shikata y los <b>algoritmos débiles</b> que anuncia (SHA-1, CBC, MD5, DH de 1024 bits, firmas ssh-rsa). En el detalle de cada servidor está la lista completa y qué hacer.') ?>
<?= $paso(3, 'Corregir', 'OpenSSH 9.0 o más nuevo trae sntrup761 y 9.9 o más nuevo trae ML-KEM: si el servidor ya lo tiene pero sale «Solo clásico», está apagado por configuración (KexAlgorithms en sshd_config o la política criptográfica del sistema). Con OpenSSH más viejo hace falta subir de versión de sistema operativo. Los débiles se quitan en el mismo lugar.') ?>
<?= $paso(4, 'Programar', 'En <b>Programaciones</b> existe el tipo <b>Preparación postcuántica</b> para revisarlo cada semana y ver el avance en las gráficas. El reporte sale en Excel y PDF.') ?>
<div class="alert alert-info small"><b>Solo lectura y sin iniciar sesión.</b> <code>bin/ssh_pq.py</code> (solo librería estándar de Python) abre el puerto SSH, intercambia el saludo, lee el mensaje
<code>KEXINIT</code> en el que el servidor anuncia sus algoritmos <b>antes</b> de pedir usuario, y cierra. No manda usuario ni contraseña, así que no cuenta para el bloqueo por intentos
fallidos y no deja archivos; en el log del servidor queda a lo más una conexión cerrada antes de autenticar. Por el bastión usa <code>ssh -W</code> con una sola conexión compartida.
Los servidores de producción piden confirmar autorización y quedan en la bitácora. Las VMs de Google Cloud (que entran por IAP) todavía no se revisan.</div>

<div class="alert alert-secondary small"><b><i class="bi bi-windows me-1"></i>Windows:</b> se revisa igual el <b>OpenSSH for Windows</b> (servicio sshd en el puerto 22), sin iniciar sesión. La recomendación cambia: actualizar el componente Win32-OpenSSH a una versión basada en OpenSSH 9.9 o superior y ajustar <code>KexAlgorithms</code>, <code>Ciphers</code> y <code>MACs</code> en <code>C:\ProgramData\ssh\sshd_config</code>. Un Windows sin OpenSSH (solo WinRM o Escritorio remoto) sale «Sin respuesta».</div>
<h5 id="respaldos"><i class="bi bi-safe me-2"></i>Respaldos cifrados (híbrido postcuántico)</h5>
<p>Los respaldos guardan la base de datos, las llaves (incluida la que cifra las credenciales), los <code>known_hosts</code> y la configuración. Se cifran con <b>ML-KEM-768 + X25519</b>
(la llave del archivo sale de los dos secretos con HKDF-SHA256) y los datos con <b>XChaCha20-Poly1305</b>. Solo quien tenga una llave privada de destinatario puede abrirlos: ni siquiera quien entre al servidor de Shikata.</p>
<?= $paso(1, 'Llaves', 'En <b>Administración → Respaldos cifrados</b> dale <b>Nueva llave</b>. Se descarga <b>una sola vez</b> el archivo <code>.shkkey</code> con la llave privada (puedes protegerlo con una frase de paso de 12 caracteres o más). Shikata solo guarda la pública. Conviene tener dos llaves, guardadas por personas distintas y fuera del servidor.') ?>
<?= $paso(2, 'Respaldar', '<b>Respaldar ahora</b> o, mejor, una programación del tipo <b>Respaldo cifrado</b> (por ejemplo diario a las 02:00). Se conservan los últimos 14. Si pausas una llave, los respaldos siguientes ya no se cifran para ella.') ?>
<?= $paso(3, 'Restaurar', 'En cualquier máquina con PHP + sodium y OpenSSL 3.5 o más nuevo, sin red: <code>php bin/shikata_pq.php descifrar respaldo.tgz.shkpq mi_llave.shkkey</code>, luego <code>tar -xzf</code> y copia <code>storage/</code> y <code>config/config.php</code> a su lugar con Shikata detenido. Si el archivo se alteró o está incompleto, no se descifra.') ?>
<div class="alert alert-warning small">Si pierdes <b>todas</b> las llaves privadas, los respaldos no se pueden abrir. Si el openssl del servidor es anterior a 3.5, los respaldos se cifran solo con X25519 y la pantalla lo marca como <b>solo clásico</b>.</div>

<h5 id="firmas"><i class="bi bi-patch-check me-2"></i>Firma de reportes y Verificar documento</h5>
<p>Cada Excel y PDF que sale de Shikata se firma con <b>ML-DSA-65</b> (firma postcuántica, estándar NIST FIPS 204) y <b>Ed25519</b>, y queda registrado quién lo descargó y cuándo.
Sirve para demostrar que un reporte entregado a auditoría o a un cliente es exactamente el que generó Shikata.</p>
<?= $paso(1, 'Verificar', 'En <b>Seguridad → Verificar documento</b> sube el archivo. Si no cambió ni un byte sale <b>Auténtico</b>, con las dos firmas válidas, quién lo descargó y cuándo. Abrirlo y volverlo a guardar en Excel ya lo cambia.') ?>
<?= $paso(2, 'Fuera de Shikata', 'Descarga ahí el <code>.firma.json</code> y corre <code>php bin/shikata_pq.php verificar reporte.pdf reporte.pdf.firma.json</code>. Compara la huella con la que muestra Shikata (o con las <b>Llaves públicas</b> de Respaldos cifrados).') ?>

<h5 id="programaciones"><i class="bi bi-calendar-check me-2"></i>Programaciones (corridas automáticas)</h5>
<p>Shikata lanza sola las corridas de solo lectura según un horario tipo cron: inventario completo (VMware, GCP y SO), healthcheck, descubrimiento de software,
medición de cumplimiento, auditoría de cuentas y sudo, y escaneo de CVE. Sirve para que el inventario y los tableros estén siempre al día sin que nadie tenga que acordarse.</p>
<?= $paso(1, 'Crear', 'En <b>Automatización → Programaciones</b> dale <b>Nueva programación</b>: qué se corre, cuándo (botones rápidos o cron <code>min hora día mes día-sem</code>; abajo se ven las próximas 5 fechas), a qué servidores (todos, por sitio, por ambiente o una lista) y con qué usuario.') ?>
<?= $paso(2, 'Usuario fijo', 'Escoge una credencial de servicio para que la corrida no dependa de quién la programó. Si lo dejas en automático se usa la que ya entró a cada servidor.') ?>
<?= $paso(3, 'Producción', 'Queda fuera salvo que actives <b>Incluir producción</b> y confirmes que tienes autorización para entrar con esa frecuencia. Cada corrida queda en la bitácora.') ?>
<?= $paso(4, 'Seguimiento', 'La tabla muestra la próxima y la última corrida. <i class="bi bi-play-fill"></i> la corre ahora, <i class="bi bi-pause-fill"></i> la pausa. En <b>Barridos y recolección</b> las corridas programadas llevan la etiqueta «programada».') ?>
<div class="alert alert-info small">El programador es <code>bin/programador.php</code> y debe correr cada minuto desde el crontab del usuario que corre Shikata (la pantalla avisa si no está corriendo y muestra la línea exacta).
Solo hay una corrida a la vez por cuenta: si a la hora programada hay otra, la programación queda <b>en espera</b> y se lanza en cuanto termine (máximo 6 h; después se omite y lo dice).
Si la máquina estuvo apagada no se acumulan las que se perdieron: corre en el siguiente horario.</div>

<h5 id="ambientes"><i class="bi bi-layers me-2"></i>Ambientes (Producción, Calidad, Performance, Desarrollo, Sandbox)</h5>
<p>Un administrador decide qué es producción y qué no, en <b>Administración → Ambientes</b>. Los ambientes <b>protegidos</b> (Producción) piden autorización antes de entrar en CVE, Cuentas y sudo, Cumplimiento y Aplicar CIS.</p>
<?= $paso(1, 'Por vCenter, datacenter o cluster', 'Pestaña <b>VMware</b>: escoge el ambiente de todo el vCenter y, si hace falta, el de un datacenter o cluster. Cada fila muestra cuántos servidores quedan en cada ambiente.') ?>
<?= $paso(2, 'Google Cloud', 'Pestaña <b>Google Cloud</b>: el ambiente se deduce del nombre del proyecto (prd, qas, dev, sbx…). Puedes decir a qué equivale cada uno o fijar un proyecto en particular.') ?>
<?= $paso(3, 'Por nombre', 'Pestaña <b>Por nombre</b>: patrones como <code>-perf</code> → Performance o <code>^sbx-</code> → Sandbox, para cuando el nombre dice el ambiente y el cluster está mezclado. Se prueban en orden y al escribir ves con cuántos servidores coincide.') ?>
<?= $paso(4, 'Servidores sueltos', 'Pestaña <b>Servidores</b>: marca servidores y fíjales un ambiente a mano (clones con nombre de producción, casos raros). «Quitar ajuste» los regresa a sus reglas. Cada servidor dice <b>de dónde sale</b> su ambiente.') ?>
<?= $paso(5, 'Orden', 'Gana lo más específico: ajuste manual → patrón de nombre → cluster → datacenter → vCenter → proyecto GCP → ambiente GCP → campo «entorno» → sitios de producción de la cuenta. Sin reglas, todo funciona como antes.') ?>
<div class="alert alert-warning small"><i class="bi bi-shield-lock-fill me-1"></i>Si un cambio deja servidores <b>sin protección</b> (dejan de ser producción), Shikata no guarda nada hasta que confirmes con la lista a la vista; el cambio queda en la bitácora. En el <b>Catálogo</b> se cambian nombres, colores y qué ambientes son protegidos (al menos uno debe serlo).</div>

<h5 id="errores"><i class="bi bi-bug me-2"></i>Errores comunes</h5>
<p>Los errores técnicos de red (SSL, <code>[Errno …]</code>, <code>HTTP Error …</code>, tiempos de espera) se muestran con un <b>mensaje claro</b> en el resumen de la corrida, la campanita, Conexiones y el tablero. El texto original no se pierde: en el <b>log de la corrida</b> sale debajo como <i>«↳ detalle técnico»</i>, y en Conexiones al pasar el mouse sobre el error.</p>
<div class="table-responsive"><table class="table table-sm small">
<thead><tr><th>Mensaje</th><th>Qué pasa</th><th>Qué hacer</th></tr></thead><tbody>
<tr><td>«cortó la conexión segura (SSL)» · <code>UNEXPECTED_EOF_WHILE_READING</code></td><td>Algo en medio (firewall, proxy, balanceador) cerró la conexión HTTPS a media negociación, o el vCenter estaba reiniciando.</td><td>Suele ser pasajero: el siguiente barrido lo reintenta. Si se repite, revisa el bastión o la ruta hacia el vCenter.</td></tr>
<tr><td><code>urlopen error … Connection timed out</code></td><td>No se llega al vCenter.</td><td>Edita el vCenter y elige el bastión; revisa host y puerto.</td></tr>
<tr><td><code>No se pudo abrir el túnel por el bastión</code></td><td>Falló el SSH al jump.</td><td>Alias: prueba <code>ssh alias</code> en la máquina de Shikata. Manual: revisa usuario, llave y passphrase.</td></tr>
<tr><td><code>Login rechazado por el vCenter</code></td><td>Usuario o contraseña del vCenter.</td><td>Edita el vCenter y vuelve a escribir la contraseña.</td></tr>
<tr><td>«sin red» en Sin acceso</td><td>Esa IP no contesta en el puerto 22.</td><td>¿Falta bastión en la credencial? ¿Firewall? Si la VM tiene otra IP, ya se probó también.</td></tr>
<tr><td>«credencial rechazada»</td><td>Usuario, contraseña o llave no válidos en ese servidor.</td><td>Agrega otra credencial con prioridad mayor como respaldo.</td></tr>
<tr><td>«sudo falló» en el servidor</td><td>Entró pero sudo pidió otra contraseña o no está permitido.</td><td>Pon la contraseña de sudo en la credencial. El inventario igual se llenó.</td></tr>
<tr><td><code>SSLError</code> / <code>CERTIFICATE_VERIFY_FAILED</code> (GCP)</td><td>La red inspecciona el tráfico SSL.</td><td>Carga el certificado raíz de la red en la conexión de Google Cloud.</td></tr>
<tr><td>«La sesión de gcloud venció» / <code>Reauthentication required</code></td><td>La política de Google venció la sesión.</td><td>Pulsa «Iniciar sesión» en la conexión, o usa una service account.</td></tr>
<tr><td>«Contraseña rechazada» en GCP</td><td>La VM no tiene el password vigente de la credencial, o solo acepta llave (<i>publickey</i>).</td><td>Ve el detalle en la columna Escaneo; se reintenta en 24 h o con «…y reintentar rechazadas».</td></tr>
<tr><td>«Sin conexión IAP» / <code>Connection closed</code></td><td>El túnel abre pero el puerto 22 no contesta (sshd caído, firewall de GCP sin el rango de IAP 35.235.240.0/20).</td><td>Revisa la regla de firewall del proyecto o la VM.</td></tr>
<tr><td>VM Linux que no aparece en Sin acceso</td><td>Está apagada, es plantilla o VMware no reporta IP (sin VMware Tools).</td><td>Revisa la VM en «VMs en VMware».</td></tr>
</tbody></table></div>

<h5 id="roles"><i class="bi bi-people me-2"></i>Cuentas y roles</h5>
<ul><li><b>Administrador</b>: todas las cuentas, crea usuarios, asigna cuentas, ve la bitácora.</li>
<li><b>Operador</b>: en sus cuentas configura conexiones, lanza barridos y recolecciones y edita el inventario.</li>
<li><b>Consulta</b>: solo ve el inventario de sus cuentas.</li></ul>
<p><b>Conectados ahora</b> (Administración → Usuarios y roles): quién tiene la app abierta en los últimos 5 minutos, desde qué hora entró, cuánto tiempo lleva conectado, su última actividad, IP y navegador. La <b>última actividad</b> solo cuenta lo que hace la persona (abrir páginas, enviar formularios); las consultas automáticas de la página, como el progreso de una corrida, no cuentan. Por eso alguien puede salir <i>conectado pero inactivo</i> si dejó la pestaña abierta. En la lista de usuarios, el punto verde marca a los que están conectados. Al cerrar sesión, o cuando la sesión vence por inactividad (2 h) o por duración máxima (12 h), la persona deja de aparecer. El historial de sesiones se guarda 30 días.</p>

<h5 id="seguridad"><i class="bi bi-shield-lock me-2"></i>Seguridad</h5>
<ul><li>Contraseñas, llaves y passphrases se guardan cifradas (libsodium) con una llave maestra fuera de la base (<code>storage/llaves/maestra.key</code>). Nunca se muestran de nuevo. Si esa llave se pierde, hay que recapturar los secretos.</li>
<li>El playbook es de <b>solo lectura</b>: no instala, no cambia nada y no deja archivos en los servidores. Las llaves se escriben un momento en un temporal privado de Shikata y se borran al terminar.</li>
<li>Cada alta, cambio, corrida y acceso queda en la bitácora, sellada contra ediciones (ver <a href="#vigilancia">Integridad</a>).</li></ul>
<p class="mb-1"><b>Protecciones de la aplicación</b> (revisadas el 2026-12-08 con pruebas de ataque reales: XSS guardado y reflejado en todas las páginas, acceso entre cuentas, permisos por rol y CSRF):</p>
<ul>
  <li><b>Inicio de sesión:</b> contraseñas con hash moderno y reglas de complejidad; 5 fallas bloquean la cuenta 15 min; <b>20 fallas desde una misma IP</b> en 15 min frenan esa IP (prueba de contraseñas contra varios usuarios). El mensaje no dice si el usuario existe.</li>
  <li><b>Sesiones:</b> cookie HttpOnly y SameSite (Secure con HTTPS), IDs largos y en modo estricto (no acepta IDs inventados), nuevo ID al entrar y al cambiar contraseña. Se cierran tras <b>2 h sin actividad</b> o <b>12 h</b> en total. Si cambias tu contraseña (o un administrador la resetea), <b>las demás sesiones abiertas de ese usuario se cierran</b>.</li>
  <li><b>Permisos:</b> cada ruta exige su rol (Consulta, Operador, Administrador) y cada consulta filtra por la cuenta activa: cambiar el <code>?id=</code> en la URL no muestra datos de otra cuenta. Todo envío de formulario lleva token CSRF.</li>
  <li><b>Cabeceras:</b> Content-Security-Policy (nada se carga de otros sitios, la app no se puede meter en un iframe ajeno), X-Frame-Options, nosniff, Referrer-Policy, Permissions-Policy y HSTS con HTTPS. No se anuncia la versión de PHP y los errores nunca salen en la página.</li>
  <li><b>Ansible:</b> contraseñas y usuarios van al inventario marcados <code>!unsafe</code>: una contraseña con <code>{{ … }}</code> no puede ejecutar comandos en la máquina de Shikata. Los comandos se lanzan sin shell (sin inyección de comandos).</li>
  <li><b>Archivos:</b> fotos validadas por su contenido real; zips revisados contra rutas <code>..</code>, enlaces simbólicos y bombas de descompresión; importar estándares (que traen playbooks) es solo de Administrador. Lo que Shikata crea queda solo para su usuario (<code>umask 077</code>): base, llaves, logs, respaldos.</li>
  <li><b>Exportaciones:</b> en los CSV, un texto que empiece con <code>= + - @</code> se neutraliza para que Excel no lo ejecute como fórmula; los Excel guardan todo como texto.</li>
  <li><b>Librerías:</b> <code>bin/librerias.sh revisar</code> corre <code>npm audit</code> y <code>pip-audit</code> (requiere internet). Al 2026-12-08: 0 vulnerabilidades conocidas.</li>
</ul>
<div class="alert alert-warning small"><b>Lo que depende de cómo se instala:</b> el servidor de PHP integrado (<code>php -S</code>) es para uso local: déjalo escuchando solo en <code>127.0.0.1</code>. Para que otros entren por la red usa Apache o nginx con PHP-FPM y <a href="#tls">HTTPS</a>. Protege la máquina donde vive Shikata: quien tenga su usuario del sistema tiene la llave maestra. Haz <a href="#respaldos">respaldos cifrados</a>.</div>

<h5 id="ajustes"><i class="bi bi-sliders me-2"></i>Ajustes y temas</h5>
<p>En <a href="/admin/ajustes">Administración → Ajustes</a> un administrador define cómo se ve Shikata para todos.</p>
<ul>
  <li><b>Tema global:</b> se usa en la pantalla de acceso, en la aplicación y en los reportes. Cada usuario puede escoger otro desde la barra superior, pero solo dura su sesión: al volver a entrar regresa el global. El ícono de la pestaña cambia junto con el tema.</li>
  <li><b>Se puede escoger:</b> desmarca los temas que no quieras ofrecer. El global siempre se puede escoger.</li>
  <li><b>Temas propios:</b> nombre, dos colores, textos del acceso e imágenes (ícono de la pestaña, emblema, logos y fondos). Cada imagen: PNG, JPG o WebP de hasta 2 MB; el ícono también puede ser ICO. No se acepta SVG porque puede traer código.</li>
  <li><b>Nombre del producto:</b> un tema propio puede cambiar cómo se llama la aplicación. Sale en el acceso, en las pantallas de ese tema y, si es el global, en los reportes.</li>
  <li><b>Menú lateral:</b> «Clásico» es una sola lista. «Consola» pone las secciones en un riel a la izquierda y al lado las opciones de la que elijas; al plegarlo queda solo el riel y las opciones salen al pasar el mouse.</li>
  <li><b>Reportes:</b> los PDF y Excel usan siempre el tema global, sin importar el que tenga puesto quien los genera. El pie también se cambia aquí. El reporte de parches conserva su propio formato por cuenta.</li>
  <li><b>Dónde se guardan:</b> en <code>storage/temas</code>, junto a los datos y no en el código. Cada cambio queda en la bitácora (<code>ajustes</code>).</li>
</ul>

<h5 id="sso"><i class="bi bi-person-badge me-2"></i>Inicio de sesión único (SSO)</h5>
<p>Shikata puede delegar el inicio de sesión en el proveedor de identidad de la empresa con <b>OpenID Connect</b> (Microsoft Entra ID, Okta, Google Workspace, Keycloak, Authentik…). El usuario pulsa «Entrar con SSO» en el login, se autentica en su proveedor (con el MFA que este exija) y regresa a Shikata ya dentro. <b>Viene deshabilitado</b>: lo configura un administrador en <a href="/admin/sso">Administración → Inicio de sesión único</a>.</p>
<?= $paso(1, 'Registra Shikata en el proveedor', 'Crea una aplicación web («App registration» en Entra ID, «client» en Keycloak) con la URL de regreso <code>https://&lt;tu-shikata&gt;/sso/regreso</code>. Te da un <b>client ID</b> y un <b>client secret</b>. Haz que el token incluya los grupos (en Entra ID: «Token configuration → Add groups claim»; manda los IDs de grupo).') ?>
<?= $paso(2, 'Llena la configuración', '<b>Emisor</b> (issuer) del proveedor, client ID, secret y la <b>URL pública de Shikata</b> (debe ser https). En «Usuarios y roles» pon qué grupos del proveedor son Administrador, Operador o Consulta, y a qué cuentas se asigna un usuario nuevo.') ?>
<?= $paso(3, 'Prueba y habilita', '«Probar conexión con el proveedor» baja su configuración y sus llaves sin iniciar sesión. Al marcar «Habilitar» y guardar se vuelve a probar: si el proveedor no contesta, queda deshabilitado. Desde ese momento aparece el botón en el login.') ?>
<ul>
  <li><b>Roles:</b> salen de los grupos en cada inicio de sesión (gana el más alto). Si sacas a alguien del grupo, a la siguiente entrada baja de rol o ya no entra. Sin grupo, no entra (salvo que elijas un rol por defecto).</li>
  <li><b>Usuarios:</b> se crean solos la primera vez (si lo permites) y se marcan <span class="badge text-bg-info">SSO</span> en Usuarios y roles. No tienen contraseña en Shikata: no entran por el login local, no se les genera contraseña temporal y su contraseña se cambia en el proveedor. Para quitarle el acceso a alguien, desactívalo en Shikata o sácalo de los grupos.</li>
  <li><b>Nunca toma una cuenta local:</b> si ya existe un usuario local con el mismo nombre, el SSO lo rechaza (si no, alguien podría entrar como ese usuario). Un administrador decide si lo renombra o lo borra.</li>
  <li><b>Validación:</b> flujo «authorization code» con PKCE, state y nonce. El token se valida contra las llaves del proveedor (RS256/384/512, ES256/384; nunca «none» ni HS), con emisor, audiencia, vigencia y nonce. Probado contra firmas falsas, tokens de otra aplicación, nonce robado, tokens vencidos y respuestas de otro navegador.</li>
  <li><b>Emergencia:</b> el login con usuario y contraseña de Shikata sigue funcionando: deja al menos un administrador local por si el proveedor se cae.</li>
  <li><b>Red:</b> Shikata tiene que llegar al proveedor (directo o con el proxy de la configuración). Si hay inspección SSL o el proveedor usa una CA interna, pega esa CA en «Red».</li>
  <li>Todo queda en la bitácora: <code>sso_alta</code>, <code>sso_rol</code>, <code>sso_falla</code> (con el motivo), <code>sso_config</code> y los <code>login_ok</code> con detalle «SSO».</li>
</ul>

<h5 id="instalar"><i class="bi bi-tools me-2"></i>Instalación, requisitos y uso sin internet (quien administra Shikata)</h5>
<p>Shikata corre en un servidor dedicado, <b>incluso sin salida a internet</b>: todo lo que usa el navegador (Bootstrap, jQuery, iconos, fuentes, tablas) va dentro del proyecto en
<code>public/vendor/</code> y ninguna página carga nada de internet. Lo de Python se instala dentro del proyecto (<code>.venv</code> y <code>.venv-csd</code>) sin tocar el sistema.
La guía completa está en <code>INSTALAR.md</code>, en la raíz del proyecto.</p>
<table class="table table-sm small">
  <thead><tr><th>Qué</th><th>Para qué</th><th>RHEL / Rocky / Alma</th><th>Debian / Ubuntu</th></tr></thead>
  <tbody>
    <tr><td>PHP 8.2+ (pdo_sqlite, sqlite3, mbstring, curl, openssl, zip, xml, dom, fileinfo)</td><td>la aplicación</td><td><code>dnf install php-cli php-pdo php-mbstring php-xml php-pecl-zip</code></td><td><code>apt install php-cli php-sqlite3 php-mbstring php-curl php-xml php-zip</code></td></tr>
    <tr><td>Python 3.9+ con venv</td><td>Ansible y reportes PDF</td><td><code>dnf install python3</code></td><td><code>apt install python3 python3-venv</code></td></tr>
    <tr><td>Cliente SSH</td><td>entrar a los servidores</td><td><code>dnf install openssh-clients</code></td><td><code>apt install openssh-client</code></td></tr>
    <tr><td>sshpass (opcional)</td><td>CSD con usuario y contraseña</td><td><code>dnf install sshpass</code> (EPEL)</td><td><code>apt install sshpass</code></td></tr>
    <tr><td>cron</td><td>programaciones</td><td><code>dnf install cronie</code></td><td><code>apt install cron</code></td></tr>
    <tr><td>Google Cloud SDK (opcional)</td><td>solo si conectas Google Cloud</td><td colspan="2">instalador de Google en <code>~/google-cloud-sdk</code></td></tr>
  </tbody>
</table>
<p class="small">No hace falta node, npm, composer, base de datos externa ni servidor web aparte. En los servidores revisados solo se necesita SSH y el Python que ya traen (2.7, 3.6 o superior).</p>
<?= $paso(1, 'Con internet', '<code>bin/instalar_ansible.sh</code> → <code>bin/librerias.sh verificar</code> → <code>./iniciar.sh</code> (abre en <code>http://localhost:8090</code>).') ?>
<?= $paso(2, 'Sin internet', 'En una máquina <b>con</b> internet y el mismo sistema y versión de Python que el servidor corre <code>bin/librerias.sh wheels</code> (deja todo lo de Python en <code>vendor/wheels/</code>). Copia el proyecto al servidor y ahí corre <code>bin/instalar_ansible.sh</code>: ve <code>vendor/wheels/</code> e instala sin salir a la red. PHP, Python y sshpass se instalan del repositorio local o el mirror de la organización.') ?>
<?= $paso(3, 'Verificar', '<code>bin/librerias.sh verificar</code> no usa internet y revisa: que las librerías web estén completas y sin modificar (huella SHA-256), que ninguna página use CDNs, PHP y sus extensiones, Python, Ansible, fpdf2, fuentes de los PDF, sshpass, ssh, gcloud y el programador en el crontab.') ?>
<?= $paso(4, 'Programador', 'Agrega al crontab la línea que muestra <b>Automatización → Programaciones</b> (corre cada minuto).') ?>
<div class="alert alert-info small"><b>Qué necesita red.</b> Inventario, healthcheck, descubrimiento, cumplimiento, cuentas y CIS solo necesitan llegar al vCenter y a los servidores por SSH (no internet).
Las fuentes de <b>CVE</b> se bajan de Red Hat; sin internet descarga el <code>rhel-N.oval.xml.bz2</code> en otra máquina y súbelo en <b>Vulnerabilidades → Fuentes</b>. En <b>RHEL 7</b> la fuente es la de ELS (<code>rhel-7-els.oval.xml.bz2</code>), porque la normal se congeló al terminar su mantenimiento (julio de 2024). Contiene todo lo anterior más los avisos nuevos, aunque aplicar esos parches puede requerir la suscripción ELS de Red Hat. Si un servidor responde pero no entrega su lista de paquetes, el escaneo sale en error y no como «sin vulnerabilidades».
<b>Google Cloud</b> es un servicio en internet: necesita salida (o proxy) hacia la API de Google.</div>

<h5 id="librerias"><i class="bi bi-box-seam me-2"></i>Mantener las librerías al día (sin vulnerabilidades)</h5>
<p>Es el equivalente a Maven en Java: cada parte tiene un archivo que dice qué versión usar y un candado con la versión exacta probada.</p>
<table class="table table-sm small">
  <thead><tr><th>Parte</th><th>Qué manda (como <code>pom.xml</code>)</th><th>Candado</th><th>Vulnerabilidades</th></tr></thead>
  <tbody>
    <tr><td>Web: JS, CSS, fuentes</td><td><code>package.json</code> (npm)</td><td><code>package-lock.json</code> y <code>public/vendor/VERSIONES.json</code></td><td><code>npm audit</code></td></tr>
    <tr><td>Python</td><td><code>requirements/shikata.txt</code> y <code>requirements/csd.txt</code> (pip)</td><td>versiones fijas <code>==</code></td><td><code>pip-audit</code></td></tr>
    <tr><td>PHP</td><td colspan="3">no usa librerías de terceros</td></tr>
  </tbody>
</table>
<pre class="bg-body-tertiary p-2 rounded small">bin/librerias.sh revisar      # vulnerabilidades y versiones nuevas (requiere internet)
bin/librerias.sh actualizar   # sube parches y menores, copia a public/vendor/ y revisa (requiere internet)
bin/librerias.sh verificar    # sin internet: que todo esté completo e instalado</pre>
<ul class="small">
  <li>node y npm solo hacen falta en la máquina de quien <b>mantiene</b> Shikata; el servidor donde corre nunca los usa.</li>
  <li>Las <b>versiones mayores</b> (jQuery 3 → 4, DataTables 2 → 3, ansible-core del <code>.venv</code>) se cambian a propósito: se edita el archivo, se actualiza y se prueba toda la aplicación.</li>
  <li><code>.venv-csd</code> se queda en ansible-core 2.16: es el último que habla con el Python de RHEL 7 y 8.</li>
  <li>En GitHub, <b>Dependabot</b> (<code>.github/dependabot.yml</code>) abre un pull request cuando sale una versión nueva o una corrección de seguridad; después de aceptar uno de npm corre <code>bin/librerias.sh copiar</code>.</li>
  <li>En redes con inspección TLS los scripts usan solos el almacén de certificados del sistema.</li>
</ul>
<h5 id="tls"><i class="bi bi-lock me-2"></i>HTTPS con intercambio híbrido postcuántico</h5>
<p>Shikata escucha en <code>127.0.0.1</code>. Para usarlo desde otras máquinas ponlo detrás de nginx o Apache con TLS 1.3 y el grupo <b>X25519MLKEM768</b> (ML-KEM-768 + X25519),
que ya negocian Chrome, Edge y Firefox; los navegadores viejos siguen entrando con X25519. Hace falta que nginx/Apache usen OpenSSL 3.5 o más nuevo.</p>
<pre class="small bg-body-tertiary border rounded p-2"># nginx
ssl_protocols TLSv1.3;
ssl_ecdh_curve X25519MLKEM768:X25519:prime256v1;
location / { proxy_pass http://127.0.0.1:8090; proxy_set_header Host $host; proxy_set_header X-Forwarded-Proto https; proxy_read_timeout 600s; }

# Apache (mod_ssl + mod_proxy_http)
SSLProtocol -all +TLSv1.3
SSLOpenSSLConfCmd Groups X25519MLKEM768:X25519:prime256v1
ProxyPass / http://127.0.0.1:8090/ timeout=600

# comprobar desde otra máquina con OpenSSL 3.5+
openssl s_client -connect shikata.ejemplo.local:443 -groups X25519MLKEM768 &lt;/dev/null 2&gt;/dev/null | grep -i "negotiated group"</pre>
<p class="small">La configuración completa (certificados, HSTS, encabezados y la política criptográfica del sistema) está en <code>INSTALAR.md</code>, sección 5.</p>
</div></div></div>
