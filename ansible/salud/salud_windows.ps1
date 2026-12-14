# Shikata · Healthcheck de Windows. SOLO LECTURA: WMI, contadores, registro, w32tm /query y el visor de eventos; no cambia nada ni deja archivos.
# Trae solo métricas crudas; los umbrales y el estado (OK/WARN/CRIT) los pone Shikata (App\Services\SaludWin), igual que en Linux.
# PowerShell 2+ (Get-WmiObject). Sin el caracter de porcentaje (cmd.exe lo expande). Va en pedazos («#--- parte»).
$ErrorActionPreference='SilentlyContinue'
function c($x){ ("$x" -replace '[\t\r\n]',' ').Trim() }
function ep($d){ [int64](($d.ToUniversalTime()) - [datetime]'1970-01-01').TotalSeconds }
$o=Get-WmiObject Win32_OperatingSystem
"H`tso`t$(c $o.Caption)"
"H`tkernel`t$(c $o.Version)"
$adm=([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
"H`troot`t$(if ($adm) { 1 } else { 0 })"
"B`t$(ep ($o.ConvertToDateTime($o.LastBootUpTime)))`t$(ep (Get-Date))"
$a=@(); for ($i=0; $i -lt 3; $i++) { $a += [double](Get-WmiObject Win32_PerfFormattedData_PerfOS_Processor -Filter "Name='_Total'").PercentProcessorTime; Start-Sleep -Milliseconds 700 }
$q=(Get-WmiObject Win32_PerfFormattedData_PerfOS_System).ProcessorQueueLength
$n=(Get-WmiObject Win32_ComputerSystem).NumberOfLogicalProcessors
"C`t$(($a | Measure-Object -Average).Average)`t$q`t$n"
"M`t$($o.TotalVisibleMemorySize)`t$($o.FreePhysicalMemory)`t$($o.TotalVirtualMemorySize)`t$($o.FreeVirtualMemory)"
Get-WmiObject Win32_PageFileUsage | ForEach-Object { "G`t$(c $_.Name)`t$($_.AllocatedBaseSize)`t$($_.CurrentUsage)`t$($_.PeakUsage)" }
Get-Process | Sort-Object WorkingSet64 -Descending | Select-Object -First 5 | ForEach-Object { "X`t$(c $_.ProcessName)`t$([int]($_.WorkingSet64/1MB))" }
Get-WmiObject Win32_LogicalDisk -Filter 'DriveType=3' | ForEach-Object { "D`t$($_.DeviceID)`t$($_.Size)`t$($_.FreeSpace)`t$(c $_.VolumeName)`t$($_.FileSystem)" }
Get-WmiObject Win32_LogicalDisk -Filter 'DriveType=4' | ForEach-Object { "U`t$($_.DeviceID)`t$(c $_.ProviderName)`t$($_.Size)`t$($_.FreeSpace)" }
#--- parte 2: hora, servicios, reinicio pendiente, red y eventos
$ErrorActionPreference='SilentlyContinue'
function c($x){ ("$x" -replace '[\t\r\n]',' ').Trim() }
w32tm /query /status /verbose | ForEach-Object { "W`t$(c $_)" }
"WS`t$((Get-Service w32time).Status)"
Get-WmiObject Win32_Service -Filter "StartMode='Auto' AND State<>'Running'" | ForEach-Object {
  $k="HKLM:\SYSTEM\CurrentControlSet\Services\$($_.Name)"; $p=Get-ItemProperty $k
  "S`t$(c $_.Name)`t$(c $_.DisplayName)`t$(c $_.State)`t$(if ($p.DelayedAutostart -eq 1) {1} else {0})`t$(if (Test-Path "$k\TriggerInfo") {1} else {0})`t$($_.ExitCode)" }
$r=@()
if (Test-Path 'HKLM:\SOFTWARE\Microsoft\Windows\CurrentVersion\Component Based Servicing\RebootPending') { $r += 'CBS' }
if (Test-Path 'HKLM:\SOFTWARE\Microsoft\Windows\CurrentVersion\WindowsUpdate\Auto Update\RebootRequired') { $r += 'WindowsUpdate' }
if ((Get-ItemProperty 'HKLM:\SYSTEM\CurrentControlSet\Control\Session Manager').PendingFileRenameOperations) { $r += 'PendingFileRename' }
"P`t$($r -join ',')"
Get-WmiObject Win32_NetworkAdapter -Filter 'PhysicalAdapter=True' | Where-Object { $_.NetConnectionID } | ForEach-Object { "N`t$(c $_.NetConnectionID)`t$($_.NetConnectionStatus)`t$(c $_.Name)`t$($_.Speed)" }
$g=@(Get-WmiObject Win32_NetworkAdapterConfiguration -Filter 'IPEnabled=TRUE' | Where-Object { $_.DefaultIPGateway } | ForEach-Object { $_.DefaultIPGateway[0] })[0]
# ¿El gateway está en la tabla ARP? Con Get-NetNeighbor (2012+): por WinRM, arp.exe seguido de Get-WinEvent tumbaba
# PowerShell en algunos servidores (rc 0xC0400065 sin salida). arp.exe solo en Windows sin ese cmdlet.
function arpgw($ip) {
  if (Get-Command Get-NetNeighbor -ErrorAction SilentlyContinue) {
    if (Get-NetNeighbor -IPAddress $ip -ErrorAction SilentlyContinue | Where-Object { "$($_.State)" -ne 'Unreachable' -and "$($_.State)" -ne 'Incomplete' }) { 1 } else { 0 }
  } elseif (arp -a | Select-String ([regex]::Escape($ip) + '\s')) { 1 } else { 0 } }
if ($g) { "GW`t$g`t$(@(Test-Connection $g -Count 3).Count)`t$(arpgw $g)" } else { "GW`t`t0`t0" }
"DNS`t$env:COMPUTERNAME`t$(if ([Net.Dns]::GetHostEntry($env:COMPUTERNAME)) { 1 } else { 0 })"
$t=(Get-Date).AddHours(-24)
Get-WinEvent -FilterHashtable @{LogName='System'; Level=1,2; StartTime=$t} -MaxEvents 500 | ForEach-Object { "E`t$($_.Id)`t$(c $_.ProviderName)`t$($_.Level)`t$(c ((""+$_.Message).Split(""+[char]10)[0]))" }
'##FIN'
