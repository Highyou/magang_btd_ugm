# PRD: CMS UGM TV (Digital Signage)

**Versi:** 1.2, final untuk implementasi · **Tanggal:** 4 Desember 2026  
**Pemilik proses:** Biro Transformasi Digital (BTD) UGM · **Pengembang:** Tim magang AMIKOM  
**Dokumen ini ditujukan untuk AI agent (Hermes di VS Code) dan developer.** Baca seluruh dokumen sebelum menulis kode. Keputusan pada bagian 6.1 bersifat final. Item bertanda **[ASUMSI]** adalah nilai default yang boleh diubah lewat konfigurasi tanpa mengubah arsitektur.

Dokumen ini adalah spesifikasi implementasi yang berdiri sendiri. Setiap kebutuhan memiliki ID (FR, BR, AC, NFR) dan dapat dirujuk silang lewat matriks traceability di Lampiran C.

### Perubahan dari v1.1
- Daftar paket 6.1 dilengkapi dengan paket turunan yang diizinkan; ditambah aturan wajib membaca dokumentasi versi yang terpasang (6.1, Lampiran B).
- Urutan fase: integrasi Xibo (Must) kini mendahului Reverb (Should). Notifikasi real-time diturunkan menjadi Should di ruang lingkup (2.6, 6.12).
- Model data: tabel `approvals` (riwayat keputusan), media dapat diganti (soft delete), kolom resolusi layar, indeks unik parsial (6.5).
- Aturan baru BR-019 (review atomik dan dapat dilepas); FR-021, FR-022; AC-19 sampai AC-24; transisi `under_review -> submitted`.
- Aturan objek Xibo yatim dan kegagalan parsial (6.7); akses media berotorisasi (3.4, 6.8).
- Docker Compose memakai profile agar laptop tim tidak terbebani (6.3); reset kata sandi lewat email dinonaktifkan (3.3).
- Batas video default 200 MB. Atribusi sumber diberi label.
- Dokumen berdiri sendiri: rujukan ke dokumen lain dihapus dan diganti matriks traceability internal (Lampiran C). Ditambah AC-23 dan AC-24 agar FR-017 dan FR-018 punya kriteria penerimaan.
- **Aturan penjadwalan lanjutan sengaja ditunda** (lihat 2.6 dan Lampiran A).

---

## 1. Pendahuluan

### 1.1 Tujuan
Membangun aplikasi web yang mengelola permintaan konten digital signage UGM: pengajuan, pemeriksaan dan persetujuan, penjadwalan, lalu publikasi ke layar. Prioritas utama: aplikasi berjalan, stabil, dan alur intinya berfungsi dari ujung ke ujung (target MVP siap pakai).

### 1.2 Prinsip kerja
1. Fokus pada core system (alur konten, role, approval, jadwal, log). Bagian pinggir memakai komponen siap pakai (Filament, paket Spatie).
2. Penayangan ke layar dilakukan oleh Xibo. Aplikasi ini tidak membuat player sendiri.
3. Jangan mengarang fitur di luar dokumen ini. Bila ada hal yang tidak jelas, pilih opsi paling sederhana, tulis di `docs/DECISIONS.md`, lanjutkan.
4. Setiap perubahan status dan setiap panggilan ke Xibo harus tercatat dan dapat diuji.
5. Jangan menambah paket di luar daftar 6.1 (termasuk paket turunan 6.1.1) tanpa persetujuan tim.
6. Stack memakai versi baru. **Baca dokumentasi versi yang terpasang sebelum menulis kode**; jangan mengandalkan ingatan tentang versi lama (lihat 6.1.2).

### 1.3 Definisi singkat
| Istilah | Arti |
|---|---|
| Permintaan konten (content request) | Pengajuan satu konten untuk ditayangkan, berisi satu media dan informasi tayang |
| Pengaju | Pengguna yang membuat permintaan |
| Approver | Pengguna yang memeriksa dan memutuskan permintaan |
| Operator | Pengguna yang menjadwalkan dan menerbitkan konten yang sudah disetujui |
| Admin | Pengguna yang mengelola akun, role, dan data layar |
| Xibo | CMS digital signage open source yang dipakai sebagai mesin penayangan |
| Publikasi | Proses mengirim media dan jadwal ke Xibo lewat API |
| Publisher | Lapisan kode yang menjadi satu-satunya pintu ke Xibo (atau ke simulasi) |

---

## 2. Deskripsi Produk

### 2.1 Aktor dan role sistem
Empat aktor dipetakan ke empat role sistem. Pemetaan unit hanya konteks organisasi dan tidak memengaruhi kode. Yang dipakai kode hanya empat role.

| Aktor | Role sistem | Unit yang diusulkan (SOTK UGM) |
|---|---|---|
| Produsen konten | `pengaju` | Unit kerja pengirim; konten tingkat universitas oleh Sekretariat Universitas |
| Penerima dan pemutus | `approver` | Tim konten BTD; Sekretariat Universitas (humas dan media) untuk layar universitas; pimpinan unit untuk layar unit |
| Manager/Admin sistem | `admin` | Kepala BTD |
| Operator | `operator` | Tim teknis BTD; DTI untuk jaringan dan keamanan |

Role designer dan viewer tidak dibuat pada MVP. Pemetaan unit berstatus usulan (sumber: SOTK, Peraturan Rektor UGM No. 10 Tahun 2023) dan belum divalidasi pemilik proses.

### 2.2 Matriks RACI
R = Responsible, A = Accountable, C = Consulted, I = Informed.

| Aktivitas | Pengaju | Approver | Admin | Operator |
|---|---|---|---|---|
| Membuat dan mengirim permintaan | A/R | I | I | I |
| Memeriksa kelengkapan input | C | A/R | I | I |
| Menyetujui, menolak, atau meminta revisi | I | A/R | I | I |
| Menjadwalkan konten ke layar | I | C | A | R |
| Menerbitkan, menarik, dan memantau penayangan | I | I | A | R |
| Menangani kegagalan publikasi | I | I | A | R |
| Mengelola akun dan hak akses | I | I | A/R | I |
| Meninjau activity log | I | I | A/R | I |

### 2.3 Alur utama
1. Pengaju membuat permintaan, mengunggah media, mengisi informasi tayang, lalu mengirim.
2. Approver memeriksa. Hasilnya: **disetujui**, **ditolak** (dengan alasan), atau **revisi diminta** (dengan catatan).
3. Bila revisi diminta, pengaju memperbaiki (termasuk dapat mengganti media) dan mengirim ulang (kembali ke langkah 2).
4. Operator membuat jadwal untuk konten yang disetujui (layar tujuan dan rentang waktu).
5. Operator (atau job otomatis pada waktunya) menerbitkan ke Xibo. Sistem mengunggah media dan membuat jadwal di Xibo.
6. Konten tayang di layar oleh Xibo. Setelah masa tayang lewat, status menjadi `expired`.
7. Operator dapat membatalkan jadwal; bila sudah terbit, konten ditarik dari Xibo.
8. Semua perubahan status dan panggilan ke Xibo tercatat di activity log.
9. Perubahan status penting dikirim sebagai notifikasi (lihat 3.5, prioritas Should).

