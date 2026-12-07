# Fase 4: Review dan keputusan

Baca dulu: `AGENTS.md` dan `PRD.md` (PRD 2.4, BR-003, BR-004, BR-014, BR-019, AC-04, AC-05, AC-15, AC-21).

## Tugas
- Halaman `ReviewQueue` untuk approver: Mulai review (atomik, row lock, mencatat reviewer), Lepas review, Setujui, Tolak (alasan wajib), Minta revisi (catatan wajib), pratinjau media.
- Tulis keputusan ke tabel `approvals` (round bertambah tiap pengiriman ulang). Pengaju melihat semua putaran dan dapat mengirim ulang setelah revisi.
- Tolak keputusan atas permintaan milik sendiri (BR-014).

## Selesai bila
AC-04, AC-05, AC-15, AC-21 lulus.

## Setelah selesai
Jalankan `make pint` dan `make test` (harus hijau). Perbarui `docs/` bila perlu. Commit kecil di branch fase, push, buka Pull Request ke `main`.
Lalu laporkan: apa yang selesai, AC yang lulus, asumsi yang kamu buat (juga tulis di `docs/DECISIONS.md`), dan pertanyaan terbuka.
Jangan mulai fase berikutnya sebelum saya setujui.
