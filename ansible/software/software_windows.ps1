# Shikata · Software instalado en Windows. SOLO LECTURA: lee el registro (Uninstall) y los roles; no usa Win32_Product (ese repara los MSI), no instala ni deja nada.
# Compatible con PowerShell 2+. Sin el caracter de porcentaje (cmd.exe lo expande). Líneas: H host, P programa, F rol.
# P: nombre, versión, editor, fecha, ruta, origen. «usuario» = instalado solo para un usuario (se ven los que tienen sesión abierta).
$ErrorActionPreference='SilentlyContinue'
function c($x){ ("$x" -replace '[\t\r\n]',' ').Trim() }
"H`tso`t$(c (Get-WmiObject Win32_OperatingSystem).Caption)"
$u='Microsoft\Windows\CurrentVersion\Uninstall\*'
$k=@(@("HKLM:\SOFTWARE\$u",'64 bits'),@("HKLM:\SOFTWARE\Wow6432Node\$u",'32 bits'))
Get-ChildItem Registry::HKEY_USERS | Where-Object { $_.PSChildName -match '^S-1-5-21-[\d-]+$' } | ForEach-Object { $k+=,@("Registry::HKEY_USERS\$($_.PSChildName)\Software\$u",'usuario') }
foreach($x in $k){
  Get-ItemProperty $x[0] | Where-Object { $_.DisplayName -and -not $_.ParentKeyName -and "$($_.ReleaseType)" -notmatch 'Update|Hotfix' } | ForEach-Object {
    "P`t$(c $_.DisplayName)`t$(c $_.DisplayVersion)`t$(c $_.Publisher)`t$(c $_.InstallDate)`t$(c $_.InstallLocation)`t$($x[1])" }
}
#--- parte 2: roles y características
$ErrorActionPreference='SilentlyContinue'
Get-WmiObject Win32_ServerFeature | ForEach-Object { "F`t$(("$($_.Name)" -replace '[\t\r\n]',' ').Trim())" }
'##FIN'