### 2.4 Status konten (state machine)
```
draft -> submitted -> under_review -> approved -> scheduled -> published -> expired
                         |    \-> rejected (final)
                         \-> revision_requested -> submitted
(cancelled: dari status sebelum scheduled)
```
Aturan transisi (satu-satunya yang diizinkan):

| Dari | Ke | Oleh | Syarat |
|---|---|---|---|
| draft | submitted | pengaju (pemilik) | field wajib lengkap, ada satu media |
| submitted | under_review | approver | mengambil permintaan; atomik dan mencatat reviewer (BR-019) |
| under_review | submitted | reviewer atau admin | "Lepas review", mengembalikan ke antrean (BR-019) |
| under_review | approved | reviewer | bukan permintaan miliknya sendiri (BR-014) |
| under_review | rejected | reviewer | alasan wajib; status akhir |
| under_review | revision_requested | reviewer | catatan wajib |
| revision_requested | submitted | pengaju (pemilik) | setelah perbaikan |
| approved | scheduled | operator | jadwal dibuat (layar dan rentang waktu) |
| scheduled | published | operator atau job | sinkronisasi ke Xibo (atau simulasi) berhasil |
| scheduled, published | approved | operator | jadwal dibatalkan; bila sudah published, unpublish dari Xibo (FR-021) |
| published | expired | job otomatis | waktu selesai tayang lewat |
| expired | scheduled | operator | jadwal baru; tanpa approval ulang (BR-012) |
| draft, submitted, under_review, revision_requested, approved | cancelled | pengaju (pemilik) | belum scheduled (BR-010); riwayat tetap tersimpan |
| revision_requested | cancelled | job otomatis | tidak ditindaklanjuti 7 hari **[ASUMSI]** (BR-013) |
| approved, scheduled, published | under_review | pengaju (pemilik) | mengubah media atau waktu tayang; jadwal aktif ditarik (BR-011) **[Should]** |

`published` berarti proses publikasi ke Xibo berhasil dijalankan. **Bukan** bukti konten sedang tampil di layar. Jangan membuat status `playing` (BR-008).

### 2.5 Aturan bisnis
Seluruh aturan berikut (BR-001 sampai BR-019) berlaku sebagai aturan implementasi.

- **BR-001** Konten wajib memuat judul, satu media, tanggal mulai dan selesai tayang yang diminta.
- **BR-002** Konten wajib melewati approval sebelum dijadwalkan. Tidak ada jalur pintas pada MVP.
- **BR-003** Approver memberi keputusan yang jelas: disetujui, ditolak, atau perlu revisi.
- **BR-004** Penolakan dan permintaan revisi wajib beralasan atau bercatatan.
- **BR-005** Hanya konten `approved` yang dapat dijadwalkan (konten `expired` dapat dijadwalkan ulang, lihat BR-012).
- **BR-006** Operator bertanggung jawab atas penjadwalan dan publikasi. Operator tidak boleh menyetujui konten. Approver tidak boleh mengubah konfigurasi sistem.
- **BR-007** Setiap perubahan status penting tercatat (aktor, waktu, dari, ke, catatan).
- **BR-008** `published` hanya menunjukkan proses publikasi dilakukan. Status `playing` tidak ada.
- **BR-009** Konten yang melewati periode tayang tidak dianggap aktif untuk jadwal berikutnya tanpa tindakan operator.
- **BR-010** Pengaju dapat membatalkan permintaan selama belum `scheduled`. Pembatalan dicatat dan riwayat tidak dihapus.
- **BR-011** Perubahan media atau waktu tayang pada konten `approved`, `scheduled`, atau `published` mengembalikan permintaan ke `under_review` dan menarik jadwal yang ada. **[Should]**
- **BR-012** Konten `expired` tidak dapat diterbitkan ulang tanpa jadwal baru dari operator. Approval ulang tidak diperlukan.
- **BR-013** Permintaan `revision_requested` yang tidak ditindaklanjuti dalam 7 hari **[ASUMSI]** ditutup otomatis menjadi `cancelled`.
- **BR-014** Pengaju tidak boleh menyetujui permintaannya sendiri. Bila satu akun memegang dua role, keputusan atas permintaan sendiri ditolak oleh sistem.
- **BR-015** Pengaju hanya melihat dan mengubah permintaannya sendiri (hanya saat `draft` atau `revision_requested`).
- **BR-016** Jadwal tidak boleh mulai di masa lalu dan tanggal selesai harus setelah tanggal mulai.
- **BR-017** Kegagalan publikasi ditampilkan sebagai gagal, tidak pernah dilaporkan sebagai sukses.
- **BR-018** Satu permintaan memiliki satu media aktif dan satu jadwal aktif pada satu waktu (satu layar atau satu display group). **[ASUMSI untuk menyederhanakan MVP]** Ditegakkan dengan indeks unik parsial (6.5).
- **BR-019** Perpindahan `submitted -> under_review` bersifat atomik (row lock): bila dua approver menekan "Mulai review" bersamaan, hanya satu yang berhasil dan menjadi reviewer. Hanya reviewer yang dapat memutuskan. Reviewer atau admin dapat melepas review (kembali ke `submitted`) agar permintaan tidak macet.

### 2.6 Ruang lingkup
**Termasuk (MVP wajib selesai):** autentikasi lokal, RBAC empat role, CRUD permintaan konten, unggah media dengan validasi, approval dengan keputusan tiga arah dan riwayatnya, pembatalan, penjadwalan, pembatalan jadwal, publikasi ke Xibo lewat API (dengan mode simulasi), status dan catatan terlihat oleh pengaju, activity log beserta halaman peninjauannya, manajemen akun oleh admin, halaman status layar (baca dari Xibo).

**Termasuk (Should, dikerjakan terakhir):** notifikasi perubahan status real-time (Reverb, dengan fallback polling), perubahan konten setelah approved (BR-011), pencarian dan filter, penutupan otomatis revisi basi.

**Di luar lingkup (jangan dikerjakan):** pembuatan visual otomatis dari teks artikel, penarikan artikel otomatis dari sumber UGM, layout designer, playlist editor, emergency override, SSO UGM, multi-tenant per fakultas dan multi-lokasi penuh, proof-of-play, monitoring dan heartbeat layar buatan sendiri, remote reboot, ekspor laporan, streaming siaran langsung (RTSP), player buatan sendiri, caching aset di perangkat.

**Ditunda ke backlog (jangan ditambahkan agent):** Laravel Sanctum untuk player, Laravel Octane, Laravel Horizon, object storage (S3/MinIO/R2), kompresi video dan thumbnail, role tambahan, recurring schedule atau dayparting.

**Aturan penjadwalan lanjutan: ditunda, belum diputuskan.** Meliputi penanganan jadwal yang tumpang tindih di layar yang sama, hubungan jadwal operator dengan rentang tayang yang diminta, perilaku `scheduled` yang melewati waktu selesai tanpa pernah terbit, dan kapan tepatnya publikasi otomatis berjalan. Agent hanya menerapkan BR-016, tidak menambah validasi penjadwalan lain, dan mencatat pertanyaan yang muncul di `docs/DECISIONS.md` untuk diputuskan tim.

---

## 3. Kebutuhan Eksternal

