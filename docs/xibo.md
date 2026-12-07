# Xibo (integrasi)

Isi dokumen ini pada Fase 7 setelah membaca dokumentasi resmi Xibo.

- Versi Xibo yang dipakai: (isi)
- Cara menjalankan stack: gunakan file rilis resmi `xibo-docker`, port non-default 8081 (varian custom ports), jaringan `signage-net`.
- Database Xibo adalah MySQL milik Xibo. Aplikasi tidak pernah mengaksesnya langsung.
- Buat aplikasi OAuth di Xibo (grant `client_credentials`) lalu isi `XIBO_CLIENT_ID` dan `XIBO_CLIENT_SECRET` di `.env`.
- Endpoint: verifikasi di `<url_xibo>/swagger.json` sebelum menulis adapter.
- Perangkat uji/player: (isi: model, OS, cara mendaftarkan display)
- Keterbatasan verifikasi playback: (isi)
