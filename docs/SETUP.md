# Setup lokal

## Prasyarat
Git, Docker + Docker Compose. Di Windows gunakan WSL2 dan kerjakan repo di filesystem WSL (bukan `/mnt/c`) agar bind mount lebih cepat. PHP dan Composer berjalan di container PHP 8.4.

## Instalasi pertama
1. Clone repo, salin `.env.example` menjadi `.env`, lalu ganti placeholder password untuk database, Redis, dan pgAdmin. Jangan commit `.env`. Setelah mengubah `.env`, jalankan `docker compose up -d --force-recreate` agar container memuat ulang nilai `env_file`.
2. Buat jaringan integrasi sekali: `make network`.
3. Scaffold hanya untuk checkout kit sebelum Laravel dibuat: `make scaffold`. Fase 0 telah menghasilkan Laravel 13; jangan menjalankannya ulang pada checkout yang berisi aplikasi.
4. Jalankan `make up`. Buka http://localhost:8080 untuk halaman login Filament di path utama (`/`).
5. Akun hanya dibuat admin (fase manajemen akun belum tersedia). Tidak ada registrasi mandiri atau reset password email; `MAIL_MAILER=log`.
6. Opsional: `docker compose --profile dev up -d pgadmin` (http://localhost:5050); `docker compose --profile realtime up -d reverb`. Layanan inti tidak memerlukan kedua profile tersebut.

## Konfigurasi
`.env.example` memuat seluruh variabel PRD 6.4 dan kunci runtime Laravel. Set `WWWUSER` dan `WWWGROUP` ke hasil `id -u` dan `id -g` di WSL (default 1000/1000), lalu jalankan `docker compose build app` agar akun `www-data` pada target dev memakai UID/GID yang sama. Container `app` mempertahankan master PHP-FPM sebagai root; worker PHP-FPM dan service `queue`, `scheduler`, `reverb` berjalan sebagai `www-data`. Perintah Makefile memakai `www-data`, sehingga file pada bind mount tidak berpindah ownership ke root. Nilai lain: `APP_TIMEZONE=Asia/Jakarta`, `APP_LOCALE=id`, PostgreSQL (`DB_*`), Redis untuk queue/cache/session, dan `FILESYSTEM_DISK=media`. Disk `media` memakai penyimpanan lokal privat di `storage/app/media`; jangan membuat symlink publik. Mode signage default `SIGNAGE_DRIVER=fake`.

Batas upload Livewire mengikuti `MEDIA_MAX_VIDEO_MB` (default 200 MB) dan waktu upload sementara 30 menit. `upload_max_filesize=200M`, `post_max_size=210M`, `client_max_body_size=210M`, dan timeout body 300 detik pada PHP/nginx harus dinaikkan bersama bila batas video diubah; pastikan post size tetap lebih besar dari batas upload karena ada overhead multipart. Livewire menerima batas video terbesar, sedangkan `MediaAssetService` tetap menerapkan batas terpisah gambar/video dan memeriksa signature isi file. Validasi dan pesan komponen upload tersedia dalam bahasa Indonesia. Jangan menyimpan kredensial Xibo atau secret lain di repository.

## Catatan memori
Pengukuran `docker stats --no-stream` dari host, 7 Desember 2026 (CMS berjalan; **belum termasuk stack Xibo**):

```text
NAME                     MEM USAGE / LIMIT    CPU %
cms-ugm-tv-web-1         11.44MiB / 3.68GiB   0.00%
cms-ugm-tv-app-1         77.34MiB / 3.68GiB   0.00%
cms-ugm-tv-scheduler-1   57.68MiB / 3.68GiB   0.17%
cms-ugm-tv-queue-1       58.31MiB / 3.68GiB   0.15%
cms-ugm-tv-redis-1       15.28MiB / 3.68GiB   5.13%
cms-ugm-tv-db-1          28.08MiB / 3.68GiB   3.31%
cms-ugm-tv-reverb-1      28.47MiB / 3.68GiB   0.00%
```

Ukur ulang setelah stack Xibo berjalan dan catat agar total kebutuhan laptop mencerminkan kedua stack.