### 3.1 Antarmuka pengguna
Antarmuka memakai **Filament 5** (satu panel admin, berbahasa Indonesia, responsif). Tidak ada SPA terpisah dan tidak ada frontend kustom. Halaman dan aksi dibuat sebagai Filament Resource, Page, Action, dan Widget (lihat 6.8). Form memiliki label, validasi inline, dan pesan kesalahan yang jelas.

Pemilihan frontend adalah keputusan tim pengembang. *Sumber: belum ada standar frontend yang diwajibkan kepada tim (konfirmasi mentor belum tertulis).* **Catatan risiko handover (sumber: observasi website DTS Lab BTD):** situs tersebut menyebut Vue 3 + Tailwind sebagai standar frontend BTD. Konfirmasikan ke mentor bahwa aplikasi Filament/Livewire dapat diterima untuk handover ke IT UGM.

### 3.2 Antarmuka sistem: Xibo
- Xibo dijalankan sebagai stack Docker terpisah memakai file rilis resmi `xibo-docker`. Rilis stabil 4.x; catat versi persis di `docs/xibo.md`.
- Aplikasi berkomunikasi dengan Xibo **hanya lewat REST API**. API Xibo dilindungi OAuth 2.0; untuk integrasi server-ke-server gunakan grant `client_credentials` melalui `POST /api/authorize/access_token` (form-encoded: `grant_type`, `client_id`, `client_secret`) dan kirim `Authorization: Bearer <token>`. Token berlaku sekitar satu jam dan tidak ada refresh token; minta token baru saat kedaluwarsa. Cache token (Redis) sampai sebelum kedaluwarsa.
- Spesifikasi endpoint yang dipakai **harus diverifikasi** pada `swagger.json` instance Xibo yang dipakai (`<url_xibo>/swagger.json`) sebelum kode adapter ditulis. Jangan menebak nama field atau path.
- Operasi minimum adapter: cek koneksi/token, daftar display dan display group, unggah media ke library, membuat layout layar penuh berisi satu media (sesuai resolusi layar, lihat 6.5) atau pendekatan setara yang didukung versi Xibo yang dipakai, membuat jadwal, menghapus jadwal dan layout.
- Penayangan fisik membutuhkan Xibo Player pada perangkat. **[ASUMSI]** perangkat uji belum pasti tersedia. Karena itu aplikasi wajib memiliki mode simulasi (`SIGNAGE_DRIVER=fake`) yang mengikuti kontrak yang sama dan menyimpan hasil simulasi.
- Akses Xibo produksi (instance, kredensial, jaringan) diurus IT UGM saat handover.

### 3.3 Autentikasi
Autentikasi lokal (email dan kata sandi) memakai halaman login bawaan Filament. **[ASUMSI]** SSO UGM belum tersedia dan diurus IT UGM saat handover. Rancang agar SSO dapat ditambahkan kemudian tanpa mengubah model data (kolom `sso_id` nullable di `users`). Jangan memasang Breeze atau paket auth lain.

Akun hanya dibuat oleh admin; tidak ada registrasi mandiri. **Reset kata sandi lewat email dinonaktifkan** karena belum ada layanan email: jangan mengaktifkan fitur "lupa kata sandi" pada panel; admin mereset kata sandi pengguna (FR-012). Pengguna tetap dapat mengganti kata sandi sendiri (FR-001). Set `MAIL_MAILER=log`. Gunakan pembatasan percobaan login bawaan.

### 3.4 Penyimpanan media
Pakai fasilitas Filesystem bawaan Laravel dengan disk bernama `media` (driver `local`, **privat**, root `storage/app/media`, dipetakan ke volume Docker). Aturan agar mudah dipindah ke object storage oleh IT UGM:

1. Selalu akses file lewat `Storage::disk('media')`. Jangan memakai `storage_path()`, `public_path()`, atau fungsi file PHP langsung.
2. Di database simpan path relatif saja (mis. `content/<uuid>.mp4`).
3. Komponen upload Filament memakai `->disk('media')`.
4. Nama disk dibaca dari konfigurasi (`FILESYSTEM_DISK`).
5. **Tidak ada URL publik untuk media.** Pratinjau dan unduhan lewat rute berotorisasi `GET /media/{asset}` yang memeriksa Policy (pemilik, approver, operator, admin) dan mengalirkan file, termasuk dukungan HTTP Range agar video dapat diputar di browser.
6. Validasi file di sisi server: tipe dideteksi dari isi file (bukan hanya ekstensi), ekstensi harus cocok, ukuran sesuai konfigurasi, nama file disimpan sebagai UUID, dan checksum SHA-256 dicatat.

### 3.5 Notifikasi real-time (Reverb) [Should]
Laravel Reverb dipakai untuk mendorong perubahan status ke pengguna tanpa muat ulang halaman. **[ASUMSI]** cakupan:
- Pengaju menerima notifikasi saat permintaannya berubah status (`under_review`, `approved`, `rejected`, `revision_requested`).
- Approver menerima notifikasi saat ada permintaan baru berstatus `submitted`.
- Operator menerima notifikasi saat ada konten `approved` baru dan saat `sync_status` jadwal berubah (`synced` atau `failed`).

Implementasi: event broadcast (`ShouldBroadcast`) pada channel privat yang otorisasinya di `routes/channels.php` berdasarkan role dan kepemilikan. Notifikasi juga disimpan sebagai notifikasi database Filament agar tidak hilang bila pengguna sedang offline. Batas waktu: bila menyambungkan Echo/Reverb ke panel Filament memakan lebih dari setengah hari kerja, atau container Reverb tidak dijalankan (profile `realtime`, lihat 6.3), gunakan polling bawaan Filament sebagai fallback dan catat di `docs/DECISIONS.md`. Real-time bukan penghalang selesainya alur inti.

---

## 4. Kebutuhan Fungsional

### 4.1 Daftar kebutuhan
| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-001 | Login, logout, ganti kata sandi sendiri | Must |
| FR-002 | RBAC empat role dengan policy di sisi server | Must |
| FR-003 | Pengaju membuat, menyimpan draft, mengubah, dan mengirim permintaan | Must |
| FR-004 | Unggah media dengan validasi tipe (dari isi file) dan ukuran; pengaju dapat mengganti media saat draft atau revisi | Must |
| FR-005 | Pengaju melihat status dan seluruh riwayat keputusan (semua putaran) permintaannya | Must |
| FR-006 | Approver melihat antrean, membuka detail, dan melihat pratinjau media | Must |
| FR-007 | Approver menyetujui, menolak, atau meminta revisi dengan catatan; keputusan tersimpan di riwayat | Must |
| FR-008 | Operator membuat dan mengubah jadwal untuk konten approved | Must |
| FR-009 | Publikasi ke Xibo (job antrean, retry, status sinkronisasi) dan mode simulasi | Must |
| FR-010 | Activity log perubahan status, keputusan, jadwal, dan panggilan Xibo | Must |
| FR-011 | Pengaju membatalkan permintaan yang belum scheduled (BR-010) | Must |
| FR-012 | Admin mengelola akun pengguna, penetapan role, dan reset kata sandi | Must |
| FR-013 | Perubahan media/waktu setelah approved diproses sesuai BR-011 | Should |
| FR-014 | Job otomatis mengubah status menjadi expired setelah masa tayang | Must |
| FR-015 | Admin mendaftarkan dan menyinkronkan data layar/grup layar dari Xibo; operator memilihnya saat penjadwalan | Must |
| FR-016 | Operator menjalankan ulang publikasi yang gagal | Must |
| FR-017 | Halaman status layar: daftar display dari Xibo beserta status koneksi | Should |
| FR-018 | Pencarian dan filter daftar permintaan (status, tanggal, pengaju) | Should |
| FR-019 | Notifikasi perubahan status via Reverb (lihat 3.5) | Should |
| FR-020 | Job otomatis menutup revisi yang tidak ditindaklanjuti (BR-013) | Should |
| FR-021 | Operator membatalkan jadwal; bila sudah published, konten ditarik dari Xibo (unpublish) | Must |
| FR-022 | Admin meninjau activity log (baca saja; filter aktor, waktu, objek) | Must |

