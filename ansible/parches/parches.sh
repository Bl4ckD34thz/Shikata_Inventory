#!/bin/bash
# Shikata · Parches. Se ejecuta por stdin (bash -s), no queda ningún archivo instalado en el servidor.
#   validar [opciones]   solo lectura: suscripción, repos, espacio, simulación de la transacción, cluster, fstab, kernel
#   iniciar <descargar|parchar> [opciones]   arranca yum/dnf como unidad de systemd (sigue aunque se caiga el SSH)
#   avance               una línea SHK_AV|pct|texto y SHK_FIN cuando ya no corre
#   resultado            código de salida, paquetes que cambiaron, historial y final del log
#   limpiar              borra /run/shikata_parches (solo si ya no corre)
#   foto                 montajes, servicios, puertos y kernel, para comparar antes y después
#   diagnostico          qué está haciendo la tarea: procesos, fase, último avance, disco y kernel (solo lectura)
#   detener              corta la tarea SOLO si todavía no empieza a instalar (a media transacción dañaría la base de RPM)
#   foto [completa]       configuración del servidor; «completa» agrega la validación posterior al parche
#   prereinicio          ¿es seguro reiniciar? (kernel por omisión completo, fstab, cluster)
# Opciones: seguridad=1 saltar=1 cache=1 excluir=a,b,c
export LC_ALL=C LANG=C PATH=/usr/sbin:/usr/bin:/sbin:/bin
D=/run/shikata_parches; U=shikata-parches
A=$1; shift
TAREA=""; case "$A" in iniciar) TAREA=$1; shift;; esac
SEG=0; SALTAR=0; CACHE=0; EXC=""
for o in "$@"; do case "$o" in seguridad=1) SEG=1;; saltar=1) SALTAR=1;; cache=1) CACHE=1;; excluir=*) EXC=${o#excluir=};; esac; done
GP=yum; command -v dnf >/dev/null 2>&1 && GP=dnf
OPTS=()
[ $SEG = 1 ] && OPTS+=(--security)
if [ $SALTAR = 1 ]; then OPTS+=(--skip-broken); [ $GP = dnf ] && OPTS+=(--nobest); fi
IFS=, read -ra EX <<< "$EXC"; for x in "${EX[@]}"; do [ -n "$x" ] && OPTS+=("--exclude=$x"); done
k() { printf '%s=%s\n' "$1" "$(printf '%s' "$2" | tr '\n' '\037')"; }   # una clave por línea; los saltos van como \037
corre() { case "$(systemctl is-active $U 2>/dev/null)" in active|activating|deactivating) return 0;; esac; return 1; }
ocupado() { pgrep -x 'dnf|yum|rpm|dnf-3|packagekitd' >/dev/null && ps -o pid=,etime=,args= -C dnf,yum,rpm,dnf-3 2>/dev/null | grep -v 'needs-restarting' | cut -c1-160 | head -5; }

