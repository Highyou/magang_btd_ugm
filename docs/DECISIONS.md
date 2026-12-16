# Catatan keputusan

Format: tanggal, keputusan, alasan, siapa. Tulis di sini setiap kali memilih opsi sederhana karena PRD belum jelas.

## Pertanyaan tertunda (butuh keputusan tim)
- Asumsi Fase 4 — Uji Livewire untuk AC-21 menjalankan dua aksi Mulai review berurutan pada record yang sama, lalu memastikan approver kedua tidak dapat memutuskan atau melepas review. Row lock dan transaksi tetap menjadi penjaga atomisitas di PostgreSQL; uji ini tidak menjalankan dua koneksi database paralel secara bersamaan. — Hermes
- Asumsi 2026-12-14 — Role workflow mengikuti role sistem `pengaju`, `approver`, `operator`, dan `admin`; pemilik permintaan berarti `content_requests.user_id`. — Hermes
- Keputusan 2026-12-14 — `scheduled -> published` menerima operator sesuai kolom “Oleh” PRD 2.4, maupun `SystemActor` untuk job. Aksi “Terbitkan” Fase 6 harus memanggil `ContentWorkflowService::publish($request, $operator)` setelah publikasi berhasil; job memakai `SystemActor::instance()`. Parameter `null` tidak valid dan bukan representasi aktor sistem, untuk mencegah request tanpa sesi melewati otorisasi. — Hermes
- Pertanyaan terbuka 2026-12-14 — Semantik jadwal lanjutan masih menunggu keputusan tim seperti tercatat di bawah. Sampai diputuskan, jangan menambah validasi jadwal selain BR-016. — Hermes
- Batas fase 2026-12-14 — Workflow menyediakan `revision_requested -> cancelled` untuk dipanggil job dengan ambang `REVISION_AUTOCLOSE_DAYS` (default 7), tetapi job/scheduler sengaja tidak dibuat karena permintaan membatasi perubahan ke service/test tanpa job. Hingga job dibuat di fase yang sesuai, transisi otomatis belum dijalankan periodik. — Hermes
- Keputusan Fase 3 — Ekstensi media yang diizinkan dan batas ukuran dibaca dari `MEDIA_ALLOWED_IMAGE`, `MEDIA_ALLOWED_VIDEO`, `MEDIA_MAX_IMAGE_MB`, dan `MEDIA_MAX_VIDEO_MB`; magic bytes dibaca dari file temporary guna menolak file berisi teks meskipun ekstensi menyamar. Media lama di-soft delete setelah media pengganti valid tersimpan; berkas lama dipertahankan. — Hermes
- Asumsi Fase 3 — Untuk uji otomatis, media privat di-stream dan range diselesaikan melalui penyimpanan sementara; respons partial wajib HTTP 206 beserta `Content-Range`. Penyimpanan produksi tetap disk `media`; tidak ada tautan publik. — Hermes
- Perbaikan Fase 3 — Batas file temporary Livewire memakai nilai konfigurasi video maksimum dalam KB, dengan jangka upload 30 menit; validasi khusus `MediaAssetService` tetap membatasi gambar/video sesuai MEDIA_* dan verifikasi isi berkas. Batas PHP/nginx ditetapkan 200M/210M dan timeout 300 detik; saat nilai lingkungan berubah, operator wajib menyelaraskan batas ini. Pesan validasi Laravel dan string validasi FileUpload disediakan dalam bahasa Indonesia. — Hermes
- Perbaikan uji browser Fase 3 — FilePond menafsirkan maxSize dalam desimal (1 KB = 1000 byte), sementara batas aplikasi ditetapkan dalam MiB (1 MiB = 1.048.576 byte). `maxSize` Filament dibulatkan ke atas memakai ceil(MiB × 1.048.576 / 1000), agar ambang browser tidak lebih rendah; MediaAssetService tetap menjadi batas tegas sebenarnya dan menolak file yang melewati limit berdasarkan byte. — Hermes

