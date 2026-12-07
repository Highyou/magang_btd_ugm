# Fase 6: Publisher, job, dan simulasi

Baca dulu: `AGENTS.md` dan `PRD.md` (PRD 6.7, 2.4, NFR-03, NFR-04, AC-09, AC-13, AC-16, AC-19).

## Tugas
- Interface `SignagePublisher`, `FakePublisher`, binding berdasarkan `SIGNAGE_DRIVER`.
- `PublishScheduleJob` dan `UnpublishScheduleJob` (3 percobaan, backoff, idempoten, simpan ID per langkah, `sync_status`, `last_error`), aksi Terbitkan, Coba ulang, Batalkan jadwal.
- `ExpireContentJob` (scheduler). Pembatalan jadwal mengembalikan status ke approved.
- Setelah fase ini aplikasi harus bisa didemonstrasikan penuh dengan mode simulasi.

## Selesai bila
AC-09, AC-13, AC-16, AC-19 lulus; demo alur lengkap mode fake berjalan.

## Setelah selesai
Jalankan `make pint` dan `make test` (harus hijau). Perbarui `docs/` bila perlu. Commit kecil di branch fase, push, buka Pull Request ke `main`.
Lalu laporkan: apa yang selesai, AC yang lulus, asumsi yang kamu buat (juga tulis di `docs/DECISIONS.md`), dan pertanyaan terbuka.
Jangan mulai fase berikutnya sebelum saya setujui.
