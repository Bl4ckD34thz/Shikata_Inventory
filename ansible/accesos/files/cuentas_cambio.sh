# Shikata · Cambios en cuentas locales (POSIX sh, como root). Lo usan vigencia.yml y contrasena.yml.
# Entrada por variables de ambiente:
#   CTA_ACCION   vigencia | contrasena
#   CTA_MODO     simular (no cambia nada) | aplicar
#   CTA_USUARIOS cuentas separadas por espacio
#   vigencia:    CTA_DIA (día objetivo, en días desde 1970; debe ser futuro), CTA_CUENTA=1 (chage -E), CTA_PASS=1 (chage -d para que la
#                contraseña venza ese día sin cambiar el máximo de días de la política; nunca deja el último cambio en el futuro).
#                NUNCA acorta: si ya vence ese día o después, no se toca. CTA_PONER=1 también pone fecha a cuentas que no vencían.
#                CTA_HOMOLOGAR=1: la MISMA fecha en todos (pone fecha a las que no vencían y acorta las que vencían después).
#                Aun homologando, las deshabilitadas a propósito (expira 0/1) no se reactivan.
#   contrasena:  el hash SHA-512 llega por stdin (una línea; nunca en argumentos ni en variables), CTA_FORZAR=1 (chage -d 0),
#                CTA_DESBLOQUEAR=1 (faillock y pam_tally2 --reset, los que existan), CTA_BLOQUEADAS=1 (también cuentas con la
#                contraseña bloqueada «!»/«*»; si no, se dejan como están porque pudieron bloquearse a propósito)
# Salida (una línea por evento, nunca un hash):
#   ##HOY|<días>   ##ANT|usuario|estado|ult_cambio|max_dias|expira   ##DES|…igual…   ##CTA|usuario|RESULTADO|detalle   ##FIN##
#   RESULTADO: SIMULADO, OK, SIN_CAMBIO, NOEXISTE, NOLOCAL, ERROR
# No deja archivos. Reversa de vigencia: con los valores de ##ANT, chage -E <expira|-1> -d <ult_cambio> <cuenta>. La contraseña no
# tiene reversa (Shikata no guarda el hash anterior): por eso primero canario. /etc/shadow- NO sirve de respaldo (hay varias escrituras).
PATH=/usr/sbin:/sbin:/usr/bin:/bin; export PATH
set -f
LC_ALL=C; export LC_ALL
hoy=$(( $(date +%s) / 86400 ))
echo "##HOY|$hoy"
if [ "$CTA_ACCION" = vigencia ]; then
  case "$CTA_DIA" in ''|*[!0-9]*) echo "##CTA|*|ERROR|día objetivo no válido"; echo '##FIN##'; exit 0 ;; esac
  [ "$CTA_DIA" -gt "$hoy" ] || { echo "##CTA|*|ERROR|el día objetivo ($CTA_DIA) no es futuro"; echo '##FIN##'; exit 0; }
fi
H=''
if [ "$CTA_ACCION" = contrasena ] && [ "$CTA_MODO" = aplicar ]; then
  IFS= read -r H || true
  case "$H" in '$6$'*|'$5$'*|'$y$'*) ;; *) echo "##CTA|*|ERROR|no llegó el hash de la contraseña nueva"; echo '##FIN##'; exit 0 ;; esac
