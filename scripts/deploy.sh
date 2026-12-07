#!/usr/bin/env bash
# Jalankan DI SERVER. Prasyarat: Docker + Compose, repo di-clone, file .env produksi sudah diisi,
# jaringan signage-net sudah dibuat (docker network create signage-net).
# Pakai: scripts/deploy.sh [branch]   (default: main)
# Mode registry: REGISTRY_MODE=1 scripts/deploy.sh main  -> tarik image dari GHCR (APP_IMAGE/WEB_IMAGE di .env), tanpa build di server.
set -euo pipefail
cd "$(dirname "$0")/.."
BRANCH="${1:-main}"
C="docker compose -f docker-compose.prod.yml"

git fetch origin
git checkout "$BRANCH"
git pull --ff-only origin "$BRANCH"

if [ "${REGISTRY_MODE:-0}" = "1" ]; then
  $C pull
else
  $C build
fi
$C up -d --remove-orphans
$C exec -T app php artisan migrate --force
$C exec -T app php artisan optimize
$C exec -T app php artisan queue:restart
echo "Deploy selesai: $(git rev-parse --short HEAD)"
