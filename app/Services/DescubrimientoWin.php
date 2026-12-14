<?php
namespace App\Services;

/**
 * Descubrimiento de software en Windows: clasifica la salida cruda de ansible/descubrimiento/descubrir_windows.ps1
 * (servicios, programas instalados, roles, puertos, procesos, SQL Server, .NET, IIS) y la convierte al MISMO formato
 * del descubridor de Linux (líneas H/C/L y ##FIN), así se guardan en dsc_* y se ven en las mismas pantallas y reportes.
 */
final class DescubrimientoWin
{
    /**
     * [categoría, producto, servicio (regex sobre el nombre del servicio), ruta/nombre visible (regex), programa instalado (regex), instancia por servicio]
     * El primero que coincide gana. «inst» = el servicio es una instancia (SQL, Oracle, Tomcat, SAP): un componente por servicio.
     */
    private const CATALOGO = [
        // Bases de datos
        ['Base de datos', 'Microsoft SQL Server', '/^(MSSQLSERVER|MSSQL\$.+)$/i', null, null, true],
        ['Base de datos', 'SQL Server Analysis Services', '/^(MSSQLServerOLAPService|MSOLAP\$.+)$/i', null, null, true],
        ['Servidor web', 'SQL Server Reporting Services', '/^(ReportServer(\$.+)?|SQLServerReportingServices|PowerBIReportServer)$/i', null, null, true],
        ['Integración', 'SQL Server Integration Services', '/^MsDtsServer\d*$/i', null, null, false],
        ['Base de datos', 'Oracle Database', '/^OracleService.+$/i', null, null, true],
        ['Base de datos', 'Oracle Listener', '/^Oracle.*TNSListener.*$/i', null, null, true],
        ['Base de datos', 'MySQL', '/^MySQL\d*$/i', '/mysqld\.exe/i', '/^MySQL Server/i', true],
        ['Base de datos', 'MariaDB', '/^MariaDB/i', null, '/^MariaDB/i', true],
        ['Base de datos', 'PostgreSQL', '/^postgresql/i', '/postgres\.exe|pg_ctl\.exe/i', '/^PostgreSQL/i', true],
        ['Base de datos', 'IBM Db2', '/^DB2(?!.*(Remote|License|Governor|Management))/i', '/db2syscs\.exe/i', '/^(IBM )?DB2/i', true],
        ['Base de datos', 'MongoDB', '/^MongoDB/i', '/mongod\.exe/i', '/^MongoDB/i', false],
        ['Base de datos', 'Redis', '/^Redis/i', '/redis-server\.exe/i', null, false],
        // Web y servidores de aplicaciones
        ['Servidor web', 'Microsoft IIS', '/^W3SVC$/i', null, null, false],
        ['Servicio de archivos', 'IIS FTP', '/^FTPSVC$/i', null, null, false],
        ['Servidor web', 'Apache HTTP Server', '/^Apache\d/i', '/httpd\.exe/i', '/^Apache HTTP Server/i', true],
        ['Servidor web', 'nginx', '/^nginx/i', '/nginx\.exe/i', null, false],
        ['Servidor de aplicaciones', 'Apache Tomcat', '/^Tomcat\d*/i', '/tomcat\d*\.exe/i', '/^Apache Tomcat/i', true],
        ['Servidor de aplicaciones', 'JBoss / WildFly', '/jboss|wildfly/i', '/jboss|wildfly/i', '/JBoss|WildFly/i', true],
        ['Servidor de aplicaciones', 'Oracle WebLogic', '/weblogic|^wlsvc/i', '/weblogic/i', '/WebLogic/i', true],
        ['Servidor de aplicaciones', 'IBM WebSphere', '/^IBMWAS/i', '/WebSphere/i', '/WebSphere/i', true],
        ['Servidor de aplicaciones', 'Microsoft SharePoint', '/^SPTimerV4$/i', null, '/^Microsoft SharePoint Server/i', false],
        ['Servidor de aplicaciones', 'Microsoft Exchange', '/^MSExchangeIS$/i', null, '/^Microsoft Exchange Server/i', false],
        // Mensajería, integración y planificadores
        ['Mensajería', 'IBM MQ', '/^(MQ_|MQSeries|IBM MQ)/i', '/amqsvc\.exe/i', '/^IBM (WebSphere )?MQ/i', false],
        ['Mensajería', 'RabbitMQ', '/^RabbitMQ/i', '/erlsrv\.exe/i', '/^RabbitMQ/i', false],
        ['Mensajería', 'Microsoft Message Queuing (MSMQ)', '/^MSMQ$/i', null, null, false],
        ['Integración', 'Microsoft BizTalk Server', '/^BTSSvc/i', null, '/^Microsoft BizTalk Server/i', true],
        ['Integración', 'Informatica', '/^Informatica/i', '/informatica/i', '/^Informatica/i', true],
        ['Integración', 'IBM Sterling', '/sterling/i', '/sterling/i', '/Sterling/i', true],
        ['Planificador de tareas', 'Control-M Agent', '/^(ctmag|Control-M)/i', '/ctmag|controlm/i', '/Control-M/i', true],
        ['Planificador de tareas', 'Control-M Server / EM', '/^(ctm_?server|emgtw|EM_)/i', null, '/Control-M\/(Server|Enterprise)/i', true],
        ['Planificador de tareas', 'AutoSys Agent', '/^(CA-WAAE|WAAE|AutoSys)/i', '/cybAgent/i', '/AutoSys|Workload Automation/i', true],
        // SAP
        ['SAP', 'Instancia SAP', '/^SAP[A-Z0-9]{3}_\d\d$/', null, null, true],
        ['SAP', 'SAP Host Agent', '/^SAPHostControl$/i', null, null, false],
        ['SAP', 'SAP GUI', null, null, '/^SAP GUI/i', false],
        // Infraestructura de Windows (roles)
        ['Infraestructura Windows', 'Active Directory Domain Services', '/^NTDS$/i', null, null, false],
        ['Infraestructura Windows', 'Servidor DNS', '/^DNS$/i', null, null, false],
        ['Infraestructura Windows', 'Servidor DHCP', '/^DHCPServer$/i', null, null, false],
        ['Infraestructura Windows', 'AD Certificate Services', '/^CertSvc$/i', null, null, false],
        ['Infraestructura Windows', 'AD Federation Services', '/^adfssrv$/i', null, null, false],
        ['Infraestructura Windows', 'Network Policy Server (NPS)', '/^IAS$/i', null, null, false],
        ['Infraestructura Windows', 'WSUS', '/^WsusService$/i', null, null, false],
        ['Infraestructura Windows', 'Remote Desktop Licensing', '/^TermServLicensing$/i', null, null, false],
        ['Infraestructura Windows', 'Remote Desktop Connection Broker', '/^Tssdis$/i', null, null, false],
        ['Infraestructura Windows', 'Windows Deployment Services', '/^WDSServer$/i', null, null, false],
        ['Servicio de archivos', 'DFS Replication', '/^DFSR$/i', null, null, false],
        ['Servicio de archivos', 'DFS Namespaces', '/^Dfs$/i', null, null, false],
        // Cluster y virtualización
        ['Cluster', 'Windows Failover Cluster', '/^ClusSvc$/i', null, null, false],
        ['Contenedores y virtualización', 'Hyper-V', '/^vmms$/i', null, null, false],
        ['Contenedores y virtualización', 'Docker', '/^(docker|com\.docker\.service)$/i', null, '/^Docker/i', false],
        // Respaldo
        ['Respaldo', 'Veeam', '/^Veeam/i', '/veeam/i', '/^Veeam/i', false],
        ['Respaldo', 'Commvault', '/^GxCVD|^GxClMgrS|Commvault/i', '/commvault/i', '/Commvault/i', false],
        ['Respaldo', 'IBM Storage Protect (TSM)', '/^(TSM|dsmcad)/i', '/dsmcad\.exe|baclient/i', '/Spectrum Protect|Storage Protect|Tivoli Storage Manager/i', false],
        ['Respaldo', 'Veritas Backup Exec / NetBackup', '/^(BackupExec|NetBackup|bpinetd)/i', null, '/Backup Exec|NetBackup/i', false],
        // Monitoreo
        ['Monitoreo', 'Datadog Agent', '/^datadogagent$/i', '/datadog/i', '/^Datadog Agent/i', false],
        ['Monitoreo', 'Splunk Universal Forwarder', '/^SplunkForwarder$/i', null, '/^UniversalForwarder|Splunk/i', false],
        ['Monitoreo', 'Zabbix Agent', '/^Zabbix Agent/i', '/zabbix_agent/i', '/^Zabbix Agent/i', false],
        ['Monitoreo', 'Microsoft SCOM Agent', '/^HealthService$/i', null, '/^Microsoft Monitoring Agent/i', false],
        ['Monitoreo', 'NSClient++ (Nagios)', '/^nscp$/i', null, '/^NSClient\+\+/i', false],
        ['Monitoreo', 'Dynatrace OneAgent', '/^(Dynatrace|oneagent)/i', '/oneagent/i', '/Dynatrace OneAgent/i', false],
        ['Monitoreo', 'New Relic Infrastructure', '/^newrelic/i', null, '/^New Relic/i', false],
        ['Monitoreo', 'Foglight Agent', '/foglight/i', '/foglight/i', '/Foglight/i', false],
        ['Monitoreo', 'IBM Tivoli Monitoring (ITM)', '/^k\w\wcma|^kntcma/i', '/\\\\ITM\\\\|kntcma/i', '/IBM Tivoli Monitoring/i', false],
        // Seguridad
        ['Seguridad', 'Microsoft Defender Antivirus', '/^WinDefend$/i', null, null, false],
        ['Seguridad', 'CrowdStrike Falcon', '/^CSFalconService$/i', null, '/CrowdStrike/i', false],
        ['Seguridad', 'Palo Alto Cortex XDR', '/^(cyserver|cyverak|cyvrmtgn|tlaservice)$/i', '/\\\\Palo Alto Networks\\\\Traps/i', '/Cortex XDR|Traps/i', false],
        ['Seguridad', 'Trellix / McAfee Agent', '/^(masvc|macmnsvc|McAfeeFramework)$/i', null, '/^(Trellix|McAfee) Agent$/i', false],
        ['Seguridad', 'Trellix / McAfee Endpoint Security', '/^(mfefire|mfetp|mfeesp|mfemms|mfevtp|McShield)$/i', null, '/Endpoint Security|VirusScan/i', false],
        ['Seguridad', 'Trellix Application Control', '/^scsrvc$/i', null, '/Solidcore|Application Control/i', false],
        ['Seguridad', 'Qualys Cloud Agent', '/^QualysAgent$/i', null, '/^Qualys Cloud/i', false],
        ['Seguridad', 'Tenable Nessus Agent', '/^Tenable Nessus Agent$|^NessusAgent$/i', null, '/^Nessus Agent/i', false],
        ['Seguridad', 'Trend Micro Deep Security', '/^(ds_agent|Amsp)$/i', null, '/Deep Security Agent|Trend Micro/i', false],
        ['Seguridad', 'CyberArk EPM', '/^(vf_agent|CyberArk)/i', '/CyberArk/i', '/CyberArk/i', false],
        ['Seguridad', 'Symantec Endpoint Protection', '/^SepMasterService$/i', null, '/Symantec Endpoint Protection/i', false],
        ['Seguridad', 'SentinelOne', '/^SentinelAgent$/i', null, '/Sentinel Agent|SentinelOne/i', false],
        ['Seguridad', 'Sophos Endpoint', '/^Sophos/i', null, '/^Sophos Endpoint/i', false],
        ['Seguridad', 'Tripwire', '/^(Tripwire|TWeagent|twdaemon)/i', '/tripwire/i', '/Tripwire/i', false],
        ['Seguridad', 'Imperva Agent', '/^(Imperva|RemoteAgent)/i', '/imperva/i', '/Imperva/i', false],
        ['Seguridad', 'IBM Guardium S-TAP', '/guardium|^GIM/i', '/guardium/i', '/Guardium/i', false],
        ['Seguridad', 'Rapid7 Insight Agent', '/^ir_agent$/i', null, '/Rapid7/i', false],
        // Gestión
        ['Gestión', 'HCL BigFix Agent', '/^BESClient$/i', null, '/^(IBM |HCL )?BigFix Client|^IBM BigFix/i', false],
        ['Gestión', 'Microsoft Configuration Manager (SCCM)', '/^CcmExec$/i', null, '/Configuration Manager Client/i', false],
        ['Gestión', 'SCCM site server', '/^SMS_EXECUTIVE$/i', null, null, false],
        ['Gestión', 'VMware Tools', '/^(VMTools|VGAuthService|VM3DService|vmvss)$/i', null, '/^VMware Tools$/i', false],
        ['Gestión', 'OpenSSH Server', '/^(sshd|ssh-agent)$/i', null, null, false],
        ['Gestión', 'Google Cloud guest agent', '/^GCEAgent$/i', null, '/Google Compute Engine/i', false],
        ['Gestión', 'Azure Arc / Connected Machine', '/^himds$/i', null, '/Azure Connected Machine/i', false],
        ['Gestión', 'IBM Tivoli Monitoring (ITM)', '/^KNTCMA/i', null, '/^(IBM Tivoli Monitoring|ITM )/i', false],
        // Runtimes (solo instalados)
        ['Runtime', 'Java', null, null, '/^(Java( SE| 8| \d+|\(TM\))|OpenJDK|Eclipse Temurin|Amazon Corretto|Zulu|Microsoft Build of OpenJDK|IBM Semeru|Oracle Java)/i', false],
        ['Runtime', 'Python', null, null, '/^Python \d/i', false],
        ['Runtime', 'Node.js', null, null, '/^Node\.js/i', false],
    ];