fi
fecha() { date -u -d "@$(( $1 * 86400 ))" +%F 2>/dev/null || echo "día $1"; }
limpio() { printf '%s' "$1" | tr '\n|' '  ' | cut -c1-300; }
# estado|ult_cambio|max_dias|expira de /etc/shadow (solo el estado de la contraseña, nunca el hash)
campos() {
  awk -F: -v u="$1" '$1==u { c=substr($2,1,1); e=($2=="")?"VACIA":(c=="!"||c=="*")?"BLOQUEADA":"ACTIVA"; print e "|" $3 "|" $5 "|" $8; f=1; exit }
                     END { if (!f) print "NOLOCAL|||" }' /etc/shadow 2>/dev/null
}
desbloquear() {   # RHEL 6/7 traen faillock aunque PAM use pam_tally2: se ponen en cero los dos que existan
  r=''
  if command -v faillock >/dev/null 2>&1 && faillock --user "$1" --reset >/dev/null 2>&1; then r=faillock; fi
  if command -v pam_tally2 >/dev/null 2>&1 && pam_tally2 --user "$1" --reset >/dev/null 2>&1; then r="${r:+$r y }pam_tally2"; fi
  [ -n "$r" ] && echo "$r"
}
for u in $CTA_USUARIOS; do
  case "$u" in ''|-*|*[!A-Za-z0-9._@-]*) echo "##CTA|$u|ERROR|nombre de cuenta no válido"; continue ;; esac
  if [ "$(id -u "$u" 2>/dev/null)" = 0 ]; then echo "##CTA|$u|ERROR|tiene UID 0: no se cambia aquí"; continue; fi
  a=$(campos "$u")
  case "$a" in
    NOLOCAL*) if id "$u" >/dev/null 2>&1; then echo "##CTA|$u|NOLOCAL|no está en /etc/shadow (es de LDAP/AD/SSSD): se cambia en su directorio, no aquí"
              else echo "##CTA|$u|NOEXISTE|la cuenta ya no existe en este servidor"; fi
              continue ;;
  esac
  echo "##ANT|$u|$a"
  est=$(echo "$a" | cut -d'|' -f1); lc=$(echo "$a" | cut -d'|' -f2); mx=$(echo "$a" | cut -d'|' -f3); ex=$(echo "$a" | cut -d'|' -f4)

  if [ "$CTA_ACCION" = vigencia ]; then
    args=''; nota=''
    if [ "$CTA_CUENTA" = 1 ]; then
      case "$ex" in
        ''|*[!0-9]*) if [ "$CTA_PONER" = 1 ] || [ "$CTA_HOMOLOGAR" = 1 ]; then args="-E $CTA_DIA"; nota="la cuenta no vencía: ahora sí vence"
                     else nota="la cuenta no vence: se deja así (marca «poner fecha a las que no vencen» si quieres que venza)"; fi ;;
        0|1) nota="la cuenta está DESHABILITADA a propósito (chage -E 0 / usermod -e 1): no se reactiva desde aquí" ;;
        *) if [ "$ex" = "$CTA_DIA" ]; then :
           elif [ "$ex" -gt "$CTA_DIA" ] && [ "$CTA_HOMOLOGAR" = 1 ]; then args="-E $CTA_DIA"; nota="homologada: la cuenta vencía DESPUÉS ($(fecha "$ex")), se acorta"
           elif [ "$ex" -gt "$CTA_DIA" ]; then nota="la cuenta ya vence ese día o después: no se acorta"
           else args="-E $CTA_DIA"; fi ;;
      esac
    fi
    # Contraseña: NO se toca el máximo de días (es la política del servidor y la mide el CSD). Se mueve la fecha del último
    # cambio para que venza ese día; nunca a una fecha futura: si el máximo no alcanza, vence en «máximo» días a partir de hoy.
    nd=''
    if [ "$CTA_PASS" = 1 ]; then
      case "$lc:$mx" in
        :*|0:*|*[!0-9:]*) nota="${nota:+$nota; }la contraseña no tiene fecha de último cambio (o debe cambiarse al entrar): su vencimiento no se ajusta" ;;
        *:|*:99999) nota="${nota:+$nota; }la contraseña no vence (sin máximo de días): no hay nada que extender" ;;
        *) if [ "$lc" -gt "$hoy" ]; then nota="${nota:+$nota; }la fecha del último cambio está en el futuro: no se toca"
           elif [ $(( lc + mx )) -eq "$CTA_DIA" ]; then :
           elif [ $(( CTA_DIA - mx )) -le 0 ]; then nota="${nota:+$nota; }el máximo de días ($mx) es enorme: la contraseña no se ajusta (nunca chage -d 0 ni negativo)"
           elif [ $(( lc + mx )) -gt "$CTA_DIA" ] && [ "$CTA_HOMOLOGAR" = 1 ]; then nd=$(( CTA_DIA - mx )); args="${args:+$args }-d $nd"
                nota="${nota:+$nota; }homologada: la contraseña vencía DESPUÉS ($(fecha $(( lc + mx )))), se acorta"
           elif [ $(( lc + mx )) -gt "$CTA_DIA" ]; then nota="${nota:+$nota; }la contraseña ya vence ese día o después: no se acorta"
           else nd=$(( CTA_DIA - mx ))
           if [ "$nd" -gt "$hoy" ]; then nd=$hoy; nota="${nota:+$nota; }el máximo del servidor es $mx días: la contraseña vence en $mx días a partir de hoy, no más"; fi
           [ "$lc" = "$nd" ] && nd='' || args="${args:+$args }-d $nd"
           [ "$est" = ACTIVA ] || nota="${nota:+$nota; }la contraseña está $est: el vencimiento se ajusta pero no sirve para entrar con contraseña"
           fi ;;
      esac
    fi
    if [ -z "$args" ]; then echo "##CTA|$u|SIN_CAMBIO|nada que cambiar${nota:+: $nota}"; continue; fi
    if [ "$CTA_MODO" != aplicar ]; then   # cómo quedaría (sin tocar nada)
      qlc=$lc; [ -n "$nd" ] && qlc=$nd; qex=$ex; case "$args" in *-E*) qex=$CTA_DIA ;; esac
      echo "##DES|$u|$est|$qlc|$mx|$qex"; echo "##CTA|$u|SIMULADO|chage $args $u${nota:+; $nota}"; continue
    fi
    # shellcheck disable=SC2086
    if ! out=$(chage $args "$u" 2>&1); then echo "##CTA|$u|ERROR|chage falló: $(limpio "$out")"; continue; fi
    d=$(campos "$u"); echo "##DES|$u|$d"
    nex=$(echo "$d" | cut -d'|' -f4); nlc=$(echo "$d" | cut -d'|' -f2)
    case "$args" in *-E*) [ "$nex" = "$CTA_DIA" ] || { echo "##CTA|$u|ERROR|después de chage la cuenta expira el día $nex, no el $CTA_DIA"; continue; } ;; esac
    if [ -n "$nd" ] && [ "$nlc" != "$nd" ]; then echo "##CTA|$u|ERROR|después de chage el último cambio quedó en el día $nlc, no el $nd"; continue; fi
    echo "##CTA|$u|OK|${nota}"
    continue
  fi

  # contraseña nueva
  extra=''
  if [ "$est" = BLOQUEADA ]; then
    if [ "$CTA_BLOQUEADAS" != 1 ]; then echo "##CTA|$u|SIN_CAMBIO|la contraseña está BLOQUEADA (pudo bloquearse a propósito o entra solo con llave): no se toca sin marcar «también bloqueadas»"; continue; fi
    extra="estaba BLOQUEADA: queda desbloqueada con la contraseña nueva"
  fi
  if [ "$CTA_MODO" != aplicar ]; then
    v=''; [ "$CTA_FORZAR" = 1 ] && v="; deberá cambiarla al entrar"
    echo "##CTA|$u|SIMULADO|se puede cambiar (cuenta local, contraseña $est)${extra:+; $extra}$v"; continue
  fi
  if ! out=$(printf '%s:%s\n' "$u" "$H" | chpasswd -e 2>&1); then echo "##CTA|$u|ERROR|chpasswd falló: $(limpio "$out")"; continue; fi
  # Verificación: el hash quedó tal cual (se compara aquí, no se imprime)
  if ! printf '%s\n' "$H" | awk -F: -v u="$u" 'NR==FNR { h=$0; next } $1==u { ok=($2==h); f=1; exit } END { exit !(f && ok) }' - /etc/shadow; then
    echo "##CTA|$u|ERROR|la contraseña no quedó escrita en /etc/shadow"; continue
  fi
  # chpasswd -e no siempre pone la fecha del último cambio: se fija a hoy para que el vencimiento cuente desde ahora
  chage -d "$hoy" "$u" >/dev/null 2>&1
  n=''
  if [ "$CTA_FORZAR" = 1 ]; then chage -d 0 "$u" >/dev/null 2>&1 && n="deberá cambiarla al entrar"; fi
  if [ "$CTA_DESBLOQUEAR" = 1 ]; then r=$(desbloquear "$u"); if [ -n "$r" ]; then n="${n:+$n; }intentos fallidos en cero ($r)"; else n="${n:+$n; }no hay faillock ni pam_tally2"; fi; fi
  d=$(campos "$u"); echo "##DES|$u|$d"
  echo "##CTA|$u|OK|$(limpio "${extra}${extra:+${n:+; }}$n")"
done
echo '##FIN##'
