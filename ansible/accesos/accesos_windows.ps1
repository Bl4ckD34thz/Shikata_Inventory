# Shikata · Accesos en Windows: cuentas locales, quién es Administrador (el «root» de Windows) y quién está en grupos con privilegio,
# vigencia de contraseñas, llaves de OpenSSH y controles de la cuenta (UAC, RDP/NLA, LAPS, WDigest, política de contraseñas).
# SOLO LECTURA: WMI, ADSI (WinNT://) y registro. Nunca sale una contraseña ni un hash. No cambia nada ni deja archivos.
# Los grupos se identifican por SID (S-1-5-32-xxx), así funciona igual con Windows en español o en inglés. Sin el caracter de porcentaje.
$ErrorActionPreference='SilentlyContinue'
function c($x){ ("$x" -replace '[\t\r\n]',' ').Trim() }
function f($d){ if ($d) { try { ([datetime]$d).ToString('yyyy-MM-dd HH:mm') } catch { '' } } }
'##INICIO##'
$cn=$env:COMPUTERNAME; $cs=Get-WmiObject Win32_ComputerSystem
"H`tsistema`twindows"
"H`thoy_dias`t$([int][math]::Floor((((Get-Date).ToUniversalTime()) - [datetime]'1970-01-01').TotalDays))"
"H`tdominio`t$(c $cs.Domain)"
"H`ten_dominio`t$(if ($cs.PartOfDomain) { 'si' } else { 'no' })"
Get-WmiObject Win32_Group -Filter 'LocalAccount=True' | ForEach-Object {
  $g=$_; "G`t$($g.SID)`t$(c $g.Name)"
  ([ADSI]"WinNT://$cn/$($g.Name),group").psbase.Invoke('Members') | ForEach-Object {
    $p=$_.GetType().InvokeMember('ADsPath','GetProperty',$null,$_,$null); $k=$_.GetType().InvokeMember('Class','GetProperty',$null,$_,$null)
    $sid=''; try { $sid=(New-Object Security.Principal.SecurityIdentifier($_.GetType().InvokeMember('objectSid','GetProperty',$null,$_,$null),0)).Value } catch {}
    "M`t$($g.SID)`t$(c $p)`t$k`t$sid" }
}
#--- parte 2: cuentas locales y llaves de OpenSSH
$ErrorActionPreference='SilentlyContinue'
function c($x){ ("$x" -replace '[\t\r\n]',' ').Trim() }
function f($d){ if ($d) { try { ([datetime]$d).ToString('yyyy-MM-dd HH:mm') } catch { '' } } }
$cn=$env:COMPUTERNAME
Get-WmiObject Win32_UserAccount -Filter 'LocalAccount=True' | ForEach-Object {
  $a=[ADSI]"WinNT://$cn/$($_.Name),user"
  $ll=''; try { $ll=f $a.LastLogin.Value } catch {}
  $ae=''; try { $ae=f $a.AccountExpirationDate.Value } catch {}
  "U`t$(c $_.Name)`t$($_.SID)`t$([int]$_.Disabled)`t$([int]$_.Lockout)`t$([int64]$a.PasswordAge.Value)`t$([int64]$a.MaxPasswordAge.Value)`t$([int]$a.UserFlags.Value)`t$ll`t$ae`t$(c $_.FullName)`t$([int]$_.PasswordRequired)`t$([int]$a.PasswordExpired.Value)"
}
$ak="$env:ProgramData\ssh\administrators_authorized_keys"
if (Test-Path $ak) { "K`tadministradores`t$(@(Get-Content $ak | Where-Object { $_ -match '^\s*[^#\s]' }).Count)" }
Get-WmiObject Win32_UserProfile | ForEach-Object { $k=Join-Path $_.LocalPath '.ssh\authorized_keys'; if (Test-Path $k) { "K`t$($_.SID)`t$(@(Get-Content $k | Where-Object { $_ -match '^\s*[^#\s]' }).Count)`t$(f $_.ConvertToDateTime($_.LastUseTime))" } }
Get-WmiObject Win32_UserProfile -Filter 'Special=False' | ForEach-Object { "Z`t$($_.SID)`t$(f $_.ConvertToDateTime($_.LastUseTime))`t$(c $_.LocalPath)" }
#--- parte 3: controles de la cuenta y política de contraseñas
$ErrorActionPreference='SilentlyContinue'
function c($x){ ("$x" -replace '[\t\r\n]',' ').Trim() }
$s=Get-ItemProperty 'HKLM:\SOFTWARE\Microsoft\Windows\CurrentVersion\Policies\System'
"H`tuac`t$(if ($s.EnableLUA -eq 0) { 'apagado' } else { 'encendido' })"
"H`tadmin_remoto_token_completo`t$(if ($s.LocalAccountTokenFilterPolicy -eq 1) { 'si' } else { 'no' })"
$t=Get-ItemProperty 'HKLM:\SYSTEM\CurrentControlSet\Control\Terminal Server'
$n=Get-ItemProperty 'HKLM:\SYSTEM\CurrentControlSet\Control\Terminal Server\WinStations\RDP-Tcp'
"H`trdp`t$(if ($t.fDenyTSConnections -eq 0) { 'habilitado' } else { 'deshabilitado' })"
"H`trdp_nla`t$(if ($n.UserAuthentication -eq 1) { 'si' } else { 'no' })"
$l1=Get-ItemProperty 'HKLM:\SOFTWARE\Policies\Microsoft Services\AdmPwd'; $l2=Get-ItemProperty 'HKLM:\SOFTWARE\Microsoft\Windows\CurrentVersion\LAPS\Config'; $l3=Get-ItemProperty 'HKLM:\SOFTWARE\Microsoft\Policies\LAPS'
"H`tlaps`t$(if ($l1.AdmPwdEnabled -eq 1) { 'LAPS heredado' } elseif ($l2.BackupDirectory -or $l3.BackupDirectory) { 'Windows LAPS' } else { 'no' })"
$w=Get-ItemProperty 'HKLM:\SYSTEM\CurrentControlSet\Control\SecurityProviders\WDigest'
"H`twdigest_texto_claro`t$(if ($w.UseLogonCredential -eq 1) { 'si' } else { 'no' })"
"H`tsshd`t$(if (Get-Service sshd) { [string](Get-Service sshd).Status } else { 'no instalado' })"
net accounts | ForEach-Object { if ($_ -match '^(.+?):\s+(.+)$') { "A`t$(c $matches[1])`t$(c $matches[2])" } }
'##FIN##'
