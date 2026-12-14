# Shikata · CVE en Windows. SOLO LECTURA: lee el producto, el build (CurrentBuild + UBR, o la versión de ntoskrnl.exe en Windows viejos)
# y las actualizaciones instaladas (Get-HotFix). La comparación contra los boletines de Microsoft (MSRC) se hace en Shikata.
# Mismo formato de secciones que la versión de Linux (##OS, ##KERNEL, ##ARCH) más ##WIN y ##KB. Sin el caracter de porcentaje.
$ErrorActionPreference='SilentlyContinue'
function c($x){ ("$x" -replace '[\t\r\n]',' ').Trim() }
$o=Get-WmiObject Win32_OperatingSystem
$r=Get-ItemProperty 'HKLM:\SOFTWARE\Microsoft\Windows NT\CurrentVersion'
$nt=(Get-Item "$env:SystemRoot\System32\ntoskrnl.exe").VersionInfo
$ntv="$($nt.FileMajorPart).$($nt.FileMinorPart).$($nt.FileBuildPart).$($nt.FilePrivatePart)"
$b=if ($r.UBR -ne $null -and [int]$r.CurrentMajorVersionNumber -ge 10) { "$($r.CurrentMajorVersionNumber).$($r.CurrentMinorVersionNumber).$($r.CurrentBuild).$($r.UBR)" } else { $ntv }
'##OS'
'ID=windows'
'VERSION_ID=msrc'
"PRETTY_NAME=$(c $o.Caption)"
'##KERNEL'
$b
'##ARCH'
if ($o.OSArchitecture -match '64') { 'x86_64' } else { c $o.OSArchitecture }
'##WIN'
"PRODUCTO=$(c $o.Caption)"
"INSTALACION=$(c $r.InstallationType)"
"BUILD=$(c $r.CurrentBuild)"
"UBR=$(c $r.UBR)"
"NTOSKRNL=$ntv"
"VERSION=$(c $r.DisplayVersion)$(if (-not $r.DisplayVersion) { c $r.ReleaseId })"
"SP=$(c $o.CSDVersion)"
'##KB'
Get-HotFix | ForEach-Object { $f=''; try { $f=([datetime]$_.InstalledOn).ToString('yyyy-MM-dd') } catch {}; "$(c $_.HotFixID)`t$f`t$(c $_.Description)" }
'##FIN'
