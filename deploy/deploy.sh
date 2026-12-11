#!/usr/bin/env bash
# AndeanBot · publicar la última versión de main.
# Se ejecuta como el usuario dueño del sitio, desde cualquier carpeta:
#   bash ~/htdocs/andeanbot.tech/deploy/deploy.sh       (CloudPanel)
#   sudo -u deploy bash /var/www/andeanbot/deploy/deploy.sh   (Ubuntu limpio)
set -euo pipefail
cd "$(dirname "$0")/.."
BRANCH="${BRANCH:-main}"

php artisan down --retry=15 || true
trap 'php artisan up' EXIT

git fetch --quiet origin "$BRANCH"
git reset --hard "origin/$BRANCH"
composer install --no-dev --optimize-autoloader --no-interaction --quiet
php artisan app:migrate          # una empresa: migrate; multiempresa: base central y todas las empresas
php artisan optimize:clear >/dev/null
php artisan optimize
php artisan queue:restart          # los procesos de la cola terminan lo que hacen y toman el código nuevo

echo "Publicado: $(git log --oneline -1)"