pids() { cat /sys/fs/cgroup/system.slice/$U.service/cgroup.procs /sys/fs/cgroup/systemd/system.slice/$U.service/cgroup.procs 2>/dev/null | sort -un; }
fase() {   # «transaccion» = RPM ya está escribiendo. Se mira el log y además el candado de escritura de la base de RPM
  local i
  grep -qE '^Running transaction *$' $D/log 2>/dev/null && { echo transaccion; return; }
  i=$(stat -L -c %i /var/lib/rpm/.rpm.lock 2>/dev/null); [ -n "$i" ] && grep -E " WRITE [0-9]+ [0-9a-f:]+:$i " /proc/locks >/dev/null 2>&1 && { echo transaccion; return; }
  echo previa
}
quieto() {   # segundos sin avance: ni el log crece ni los procesos gastan CPU
  local ah=$(date +%s) t l p h
  t=$(for p in $(pids); do awk '{sub(/^.*\) /,""); print $12+$13}' /proc/$p/stat 2>/dev/null; done | awk '{s+=$1} END{print s+0}')
  l=$(stat -c %s $D/log 2>/dev/null || echo 0); read -r p h < $D/pulso 2>/dev/null
  # 20 tics = 0.2 s de CPU entre una vuelta y otra: menos que eso es un proceso esperando
  if [ -z "$h" ] || [ "${p%%:*}" != "$l" ] || [ $((t - ${p##*:})) -gt 20 ] || [ "$t" -lt "${p##*:}" ]; then echo "$l:$t $ah" > $D/pulso; echo 0; else echo $((ah - h)); fi
}
mascara() { sed -E 's/((pass(word|wd|phrase)?|pwd|secret|token|api_?key)[[:space:]]*[=:][[:space:]]*)[^[:space:],;"]+/\1****/Ig'; }
# Puertos que cambian en cada arranque y no dicen nada; se quitan de las fotos para que no salgan como «ya no escuchan»:
# los de RPC que se asignan al azar (statd, mountd, nlockmgr; no portmapper ni nfs), los del kernel sin proceso (lockd, callback NFS),
# avahi, los procesos de Oracle (ora_*: dispatcher, shared server, registro; el listener tnslsnr sí cuenta) y el reenvío X11 de ssh (sshd en 6000-6999).
puertos_volatiles() { { rpcinfo -p 2>/dev/null | awk 'NR>1 && $1!=100000 && $1!=100003 && $1!=100227 {print $4}'
  ss -Hlntup 2>/dev/null | awk '{n=split($5,x,":"); p=x[n]+0}
    /"(rpc\.statd|rpc\.mountd|avahi-daemon|ora_[^"]*)"/ {print p; next}
    /"sshd"/ {if (p>=6000 && p<=6999) print p; next}
    !/users:/ && p>=1024 && p!=2049 {print p}'; } | sort -nu | tr '\n' ' '; }
ev() { printf '@@%s|%s\n' "$1" "$2"; timeout -k 5 ${EVT:-40} bash -c "${3:-$2}" 2>/dev/null | mascara | head -n "${4:-300}"; }
evidencia() {   # @@clave|comando y debajo su salida. c_* = listas para comparar; e_* = salida tal cual para el reporte
  local R='^(proc|sysfs|devtmpfs|devpts|tmpfs|cgroup2?|pstore|bpf|efivarfs|autofs|mqueue|debugfs|tracefs|hugetlbfs|fusectl|configfs|securityfs|selinuxfs|binfmt_misc|rpc_pipefs|overlay|nsfs|squashfs|fuse.*|ramfs)$'
  ev e_so 'cat /etc/redhat-release'; ev e_kernel 'uname -r'; ev e_uptime 'uptime'
  ev e_df 'df -lhPT -x tmpfs -x devtmpfs -x overlay'   # -l: un NFS caído no cuelga la foto
  ev e_mem 'free -m'; ev e_ip 'ip -4 -o addr show'; ev e_rutas 'ip route'; ev e_selinux 'getenforce'
  ev e_fallidos 'systemctl --failed --no-legend --plain'; ev e_fstab 'grep -vE "^[[:space:]]*(#|$)" /etc/fstab'
  ev e_ultimos 'rpm -qa --last | head -8'
  ev c_so 'cat /etc/redhat-release'; ev c_kernel 'uname -r'; ev c_target 'systemctl get-default'; ev c_selinux getenforce; ev c_cmdline 'cat /proc/cmdline'
  # Los nombres sdX cambian de un arranque a otro: no cuentan como diferencia
  ev c_montajes findmnt "findmnt -rn -o TARGET,SOURCE,FSTYPE,OPTIONS | awk '\$3 !~ /$R/ {s=\$2; if (s ~ /^\/dev\/(sd|vd|xvd|nvme)/) s=\"disco\"; print \$1, s, \$3, (\$4 ~ /^ro(,|\$)/ ? \"ro\" : \"rw\")}' | sort -u"
  ev c_fstab fstab "grep -vE '^[[:space:]]*(#|\$)' /etc/fstab | tr -s ' \t' ' ' | sort"
  ev c_lvm lvs 'lvs --noheadings --units m --nosuffix -o vg_name,lv_name,lv_size | tr -s " " | sort'
  ev c_swap swapon 'swapon --noheadings --bytes --show=TYPE,SIZE | awk "{print \$1, int(\$2/1048576) \" MB\"}" | sort'
  ev c_multipath multipath 'command -v multipath >/dev/null && multipath -ll | awk "/dm-[0-9]/{print \$1}" | sort'
  ev c_ip ip 'ip -o addr show scope global | awk "{print \$2, \$4}" | grep -vE "^(docker|br-|veth|cni|virbr|cali|flannel|lxc)" | sort -u'
  ev c_rutas ip 'ip route | grep -vE "dev (docker|br-|veth|cni|virbr|cali|flannel)" | sed -E "s/ (expires|metric) [^ ]+//g; s/ +$//" | sort -u'
  ev c_dns resolv 'grep -vE "^[[:space:]]*(#|;|$)" /etc/resolv.conf | sort'; ev c_hosts hosts 'grep -vE "^[[:space:]]*(#|$)" /etc/hosts | tr -s " \t" " " | sort'
  PV=" $(puertos_volatiles) " ev c_puertos ss 'ss -lntu | awk "NR>1{n=split(\$5,x,\":\"); if (x[n]<32768 && !index(ENVIRON[\"PV\"], \" \" x[n] \" \")) print \$1, x[n]}" | sort -u'
  ev c_servicios systemctl "systemctl list-units --type=service --state=running --no-legend --no-pager --plain | awk '{print \$1}' | grep -vE '^(user@|session|shikata-|systemd-(hostnamed|timedated|localed)|getty@|dbus-:|packagekit|fprintd|user-runtime)' | sort -u"
  ev c_habilitados systemctl 'systemctl list-unit-files --type=service --state=enabled --no-legend --no-pager | awk "{print \$1}" | sort -u'
  ev c_fallidos systemctl 'systemctl list-units --state=failed --no-legend --no-pager --plain | awk "{print \$1}" | sort -u'
  ev c_usuarios passwd 'awk -F: "{print \$1, \$3, \$4, \$6, \$7}" /etc/passwd | sort' 2000
  ev c_grupos group 'cut -d: -f1,3,4 /etc/group | sort' 2000
  ev c_sysctl sysctl 'sysctl -a 2>/dev/null | grep -E "^(net\.ipv4\.(ip_|tcp_|conf\.(all|default)\.)|net\.core\.|kernel\.(shm|sem|msg|pid_max|randomize|core_|panic|sysrq)|vm\.(swappiness|nr_hugepages|dirty_|overcommit|max_map)|fs\.(file-max|aio-max-nr|suid))" | grep -vE "tcp_(mem|fastopen_key)|shm_next|msg_next|sem_next" | tr -s "\t" " " | sort' 1000
  ev c_rpmnew find 'find /etc -xdev \( -name "*.rpmnew" -o -name "*.rpmsave" -o -name "*.rpmorig" \) | sort'
  ev c_etc sha256sum 'find /etc -xdev -type f -size -4096k ! -name "*shadow*" ! -path "/etc/lvm/archive/*" ! -path "/etc/lvm/backup/*" ! -path "/etc/lvm/cache/*" ! -name mtab ! -name adjtime ! -name "ld.so.cache" -print0 | xargs -0 sha256sum | awk "{h=substr(\$1,1,16); \$1=\"\"; print substr(\$0,2), h}" | sort' 9000
}
posterior() {   # evidencia que solo tiene sentido después de parchar (p_*). Consulta los repositorios, no cambia nada
  local EVT=120 re
  ev p_kernel 'rpm -q kernel --last'; ev p_grub 'grubby --default-kernel'; ev p_reinicio 'last -x reboot -F | head -3'
  ev p_estado 'systemctl is-system-running'; ev p_hora 'chronyc tracking' 'chronyc tracking || ntpq -pn'; ev p_sincronia 'timedatectl'
  ev p_segpend "$GP -q check-update --security" "$GP -q check-update --security; r=\$?; echo \"rc=\$r\"" 400
  ev p_pend "$GP -q check-update | wc -l" "$GP -q check-update > /dev/shm/shk_pend.\$\$; r=\$?; grep -cE '^[A-Za-z0-9][^ ]*\.(x86_64|noarch|i686|ppc64le|s390x) ' /dev/shm/shk_pend.\$\$; rm -f /dev/shm/shk_pend.\$\$; echo \"rc=\$r\""
  # «yum check» tarda minutos en RHEL 7: ahí se usa package-cleanup, si está
  if [ $GP = dnf ]; then ev p_paquetes 'dnf -q -C check' 'dnf -q -C check 2>&1; echo "rc=$?"' 40
  else ev p_paquetes 'package-cleanup --problems' 'command -v package-cleanup >/dev/null && { package-cleanup -q --problems 2>&1; echo "rc=$?"; }' 40; fi
  ev p_historial "$GP history info" "n=\$($GP -q history list 2>/dev/null | awk '\$1 ~ /^[0-9]+\$/{print \$1; exit}'); $GP history info \$n 2>/dev/null | grep -E '^(Transaction ID|Begin time|End time|Return-Code|Command Line)'"
  ev p_suscripcion 'subscription-manager status'; ev p_discos 'lsblk -o NAME,SIZE,TYPE,FSTYPE,MOUNTPOINT'
  ev p_errores 'journalctl -b -p err -q --no-pager | tail -20'
  # Avisos de Red Hat de los paquetes instalados en los últimos 15 días; cuáles cerró esta ventana lo calcula Shikata
  re=$(rpm -qa --qf '%{INSTALLTIME} %{NAME}\n' | awk -v d=$(( $(date +%s) - 1296000 )) '$1>d{print $2}' | sort -u)
  # Las CVE van una vez por versión: el kernel las repite en cada subpaquete
  for x in security cves; do ev p_avisos_$x "$GP updateinfo list installed $x" "$GP -q updateinfo list installed $x 2>/dev/null | awk 'NR==FNR{s[\$1]=1;next} NF>=3 && \$1 ~ /^(RH|CVE-)/{n=\$3; sub(/-[^-]+-[^-]+\$/,\"\",n); v=substr(\$3, length(n)+2); c=\$1 v; if (n in s && (\$1 ~ /^RH/ || !(c in y))) {y[c]=1; print \$1, \$2, \$3}}' <(echo '$re') - | sort -u" 90000; done
}
cluster() {
  local c="" m=""
  if systemctl is-active -q pacemaker 2>/dev/null; then
    c=pacemaker
    m=$(timeout 20 crm_attribute -t crm_config -G -n maintenance-mode -q 2>/dev/null)
    [ "$m" = true ] || m=$(timeout 20 crm_attribute -N "$(crm_node -n 2>/dev/null)" -G -n standby -q 2>/dev/null | grep -qx on && echo true)
  fi
  pgrep -f 'ocssd\.bin' >/dev/null && c="$c oracle-rac"
  systemctl is-active -q kubelet 2>/dev/null && c="$c kubernetes"
  k cluster "$(echo $c)"; k cluster_mant "$([ "$m" = true ] && echo 1)"
}
fstab() {
  local e=""
  e=$(awk '!/^[ \t]*#/ && $3=="cifs" && index($1,"\\\\")==1 {print "CIFS con diagonales invertidas (cifs-utils 7 ya no lo monta): " $2}' /etc/fstab)
  if findmnt --help 2>/dev/null | grep -q -- --verify; then e="$e
$(findmnt --verify 2>&1 | grep -E '\[E\]' | head -10)"; fi
  k fstab "$(printf '%s' "$e" | sed '/^[[:space:]]*$/d')"
}
reinicio() {   # 1 si hay un kernel instalado más nuevo que el que corre, o si needs-restarting lo pide
  local u=$(rpm -q --last kernel-core kernel 2>/dev/null | grep -v 'not installed' | head -1 | awk '{print $1}' | sed -E 's/^kernel(-core)?-//')
  k kernel_corre "$(uname -r)"; k kernel_nuevo "$u"
  if [ -n "$u" ] && [ "$u" != "$(uname -r)" ]; then k reinicio 1
  elif command -v needs-restarting >/dev/null 2>&1; then timeout 120 needs-restarting -r >/dev/null 2>&1; [ $? = 1 ] && k reinicio 1 || k reinicio 0
  else k reinicio 0; fi
}

case "$A" in
validar)
  k so "$(cat /etc/redhat-release 2>/dev/null)"; k gestor $GP
  k uuid "$(cat /sys/class/dmi/id/product_uuid 2>/dev/null | tr A-Z a-z)"
  k dias "$(awk '{print int($1/86400)}' /proc/uptime)"
  # Suscripción: Satellite / Red Hat, o RHUI en la nube
  id=$(timeout 60 subscription-manager identity 2>&1); irc=$?
  k sub_rc $irc
  k sub_org "$(printf '%s\n' "$id" | sed -n 's/^org name: *//p')"
  k sub_env "$(printf '%s\n' "$id" | sed -n 's/^environment name: *//p')"
  [ $irc = 0 ] || k sub_error "$(printf '%s\n' "$id" | tail -2)"
  k sub_servidor "$(awk -F= '/^\[/{s=$0} s=="[server]" && $1 ~ /^ *hostname *$/ {gsub(/ /,"",$2); print $2; exit}' /etc/rhsm/rhsm.conf 2>/dev/null)"
  k sub_estado "$(timeout 60 subscription-manager status 2>/dev/null | sed -n 's/^Overall Status: *//p')"
  k sub_release "$(timeout 60 subscription-manager release 2>/dev/null | sed -n 's/^Release: *//p')"
  k rhui "$(rpm -qa '*rhui*' 2>/dev/null | head -3)"
  oc=$(ocupado); k ocupado "$oc"
  rl=$(timeout 240 $GP -q repolist enabled 2>&1); k repos "$(printf '%s\n' "$rl" | awk 'f{print $1} /^repo id/{f=1}' | sed 's/^!//' | grep -v '^repolist:' | head -40)"
  cu=$(timeout 420 $GP -q check-update "${OPTS[@]}" 2>&1); crc=$?
  k check_rc $crc; [ $crc = 0 -o $crc = 100 ] || k check_error "$(printf '%s\n' "$cu" | grep -iE 'error|fail|cannot|curl|timeout' | tail -4)"
  if [ $crc = 100 ]; then
    # Paquetes, no versiones: updateinfo lista cada versión intermedia de cada paquete
    if [ $GP = dnf ]; then s=$(timeout 240 dnf -q updateinfo list --security 2>/dev/null | awk 'NF>=3{print $3}' | sed -E 's/-[^-]+-[^-]+$//' | sort -u | wc -l)
    else s=$(timeout 240 yum -q updateinfo list security 2>/dev/null | awk 'NF>=3{print $3}' | sed -E 's/-[^-]+-[^-]+$//' | sort -u | wc -l); fi
    k seguridad "$s"
    # Simulación: no instala nada (--assumeno). Es lo que de verdad haría la ventana.
    t=$(COLUMNS=400 timeout 600 $GP update --assumeno "${OPTS[@]}" 2>&1)
    k actualizar "$(printf '%s\n' "$t" | awk '$1=="Upgrade"{n=$2; if (match($0,/\(\+[0-9]+/)) n+=substr($0,RSTART+2,RLENGTH-2); print n; exit}')"
    k instalar "$(printf '%s\n' "$t" | awk '$1=="Install"{n=$2; if (match($0,/\(\+[0-9]+/)) n+=substr($0,RSTART+2,RLENGTH-2); print n; exit}')"
    # Paquetes que se QUITARÍAN (sin contar kernels viejos, que rotan por installonly_limit)
    k quitar "$(printf '%s\n' "$t" | awk '/^(Removing|Removing dependent packages|Removing for dependencies|Removing unused dependencies):/{f=1;next} /^[A-Z][a-z].*:$/||/^Transaction Summary/||/^$/{f=0} f&&/^ /{print $1}' | grep -vE '^kernel(-|$)' | sort -u | head -60)"
    k descarga "$(printf '%s\n' "$t" | sed -n 's/^Total \(size\|download size\): *//p' | tail -1)"
    printf '%s\n' "$t" | grep -q '^Transaction Summary' || k simula_error "$(printf '%s\n' "$t" | grep -vE '^(Last metadata|Loaded plugins|Updating Subscription|$)' | tail -12)"
  else k actualizar 0; fi
  k excluidos "$(grep -hiE '^[[:space:]]*exclude(pkgs)?[[:space:]]*=' /etc/yum.conf /etc/dnf/dnf.conf /etc/yum.repos.d/*.repo 2>/dev/null | sort -u | head -5; grep -hvE '^[[:space:]]*(#|$)' /etc/yum/pluginconf.d/versionlock.list /etc/dnf/plugins/versionlock.list 2>/dev/null | head -10)"
  k espacio "$(for m in / /usr /var /boot /opt; do df -Pm $m 2>/dev/null | awk -v p=$m 'NR==2 && $6==p {print p" "$4" "$5}'; done)"
  k apps "$(for p in 'sapstartsrv:SAP' 'hdbnameserver:HANA' 'ora_pmon_:Oracle' 'db2sysc:DB2' 'mysqld:MySQL' 'postgres:PostgreSQL' 'mongod:MongoDB' 'sqlservr:SQL Server'; do pgrep -f "${p%%:*}" | grep -vx $$ >/dev/null && echo "${p#*:}"; done)"
  cluster; fstab; reinicio
  k fin 1;;

iniciar)
  # Si ya corre la misma tarea se sigue esa; si es otra (p. ej. la descarga), no se mezcla
  if corre; then h=$(cat $D/tarea 2>/dev/null); [ "$h" = "$TAREA" ] && echo SHK_YA_CORRE || echo "SHK_OCUPADO|todavía corre la tarea «$h»"; exit 0; fi
  if [ -n "$(ocupado)" ]; then echo "SHK_OCUPADO|$(ocupado | head -1)"; exit 0; fi
  systemctl reset-failed $U 2>/dev/null; rm -rf $D; mkdir -m 700 $D || exit 1
  echo "$TAREA" > $D/tarea
  rpm -qa --qf '%{NAME}.%{ARCH} %{VERSION}-%{RELEASE}\n' | grep -v '^gpg-pubkey' | sort > $D/antes
  if [ "$TAREA" = descargar ]; then $GP clean expire-cache >/dev/null 2>&1; CMD=($GP -y update --downloadonly "${OPTS[@]}")
  else CMD=($GP -y); [ $CACHE = 1 ] && CMD+=(-C); CMD+=(update "${OPTS[@]}"); fi
  printf '%s ' "${CMD[@]}" > $D/cmd
  date +%s > $D/inicio
  # Nada de ${…} aquí dentro: systemd lo sustituiría antes de llegar a bash
  systemd-run --unit=$U --description="Shikata: $TAREA parches" /bin/bash -c 'cd /; export LC_ALL=C PATH=/usr/sbin:/usr/bin:/sbin:/bin HOME=/root PYTHONUNBUFFERED=1; "$@" >/run/shikata_parches/log 2>&1 </dev/null; echo $? >/run/shikata_parches/rc.t; mv /run/shikata_parches/rc.t /run/shikata_parches/rc' shk "${CMD[@]}" 2>&1 | tail -1
  sleep 1; if corre || [ -f $D/rc ]; then echo SHK_INICIADO; else echo SHK_NO_INICIO; fi;;

avance)
  [ -d $D ] || { echo "SHK_AV|0|No hay ninguna tarea de parches en este servidor"; echo SHK_FIN; exit 0; }
  awk '
    /^\([0-9]+\/[0-9]+\): /  { split($1,x,"[(/)]"); a=x[2]; b=x[3]; f="Descargando"; t=$2 }
    /^Running transaction check|^Transaction check/ { f="Revisando la transacción"; a=0; b=0; t="" }
    /^ *(Upgrading|Updating|Installing|Reinstalling|Downgrading|Cleanup|Erasing|Obsoleting|Verifying|Running scriptlet) *:/ && $NF ~ /^[0-9]+\/[0-9]+$/ {
      split($NF,x,"/"); a=x[1]; b=x[2]; s=$0; sub(/^ */,"",s); v=s; sub(/ *:.*/,"",v); sub(/^[^:]*: */,"",s); split(s,y," "); t=y[1]
      f=(v=="Verifying")?"Verificando":((v=="Cleanup"||v=="Erasing")?"Limpiando versiones viejas":"Instalando") }
    END { if (f=="") { print "SHK_AV|1|Calculando dependencias…"; exit }
      r=b?a/b:0; if (tarea=="descargar") p=100*r; else if (f=="Descargando") p=1+9*r; else if (f=="Verificando") p=90+9*r; else p=10+80*r
      printf "SHK_AV|%d|%s %s%s\n", p, f, t, b?" (" a "/" b ")":"" }' tarea="$(cat $D/tarea)" $D/log > $D/av 2>/dev/null || echo "SHK_AV|0|Iniciando…" > $D/av
  if corre; then
    q=$(quieto); f=$(fase)
    if [ "$q" -ge 300 ]; then
      w=$(for p in $(pids); do ps -o stat=,etime=,comm= -p $p; done 2>/dev/null | tail -1 | tr -s ' ')
      # Antes de instalar nada se puede cortar sin daño; a media transacción NUNCA se corta sola: solo se avisa
      if [ $f = previa ] && [ "$q" -ge 1800 ]; then
        systemctl stop $U; echo "Shikata: 30 minutos sin avance antes de instalar (repositorio o red). Se detuvo; no se instaló nada." >> $D/log; echo 124 > $D/rc
        echo "Error: 30 minutos sin avance antes de instalar; se detuvo sin instalar nada" >> $D/log
      else sed -E "s#^(SHK_AV\|[0-9]+\|)(.*)#\1⚠ $((q/60)) min sin avance ($f; $w): \2#" $D/av > $D/av2 && mv $D/av2 $D/av; fi
    fi
  fi
  cat $D/av; corre || echo SHK_FIN;;

diagnostico)
  if [ ! -d $D ]; then k error "No hay ninguna tarea de parches en este servidor"; else
    k tarea "$(cat $D/tarea 2>/dev/null)"; k unidad "$(systemctl is-active $U 2>/dev/null)"; k fase "$(fase)"; k rc "$(cat $D/rc 2>/dev/null)"
    k minutos "$(( ($(date +%s) - $(cat $D/inicio 2>/dev/null || date +%s)) / 60 ))"; k sin_log "$(( ($(date +%s) - $(stat -c %Y $D/log 2>/dev/null || date +%s)) / 60 ))"
    k procesos "$(p=$(pids | paste -sd,); [ -n "$p" ] && ps -o pid,stat,etime,time,wchan:22,args -p $p | cut -c1-190 | head -25)"
    k ultimas "$(tail -n 15 $D/log 2>/dev/null | cut -c1-220)"; fi
  k bloqueados "$(ps -eo state,pid,etime,wchan:22,comm --no-headers | awk '$1=="D"' | head -12)"
  k carga "$(cut -d' ' -f1-3 /proc/loadavg)"; k espacio "$(df -lPh / /var /boot /usr 2>/dev/null | awk 'NR>1{print $6" "$4" libres "$5}' | sort -u)"
  k kernel "$(dmesg -T 2>/dev/null | grep -iE 'blocked for more|I/O error|out of memory|oom-kill|hung_task|remounting.*read-only|shutting down filesystem|segfault' | tail -8 | cut -c1-200)"
  k fin 1;;

detener)
  corre || { echo "SHK_DETENIDO|la tarea ya no estaba corriendo"; exit 0; }
  # Se congela, se vuelve a mirar la fase y solo entonces se decide: así no se cuela el inicio de la instalación en medio
  systemctl kill -s STOP $U; sleep 1
  if [ "$(cat $D/tarea)" != descargar ] && [ "$(fase)" = transaccion ]; then
    systemctl kill -s CONT $U; echo "SHK_NO|ya está instalando paquetes: cortarla a medias dañaría la base de RPM. Se dejó continuar"; exit 0; fi
  systemctl kill -s CONT $U; systemctl stop $U; echo 143 > $D/rc; echo "Error: detenida desde Shikata antes de instalar; no se cambió ningún paquete" >> $D/log
  echo "SHK_DETENIDO|se detuvo antes de instalar; no se cambió ningún paquete";;

