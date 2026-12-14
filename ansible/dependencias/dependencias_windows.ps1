# Shikata · Dependencias de aplicaciones en Windows. SOLO LECTURA: varias «fotos» de las conexiones TCP establecidas y de los puertos
# en escucha (Get-NetTCPConnection; en Windows viejos, netstat -ano). Solo direcciones, puertos y el nombre del proceso; nunca el contenido.
# Sale en el mismo formato que la versión de Linux (ss). Shikata reemplaza __M__ (fotos) y __S__ (segundos entre fotos). Sin el caracter de porcentaje.
$ErrorActionPreference='SilentlyContinue'
$M=__M__; $S=__S__
function d($a,$p){ if ("$a" -match ':') { "[$a]:$p" } else { "$($a):$p" } }
function fotos($estado){
  if (Get-Command Get-NetTCPConnection) { Get-NetTCPConnection -State $estado | ForEach-Object { ,@((d $_.LocalAddress $_.LocalPort), (d $_.RemoteAddress $_.RemotePort), [int]$_.OwningProcess) } }
  else { netstat -ano | ForEach-Object {
    if ($estado -eq 'Listen' -and $_ -match '^\s*TCP\s+(\S+)\s+(0\.0\.0\.0:0|\[::\]:0)\s+\S+\s+(\d+)\s*$') { ,@($matches[1], '', [int]$matches[3]) }
    elseif ($estado -eq 'Established' -and $_ -match '^\s*TCP\s+(\S+)\s+(\S+)\s+(ESTABLISHED|ESTABLECIDO)\s+(\d+)\s*$') { ,@($matches[1], $matches[2], [int]$matches[4]) } } }
}
$adm=([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
"H`tuid`t$(if ($adm) { 0 } else { 1000 })"
'##LISTEN'
fotos 'Listen' | ForEach-Object { $_[0] } | Sort-Object -Unique
for ($i = 0; $i -lt $M; $i++) {
  $t=[int](((Get-Date).ToUniversalTime()) - [datetime]'1970-01-01').TotalSeconds
  "##M $i $t"
  $pn=@{}; Get-Process | ForEach-Object { $pn[[int]$_.Id] = ($_.ProcessName -replace '\s','_') }
  fotos 'Established' | ForEach-Object { "$($_[0]) $($_[1]) $($pn[$_[2]])" }
  if ($i -lt $M - 1) { Start-Sleep -Seconds $S }
}
'##FIN'
