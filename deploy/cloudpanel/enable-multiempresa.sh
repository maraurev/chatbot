#!/usr/bin/env bash
# =====================================================================
#  AndeanBot · pasar una instalación de una sola empresa a MULTIEMPRESA
#  Se ejecuta como el USUARIO DEL SITIO, una sola vez:
#    cd ~/htdocs/andeanbot.tech
#    bash deploy/cloudpanel/enable-multiempresa.sh tu@correo.com pdmaquinaria "PDMaquinaria"
#  - Crea la base central (andeanbot_central) con las empresas y la cola
#  - La base actual pasa a ser la primera empresa (con todos sus datos y usuarios)
#  - Crea tu usuario del panel de AndeanBot (https://andeanbot.tech/admin)
#  Antes, como root, hay que dar permiso al usuario de MySQL para crear bases (ver README).
# =====================================================================
set -euo pipefail
ADMIN_EMAIL="${1:?Falta tu correo para el panel de AndeanBot}"
SLUG="${2:?Falta el subdominio de la empresa actual, ej. pdmaquinaria}"
NAME="${3:?Falta el nombre de la empresa actual}"
cd "$(dirname "$0")/../.."

envval() { grep "^$1=" .env | cut -d= -f2- | sed 's/^"//; s/"$//'; }
setenv() { if grep -q "^$1=" .env; then sed -i "s|^$1=.*|$1=$2|" .env; else echo "$1=$2" >> .env; fi; }

if [ "$(envval TENANCY_ENABLED)" = "true" ]; then
  echo "La multiempresa ya está activa."; exit 0
fi
CURRENT_DB=$(envval DB_DATABASE)
DOMAIN=$(envval APP_URL | sed -E 's|https?://||; s|/.*||')
CENTRAL_DB="andeanbot_central"

echo "==> Creando la base central ${CENTRAL_DB}"
MYSQL_PWD="$(envval DB_PASSWORD)" mysql -h "$(envval DB_HOST)" -u "$(envval DB_USERNAME)" \
  -e "CREATE DATABASE IF NOT EXISTS \`${CENTRAL_DB}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci" \
  || { echo "Sin permiso para crear bases. Haz primero el paso de root del README."; exit 1; }

cp .env ".env.respaldo-$(date +%F-%H%M)"
setenv DB_DATABASE "$CENTRAL_DB"
setenv TENANCY_ENABLED true
setenv CENTRAL_DOMAIN "$DOMAIN"
setenv TENANT_DB_PREFIX andeanbot_
php artisan config:clear >/dev/null

echo "==> Tablas de la base central"
php artisan migrate --path=database/migrations/central --force

echo "==> ${NAME}: la base actual (${CURRENT_DB}) pasa a ser la empresa ${SLUG}.${DOMAIN}"
php artisan tenants:create "$SLUG" "$NAME" --adopt="$CURRENT_DB"

# Los archivos subidos pasan a la carpeta de esa empresa
if [ -d storage/app/private ] && [ ! -d "storage/app/private/tenants/${SLUG}" ]; then
  mkdir -p "storage/app/private/tenants/${SLUG}"
  find storage/app/private -mindepth 1 -maxdepth 1 ! -name tenants -exec mv {} "storage/app/private/tenants/${SLUG}/" \;
fi

echo "==> Tu usuario del panel de AndeanBot"
php artisan platform:admin "$ADMIN_EMAIL"

php artisan optimize
php artisan queue:restart
echo
echo "Listo. Panel de AndeanBot: https://${DOMAIN}/admin"
echo "Panel de ${NAME}:        https://${SLUG}.${DOMAIN}"
echo "Falta: el subdominio en Nginx y en el certificado (ver README)."
