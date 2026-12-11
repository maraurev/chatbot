#!/usr/bin/env bash
# =====================================================================
#  AndeanBot en CloudPanel · lo que CloudPanel no hace (se ejecuta UNA vez como root)
#    bash root-setup.sh USUARIO_DEL_SITIO /home/USUARIO/htdocs/andeanbot.tech
#  - Cola de mensajes siempre encendida (Supervisor, 2 procesos)
#  - Tareas programadas de Laravel
#  - Copia diaria de la base de datos y de los archivos (14 días)
#  - Swap de 2 GB y Fail2ban
# =====================================================================
set -euo pipefail
SITE_USER="${1:?Falta el usuario del sitio}"; APP_DIR="${2:?Falta la carpeta del sitio}"
[ "$(id -u)" -eq 0 ] || { echo "Ejecútalo como root"; exit 1; }
[ -f "$APP_DIR/artisan" ] || { echo "No encuentro el proyecto en $APP_DIR"; exit 1; }
export DEBIAN_FRONTEND=noninteractive

apt-get update -q
apt-get install -yq supervisor fail2ban ffmpeg  # ffmpeg: notas de voz
systemctl enable --now supervisor fail2ban

if ! swapon --show | grep -q /swapfile; then
  fallocate -l 2G /swapfile && chmod 600 /swapfile && mkswap /swapfile && swapon /swapfile
  echo '/swapfile none swap sw 0 0' >> /etc/fstab
  echo 'vm.swappiness=10' > /etc/sysctl.d/99-swappiness.conf && sysctl -p /etc/sysctl.d/99-swappiness.conf
fi

echo "==> Cola de mensajes"
cat > /etc/supervisor/conf.d/andeanbot.conf <<CONF
[program:andeanbot-queue]
process_name=%(program_name)s_%(process_num)02d
command=/usr/bin/php ${APP_DIR}/artisan queue:work --sleep=1 --tries=3 --timeout=110 --max-time=3600 --memory=256
directory=${APP_DIR}
user=${SITE_USER}
numprocs=2
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
stopwaitsecs=120
redirect_stderr=true
stdout_logfile=${APP_DIR}/storage/logs/queue.log
stdout_logfile_maxbytes=10MB
stdout_logfile_backups=3
CONF
touch "${APP_DIR}/storage/logs/queue.log" && chown "${SITE_USER}:${SITE_USER}" "${APP_DIR}/storage/logs/queue.log"
supervisorctl reread && supervisorctl update
supervisorctl restart 'andeanbot-queue:*' || supervisorctl start 'andeanbot-queue:*'

echo "==> Tareas programadas"
echo "* * * * * ${SITE_USER} cd ${APP_DIR} && /usr/bin/php artisan schedule:run >> /dev/null 2>&1" > /etc/cron.d/andeanbot

echo "==> Copias diarias (3:30 a. m.) en /var/backups/andeanbot"
envval() { grep "^$1=" "${APP_DIR}/.env" | cut -d= -f2- | sed 's/^"//; s/"$//'; }
DB_NAME=$(envval DB_DATABASE)
# Credenciales de la base del sitio, solo legibles por root
printf '[client]\nuser=%s\npassword="%s"\nhost=127.0.0.1\n' "$(envval DB_USERNAME)" "$(envval DB_PASSWORD)" > /root/.andeanbot-my.cnf
chmod 600 /root/.andeanbot-my.cnf
cat > /usr/local/bin/andeanbot-backup <<BK
#!/usr/bin/env bash
set -euo pipefail
DEST=/var/backups/andeanbot; STAMP=\$(date +%F); mkdir -p "\$DEST"
# Todas las bases de AndeanBot: la central y la de cada empresa
for db in \$(mysql --defaults-extra-file=/root/.andeanbot-my.cnf -N -e "SHOW DATABASES LIKE 'andeanbot%'"); do
  mysqldump --defaults-extra-file=/root/.andeanbot-my.cnf --single-transaction --quick --no-tablespaces "\$db" | gzip > "\$DEST/\$db-\$STAMP.sql.gz"
done
tar -czf "\$DEST/archivos-\$STAMP.tar.gz" -C ${APP_DIR}/storage/app private 2>/dev/null || true
find "\$DEST" -type f -mtime +14 -delete
BK
chmod 750 /usr/local/bin/andeanbot-backup
echo "30 3 * * * root /usr/local/bin/andeanbot-backup >> /var/log/andeanbot-backup.log 2>&1" > /etc/cron.d/andeanbot-backup

supervisorctl status 'andeanbot-queue:*'
echo "Listo. La cola está corriendo y las copias quedan programadas."