### 4.2 Halaman per role
| Role | Halaman |
|---|---|
| pengaju | Daftar permintaan saya, form permintaan, detail dengan riwayat status dan keputusan |
| approver | Antrean (submitted, under_review), detail dengan pratinjau dan form keputusan, aksi lepas review |
| operator | Daftar konten approved/expired, form jadwal, daftar jadwal dan status sinkronisasi, tombol coba ulang dan batalkan jadwal |
| admin | Manajemen pengguna dan role, data layar, activity log |
| semua | Dashboard ringkas, profil |

### 4.3 Kriteria penerimaan (jadikan feature test)
- **AC-01** Pengguna dapat login dan hanya dapat mengakses halaman/aksi sesuai role. Akses terlarang ditolak (403 atau halaman tidak tersedia).
- **AC-02** Pengaju dapat menyimpan draft dan mengirim permintaan; field wajib tervalidasi.
- **AC-03** File dengan tipe atau ukuran tidak valid ditolak dengan pesan jelas. Tipe diperiksa dari isi file: file dengan ekstensi `.mp4` yang isinya bukan video ditolak.
- **AC-04** Approver dapat menyetujui, menolak, atau meminta revisi; status berubah sesuai tabel transisi; alasan/catatan wajib untuk dua kasus terakhir; keputusan tercatat di tabel `approvals`.
- **AC-05** Pengaju melihat catatan revisi (semua putaran) dan dapat mengirim ulang.
- **AC-06** Operator hanya dapat menjadwalkan konten approved (atau expired); transisi ilegal ditolak.
- **AC-07** Activity log menyimpan aktor, waktu, tindakan, objek, dan perubahan status.
- **AC-08** Dengan `SIGNAGE_DRIVER=xibo`, publikasi mengunggah media dan membuat jadwal di Xibo; dinyatakan lulus bila media dan jadwal terlihat di Xibo (pratinjau atau perangkat).
- **AC-09** Dengan `SIGNAGE_DRIVER=fake`, publikasi menghasilkan status `published` dan catatan simulasi; keterbatasan (playback belum tervalidasi) tercatat eksplisit.
- **AC-10** Pengaju dapat membatalkan permintaan yang belum scheduled; permintaan scheduled atau published tidak dapat dibatalkan olehnya; riwayat tetap tersimpan.
- **AC-11** Admin dapat membuat akun, menetapkan role, dan mereset kata sandi; perubahan role tercatat di activity log.
- **AC-12** Perubahan media/waktu pada konten approved mengembalikan status ke under_review dan menarik jadwalnya. **[Should]**
- **AC-13** Job expire mengubah konten yang lewat masa tayang menjadi expired; konten expired tidak dapat dijadwalkan tanpa jadwal baru.
- **AC-14** Operator memilih layar terdaftar saat membuat jadwal.
- **AC-15** Pengaju tidak dapat menyetujui permintaannya sendiri.
- **AC-16** Kegagalan publikasi menghasilkan `sync_status` failed, dapat dicoba ulang, dan tidak membuat media atau jadwal ganda di Xibo (idempoten).
- **AC-17** Perubahan status memicu event broadcast ke channel yang benar dan hanya dapat diterima pengguna yang berwenang. **[Should]**
- **AC-18** Job menutup revision_requested yang melewati batas hari menjadi cancelled. **[Should]**
- **AC-19** Operator dapat membatalkan jadwal: status kembali ke approved dan `sync_status` menjadi cancelled; pada jadwal yang sudah published, event dan layout di Xibo dihapus (atau, pada mode fake, ditandai ditarik); kegagalan penarikan ditampilkan dan dapat dicoba ulang.
- **AC-20** Admin dapat melihat activity log (baca saja) dan memfilter berdasarkan aktor, waktu, dan objek; role lain tidak dapat mengaksesnya.
- **AC-21** Bila dua approver menekan "Mulai review" pada permintaan yang sama, hanya satu yang berhasil; approver lain tidak dapat memutuskan; reviewer atau admin dapat melepas review.
- **AC-22** Pengguna yang tidak berwenang tidak dapat mengakses file media lewat URL langsung; approver dapat memutar pratinjau video dan melihat gambar di browser.
- **AC-23** Pengguna dapat memfilter dan mencari daftar permintaan berdasarkan status, tanggal, dan pengaju; pengaju hanya mendapat hasil dari permintaannya sendiri. **[Should]**
- **AC-24** Halaman status layar menampilkan daftar display beserta status koneksi dari Xibo (pada mode fake, dari data simulasi); kegagalan mengambil data ditampilkan sebagai pesan, bukan halaman error. **[Should]**

---

## 5. Kebutuhan Non-Fungsional
| ID | Kebutuhan |
|---|---|
| NFR-01 | Keamanan: otorisasi di sisi server (policy), CSRF, validasi input, kata sandi di-hash, tidak ada secret di repository |
| NFR-02 | Integritas: perubahan status memakai transaksi database; transisi hanya lewat satu service |
| NFR-03 | Keandalan: panggilan ke Xibo dijalankan lewat antrean dengan retry dan backoff; kegagalan tidak menjatuhkan aplikasi |
| NFR-04 | Idempotensi: publikasi ulang tidak boleh membuat media atau jadwal ganda di Xibo; setiap ID Xibo disimpan segera setelah objek dibuat (lihat 6.7) |
| NFR-05 | Keterlacakan: semua tindakan penting tercatat di activity log |
| NFR-06 | Kegunaan: UI Bahasa Indonesia, pesan kesalahan jelas, nyaman di desktop dan tablet |
| NFR-07 | Keterawatan: satu perintah menjalankan lingkungan inti (`docker compose up`); dokumentasi setup lengkap |
| NFR-08 | Pengujian: setiap AC punya feature test; adapter Xibo diuji dengan fake HTTP |
| NFR-09 | Kinerja: halaman daftar dipaginasi; tidak ada N+1 query pada halaman utama |
| NFR-10 | Zona waktu: aplikasi, database, dan Xibo memakai `Asia/Jakarta`; waktu jadwal dikirim ke Xibo dengan konversi yang konsisten |
| NFR-11 | Keamanan file: media tidak pernah tersedia lewat URL publik; akses lewat rute berotorisasi (3.4) |
| NFR-12 | Sumber daya: layanan opsional (Reverb, pgAdmin) berada di Docker profile terpisah; kebutuhan memori lingkungan dicatat di `docs/SETUP.md` |

---

## 6. Kebutuhan Teknis Implementasi Coding

