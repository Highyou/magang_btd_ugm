#!/usr/bin/env bash
# Membuat skeleton Laravel terbaru ke root repo TANPA menimpa file yang sudah ada (kit ini).
# Setelah selesai: periksa versi (harus Laravel 13), gabungkan .env.example, lanjut Fase 0.
set -euo pipefail
cd "$(dirname "$0")/.."
[ -f .env ] || cp .env.example .env
docker network inspect signage-net >/dev/null 2>&1 || docker network create signage-net
docker compose build app
docker compose run --rm --no-deps -u www-data -e HOME=/tmp -w /tmp app sh -c '
  composer create-project laravel/laravel scaffold --prefer-dist --no-interaction &&
  cp -rn scaffold/. /var/www/html/ &&
  rm -rf scaffold'
echo "Skeleton selesai. Versi:"; docker compose run --rm --no-deps -u www-data -e HOME=/tmp app php artisan --version
echo "Catatan: file Laravel yang sudah ada di repo (mis. .env.example, README.md) TIDAK ditimpa. Gabungkan manual/oleh agent."
