#!/usr/bin/env bash
# Backup database aplikasi (PostgreSQL). Backup MySQL Xibo mengikuti mekanisme Xibo.
# Pakai di server: scripts/backup.sh   -> backups/cms_ugm_tv_YYYYmmdd_HHMMSS.sql.gz
set -euo pipefail
cd "$(dirname "$0")/.."
mkdir -p backups
set -a; . ./.env; set +a
FILE="backups/${DB_DATABASE}_$(date +%Y%m%d_%H%M%S).sql.gz"
docker compose -f docker-compose.prod.yml exec -T db pg_dump -U "$DB_USERNAME" "$DB_DATABASE" | gzip > "$FILE"
echo "Backup: $FILE"
