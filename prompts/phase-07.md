# Fase 7: Integrasi Xibo

Baca dulu: `AGENTS.md` dan `PRD.md` (PRD 3.2, 6.2, 6.7, docs/xibo.md, AC-08).

## Tugas
- Jalankan stack Xibo terpisah memakai file rilis resmi `xibo-docker`, port 8081, jaringan `signage-net`. Isi `docs/xibo.md` (versi, langkah, aplikasi OAuth).
- Baca `<url_xibo>/swagger.json` sebelum menulis adapter; jangan menebak endpoint.
- `XiboClient` (OAuth client_credentials, cache token di Redis), `XiboPublisher` (unggah media, layout layar penuh sesuai resolusi layar, jadwal, unpublish), `SyncScreens`, `xibo:reconcile` (hanya melapor, termasuk objek yatim).
- Uji adapter dengan `Http::fake()`, lalu uji manual terhadap instance Xibo lokal.

## Selesai bila
AC-08 lulus terhadap instance Xibo lokal (atau keterbatasan dicatat di docs/xibo.md).

## Setelah selesai
Jalankan `make pint` dan `make test` (harus hijau). Perbarui `docs/` bila perlu. Commit kecil di branch fase, push, buka Pull Request ke `main`.
Lalu laporkan: apa yang selesai, AC yang lulus, asumsi yang kamu buat (juga tulis di `docs/DECISIONS.md`), dan pertanyaan terbuka.
Jangan mulai fase berikutnya sebelum saya setujui.
