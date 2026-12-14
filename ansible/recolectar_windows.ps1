# Shikata: SOLO LECTURA en Windows (PowerShell 5.1+, por OpenSSH). Mismas claves ATL_ que recolectar.sh. Corto a proposito: va codificado en la linea de comandos.
$ErrorActionPreference='SilentlyContinue'
$o=Get-CimInstance Win32_OperatingSystem;$c=Get-CimInstance Win32_ComputerSystem;$b=Get-CimInstance Win32_BIOS;$p=Get-CimInstance Win32_ComputerSystemProduct
$r=Get-ItemProperty 'HKLM:\SOFTWARE\Microsoft\Windows NT\CurrentVersion'
$ip=@(Get-CimInstance Win32_NetworkAdapterConfiguration -Filter 'IPEnabled=TRUE'|%{$_.IPAddress}|?{$_ -match '^\d+\.' -and $_ -notmatch '^(127|169\.254)\.'})
$h=Get-HotFix|?{$_.InstalledOn}|sort InstalledOn|select -Last 1
$pf=(Get-CimInstance Win32_PageFileUsage|measure AllocatedBaseSize -Sum).Sum
"ATL_hostname=$env:COMPUTERNAME"
"ATL_fqdn=$(if($c.PartOfDomain){$c.DNSHostName+'.'+$c.Domain}else{$c.DNSHostName})"
"ATL_ips=$($ip -join ' ')"
"ATL_distro=windows"
"ATL_so=$($o.Caption)"
"ATL_version=$($r.DisplayVersion)$(if(!$r.DisplayVersion){$r.ReleaseId})"
$k = "$($o.Version)"; if ($r.UBR) { $k += ".$($r.UBR)" }; "ATL_kernel=$k"
"ATL_arquitectura=$(if($o.OSArchitecture -match '64'){'x86_64'}else{$o.OSArchitecture})"
"ATL_zona_horaria=$((Get-TimeZone).Id)"
"ATL_uuid=$($p.UUID)"
"ATL_fabricante=$($c.Manufacturer)"
"ATL_modelo=$($c.Model)"
"ATL_serie=$($b.SerialNumber)"
"ATL_cpu=$($c.NumberOfLogicalProcessors)"
"ATL_ram_mb=$([int]($c.TotalPhysicalMemory/1MB))"
"ATL_swap_mb=$([int]$pf)"
"ATL_arranque=$($o.LastBootUpTime.ToString('yyyy-MM-dd HH:mm:ss'))"
"ATL_ultimo_parche=$(if($h){([DateTimeOffset]$h.InstalledOn).ToUnixTimeSeconds()})"
"ATL_dominio=$($c.Domain)"
"ATL_rol_dominio=$($c.DomainRole)"
"ATL_fin=1"