resultado)
  [ -d $D ] || { k rc ""; k error "No hay resultado en el servidor: la tarea no arrancó o el servidor se reinició a medias. Última transacción de $GP: $(timeout 60 $GP -C history list 2>/dev/null | awk '$1 ~ /^[0-9]+$/{print; exit}' | tr -s ' ')"; exit 0; }
  corre && { k corriendo 1; exit 0; }
  rc=$(cat $D/rc 2>/dev/null); k rc "$rc"; k tarea "$(cat $D/tarea)"; k cmd "$(cat $D/cmd)"
  # yum 3 (RHEL 7) sale con 1 al terminar un --downloadonly correcto
  grep -q 'exiting because "Download Only" specified' $D/log && k rc 0
  grep -qE 'Nothing to do|No packages marked for update' $D/log && k nada 1
  rpm -qa --qf '%{NAME}.%{ARCH} %{VERSION}-%{RELEASE}\n' | grep -v '^gpg-pubkey' | sort > $D/despues
  # -nombre versión = salió; +nombre versión = entró
  k cambios "$(diff $D/antes $D/despues | sed -n 's/^< /-/p; s/^> /+/p')"
  k historial "$($GP history list 2>/dev/null | awk '$1 ~ /^[0-9]+$/ {print $1; exit}')"
  k error "$(grep -E '^(Error|Problem| Problem|error:|Fatal|.*(conflicts with|No space left|needed by|failed to|nothing provides))' $D/log | head -12)"
  k log "$(tail -c 30000 $D/log | gzip -9c | base64 -w0)"
  reinicio
  k fin 1;;