### 6.1 Keputusan teknologi (final)
| Komponen | Pilihan |
|---|---|
| Bahasa dan framework | PHP 8.4, Laravel 13.x |
| Antarmuka admin | Filament 5.x (membawa Livewire 4 dan Tailwind sendiri). Tanpa SPA, tanpa Breeze |
| Autentikasi | Login bawaan Filament (email dan kata sandi) |
| RBAC | `spatie/laravel-permission` (role: pengaju, approver, operator, admin) |
| Activity log | `spatie/laravel-activitylog` (v5; membutuhkan PHP 8.4 dan Laravel 13) |
| Database aplikasi | PostgreSQL 16 |
| Antrean dan cache | Redis (`QUEUE_CONNECTION=redis`, `CACHE_STORE=redis`). Queue worker Laravel biasa, tanpa Horizon |
| Real-time | Laravel Reverb |
| Penyimpanan media | Filesystem Laravel, disk `media` (lokal, privat, di volume Docker) |
| Test | Pest (atau PHPUnit) |
| Gaya kode | Laravel Pint |
| Infrastruktur | Docker Compose. *Sumber: ketentuan yang disampaikan mentor; belum ada konfirmasi tertulis.* |
| Tool database | pgAdmin (container development). *Sumber: arahan mentor; belum ada konfirmasi tertulis.* |
| Penayangan | Xibo 4.x (stack terpisah, database MySQL milik Xibo) |
| Alat bantu development | Laravel Boost (`--dev`), Git dan GitHub |

Catatan versi paket: saat `composer require`, pastikan setiap paket mendukung Laravel 13 dan Filament 5. Bila ada paket yang belum mendukung, jangan memaksa atau menurunkan versi Laravel; pilih alternatif paling sederhana (mis. tabel log sendiri) dan catat di `docs/DECISIONS.md`.

Laravel Boost hanya dipasang sebagai dependensi development (`composer require laravel/boost --dev`) dan tidak boleh ada di produksi (`composer install --no-dev`). Aturan proyek ini ditaruh di `.ai/guidelines/` agar tidak tertimpa saat `boost:update`. Bila agent tidak mendukung MCP, abaikan server MCP-nya dan pakai file panduannya saja.

#### 6.1.1 Paket turunan yang diizinkan
Paket berikut dibutuhkan oleh komponen pada 6.1 dan boleh dipasang tanpa persetujuan tambahan:
- `laravel/reverb` (server real-time) dan, untuk sisi browser, `laravel-echo` dan `pusher-js` (npm).
- Ekstensi PHP Redis (`phpredis`) di image Docker. Bila tidak memungkinkan, `predis/predis`.
- Untuk pengujian: `pestphp/pest`, `pestphp/pest-plugin-laravel`, dan dukungan uji Livewire yang tersedia untuk versi terpasang (bila plugin Pest untuk Livewire belum mendukung Livewire 4, gunakan `Livewire::test()` langsung).
- Paket `filament/*` yang menjadi dependensi `filament/filament`.

Paket lain di luar 6.1 dan 6.1.1 membutuhkan persetujuan tim dan dicatat di `docs/DECISIONS.md`.

#### 6.1.2 Wajib membaca dokumentasi versi yang terpasang
Stack ini memakai versi baru (Laravel 13, Filament 5, Livewire 4, activitylog v5). Pengetahuan bawaan agent bisa merujuk versi lama. Karena itu:
- Sebelum menulis kode untuk suatu paket, baca dokumentasi versi yang terpasang di `composer.json`/`composer.lock` (gunakan pencarian dokumentasi Laravel Boost bila tersedia).
- Jangan menyalin pola dari versi lama. Contoh: pada `spatie/laravel-activitylog` v5 pengaturan `table_name` dan `database_connection` dihapus, dukungan batch dihapus, dan namespace kelas berubah dari v4. Pastikan setiap contoh kode diverifikasi terhadap dokumentasi v5.
- Bila dokumentasi dan kode yang terpasang berbeda, kode yang terpasang menjadi acuan; catat selisihnya di `docs/DECISIONS.md`.

### 6.2 Strategi database: dua mesin, terpisah
Xibo CMS membutuhkan database berbasis MySQL (stack Docker resminya menyertakan container MySQL, dan database eksternal pun harus berbasis MySQL, diatur lewat `MYSQL_HOST`, `MYSQL_PORT`, `MYSQL_DATABASE`, `MYSQL_USER`, `MYSQL_PASSWORD`). Xibo tidak dipindah ke PostgreSQL. Maka:

1. Aplikasi CMS UGM TV memakai PostgreSQL. Xibo memakai MySQL miliknya sendiri. Tidak ada koneksi dari aplikasi ke database Xibo, dan tidak ada tabel yang dibagi.
2. Integrasi **hanya lewat REST API Xibo**. **Dilarang** membaca atau menulis tabel MySQL Xibo secara langsung.
3. Aplikasi menyimpan referensi ke objek Xibo di PostgreSQL (`xibo_media_id`, `xibo_layout_id`, `xibo_event_id`, `xibo_display_group_id`, dst.). Sumber kebenaran data bisnis (permintaan, status, approval, log) adalah PostgreSQL.
4. Xibo adalah sumber kebenaran untuk apa yang benar-benar dijadwalkan di layar. Sediakan perintah `php artisan xibo:reconcile` yang membandingkan jadwal published di PostgreSQL dengan Xibo dan **melaporkan** selisih, termasuk objek Xibo yang tidak lagi dirujuk aplikasi (yatim). Perintah ini hanya melapor dan tidak menghapus apa pun secara otomatis.
5. Backup terpisah: `pg_dump` untuk aplikasi; backup MySQL Xibo mengikuti mekanisme Xibo.

### 6.3 Layout Docker Compose
Dua proyek compose, satu jaringan bersama.

```
network: signage-net (external, dibuat sekali: docker network create signage-net)

[proyek 1: cms-ugm-tv]
  profile "core" (default): app (php-fpm 8.4), web (nginx), db (postgres:16),
                            redis, queue (php artisan queue:work redis),
                            scheduler (php artisan schedule:work)
  profile "realtime":       reverb (php artisan reverb:start)
  profile "dev":            pgadmin
[proyek 2: xibo]  file rilis resmi xibo-docker (cms-web, mysql, xmr, dst.)
                  Xibo dijalankan pada port non-default memakai varian "custom ports"
```
- Layanan inti berjalan dengan `docker compose up`. Reverb dan pgAdmin dijalankan hanya bila dibutuhkan (`--profile realtime`, `--profile dev`). Tanpa profile `realtime`, aplikasi memakai polling (3.5).
- Port yang dipakai: aplikasi `8080`, Xibo `8081`, Reverb `8082`, pgAdmin `5050`. Reverb tidak memakai port default agar tidak bentrok dengan aplikasi.
- Container `app`, `queue`, dan `scheduler` bergabung ke `signage-net` agar dapat memanggil Xibo (mis. `http://cms-web`), atau memakai URL host:8081 bila lebih sederhana. Tulis pilihan yang dipakai di `docs/xibo.md`.
- Redis memakai kata sandi (`REDIS_PASSWORD`) dan tidak dibuka ke host.
- pgAdmin hanya untuk development (profile `dev`) dan tidak dibuka ke jaringan luas di produksi; keputusan produksi ada di IT UGM.
- Volume untuk data PostgreSQL, Redis (opsional), dan `storage/app/media`.
- Catat penggunaan memori seluruh lingkungan (aplikasi dan Xibo) di `docs/SETUP.md` (ukur dengan `docker stats`) agar kebutuhan laptop tim diketahui sejak awal.
- Jangan commit file `.env`. Sediakan `.env.example`.