## Keputusan
- 2026-12-13 — Pembuatan akun admin awal dilakukan melalui langkah terpisah, bukan seeder akun contoh; prosedurnya dikerjakan di Fase 8. — Hermes
- 2026-12-12 — Test suite memakai PostgreSQL database terpisah `cms_ugm_tv_test`; `make test` memastikan DB ada dan `Tests\\TestCase::setUp()` menolak nama DB tanpa suffix `_test`. Volume PostgreSQL lama tidak menjalankan init script lagi, sehingga target `test-db` menjadi fallback idempoten. — Hermes
- Aturan penjadwalan lanjutan: tumpang tindih jadwal pada layar yang sama; hubungan jadwal operator dengan rentang tayang yang diminta; perilaku `scheduled` yang melewati waktu selesai tanpa pernah terbit; kapan publikasi otomatis berjalan. (PRD 2.6)
- 2026-12-07 — Scaffold Laravel 13.45.0, Filament 5.12.5, Reverb 1.14.0, permission 7.4.2, activitylog 5.1.6, Pest 4.7.8, Pint 1.32.3, dan Boost 2.11.1. Versi cocok dengan stack PRD; syarat activitylog v5 (Laravel 13.32+, PHP 8.4+) terpenuhi. Sumber verifikasi: dokumentasi resmi versi 5 Filament, dokumentasi Spatie, dan manifest/lock terpasang. — Hermes
- 2026-12-07 — `.env.example` mempertahankan kunci kit/PRD dan kunci Laravel runtime (APP_KEY, LOG_CHANNEL, LOG_LEVEL, BCRYPT_ROUNDS, maintenance). Credential contoh hanya placeholder lokal dan harus diganti sebelum deploy. — Hermes
- 2026-12-07 — Pengukuran docker stats untuk stack CMS+Xibo belum dilakukan: Xibo belum dijalankan/tersedia dalam sesi scaffold. Ukur setelah kedua stack tersedia; jangan menganggap angka CMS saja mewakili total kebutuhan laptop. — Hermes
- 2026-12-07 — Installer Filament 5 dipakai dengan path panel kosong (`/`) sesuai kebutuhan fase 0; registrasi dan reset kata sandi tidak diaktifkan. — Hermes
- 2026-12-07 — UID/GID WSL 1000/1000 dipetakan ke akun `www-data` pada image dev lewat build args. PHP-FPM master tetap root, worker/service CLI memakai `www-data`; Makefile menjalankan Artisan/test/Pint dengan user yang sama. Ini menghindari file cache/log beda-owner pada bind mount tanpa permission world-writable. `TMPDIR` dan `sys_temp_dir` workaround sementara dihapus. — Hermes
- 2026-12-07 — Seluruh file repo selain `.git` diselaraskan ownership-nya ke UID/GID WSL untuk pemulihan sekali; langkah ini bukan bagian setup normal. — Hermes
- 2026-12-07 — `APP_KEY` dev lokal dibuat ulang dari container baru setelah dikosongkan, tanpa mencetak nilainya; setelah perubahan `.env`, container direcreate agar `env_file` dimuat ulang. — Hermes

Pertanyaan terbuka:
- Konfirmasi environment Xibo lokal/perangkat uji dan ukur memori stack CMS+Xibo saat fase integrasi.

- Asumsi Fase 5 Sesi 2 — Form jadwal hanya menawarkan konten `approved`/`expired` dan layar aktif; penolakan transisi di luar status tersebut tetap ditegakkan `ContentWorkflowService`. Validasi waktu tambahan tidak dibuat selain BR-016; kebijakan bentrok/kuota tetap ditunda. Pembatalan dan perubahan jadwal dikecualikan dari UI ini hingga Fase 6. — Hermes
- Keputusan Fase 5 Sesi 2 — Operator membuat jadwal; admin hanya dapat melihat jadwal. Pengaju/approver tidak memiliki akses. Update dan delete langsung dinonaktifkan karena pembatalan jadwal harus melalui workflow Fase 6. — Hermes.

## Fase 6: Publisher, job simulasi, dan aksi jadwal

- Keputusan Fase 6 — `PublishScheduleJob` dan `UnpublishScheduleJob` memakai 3 percobaan (`tries = 3`) dengan backoff bertahap, menyimpan `xibo_media_id`, `xibo_layout_id`, dan `xibo_event_id` segera setelah masing-masing langkah berhasil agar percobaan ulang bersifat idempoten dan tidak mengulang langkah yang sudah selesai.
- Keputusan Fase 6 — Pembatalan jadwal oleh operator memanggil `ContentWorkflowService::cancelSchedule()` terlebih dahulu (mengembalikan status konten ke `approved`) lalu menjalankan `UnpublishScheduleJob` untuk menonaktifkan event pada signage driver secara idempoten.
- Asumsi Fase 6 — `ExpireContentJob` dijalankan tiap menit via scheduler Laravel untuk menandai konten `published` yang sudah melewati `end_at` menjadi `expired` lewat `SystemActor`.
- Pertanyaan terbuka — Saat konten kedaluwarsa, apakah sistem juga harus memanggil unpublish ke penayang? Belum diputuskan; saat ini hanya status lokal yang berubah dan unpublish tidak ditambahkan.

