# Fase 0: Scaffold dan lingkungan

Baca dulu: `AGENTS.md` dan `PRD.md` (PRD 6.1, 6.3, 6.4, 3.3, 6.12 (fase 0)).

## Tugas
- Jalankan `make scaffold` (atau jalankan perintah di `scripts/scaffold.sh`) untuk membuat skeleton Laravel di root repo tanpa menimpa file kit. Pastikan versinya Laravel 13.
- Gabungkan `.env.example` bawaan Laravel dengan `.env.example` kit (semua variabel PRD 6.4 harus ada). Pastikan `.gitignore` Laravel mengabaikan `.env`, `vendor`, `node_modules`, `storage/app/media/*`.
- Pasang paket sesuai PRD 6.1/6.1.1 (Filament 5, Reverb, spatie permission, spatie activitylog v5, Pest, Pint, Boost sebagai dev). Baca dokumentasi versi terpasang; catat ketidakcocokan di `docs/DECISIONS.md`.
- Konfigurasi: timezone `Asia/Jakarta`, locale `id`, koneksi `pgsql`, queue/cache/session Redis, disk `media` privat (`storage/app/media`), panel Filament di path utama dengan login bawaan, tanpa registrasi dan tanpa reset kata sandi email.
- Pastikan `make up` berjalan dan http://localhost:8080 menampilkan halaman login Filament. Lengkapi `docs/SETUP.md` (termasuk catatan memori dari `docker stats`).

## Selesai bila
`docker compose up` menampilkan halaman login Filament. CI tidak gagal.

## Setelah selesai
Jalankan `make pint` dan `make test` (harus hijau). Perbarui `docs/` bila perlu. Commit kecil di branch fase, push, buka Pull Request ke `main`.
Lalu laporkan: apa yang selesai, AC yang lulus, asumsi yang kamu buat (juga tulis di `docs/DECISIONS.md`), dan pertanyaan terbuka.
Jangan mulai fase berikutnya sebelum saya setujui.
