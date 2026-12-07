# Setup lokal

## Prasyarat
Git, Docker + Docker Compose. Di Windows pakai WSL2 dan kerjakan repo di dalam filesystem WSL (bukan /mnt/c) agar cepat.

## Langkah
1. `git clone` repo ini, lalu `cp .env.example .env` dan isi password (jangan commit).
2. `make network` (jaringan bersama dengan Xibo, sekali saja).
3. Fase 0 (sekali): `make scaffold` untuk membuat skeleton Laravel, lalu agent melanjutkan sesuai `prompts/phase-00.md`.
4. `make up`, buka http://localhost:8080 (login Filament).
5. Opsional: `docker compose --profile dev up -d pgadmin` (http://localhost:5050), `--profile realtime` untuk Reverb.

## Catatan memori
Ukur dengan `docker stats` setelah semua layanan (aplikasi + Xibo) jalan, lalu catat di sini: (isi nanti)
