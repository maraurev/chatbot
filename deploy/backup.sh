#!/usr/bin/env bash
# AndeanBot · copia diaria de todas las bases andeanbot* y de los archivos subidos. Guarda 14 días.
set -euo pipefail
DEST=/var/backups/andeanbot
STAMP=$(date +%F)
mkdir -p "$DEST"
for db in $(mysql -N -e "SHOW DATABASES LIKE 'andeanbot%'"); do
  mysqldump --single-transaction --quick --routines "$db" | gzip > "$DEST/${db}-${STAMP}.sql.gz"
done
tar -czf "$DEST/archivos-${STAMP}.tar.gz" -C /var/www/andeanbot/storage/app private 2>/dev/null || true
find "$DEST" -type f -mtime +14 -delete
echo "$(date '+%F %T') copia lista en $DEST"