    /** Release del registro NDP\v4\Full → versión de .NET Framework */
    private const DOTNET = [533320 => '4.8.1', 528040 => '4.8', 461808 => '4.7.2', 461308 => '4.7.1', 460798 => '4.7', 394802 => '4.6.2', 394254 => '4.6.1', 393295 => '4.6', 379893 => '4.5.2', 378675 => '4.5.1', 378389 => '4.5'];

    /** Salida cruda de PowerShell → texto en el formato del descubridor de Linux */
    public static function convertir(string $crudo): string
    {
        $h = []; $svc = []; $prog = []; $proc = []; $puertos = []; $q = []; $net = null; $iis = null;
        foreach (preg_split('/\r?\n/', $crudo) as $l) {
            $x = explode("\t", rtrim($l, "\r"));
            switch ($x[0]) {
                case 'H': if (count($x) >= 3) $h[$x[1]] = $x[2]; break;
                case 'S': if (count($x) >= 8) $svc[] = ['n' => $x[1], 'd' => $x[2], 'e' => $x[3], 'm' => $x[4], 'p' => $x[5], 'u' => $x[6], 'pid' => (int) $x[7]]; break;
                case 'P': if (count($x) >= 4) $prog[] = ['n' => $x[1], 'v' => $x[2], 'pub' => $x[3], 'r' => $x[4] ?? '']; break;
                case 'R': if (count($x) >= 4) $proc[(int) $x[1]] = ['n' => $x[2], 'p' => $x[3], 'pp' => (int) ($x[4] ?? 0)]; break;
                case 'L': if (count($x) >= 4) $puertos[(int) $x[3]][(int) $x[2]] = true; break;
                case 'Q': if (count($x) >= 3) $q[strtoupper($x[1])] = ['v' => $x[2], 'pl' => $x[3] ?? '', 'ed' => $x[4] ?? '']; break;
                case 'N': $net = $x; break;
                case 'I': $iis = $x; break;
            }
        }
        if (!str_contains($crudo, '##FIN')) return "H\terror\tla salida de PowerShell vino incompleta\n";
        // Hijos de cada proceso (los puertos de un servicio incluyen los de sus procesos hijos: Tomcat, Oracle, Java…)
        $hijos = []; foreach ($proc as $pid => $p) $hijos[$p['pp']][] = $pid;
        $puertosDe = function (int $pid) use (&$puertosDe, $puertos, $hijos): array {
            if ($pid <= 4) return [];
            $r = array_keys($puertos[$pid] ?? []);
            foreach ($hijos[$pid] ?? [] as $c) if ($c !== $pid) $r = array_merge($r, array_keys($puertos[$c] ?? []));
            return $r;
        };
        $comp = []; $usadosPid = [];
        $ver = function (?string $rx) use ($prog): string {
            if (!$rx) return '';
            foreach ($prog as $p) if (preg_match($rx, $p['n']) && $p['v'] !== '') return $p['v'];
            return '';
        };
        $dirDe = function (string $ruta): string {
            $r = trim($ruta);
            if (preg_match('/^"([^"]+)"/', $r, $m)) $r = $m[1]; elseif (preg_match('/^(.+?\.exe)\b/i', $r, $m)) $r = $m[1];
            return preg_replace('/\\\\[^\\\\]+$/', '', $r);
        };
        // 1) Servicios del catálogo
        $hallados = [];
        foreach ($svc as $s) {
            foreach (self::CATALOGO as $i => [$cat, $prod, $rxS, $rxR, $rxP, $inst]) {
                if (!(($rxS && preg_match($rxS, $s['n'])) || ($rxR && preg_match($rxR, $s['p'])))) continue;
                $estado = strcasecmp($s['e'], 'Running') === 0 ? 'corriendo' : 'detenido';
                $pts = $estado === 'corriendo' ? $puertosDe($s['pid']) : [];
                if ($s['pid']) $usadosPid[$s['pid']] = true;
                $k = $inst ? "$i|{$s['n']}" : (string) $i;
                if (isset($hallados[$k])) {   // mismo producto en varios servicios: se juntan puertos y el estado «corriendo» gana
                    $c = &$comp[$hallados[$k]];
                    if ($estado === 'corriendo') $c['estado'] = 'corriendo';
                    $c['puertos'] = array_merge($c['puertos'], $pts); $c['procesos']++; $c['svc'][] = $s['n'];
                    unset($c); continue 2;
                }
                $v = $ver($rxP);
                $instancia = '';
                if ($prod === 'Microsoft SQL Server' || $prod === 'SQL Server Analysis Services' || $prod === 'SQL Server Reporting Services') {
                    $instancia = str_contains($s['n'], '$') ? substr($s['n'], strpos($s['n'], '$') + 1) : 'MSSQLSERVER';
                    if (isset($q[strtoupper($instancia)])) { $v = $q[strtoupper($instancia)]['pl'] ?: $q[strtoupper($instancia)]['v']; }
                } elseif ($prod === 'Oracle Database') { $instancia = preg_replace('/^OracleService/i', '', $s['n']); if (preg_match('/\\\\product\\\\([\d.]+)\\\\/i', $s['p'], $m)) $v = $m[1]; }
                elseif ($prod === 'Instancia SAP') $instancia = substr($s['n'], 3);
                elseif ($inst) $instancia = $s['n'];
                $det = $s['d'];
                if ($prod === 'Microsoft SQL Server' && isset($q[strtoupper($instancia)]['ed'])) $det .= ' · ' . $q[strtoupper($instancia)]['ed'];
                if ($prod === 'Microsoft IIS' && $iis) $v = preg_replace('/^Version\s*/i', '', $iis[1] ?? '') ?: ($iis[2] ?? '');
                $comp[] = ['cat' => $cat, 'prod' => $prod, 'ver' => $v, 'inst' => $instancia, 'usuario' => $s['u'], 'ruta' => $dirDe($s['p']),
                           'puertos' => $pts, 'estado' => $estado, 'det' => $det, 'procesos' => 1, 'svc' => [$s['n']]];
                $hallados[$k] = array_key_last($comp);
                continue 2;
            }
        }
        // 2) Instalado sin servicio (runtimes, SAP GUI, agentes detenidos o que no son servicio)
        $yaProd = array_flip(array_column($comp, 'prod'));
        foreach (self::CATALOGO as [$cat, $prod, , , $rxP]) {
            if (!$rxP || isset($yaProd[$prod])) continue;
            $vs = [];
            foreach ($prog as $p) if (preg_match($rxP, $p['n'])) $vs[$p['v'] ?: '?'] = $p;
            foreach ($vs as $v => $p) $comp[] = ['cat' => $cat, 'prod' => $prod, 'ver' => $v === '?' ? '' : $v, 'inst' => count($vs) > 1 ? $p['n'] : '', 'usuario' => '',
                'ruta' => rtrim($p['r'], '\\'), 'puertos' => [], 'estado' => 'instalado', 'det' => $p['n'] . ($p['pub'] ? " · {$p['pub']}" : ''), 'procesos' => 0, 'svc' => []];
        }
        if ($net && ($rel = (int) ($net[1] ?? 0))) {
            $v = $net[2] ?? ''; foreach (self::DOTNET as $min => $nom) if ($rel >= $min) { $v = $nom . ($net[2] ? " ({$net[2]})" : ''); break; }
            $comp[] = ['cat' => 'Runtime', 'prod' => '.NET Framework', 'ver' => $v, 'inst' => '', 'usuario' => '', 'ruta' => '', 'puertos' => [], 'estado' => 'instalado', 'det' => "Release $rel", 'procesos' => 0, 'svc' => []];
        }
        // 3) Sin clasificar: servicios corriendo que no son de Windows y procesos que escuchan en la red y no se reconocieron
        foreach ($svc as $s) {
            if (strcasecmp($s['e'], 'Running') !== 0 || isset($usadosPid[$s['pid']]) || self::deWindows($s['p'])) continue;
            $usadosPid[$s['pid']] = true;
            $comp[] = ['cat' => 'Sin clasificar', 'prod' => $s['d'] ?: $s['n'], 'ver' => '', 'inst' => $s['n'], 'usuario' => $s['u'], 'ruta' => $dirDe($s['p']),
                'puertos' => $puertosDe($s['pid']), 'estado' => 'corriendo', 'det' => 'Servicio ' . $s['n'], 'procesos' => 1, 'svc' => [$s['n']]];
        }
        foreach ($puertos as $pid => $pp) {
            if ($pid <= 4 || isset($usadosPid[$pid]) || isset($usadosPid[$proc[$pid]['pp'] ?? -1])) continue;
            $p = $proc[$pid] ?? null;
            if (!$p || self::deWindows($p['p'])) continue;
            $usadosPid[$pid] = true;
            $comp[] = ['cat' => 'Sin clasificar', 'prod' => $p['n'], 'ver' => '', 'inst' => '', 'usuario' => '', 'ruta' => $dirDe($p['p']),
                'puertos' => array_keys($pp), 'estado' => 'corriendo', 'det' => 'Proceso que escucha en la red', 'procesos' => 1, 'svc' => []];
        }
        // Salida en el formato de Linux
        $o = ["H\tso\t" . ($h['so'] ?? ''), "H\tkernel\t" . ($h['kernel'] ?? ''), "H\tsistema\twindows"];
        foreach ($comp as $c) {
            $pts = array_values(array_unique($c['puertos'])); sort($pts, SORT_NUMERIC);
            $o[] = implode("\t", array_map(fn($v) => str_replace(["\t", "\n", "\r"], ' ', (string) $v), ['C', $c['cat'], $c['prod'], $c['ver'], $c['inst'], $c['usuario'], $c['ruta'],
                implode(',', $pts), $c['estado'], $c['det'], max(1, $c['procesos'])]));
        }
        foreach ($puertos as $pid => $pp) foreach (array_keys($pp) as $pt) $o[] = "L\t" . ($proc[$pid]['n'] ?? $pid) . "\t$pt";
        $o[] = '##FIN';
        return implode("\n", $o) . "\n";
    }

    /** ¿Es un binario de Windows? (svchost, System32, Windows Defender…) */
    private static function deWindows(string $ruta): bool
    {
        return $ruta === '' || (bool) preg_match('/\\\\Windows\\\\|\\\\Windows Defender\\\\|\\\\Microsoft\\\\Edge|\\\\WindowsApps\\\\|\\\\Windows Defender Advanced Threat Protection\\\\|^"?[A-Z]:\\\\Program Files( \(x86\))?\\\\(Common Files\\\\)?Microsoft /i', $ruta);
    }
}
