# Fase 3: Permintaan konten dan media

Baca dulu: `AGENTS.md` dan `PRD.md` (PRD 3.4, 4.1 (FR-003, FR-004, FR-011), AC-02, AC-03, AC-10, AC-22).

## Tugas
- `ContentRequestResource` untuk pengaju: buat, simpan draft, ubah (hanya draft/revision_requested), kirim, batalkan, ganti media (soft delete media lama, file fisik tidak dihapus).
- Unggah media: validasi tipe dari isi file (finfo) dan ekstensi, ukuran dari konfigurasi `MEDIA_*`, nama file UUID, checksum SHA-256. Pastikan batas PHP/nginx sesuai.
- `MediaController` `GET /media/{asset}` dengan `MediaAssetPolicy` dan dukungan HTTP Range (pratinjau video).
- Pengaju hanya melihat permintaannya sendiri.

## Selesai bila
AC-02, AC-03, AC-10, AC-22 lulus.

## Setelah selesai
Jalankan `make pint` dan `make test` (harus hijau). Perbarui `docs/` bila perlu. Commit kecil di branch fase, push, buka Pull Request ke `main`.
Lalu laporkan: apa yang selesai, AC yang lulus, asumsi yang kamu buat (juga tulis di `docs/DECISIONS.md`), dan pertanyaan terbuka.
Jangan mulai fase berikutnya sebelum saya setujui.
