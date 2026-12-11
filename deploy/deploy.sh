#!/usr/bin/env bash
# AndeanBot · publicar la última versión de main.
# Uso (en el servidor):  sudo -u deploy bash /var/www/andeanbot/deploy/deploy.sh
set -euo pipefail
cd /var/www/andeanbot

php artisan down --retry=15 || true
trap 'php artisan up' EXIT

git fetch --quiet origin main
git reset --hard origin/main
composer install --no-dev --optimize-autoloader --no-interaction --quiet
php artisan migrate --force
php artisan optimize:clear >/dev/null
php artisan optimize

sudo /usr/bin/systemctl reload php8.3-fpm            # OPcache toma el código nuevo
sudo /usr/bin/supervisorctl restart 'andeanbot-queue:*'

echo "Publicado: $(git log --oneline -1)"