## Fase 8: Manajemen Pengguna, Activity Log UI, dan Status Layar
- **Perlindungan akun admin aktif sendiri**: `UserPolicy` menolak `update`, `delete`, dan `resetPassword` terhadap diri sendiri (`$user->id !== $model->id`) agar admin tidak menonaktifkan atau menghapus akunnya sendiri secara tidak sengaja.
- **Model peran tunggal pada UI admin**: Setiap pengguna ditetapkan satu peran utama (`pengaju`, `approver`, `operator`, atau `admin`) melalui `syncRoles([$role])`, dan setiap perubahan peran, status aktif, serta reset kata sandi dicatat ke `activity_log` kategori `user-management`.
- **Activity Log baca saja**: `ActivityPolicy` hanya mengizinkan `viewAny` dan `view` bagi pemegang permission `activity-log.view` (`admin`), serta menolak `create`, `update`, dan `delete` untuk seluruh peran.
- **Status koneksi layar**: `ScreenResource` membaca status display dari `SignagePublisher::listDisplays()` (pada driver `fake`, memetakan status `is_active` layar lokal menjadi `Online`/`Offline`). Jika `listDisplays()` melempar pengecualian, halaman tetap dimuat dengan status `Tidak diketahui` dan menampilkan notifikasi galat tanpa crash.

## Fase 9: pencarian dan filter (AC-23)

- Keputusan — Pengaju: pencarian judul, filter status, dan filter rentang tanggal (`created_at`). Filter pengaju tidak disediakan di sana karena `getEloquentQuery()` sudah membatasi ke `user_id` milik pengguna. `ReviewQueue` (approver/admin): pencarian judul, filter status (hanya submitted dan under_review), tanggal, dan pengaju.
- Keputusan — `ContentStatus` mengimplementasikan `HasLabel` sebagai sumber tunggal label status berbahasa Indonesia (kolom, filter, dan notifikasi nanti). Label `published` ditulis "Dipublikasikan" karena PRD menyatakan published berarti publikasi dijalankan, bukan bukti tayang.

## Fase 9: penutupan revisi basi (AC-18)

- Keputusan — `CloseStaleRevisionJob` berjalan harian pukul 00:00 (Asia/Jakarta) dengan `withoutOverlapping`. Seleksi memakai `revision_requested_at` dan ambang `REVISION_AUTOCLOSE_DAYS` yang sama dengan penjaga di `ContentWorkflowService::closeStaleRevision`. Iterasi memakai `eachById` agar tidak ada record terlewat saat status berubah selama iterasi. Kegagalan per record dicatat ke log dan tidak menghentikan record lain.

## Fase 9: notifikasi perubahan status (AC-17)

- Keputusan — Pemicu notifikasi memakai observer pada `ContentRequest` dan `Schedule` yang memancarkan event broadcast berantrean (`afterCommit`) ke channel privat sesuai otorisasi pemilik dan peran.
- Keputusan — Notifikasi antarmuka memakai database notifications Filament dengan fallback polling 30 detik (`databaseNotificationsPolling('30s')`) sesuai batas waktu PRD 3.5; implementasi Tahap B (Laravel Echo / WebSocket di browser) ditunda.
- Keputusan — Pemilik permintaan yang juga memegang role `approver` dikecualikan dari notifikasi `submitted` miliknya sendiri (BR-014), dan setiap notifikasi dibatasi hanya menampilkan judul, label status, serta satu aksi "Lihat".

## Fase 9: perubahan setelah approved (AC-12 / BR-011)

- Keputusan — Pemilik permintaan ber-role `pengaju` dapat mengajukan perubahan media dan/atau waktu tayang pada status `approved`, `scheduled`, atau `published` melalui `ContentWorkflowService::requestChangeAfterApproval()` dan aksi "Ajukan perubahan" di `ViewContentRequest`. Pengajuan tanpa perubahan nyata ditolak dan perubahan waktu tetap patuh BR-016.
- Keputusan — Perubahan menarik jadwal aktif ke `sync_status = cancelled` dan men-dispatch `UnpublishScheduleJob` secara `afterCommit` bila status asal `published`, lalu mengembalikan status konten ke `under_review` dengan `reviewed_by = null`.
- Keputusan — `startReview()` dan `ReviewQueue` mengizinkan approver mengklaim record `under_review` khusus ketika `reviewed_by === null` agar permintaan hasil BR-011 tidak deadlock, sambil tetap menolak klaim ganda jika `reviewed_by` sudah terisi (AC-21).