### 6.4 Variabel lingkungan utama
Batas upload PHP (`upload_max_filesize`, `post_max_size`) dan nginx (`client_max_body_size`) harus mengikuti `MEDIA_MAX_VIDEO_MB`.

```
APP_NAME="CMS UGM TV"
APP_ENV=local
APP_URL=http://localhost:8080
APP_TIMEZONE=Asia/Jakarta
APP_LOCALE=id
DB_CONNECTION=pgsql
DB_HOST=db
DB_PORT=5432
DB_DATABASE=cms_ugm_tv
DB_USERNAME=
DB_PASSWORD=
REDIS_HOST=redis
REDIS_PASSWORD=
REDIS_PORT=6379
QUEUE_CONNECTION=redis
CACHE_STORE=redis
SESSION_DRIVER=redis
MAIL_MAILER=log
BROADCAST_CONNECTION=reverb
REVERB_APP_ID=
REVERB_APP_KEY=
REVERB_APP_SECRET=
REVERB_HOST=localhost
REVERB_PORT=8082
REVERB_SCHEME=http
FILESYSTEM_DISK=media
PGADMIN_DEFAULT_EMAIL=
PGADMIN_DEFAULT_PASSWORD=

SIGNAGE_DRIVER=fake              # fake | xibo
XIBO_BASE_URL=http://localhost:8081
XIBO_CLIENT_ID=
XIBO_CLIENT_SECRET=
XIBO_TIMEOUT=30
XIBO_IMAGE_DURATION_SECONDS=10   # [ASUMSI teknis] dibutuhkan agar widget gambar di Xibo dapat dibuat; bukan aturan penjadwalan

MEDIA_MAX_IMAGE_MB=10            # [ASUMSI]
MEDIA_MAX_VIDEO_MB=200           # [ASUMSI]
MEDIA_ALLOWED_IMAGE=jpg,jpeg,png
MEDIA_ALLOWED_VIDEO=mp4          # [ASUMSI] H.264
REVISION_AUTOCLOSE_DAYS=7        # [ASUMSI]
```

### 6.5 Model data (PostgreSQL)
Gunakan migration Laravel, kunci utama `id` (bigint), `timestamps`, dan soft delete di tabel yang disebut. Tabel bawaan (`failed_jobs`, `notifications` untuk notifikasi database Filament, tabel spatie permission) memakai migration bawaan paketnya.

**users**: id, name, email (unique), password, sso_id (nullable), is_active (bool), timestamps. Role dikelola paket permission.

**content_requests** (soft delete): id, user_id (pengaju), title, description (nullable), status (string, backed enum, lihat 2.4), requested_start_at, requested_end_at, reviewed_by (nullable; reviewer yang sedang memegang, BR-019), revision_requested_at (nullable), timestamps.

**approvals** (riwayat keputusan, tidak pernah dihapus): id, content_request_id, round (int, mulai 1, bertambah tiap pengiriman ulang), decision (`approved` | `rejected` | `revision_requested`), note (nullable; wajib untuk dua keputusan terakhir), decided_by, decided_at, timestamps. Pengaju melihat seluruh putaran (FR-005).

**media_assets** (soft delete): id, content_request_id, type (`image` | `video`), original_name, path (relatif ke disk `media`), mime, size_bytes, duration_seconds (nullable), checksum_sha256, xibo_media_id (nullable), timestamps. Saat media diganti, baris lama di-soft-delete dan file fisik **tidak** dihapus pada MVP (pembersihan masuk backlog).

**screens**: id, name, xibo_display_id (nullable), xibo_display_group_id (nullable), location (nullable), resolution_width (nullable), resolution_height (nullable), orientation (`landscape` | `portrait`, default landscape), is_active, last_synced_at (nullable), timestamps. Disinkronkan dari Xibo (FR-015, FR-017); resolusi dibaca dari Xibo bila tersedia, bila tidak diisi admin. Resolusi dipakai saat membuat layout di Xibo.

**schedules**: id, content_request_id, screen_id, start_at, end_at, created_by, sync_status (`pending` | `synced` | `failed` | `cancelled`), sync_attempts (int), last_error (text, nullable), xibo_layout_id (nullable), xibo_event_id (nullable), published_at (nullable), timestamps.

**activity_log**: tabel bawaan `spatie/laravel-activitylog` (v5). Catat juga status lama dan baru serta catatan keputusan pada properti.

**Indeks**
- `content_requests(status)`, `content_requests(user_id)`, `schedules(sync_status)`, `schedules(start_at, end_at)`, `approvals(content_request_id, round)`.
- Indeks unik parsial (tulis dengan SQL mentah di migration PostgreSQL) untuk BR-018:
  - `media_assets(content_request_id) WHERE deleted_at IS NULL`
  - `schedules(content_request_id) WHERE sync_status IN ('pending','synced')`

### 6.6 Struktur kode
Aksi Filament (submit, cancel, start review, release review, approve, reject, revise, schedule, publish, retry, cancel schedule) **hanya memanggil service**; tidak boleh mengubah kolom `status` langsung.

```
app/
  Enums/ContentStatus.php, MediaType.php, SyncStatus.php, Decision.php (backed enum)
  Models/
  Policies/ContentRequestPolicy.php, SchedulePolicy.php, ScreenPolicy.php,
           UserPolicy.php, MediaAssetPolicy.php
  Http/Controllers/MediaController.php   (satu-satunya controller non-Filament: /media/{asset})
  Filament/
    Resources/ContentRequestResource, ScheduleResource, ScreenResource,
              UserResource, ActivityLogResource (baca saja)
    Pages/ReviewQueue.php (antrean approver)
    Widgets/ (dashboard ringkas)
  Services/
    ContentWorkflowService.php   (SATU-SATUNYA tempat transisi status; validasi aturan,
                                  row lock, catat approvals dan log)
    ScheduleService.php
    Signage/
      SignagePublisher.php       (interface/kontrak)
      XiboPublisher.php          (implementasi via HTTP client Laravel)
      FakePublisher.php          (simulasi untuk dev dan test)
      XiboClient.php             (autentikasi OAuth + cache token + request)
  Events/ContentStatusChanged.php, ScheduleSyncChanged.php   (ShouldBroadcast)
  Jobs/PublishScheduleJob.php, UnpublishScheduleJob.php, ExpireContentJob.php,
       CloseStaleRevisionJob.php
  Console/Commands/XiboReconcile.php, SyncScreens.php
routes/channels.php  (otorisasi channel privat per role/pemilik)
database/migrations, seeders
tests/Feature/, tests/Unit/
docs/ (DECISIONS.md, xibo.md, SETUP.md)
.ai/guidelines/ (aturan proyek untuk agent)
```

