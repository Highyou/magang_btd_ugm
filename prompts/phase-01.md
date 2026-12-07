# Fase 1: Role, permission, akun awal

Baca dulu: `AGENTS.md` dan `PRD.md` (PRD 2.1, 6.9, 6.10, 3.3).

## Tugas
- Buat 4 role (`pengaju`, `approver`, `operator`, `admin`) dengan spatie permission dan permission dasar sesuai matriks 6.9.
- Seeder: satu akun per role (domain contoh, password hanya untuk lokal).
- `canAccessPanel` hanya untuk `is_active`. Layout dasar dan dashboard ringkas per role.
- Test: AC-01 (akses sesuai role, akses terlarang ditolak).

## Selesai bila
AC-01 lulus.

## Setelah selesai
Jalankan `make pint` dan `make test` (harus hijau). Perbarui `docs/` bila perlu. Commit kecil di branch fase, push, buka Pull Request ke `main`.
Lalu laporkan: apa yang selesai, AC yang lulus, asumsi yang kamu buat (juga tulis di `docs/DECISIONS.md`), dan pertanyaan terbuka.
Jangan mulai fase berikutnya sebelum saya setujui.