limpiar) corre && exit 0; rm -rf $D; systemctl reset-failed $U 2>/dev/null; exit 0;;

foto)
  # Después de un reinicio: espera (hasta 5 min) a que systemd termine de arrancar
  for i in $(seq 1 60); do [ "$(systemctl is-system-running 2>/dev/null)" = starting ] && sleep 5 || break; done
  k kernel "$(uname -r)"; k arranque "$(uptime -s 2>/dev/null)"; k so "$(cat /etc/redhat-release)"; k target "$(systemctl get-default)"
  k montajes "$(findmnt -rn -o TARGET,FSTYPE | awk '$2 !~ /^(proc|sysfs|devtmpfs|devpts|tmpfs|cgroup2?|pstore|bpf|efivarfs|autofs|mqueue|debugfs|tracefs|hugetlbfs|fusectl|configfs|securityfs|selinuxfs|binfmt_misc|rpc_pipefs|overlay|nsfs|squashfs|fuse.*|ramfs|credentials)$/ {print $1}' | sort -u)"
  k servicios "$(systemctl list-units --type=service --state=running --no-legend --no-pager --plain 2>/dev/null | awk '{print $1}' | grep -vE '^(user@|session|shikata-|systemd-(hostnamed|timedated|localed)|getty@|dbus-:|packagekit|fprintd|user-runtime)' | sort -u)"
  PV=" $(puertos_volatiles) "; k puertos "$(ss -lnt 2>/dev/null | awk 'NR>1{n=split($4,x,":"); print x[n]}' | sort -nu | awk -v v="$PV" '$1<32768 && !index(v, " " $1 " ")')"
  k fallidos "$(systemctl list-units --state=failed --no-legend --no-pager --plain 2>/dev/null | awk '{print $1}' | sort -u)"
  k evi "$({ evidencia; [ "${1:-}" = completa ] && posterior; } | gzip -9c | base64 -w0)"
  k fin 1;;

