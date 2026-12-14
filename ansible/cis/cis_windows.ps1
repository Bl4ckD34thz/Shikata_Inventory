# Shikata · CIS / hardening de Windows. SOLO LECTURA: lee la política de seguridad (secedit /export a un temporal que se borra en el acto),
# la directiva de auditoría (auditpol), valores del registro, el firewall y SMBv1. No cambia nada. Sin el caracter de porcentaje (cmd).
# Los valores del registro que se evalúan los agrega Shikata en partes aparte (CisWin::script), en bloques que caben en la línea de cmd.exe.
$ErrorActionPreference='SilentlyContinue'
function c($x){ ("$x" -replace '[\t\r\n]',' ').Trim() }
'##INICIO'
$cs=Get-WmiObject Win32_ComputerSystem
$o=Get-WmiObject Win32_OperatingSystem
"H`trol`t$($cs.DomainRole)"
"H`tso`t$(c $o.Caption)"
'##SEC'
$f=[IO.Path]::Combine($env:TEMP, ('shk' + [guid]::NewGuid().ToString('N') + '.inf'))
secedit /export /cfg $f /areas SECURITYPOLICY USER_RIGHTS /quiet | Out-Null
$sec=@(Get-Content $f)
Remove-Item -Force $f
if (Test-Path $f) { "H`ttemporal`tno se pudo borrar $f" }
$zona=''
foreach ($l in $sec) {
  if ($l -match '^\[(.+)\]') { $zona=$matches[1]; continue }
  if ($zona -eq 'System Access' -or $zona -eq 'Privilege Rights') { if ($l -match '^\s*([^=]+?)\s*=\s*(.*)$') { "S`t$zona`t$($matches[1])`t$(c $matches[2])" } }
}
"H`tsecedit`t$($sec.Count)"
# Nombre de los SID de cuentas y grupos (locales o de dominio) que aparecen en los derechos de usuario
$vistos=@{}
foreach ($m in [regex]::Matches(($sec -join ' '), 'S-1-5-21-[0-9-]+')) {
  $s=$m.Value; if ($vistos[$s]) { continue }; $vistos[$s]=1
  $n=''; try { $n=(New-Object System.Security.Principal.SecurityIdentifier $s).Translate([System.Security.Principal.NTAccount]).Value } catch {}
  if ($n) { "N`t$s`t$(c $n)" }
}
exit 0
#--- parte 2
$ErrorActionPreference='SilentlyContinue'
function c($x){ ("$x" -replace '[\t\r\n]',' ').Trim() }
'##AUD'
$a=@(auditpol /get /category:* /r)
foreach ($l in $a) { $p=$l.Split(','); if ($p.Count -ge 5 -and $p[3] -match '^\{') { "A`t$($p[3].ToUpper())`t$(c $p[2])`t$(c $p[4])" } }
"H`tauditpol`t$($a.Count)"
'##FW'
foreach ($n in 'Domain','Private','Public') {
  $pol=@{Domain='DomainProfile';Private='PrivateProfile';Public='PublicProfile'}[$n]; $loc=@{Domain='DomainProfile';Private='StandardProfile';Public='PublicProfile'}[$n]
  $gp=(Get-ItemProperty "HKLM:\SOFTWARE\Policies\Microsoft\WindowsFirewall\$pol").EnableFirewall
  $lc=(Get-ItemProperty "HKLM:\SYSTEM\CurrentControlSet\Services\SharedAccess\Parameters\FirewallPolicy\$loc").EnableFirewall
  $nf=''; try { $nf=(Get-NetFirewallProfile -Name $n -PolicyStore ActiveStore).Enabled } catch {}
  "F`t$n`t$gp`t$lc`t$nf"
}
'##SMB'
$s1=''; try { $s1=(Get-SmbServerConfiguration).EnableSMB1Protocol } catch {}
"B`tservidor`t$s1"
$ft=''; try { $ft=(Get-WindowsFeature FS-SMB1).InstallState } catch {}
"B`tcaracteristica`t$ft"
exit 0