### 6.7 Kontrak adapter penayangan
```php
interface SignagePublisher {
    public function healthCheck(): bool;
    /** @return array<int, array{display_id:string, display_group_id:?string, name:string, online:?bool, width:?int, height:?int}> */
    public function listDisplays(): array;
    public function uploadMedia(MediaAsset $asset): string;          // mengembalikan ID media di Xibo
    public function publish(Schedule $schedule): PublishResult;      // layout + jadwal; mengembalikan ID Xibo
    public function unpublish(Schedule $schedule): void;             // hapus jadwal dan layout milik jadwal ini
}
```
Aturan:
- `publish` harus idempoten: bila `xibo_media_id`, `xibo_layout_id`, atau `xibo_event_id` sudah ada, jangan membuat ulang.
- **Kegagalan parsial:** setiap ID Xibo disimpan ke database **segera** setelah objek dibuat (media, lalu layout, lalu jadwal). Percobaan ulang melanjutkan dari langkah yang belum selesai, bukan mengulang dari awal.
- `unpublish` menghapus event dan layout milik jadwal tersebut. **Media di library Xibo tidak dihapus otomatis** (dapat dipakai ulang). Objek yang tertinggal dilaporkan oleh `xibo:reconcile` (6.2), tidak dihapus otomatis.
- Kesalahan HTTP dibungkus exception khusus dan dicatat ke `schedules.last_error` serta activity log.
- `PublishScheduleJob` dan `UnpublishScheduleJob`: 3 percobaan, backoff bertahap. Setelah gagal penuh, `sync_status = failed` dan status konten tetap seperti sebelumnya; operator dapat mencoba ulang (FR-016).
- `FakePublisher` selalu sukses (opsional: dapat dipaksa gagal lewat konfigurasi untuk test) dan menyimpan ID palsu berawalan `fake-`.
- Binding driver di service provider berdasarkan `SIGNAGE_DRIVER`.

### 6.8 Halaman Filament dan aksi
| Komponen | Role | Isi |
|---|---|---|
| ContentRequestResource | pengaju (milik sendiri), lainnya sesuai matriks 6.9 | Daftar, buat, lihat, ubah (hanya draft atau revision_requested), ganti media. Aksi: Kirim, Batalkan, Ajukan perubahan (BR-011). Riwayat keputusan semua putaran. Filter status, tanggal, pengaju |
| ReviewQueue (Page) | approver | Antrean submitted dan under_review. Aksi: Mulai review, Lepas review, Setujui, Tolak (alasan wajib), Minta revisi (catatan wajib). Pratinjau media |
| ScheduleResource | operator | Daftar konten approved/expired, form jadwal (pilih layar, rentang waktu), daftar jadwal dengan sync_status. Aksi: Terbitkan, Coba ulang, Batalkan jadwal |
| ScreenResource | operator (lihat), admin (kelola) | Daftar layar dan status dari Xibo. Aksi admin: Sinkron dari Xibo |
| UserResource | admin | Pengguna, penetapan role, reset kata sandi |
| ActivityLogResource | admin | Activity log (baca saja, dengan filter aktor, waktu, objek) |
| Dashboard | semua | Ringkasan sesuai role |

Akses panel dibatasi lewat `canAccessPanel` (hanya `is_active`). Setiap Resource memakai Policy; menyembunyikan menu saja tidak cukup. Rute `GET /media/{asset}` dilindungi `MediaAssetPolicy` (3.4).

### 6.9 Matriks hak akses
| Aksi | pengaju | approver | operator | admin |
|---|---|---|---|---|
| Buat/ubah/kirim/batalkan permintaan sendiri | ya | tidak | tidak | tidak |
| Lihat semua permintaan | tidak | ya | ya | ya |
| Mulai review dan putuskan permintaan | tidak | ya (bukan miliknya) | tidak | tidak |
| Lepas review | tidak | ya (reviewer) | tidak | ya |
| Buat jadwal, publikasi, dan batalkan jadwal | tidak | tidak | ya | tidak |
| Lihat status layar | tidak | tidak | ya | ya |
| Kelola pengguna, role, kata sandi, layar | tidak | tidak | tidak | ya |
| Lihat activity log | tidak | tidak | tidak | ya |
| Akses file media | milik sendiri | ya | ya | ya |

Implementasikan lewat Policy dan permission. Jangan mengandalkan penyembunyian tombol di UI.

### 6.10 Seeder dan data uji
Seeder membuat satu akun per role (`pengaju@`, `approver@`, `operator@`, `admin@` dengan domain contoh), data layar contoh (mode fake, dengan resolusi), dan beberapa permintaan pada berbagai status untuk demonstrasi. Kata sandi seeder hanya untuk lingkungan lokal.

### 6.11 Standar kode dan pengujian
- Kode, nama tabel, dan nama variabel berbahasa Inggris. Teks UI dan pesan validasi berbahasa Indonesia.
- Logika di service. Validasi di Form (Filament) atau FormRequest. Otorisasi di Policy.
- Status memakai backed enum. Ubah status **hanya** lewat `ContentWorkflowService`.
- Setiap AC (4.3) memiliki feature test. Test adapter Xibo memakai `Http::fake()`.
- Jalankan `pint` dan seluruh test sebelum menandai tugas selesai.
- Commit kecil dengan pesan jelas.

### 6.12 Urutan pengerjaan (kerjakan berurutan, jangan melompat)
| Fase | Isi | Selesai bila |
|---|---|---|
| 0 | Scaffold Laravel 13, panel Filament 5, Docker Compose dengan profile (core, realtime, dev), `.env.example`, `docs/SETUP.md` (termasuk catatan memori), Boost (dev) | `docker compose up` menampilkan halaman login Filament |
| 1 | Role dan permission, seeder empat akun, `canAccessPanel`, layout dasar, nonaktifkan reset kata sandi email | AC-01 lulus |
| 2 | Model data, migration (termasuk indeks parsial), enum, `ContentWorkflowService`, activity log | Test transisi dan AC-07 lulus |
| 3 | ContentRequestResource, unggah dan ganti media, validasi isi file, `MediaController` berotorisasi, kirim dan batal | AC-02, AC-03, AC-10, AC-22 lulus |
| 4 | ReviewQueue, keputusan tiga arah, tabel `approvals`, revisi dan kirim ulang, review atomik dan lepas review | AC-04, AC-05, AC-15, AC-21 lulus |
| 5 | Layar (model + sinkron), penjadwalan operator | AC-06, AC-14 lulus |
| 6 | Kontrak `SignagePublisher`, `FakePublisher`, `PublishScheduleJob`, `UnpublishScheduleJob`, expire job, pembatalan jadwal | AC-09, AC-13, AC-16, AC-19 lulus |
| 7 | Stack Xibo terpisah, `XiboClient`, `XiboPublisher`, verifikasi swagger, `xibo:reconcile` | AC-08 lulus terhadap instance Xibo lokal |
| 8 | Admin pengguna dan reset kata sandi, activity log UI, status layar | AC-11, AC-20, AC-24 |
| 9 | **[Should]** Perubahan setelah approved, tutup revisi basi, filter dan pencarian, Reverb (batas waktu setengah hari, fallback polling) | AC-12, AC-17, AC-18, AC-23 |
| 10 | Hardening: seluruh test, pint, dokumentasi, rekaman demo skenario penuh | Definition of Done terpenuhi |

