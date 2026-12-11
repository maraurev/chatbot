#!/usr/bin/env bash
# =====================================================================
#  AndeanBot en CloudPanel · instalación del sitio
#  Se ejecuta como el USUARIO DEL SITIO (no root), dentro de la carpeta del sitio:
#    cd ~/htdocs/andeanbot.tech
#    bash deploy/cloudpanel/site-setup.sh andeanbot.tech NOMBRE_BD USUARIO_BD 'CLAVE_BD'
# =====================================================================
set -euo pipefail
DOMAIN="${1:?Falta el dominio}"; DB_NAME="${2:?Falta el nombre de la base}"; DB_USER="${3:?Falta el usuario de la base}"; DB_PASS="${4:?Falta la clave de la base}"
cd "$(dirname "$0")/../.."

[ "$(id -u)" -ne 0 ] || { echo "No lo ejecutes como root: usa el usuario del sitio."; exit 1; }
php -r 'exit(version_compare(PHP_VERSION, "8.3", ">=") ? 0 : 1);' || { echo "El sitio debe usar PHP 8.3 o superior."; exit 1; }

echo "==> Dependencias de PHP"
composer install --no-dev --optimize-autoloader --no-interaction

echo "==> Archivo .env"
if [ ! -f .env ]; then
  cp deploy/env.production .env
  sed -i "s|__DOMAIN__|${DOMAIN}|g; s|^DB_DATABASE=.*|DB_DATABASE=${DB_NAME}|; s|^DB_USERNAME=.*|DB_USERNAME=${DB_USER}|; s|^DB_PASSWORD=.*|DB_PASSWORD=\"${DB_PASS}\"|" .env
  # CloudPanel: cola y caché en la base de datos (no necesita Redis)
  sed -i 's/^QUEUE_CONNECTION=.*/QUEUE_CONNECTION=database/; s/^CACHE_STORE=.*/CACHE_STORE=database/' .env
  php artisan key:generate --force
fi
chmod -R ug+rwX storage bootstrap/cache

echo "==> Base de datos"
php artisan migrate --force
ADMIN_PASS=""
if [ "$(php artisan tinker --execute='echo \App\Models\User::count();' 2>/dev/null | tail -1)" = "0" ]; then
  ADMIN_PASS=$(openssl rand -base64 12 | tr -d '/+=')
  ADMIN_EMAIL="admin@${DOMAIN}" ADMIN_PASSWORD="$ADMIN_PASS" php artisan db:seed --force
fi
php artisan optimize

echo
echo "====================================================================="
echo " Sitio listo en https://${DOMAIN}"
if [ -n "$ADMIN_PASS" ]; then
  echo " Usuario inicial: admin@${DOMAIN}  /  ${ADMIN_PASS}"
  echo " Anótalo ahora (no se vuelve a mostrar) y activa el doble factor en Mi perfil."
fi
echo " Falta (como root): bash deploy/cloudpanel/root-setup.sh $(whoami) $(pwd)"
echo "====================================================================="
