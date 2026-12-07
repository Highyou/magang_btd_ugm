# Project guidelines — CMS UGM TV

Sumber kebenaran spesifikasi adalah `PRD.md` versi 1.2 dan instruksi `AGENTS.md`.

## Stack dan perubahan
- Gunakan PHP 8.4, Laravel 13, Filament 5, PostgreSQL 16, Redis, Reverb, Pest, Pint, dan Docker Compose.
- Jangan menambah paket di luar daftar PRD 6.1/6.1.1 tanpa persetujuan tim.
- Sebelum memakai paket, verifikasi dokumentasi versi yang benar-benar terpasang dan lockfile.
- Kerjakan satu fase per sesi sesuai `PRD.md` 6.12; baca `prompts/phase-XX.md` dan bagian PRD rujukannya.
- Bila PRD tidak menjelaskan detail dan bukan keputusan bisnis, pilih opsi paling sederhana dan catat di `docs/DECISIONS.md`. Berhenti dan tanya manusia bila ada konflik PRD, keputusan bisnis, penghapusan data, atau perubahan infrastruktur produksi.

## Workflow dan status konten
- Semua transisi status konten hanya dilakukan oleh `ContentWorkflowService`; aksi Filament memanggil service, tidak mengubah kolom status secara langsung.
- Otorisasi harus ditegakkan di server lewat Policy, bukan hanya menyembunyikan menu/tombol.
- Setiap perubahan status dan tindakan penting harus tercatat pada activity log serta diuji.
- Review `submitted -> under_review` wajib atomik dan hanya reviewer yang memegang item dapat memutuskan.

## Xibo
- Xibo hanya diakses melalui REST API melalui `SignagePublisher`; jangan mengakses database MySQL Xibo.
- Verifikasi endpoint/field pada `<url_xibo>/swagger.json` instance yang digunakan; jangan menebak.
- Publikasi harus idempoten dan menyimpan setiap ID objek Xibo segera setelah objek dibuat. Objek yatim hanya dilaporkan oleh reconcile, tidak dihapus otomatis.
- Uji adapter HTTP dengan `Http::fake()`; mode fake harus dapat menjalankan alur demo.

## Media dan penjadwalan
- Semua file media memakai `Storage::disk('media')`, disk privat. Jangan memakai path/file PHP langsung atau URL publik.
- Akses pratinjau/unduh hanya lewat route terotorisasi `/media/{asset}`.
- Terapkan hanya aturan penjadwalan BR-016; jangan menambah aturan overlap atau kebijakan lain yang ditunda PRD. Catat pertanyaan di `docs/DECISIONS.md`.

## Rahasia, kualitas, dan serah terima
- Jangan membaca, mencetak, menyimpan, atau commit secret/token/kredensial; jangan commit `.env`.
- Tambahkan feature test untuk setiap acceptance criterion fase yang sedang dikerjakan.
- Sebelum menyatakan fase selesai, jalankan `make pint` dan `make test`, serta verifikasi perilaku nyata yang menjadi kriteria selesai.
- Perbarui `docs/SETUP.md`, `docs/DECISIONS.md`, atau `docs/xibo.md` sesuai perubahan.
- Jangan mulai fase berikutnya tanpa persetujuan pengguna.
