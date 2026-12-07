# Fase 5: Layar dan penjadwalan

Baca dulu: `AGENTS.md` dan `PRD.md` (PRD 6.5 (screens, schedules), BR-016, FR-008, FR-015, AC-06, AC-14).

## Tugas
- `Screen` (termasuk resolusi dan orientasi) dengan data contoh (mode fake) dan `ScreenResource` (admin kelola, operator lihat). Sinkron dari Xibo dikerjakan di Fase 7.
- `ScheduleResource` untuk operator: buat jadwal untuk konten approved/expired, pilih layar, rentang waktu. Terapkan **hanya BR-016**; jangan menambah aturan penjadwalan lain (lihat PRD 2.6). Catat pertanyaan yang muncul di `docs/DECISIONS.md`.

## Selesai bila
AC-06, AC-14 lulus.

## Setelah selesai
Jalankan `make pint` dan `make test` (harus hijau). Perbarui `docs/` bila perlu. Commit kecil di branch fase, push, buka Pull Request ke `main`.
Lalu laporkan: apa yang selesai, AC yang lulus, asumsi yang kamu buat (juga tulis di `docs/DECISIONS.md`), dan pertanyaan terbuka.
Jangan mulai fase berikutnya sebelum saya setujui.
