#!/usr/bin/env bash
# =====================================================================
#  AndeanBot · preparación del servidor (Ubuntu 24.04 LTS, VPS limpio)
#  Uso (como root):  bash provision.sh andeanbot.com
#  Instala: Nginx, PHP 8.3-FPM, MySQL 8, Redis, Supervisor, Certbot,
#  firewall (UFW), Fail2ban, swap, usuario "deploy" y el proyecto.
#  Se puede volver a ejecutar sin romper nada.
# =====================================================================
set -euo pipefail

DOMAIN="${1:?Indica el dominio. Ejemplo: bash provision.sh andeanbot.com}"
REPO="${REPO:-https://github.com/maraurev/chatbot.git}"
APP_DIR=/var/www/andeanbot
DB_NAME=andeanbot
DB_USER=andeanbot
PHP=8.3

[ "$(id -u)" -eq 0 ] || { echo "Ejecútalo como root"; exit 1; }
export DEBIAN_FRONTEND=noninteractive

echo "==> Sistema al día y zona horaria de Lima"
apt-get update -q && apt-get upgrade -yq
timedatectl set-timezone America/Lima
apt-get install -yq software-properties-common curl git unzip ufw fail2ban unattended-upgrades

echo "==> Swap de 2 GB (evita caídas por memoria en picos de composer o de la cola)"
if ! swapon --show | grep -q /swapfile; then
  fallocate -l 2G /swapfile && chmod 600 /swapfile && mkswap /swapfile && swapon /swapfile
  echo '/swapfile none swap sw 0 0' >> /etc/fstab
  sysctl -w vm.swappiness=10 && echo 'vm.swappiness=10' > /etc/sysctl.d/99-swappiness.conf
fi

echo "==> Firewall: solo SSH, HTTP y HTTPS"
ufw allow OpenSSH && ufw allow 'Nginx Full' 2>/dev/null || ufw allow 80,443/tcp
ufw --force enable
systemctl enable --now fail2ban
dpkg-reconfigure -f noninteractive unattended-upgrades

echo "==> Nginx, PHP ${PHP}, MySQL, Redis, Supervisor, Certbot"
apt-get install -yq nginx mysql-server redis-server supervisor certbot python3-certbot-nginx \
  php${PHP}-fpm php${PHP}-cli php${PHP}-mysql php${PHP}-sqlite3 php${PHP}-redis php${PHP}-mbstring php${PHP}-xml \
  php${PHP}-curl php${PHP}-zip php${PHP}-bcmath php${PHP}-intl php${PHP}-gd php${PHP}-opcache
ufw allow 'Nginx Full'

if ! command -v composer >/dev/null; then
  curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer
fi

echo "==> PHP para producción (archivos de 30 MB, OPcache)"
cat > /etc/php/${PHP}/fpm/conf.d/99-andeanbot.ini <<INI
upload_max_filesize = 32M
post_max_size = 34M
memory_limit = 256M
max_execution_time = 120
expose_php = Off
date.timezone = America/Lima
opcache.enable = 1
opcache.memory_consumption = 192
opcache.max_accelerated_files = 20000
opcache.validate_timestamps = 0
opcache.jit = tracing
opcache.jit_buffer_size = 64M
INI
cp /etc/php/${PHP}/fpm/conf.d/99-andeanbot.ini /etc/php/${PHP}/cli/conf.d/99-andeanbot.ini
sed -i 's/^opcache.validate_timestamps.*/opcache.validate_timestamps = 1/' /etc/php/${PHP}/cli/conf.d/99-andeanbot.ini

# Procesos de PHP según la memoria del VPS (~60 MB cada uno)
MEM_MB=$(awk '/MemTotal/ {print int($2/1024)}' /proc/meminfo)
CHILDREN=$(( MEM_MB / 2 / 60 )); [ "$CHILDREN" -lt 5 ] && CHILDREN=5; [ "$CHILDREN" -gt 40 ] && CHILDREN=40
sed -i "s/^pm = .*/pm = dynamic/; s/^pm.max_children = .*/pm.max_children = ${CHILDREN}/; s/^pm.start_servers = .*/pm.start_servers = 3/; s/^pm.min_spare_servers = .*/pm.min_spare_servers = 2/; s/^pm.max_spare_servers = .*/pm.max_spare_servers = 6/; s/^;pm.max_requests = .*/pm.max_requests = 500/" /etc/php/${PHP}/fpm/pool.d/www.conf
systemctl restart php${PHP}-fpm

echo "==> Redis solo local, con límite de memoria"
sed -i 's/^# *maxmemory .*/maxmemory 256mb/; s/^# *maxmemory-policy .*/maxmemory-policy volatile-lru/' /etc/redis/redis.conf
systemctl restart redis-server

echo "==> Base de datos (una por empresa cuando activemos la multiempresa)"
CRED=/root/.andeanbot-db
if [ ! -f "$CRED" ]; then
  echo "$(openssl rand -base64 24 | tr -d '/+=')" > "$CRED" && chmod 600 "$CRED"
