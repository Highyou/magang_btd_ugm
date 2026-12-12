# AGENTS.md - panduan untuk AI agent (Hermes)

Proyek: **CMS UGM TV** (digital signage UGM). Spesifikasi lengkap: **`PRD.md`** (sumber kebenaran).
Baca `PRD.md` sampai habis sebelum menulis kode, lalu kerjakan **satu fase per sesi** sesuai `PRD.md` bagian 6.12.
Prompt tiap fase ada di `prompts/`. Kalau konteksmu terbatas, baca ulang bagian PRD yang disebut di prompt fase.

## Aturan utama
1. Stack final (PRD 6.1): PHP 8.4, Laravel 13, Filament 5, PostgreSQL 16, Redis, Reverb, Pest, Pint, Docker Compose. Jangan ganti atau menambah paket di luar PRD 6.1 dan 6.1.1.
2. **Baca dokumentasi versi yang terpasang** sebelum memakai suatu paket (Laravel Boost / `composer.lock`). Jangan menulis dari ingatan versi lama (terutama Filament 5, Livewire 4, spatie/laravel-activitylog v5).
3. Status konten hanya diubah lewat `ContentWorkflowService`. Aksi Filament hanya memanggil service.
4. Xibo hanya diakses lewat REST API melalui `SignagePublisher`. **Dilarang** menyentuh database MySQL Xibo. Jangan menebak endpoint: baca `<url_xibo>/swagger.json`.
5. File media hanya lewat `Storage::disk('media')`, tidak ada URL publik; pratinjau lewat `GET /media/{asset}` berotorisasi.
6. Aturan penjadwalan lanjutan **belum diputuskan**: terapkan BR-016 saja, jangan menambah validasi lain; catat pertanyaan di `docs/DECISIONS.md`.
7. Jangan menambah fitur di luar PRD 2.6. Bila ada hal yang tidak jelas: pilih opsi paling sederhana, tulis di `docs/DECISIONS.md`, lanjut.
8. Jangan menyimpan secret/kredensial di repo atau log. Jangan commit `.env`.

## Alur kerja per fase
1. Baca prompt fase di `prompts/phase-XX.md` dan bagian PRD yang dirujuk.
2. Buat branch `phase/XX-nama` dari `main`.
3. Kerjakan; tulis **feature test untuk setiap AC** fase itu (Pest). Adapter Xibo diuji dengan `Http::fake()`.
4. Jalankan `make pint` dan `make test`. Semua harus hijau sebelum menyatakan selesai.
5. Perbarui `docs/` bila perlu (SETUP, DECISIONS, xibo).
6. Commit kecil dengan pesan jelas (contoh: `feat(workflow): add under_review transition`). Push dan buka Pull Request ke `main`.
7. Laporkan: apa yang selesai, AC yang lulus, hal yang ditunda/diasumsikan, dan pertanyaan terbuka.

## Perintah
- `make up` / `make down` / `make logs` / `make sh`
- `make artisan ARGS="migrate"` / `make composer ARGS="require x/y"`
- `make test` / `make pint` / `make fresh` (reset DB lokal)

## Berhenti dan tanya manusia bila
- Paket yang dibutuhkan tidak mendukung Laravel 13 / Filament 5.
- PRD saling bertentangan atau butuh keputusan bisnis (bukan teknis).
- Akan menghapus data, mengubah migration yang sudah dipakai, atau menyentuh infrastruktur produksi.

## Pelajaran dari Fase 0
- Jalankan perintah lewat `make` (user `www-data`, UID sama dengan host). Jangan jalankan artisan/composer sebagai root, jangan `chmod 777`.
- Jangan membersihkan folder `storage/` dengan `rm -rf` atau `find -delete`; file `.gitignore` penjaga ikut terhapus. Pakai `php artisan view:clear`, `cache:clear`, dan `config:clear`.
- Jangan pernah meng-commit isi `storage/framework/views`, `storage/logs`, atau `storage/app/media` (hanya `.gitignore`/`.gitkeep`).
- Sebelum membuka PR: `make pint && make test`, lalu simulasi CI: `rm -rf /tmp/ci-sim && git clone . /tmp/ci-sim`
  dan pastikan folder runtime di `storage/` ada.
- Setelah mengubah `.env`, buat ulang container: `docker compose up -d --force-recreate`.
- Tes harus mandiri: jangan bergantung pada state server yang sedang berjalan atau cache view yang sudah ada.
- CI harus hijau sebelum merge. Jangan merge PR dengan check merah.