prereinicio)
  m=""
  corre && m="Todavía está corriendo la instalación de parches."
  [ -n "$(ocupado)" ] && m="$m Hay un yum/dnf/rpm corriendo."
  # El kernel que va a arrancar tiene que estar completo en /boot
  kd=$(timeout 30 grubby --default-kernel 2>/dev/null)
  if [ -n "$kd" ]; then v=${kd#*/vmlinuz-}
    [ -s "$kd" ] || m="$m Falta el kernel por omisión ($kd)."
    [ -s "/boot/initramfs-$v.img" ] || m="$m Falta /boot/initramfs-$v.img: no arrancaría."
    [ -d "/lib/modules/$v" ] || m="$m Faltan los módulos de $v."
  fi
  k bloqueo "$(echo $m)"; k kernel_arranque "$kd"; cluster; fstab; k fin 1;;

kernels)   # quita kernels viejos dejando 2, solo si la transacción son puros kernel*
  if [ $GP = dnf ]; then
    l=$(dnf -q repoquery --installonly --latest-limit=-2 --installed 2>/dev/null | sort -u)
    corr=$(uname -r); l=$(printf '%s\n' "$l" | grep -vF "${corr%.*}" | sed '/^$/d')
    [ -n "$l" ] || { echo "sin kernels viejos"; exit 0; }
    printf '%s\n' "$l" | grep -qvE '^kernel' && { echo "se omite: la lista trae paquetes que no son kernel"; exit 0; }
    s=$(dnf remove --assumeno $l 2>&1 | awk '/^Removing/{f=1;next} /^Transaction Summary/{f=0} f&&/^ /{print $1}' | grep -vE '^kernel')
    [ -n "$s" ] && { echo "se omite: arrastraría $(echo $s | cut -c1-200)"; exit 0; }
    dnf -y remove $l >/dev/null 2>&1 && echo "quitados: $(echo $l)" || echo "no se pudieron quitar"
  elif command -v package-cleanup >/dev/null; then package-cleanup --oldkernels --count=2 -y 2>&1 | tail -1
  else echo "se omite: no está yum-utils"; fi;;
esac