fi
DB_PASS=$(cat "$CRED")
mysql <<SQL
CREATE DATABASE IF NOT EXISTS ${DB_NAME} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
ALTER USER '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
-- Para la multiempresa podrá crear las bases andeanbot_<empresa>
GRANT ALL PRIVILEGES ON \`andeanbot%\`.* TO '${DB_USER}'@'localhost';
FLUSH PRIVILEGES;
SQL

echo "==> Usuario deploy y proyecto en ${APP_DIR}"
id deploy >/dev/null 2>&1 || adduser --disabled-password --gecos "" deploy
usermod -aG www-data deploy
if [ -f /root/.ssh/authorized_keys ] && [ ! -f /home/deploy/.ssh/authorized_keys ]; then
  mkdir -p /home/deploy/.ssh && cp /root/.ssh/authorized_keys /home/deploy/.ssh/ && chown -R deploy:deploy /home/deploy/.ssh && chmod 700 /home/deploy/.ssh
fi
mkdir -p "$APP_DIR" && chown deploy:www-data "$APP_DIR"
if [ ! -d "$APP_DIR/.git" ]; then
  sudo -H -u deploy git clone "$REPO" "$APP_DIR"
fi
cd "$APP_DIR"
sudo -H -u deploy composer install --no-dev --optimize-autoloader --no-interaction

if [ ! -f .env ]; then
  sudo -H -u deploy cp deploy/env.production .env
  sed -i "s|__DOMAIN__|${DOMAIN}|g; s|__DB_PASS__|${DB_PASS}|" .env
  sudo -H -u deploy php artisan key:generate --force
fi
chown -R deploy:www-data storage bootstrap/cache && chmod -R ug+rwX storage bootstrap/cache
sudo -H -u deploy php artisan storage:link >/dev/null 2>&1 || true
sudo -H -u deploy php artisan migrate --force
ADMIN_PASS=""
if [ "$(sudo -H -u deploy php artisan tinker --execute='echo \App\Models\User::count();' 2>/dev/null | tail -1)" = "0" ]; then
  ADMIN_PASS=$(openssl rand -base64 12 | tr -d '/+=')
  sudo -H -u deploy env ADMIN_EMAIL="admin@${DOMAIN}" ADMIN_PASSWORD="$ADMIN_PASS" php artisan db:seed --force
fi
sudo -H -u deploy php artisan optimize

echo "==> Nginx para ${DOMAIN} y sus subdominios"
sed "s|__DOMAIN__|${DOMAIN}|g; s|__APP_DIR__|${APP_DIR}|g; s|__PHP__|${PHP}|g" deploy/nginx.conf > /etc/nginx/sites-available/andeanbot
ln -sf /etc/nginx/sites-available/andeanbot /etc/nginx/sites-enabled/andeanbot
rm -f /etc/nginx/sites-enabled/default
nginx -t && systemctl reload nginx

echo "==> Cola de mensajes (Supervisor) y tareas programadas"
sed "s|__APP_DIR__|${APP_DIR}|g" deploy/supervisor.conf > /etc/supervisor/conf.d/andeanbot.conf
supervisorctl reread && supervisorctl update && supervisorctl restart 'andeanbot-queue:*' || true
echo "* * * * * deploy cd ${APP_DIR} && php artisan schedule:run >> /dev/null 2>&1" > /etc/cron.d/andeanbot

echo "==> Copias de seguridad diarias de la base de datos (se guardan 14 días)"
install -m 750 deploy/backup.sh /usr/local/bin/andeanbot-backup
echo "30 3 * * * root /usr/local/bin/andeanbot-backup >> /var/log/andeanbot-backup.log 2>&1" > /etc/cron.d/andeanbot-backup

echo "==> Permitir que deploy recargue PHP y la cola sin contraseña (para deploy.sh)"
cat > /etc/sudoers.d/andeanbot <<SUDO
deploy ALL=(root) NOPASSWD: /usr/bin/systemctl reload php${PHP}-fpm, /usr/bin/supervisorctl restart andeanbot-queue\:*
SUDO
chmod 440 /etc/sudoers.d/andeanbot
visudo -cf /etc/sudoers.d/andeanbot >/dev/null

cat <<DONE

=====================================================================
 Listo. Falta el certificado HTTPS (cuando el dominio ya apunte aquí):
   certbot --nginx -d ${DOMAIN} -d www.${DOMAIN} --redirect -m admin@${DOMAIN} --agree-tos -n

 Base de datos:  ${DB_NAME} / usuario ${DB_USER} (contraseña en ${CRED})
 Proyecto:       ${APP_DIR}
 Actualizar:     sudo -H -u deploy bash ${APP_DIR}/deploy/deploy.sh
DONE
if [ -n "$ADMIN_PASS" ]; then
  echo " Usuario inicial: admin@${DOMAIN}  /  ${ADMIN_PASS}"
  echo " Anótalo ahora (no se vuelve a mostrar) y activa el doble factor en Mi perfil."
fi
echo "====================================================================="
