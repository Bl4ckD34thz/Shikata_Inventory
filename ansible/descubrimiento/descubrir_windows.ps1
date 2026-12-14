# Shikata · Descubrimiento de software en Windows. SOLO LECTURA: lee WMI, el registro y netstat; no instala, no copia ni deja nada.
# Compatible con PowerShell 2+ (Get-WmiObject, sin Get-CimInstance). Sin el caracter de porcentaje (cmd.exe lo expande).
# Por OpenSSH va en pedazos («#--- parte»): cada uno corre en su propio powershell, por eso cada pedazo define c().
# La clasificación se hace en Shikata (App\Services\DescubrimientoWin). Líneas: H host, S servicio, P programa, F rol, L puerto, R proceso, Q SQL, N .NET, I IIS.
$ErrorActionPreference='SilentlyContinue'
function c($x){ ("$x" -replace '[\t\r\n]',' ').Trim() }
$o=Get-WmiObject Win32_OperatingSystem
"H`tso`t$(c $o.Caption)"
"H`tkernel`t$(c $o.Version)"
Get-WmiObject Win32_Service | ForEach-Object { "S`t$(c $_.Name)`t$(c $_.DisplayName)`t$(c $_.State)`t$(c $_.StartMode)`t$(c $_.PathName)`t$(c $_.StartName)`t$($_.ProcessId)" }
#--- parte 2: programas instalados (64 y 32 bits)
$ErrorActionPreference='SilentlyContinue'
function c($x){ ("$x" -replace '[\t\r\n]',' ').Trim() }
foreach($k in 'HKLM:\SOFTWARE\Microsoft\Windows\CurrentVersion\Uninstall\*','HKLM:\SOFTWARE\Wow6432Node\Microsoft\Windows\CurrentVersion\Uninstall\*'){
  Get-ItemProperty $k | Where-Object { $_.DisplayName -and -not $_.ParentKeyName } | ForEach-Object { "P`t$(c $_.DisplayName)`t$(c $_.DisplayVersion)`t$(c $_.Publisher)`t$(c $_.InstallLocation)" }
}
#--- parte 3: roles, puertos y procesos
$ErrorActionPreference='SilentlyContinue'
function c($x){ ("$x" -replace '[\t\r\n]',' ').Trim() }
Get-WmiObject Win32_ServerFeature | ForEach-Object { "F`t$($_.ID)`t$(c $_.Name)" }
netstat -ano | ForEach-Object { if ($_ -match '^\s*TCP\s+(\S+):(\d+)\s+(0\.0\.0\.0:0|\[::\]:0)\s+\S+\s+(\d+)\s*$') { "L`t$($matches[1])`t$($matches[2])`t$($matches[4])" } }
Get-WmiObject Win32_Process | ForEach-Object { "R`t$($_.ProcessId)`t$(c $_.Name)`t$(c $_.ExecutablePath)`t$($_.ParentProcessId)" }
#--- parte 4: SQL Server, .NET e IIS
$ErrorActionPreference='SilentlyContinue'
function c($x){ ("$x" -replace '[\t\r\n]',' ').Trim() }
$q='HKLM:\SOFTWARE\Microsoft\Microsoft SQL Server'
$n=Get-ItemProperty "$q\Instance Names\SQL"
if ($n) { $n.PSObject.Properties | Where-Object { $_.Name -notlike 'PS*' } | ForEach-Object { $s=Get-ItemProperty "$q\$($_.Value)\Setup"; "Q`t$(c $_.Name)`t$(c $s.Version)`t$(c $s.PatchLevel)`t$(c $s.Edition)" } }
$d=Get-ItemProperty 'HKLM:\SOFTWARE\Microsoft\NET Framework Setup\NDP\v4\Full'
if ($d) { "N`t$($d.Release)`t$(c $d.Version)" }
$i=Get-ItemProperty 'HKLM:\SOFTWARE\Microsoft\InetStp'
if ($i) { "I`t$(c $i.VersionString)`t$($i.MajorVersion).$($i.MinorVersion)" }
'##FIN'