Fase 0 sampai 6 menghasilkan aplikasi yang sudah dapat didemonstrasikan dengan mode simulasi. Jangan menunda demonstrasi menunggu integrasi Xibo. Bila waktu habis, prioritaskan item Must; item Should (FR-013, FR-017, FR-018, FR-019, FR-020) dikerjakan terakhir.

### 6.13 Definition of Done
- Seluruh AC Must (4.3) lulus sebagai test otomatis.
- Alur lengkap dapat didemonstrasikan: pengaju mengirim, approver menyetujui, operator menjadwalkan dan menerbitkan, konten berstatus `published`, lalu `expired`; serta pembatalan jadwal.
- Dengan `SIGNAGE_DRIVER=xibo`, media dan jadwal tampak di Xibo. Bila perangkat fisik tidak tersedia, verifikasi lewat pratinjau Xibo dan catat keterbatasannya di `docs/xibo.md`.
- Dokumentasi: `docs/SETUP.md` (instalasi dua stack, variabel lingkungan, penggunaan memori), `docs/xibo.md` (versi Xibo, pembuatan aplikasi OAuth, jaringan), `docs/DECISIONS.md` (termasuk pertanyaan penjadwalan yang tertunda).
- Tidak ada secret di repository. `pint` bersih.
- Daftar serah terima ke IT UGM tertulis (lihat Lampiran A).

---

## Lampiran A. Asumsi default dan keputusan yang masih bisa berubah

Semua item berikut sudah punya default agar pengembangan tidak berhenti. Perubahannya cukup lewat konfigurasi atau satu service.

| Item | Default | Bila berubah |
|---|---|---|
| Perangkat/player uji | Belum pasti; mode simulasi | Ganti `SIGNAGE_DRIVER=xibo` dan daftarkan display di Xibo |
| SSO UGM | Tidak ada; login lokal. Diurus IT UGM saat handover | Tambah penyedia SSO; kolom `sso_id` sudah tersedia |
| Reset kata sandi | Dinonaktifkan; admin yang mereset | Aktifkan setelah layanan email tersedia |
| Approval | Satu tingkat, tanpa eskalasi | Tambah tahap approval; ubah `ContentWorkflowService` |
| Jenis video | File MP4 (VOD) | Siaran langsung membutuhkan keputusan arsitektur tambahan |
| Batas ukuran file | Gambar 10 MB, video 200 MB | Ubah variabel `MEDIA_*` dan batas PHP/nginx |
| Frontend | Filament 5 (keputusan tim; belum ada standar yang diwajibkan) | Migrasi dapat dilakukan setelah MVP bila diperlukan |
| Jalur konten darurat | Tidak ada | Tambah aturan dan status baru |
| Hosting produksi | Belum ditentukan; Docker Compose | Sesuaikan dengan infrastruktur BTD |
| Penyimpanan media | Disk lokal privat | IT UGM memindahkan disk `media` ke object storage lewat konfigurasi |
| Batas tutup revisi | 7 hari | Ubah `REVISION_AUTOCLOSE_DAYS` |
| Cakupan notifikasi Reverb | Lihat 3.5 (Should) | Ubah event dan channel |
| Durasi tampil gambar di Xibo | 10 detik (default teknis) | Ubah `XIBO_IMAGE_DURATION_SECONDS` |
| **Aturan penjadwalan lanjutan** | **Ditunda; belum diputuskan.** Hanya BR-016 yang berlaku | Putuskan tim, lalu tambahkan sebagai BR baru |
| Artikel menjadi visual dan sumber artikel UGM | Di luar MVP | Tambah modul setelah MVP disetujui |

Diserahkan ke IT UGM saat handover: SSO, server dan infrastruktur produksi, object storage, akses Xibo produksi dan perangkat, serta keputusan paparan pgAdmin.

## Lampiran B. Hal yang tidak boleh dilakukan agent
- Tidak mengakses database MySQL Xibo secara langsung.
- Tidak mengubah status konten di luar `ContentWorkflowService`.
- Tidak menambah fitur di luar bagian 2.6 dan tidak menambah paket di luar 6.1 dan 6.1.1 tanpa persetujuan.
- Tidak menulis kode paket dari ingatan versi lama; selalu rujuk dokumentasi versi yang terpasang (6.1.2).
- Tidak membuat player sendiri, heartbeat layar, caching aset di perangkat, atau memasang Octane, Horizon, dan Sanctum.
- Tidak menghapus atau mengganti komponen stack (Redis, Reverb, pgAdmin, Docker) yang sudah ada di konfigurasi proyek.
- Tidak menulis atau membaca file media dengan cara selain `Storage::disk('media')`, dan tidak membuat URL publik untuk media.
- Tidak menghapus media, layout, atau event di Xibo di luar alur `unpublish`; objek yatim hanya dilaporkan.
- Tidak menambah aturan penjadwalan di luar BR-016 (lihat 2.6); catat pertanyaan di `docs/DECISIONS.md`.
- Tidak menyimpan kredensial, token, atau data pribadi di repository atau log.
- Tidak menandai tugas selesai sebelum test terkait lulus.
- Tidak menebak endpoint Xibo; selalu rujuk `swagger.json` instance yang dipakai.

## Lampiran C. Matriks traceability

| Topik | Business rules | Kebutuhan fungsional | Kriteria penerimaan |
|---|---|---|---|
| Autentikasi, RBAC, akun | BR-006 | FR-001, FR-002, FR-012 | AC-01, AC-11 |
| Pengajuan dan unggah media | BR-001, BR-015, BR-018 | FR-003, FR-004 | AC-02, AC-03, AC-22 |
| Pelacakan status dan revisi | BR-004, BR-013 | FR-005, FR-020 | AC-05, AC-18 |
| Approval | BR-002, BR-003, BR-004, BR-014, BR-019 | FR-006, FR-007 | AC-04, AC-15, AC-21 |
| Pembatalan permintaan | BR-010 | FR-011 | AC-10 |
| Perubahan setelah approved | BR-011 | FR-013 | AC-12 |
| Penjadwalan dan layar | BR-005, BR-006, BR-016, BR-018 | FR-008, FR-015 | AC-06, AC-14 |
| Pembatalan jadwal dan unpublish | BR-006 | FR-021 | AC-19 |
| Kedaluwarsa | BR-009, BR-012 | FR-014 | AC-13 |
| Publikasi dan simulasi | BR-008, BR-017 | FR-009, FR-016 | AC-08, AC-09, AC-16 |
| Audit aktivitas | BR-007 | FR-010, FR-022 | AC-07, AC-20 |
| Status layar | - | FR-017 | AC-24 |
| Pencarian dan filter | - | FR-018 | AC-23 |
| Notifikasi real-time | - | FR-019 | AC-17 |

Pemetaan kebutuhan non-fungsional: NFR-01 ke AC-01, AC-22; NFR-02 ke AC-04, AC-10, AC-21; NFR-03 dan NFR-04 ke AC-16; NFR-05 ke AC-07, AC-20; NFR-06 ke AC-02, AC-05 (uji penggunaan dasar); NFR-08 ke seluruh AC; NFR-10 ke AC-08; NFR-11 ke AC-22. NFR-07, NFR-09, dan NFR-12 diperiksa lewat Definition of Done.
