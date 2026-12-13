# Deploy lewat Docker (staging satu server)

Draft untuk staging/demo. Produksi resmi UGM (server, domain, SSO, object storage, Xibo produksi) diurus IT UGM saat handover.
`docker-compose.prod.yml` BELUM diuji pada server nyata: uji dulu di staging.

## Alur gambaran
push ke `main` -> GitHub Actions membangun image `prod` (php-fpm) dan `web` (nginx) -> image masuk ke GHCR -> server menarik image dan menjalankan Compose.
Dua mode: **A** build di server (sederhana) atau **B** tarik image dari GHCR (disarankan; sama persis dengan yang akan diserahkan ke IT UGM).

## Prasyarat server
Linux dengan Docker + Compose, port 80/443 terbuka, (opsional) domain yang mengarah ke server. Sisakan RAM untuk stack Xibo bila di server yang sama.

## Langkah pertama kali
1. `git clone <repo> && cd <repo>` (atau cukup salin `docker-compose.prod.yml`, `docker/Caddyfile`, `scripts/`, `.env` bila memakai mode B).
2. `cp .env.example .env`, lalu set: `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` (hasil `php artisan key:generate --show`), `APP_URL`, `APP_DOMAIN`, password DB/Redis yang kuat, `LOG_CHANNEL=stderr`, `SIGNAGE_DRIVER` (`fake` atau `xibo`).
3. `docker network create signage-net`
4. **Mode A:** `docker compose -f docker-compose.prod.yml up -d --build`
   **Mode B:** isi `.env`:
   ```
   APP_IMAGE=ghcr.io/<owner-huruf-kecil>/cms-test-app:latest
   WEB_IMAGE=ghcr.io/<owner-huruf-kecil>/cms-test-web:latest
   ```
   Bila package GHCR privat: `docker login ghcr.io -u <username>` dengan Personal Access Token (scope `read:packages`). Lalu
   `docker compose -f docker-compose.prod.yml pull && docker compose -f docker-compose.prod.yml up -d`
5. `docker compose -f docker-compose.prod.yml exec app php artisan migrate --force`
6. Seed role dan permission produksi: `docker compose -f docker-compose.prod.yml exec app php artisan db:seed --class=RolesAndPermissionsSeeder --force`.
7. Buat akun admin awal melalui langkah terpisah (bukan seeder akun contoh). Prosedur pembuatan admin disiapkan di Fase 8; jangan memakai password seeder lokal.

## Deploy berikutnya
- Mode A: `scripts/deploy.sh main`
- Mode B: tunggu GitHub Actions selesai, lalu `REGISTRY_MODE=1 scripts/deploy.sh main`
Skrip menjalankan pull/build, `up -d`, `migrate --force`, `optimize`, dan `queue:restart`. Untuk rollback mode B, set `APP_IMAGE`/`WEB_IMAGE` ke tag `sha-xxxxxxx` sebelumnya lalu jalankan ulang.

## Backup dan pemulihan
`scripts/backup.sh` (pg_dump ke `backups/`). Simpan file backup di luar server. Backup MySQL Xibo mengikuti mekanisme Xibo.

## Cek setelah deploy
- Login berhasil; `/media/...` tidak bisa dibuka tanpa login.
- Queue worker dan scheduler berjalan: `docker compose -f docker-compose.prod.yml ps`.
- Unggah video mendekati batas ukuran (200 MB) berhasil.
- Zona waktu server dan aplikasi `Asia/Jakarta`.
- Reverb (opsional): `--profile realtime`; Caddy sudah meneruskan `/app/*` ke Reverb.

## Xibo
Xibo dijalankan sebagai stack terpisah (file rilis resmi `xibo-docker`) di jaringan `signage-net`. Isi `XIBO_BASE_URL` dengan alamat yang bisa dijangkau container `app` dan `queue`.
