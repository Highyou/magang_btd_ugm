# Fase 2: Model data dan workflow

Baca dulu: `AGENTS.md` dan `PRD.md` (PRD 2.4, 2.5, 6.5, 6.6).

## Tugas
- Migration + model + enum (`ContentStatus`, `MediaType`, `SyncStatus`, `Decision`) sesuai PRD 6.5, termasuk tabel `approvals`, soft delete, dan indeks unik parsial (SQL mentah untuk PostgreSQL).
- `ContentWorkflowService` sebagai SATU-SATUNYA tempat transisi status: terapkan tabel transisi 2.4 dan BR terkait, pakai transaksi dan row lock, catat activity log (aktor, dari, ke, catatan).
- Test unit/feature untuk setiap transisi legal dan ilegal. AC-07.

## Selesai bila
Test transisi dan AC-07 lulus.

## Setelah selesai
Jalankan `make pint` dan `make test` (harus hijau). Perbarui `docs/` bila perlu. Commit kecil di branch fase, push, buka Pull Request ke `main`.
Lalu laporkan: apa yang selesai, AC yang lulus, asumsi yang kamu buat (juga tulis di `docs/DECISIONS.md`), dan pertanyaan terbuka.
Jangan mulai fase berikutnya sebelum saya setujui.
