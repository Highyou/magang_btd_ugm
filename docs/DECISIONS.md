# Catatan keputusan

Format: tanggal, keputusan, alasan, siapa. Tulis di sini setiap kali memilih opsi sederhana karena PRD belum jelas.

## Pertanyaan tertunda (butuh keputusan tim)

## Keputusan
- 2026-12-13 — Pembuatan akun admin awal dilakukan melalui langkah terpisah, bukan seeder akun contoh; prosedurnya dikerjakan di Fase 8. — Hermes
- 2026-12-12 — Test suite memakai PostgreSQL database terpisah `cms_ugm_tv_test`; `make test` memastikan DB ada dan `Tests\\TestCase::setUp()` menolak nama DB tanpa suffix `_test`. Volume PostgreSQL lama tidak menjalankan init script lagi, sehingga target `test-db` menjadi fallback idempoten. — Hermes
- Aturan penjadwalan lanjutan: tumpang tindih jadwal pada layar yang sama; hubungan jadwal operator dengan rentang tayang yang diminta; perilaku `scheduled` yang melewati waktu selesai tanpa pernah terbit; kapan publikasi otomatis berjalan. (PRD 2.6)

## Keputusan
- 2026-12-07 — Scaffold Laravel 13.45.0, Filament 5.12.5, Reverb 1.14.0, permission 7.4.2, activitylog 5.1.6, Pest 4.7.8, Pint 1.32.3, dan Boost 2.11.1. Versi cocok dengan stack PRD; syarat activitylog v5 (Laravel 13.32+, PHP 8.4+) terpenuhi. Sumber verifikasi: dokumentasi resmi versi 5 Filament, dokumentasi Spatie, dan manifest/lock terpasang. — Hermes
- 2026-12-07 — `.env.example` mempertahankan kunci kit/PRD dan kunci Laravel runtime (APP_KEY, LOG_CHANNEL, LOG_LEVEL, BCRYPT_ROUNDS, maintenance). Credential contoh hanya placeholder lokal dan harus diganti sebelum deploy. — Hermes
- 2026-12-07 — Pengukuran docker stats untuk stack CMS+Xibo belum dilakukan: Xibo belum dijalankan/tersedia dalam sesi scaffold. Ukur setelah kedua stack tersedia; jangan menganggap angka CMS saja mewakili total kebutuhan laptop. — Hermes
- 2026-12-07 — Installer Filament 5 dipakai dengan path panel kosong (`/`) sesuai kebutuhan fase 0; registrasi dan reset kata sandi tidak diaktifkan. — Hermes
- 2026-12-07 — UID/GID WSL 1000/1000 dipetakan ke akun `www-data` pada image dev lewat build args. PHP-FPM master tetap root, worker/service CLI memakai `www-data`; Makefile menjalankan Artisan/test/Pint dengan user yang sama. Ini menghindari file cache/log beda-owner pada bind mount tanpa permission world-writable. `TMPDIR` dan `sys_temp_dir` workaround sementara dihapus. — Hermes
- 2026-12-07 — Seluruh file repo selain `.git` diselaraskan ownership-nya ke UID/GID WSL untuk pemulihan sekali; langkah ini bukan bagian setup normal. — Hermes

- 2026-12-07 — `APP_KEY` dev lokal dibuat ulang dari container baru setelah dikosongkan, tanpa mencetak nilainya; setelah perubahan `.env`, container direcreate agar `env_file` dimuat ulang. — Hermes

Pertanyaan terbuka:
- Konfirmasi environment Xibo lokal/perangkat uji dan ukur memori stack CMS+Xibo saat fase integrasi.
