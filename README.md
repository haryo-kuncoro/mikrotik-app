# MikroTik Monitor v1.8.1

Website pengelolaan & monitoring MikroTik — **CodeIgniter 4.7**, PHP ≥ 8.2, MySQL/MariaDB, Bootstrap 5.3, Bootstrap Icons, SweetAlert2, Chart.js.
Tema light + navy-blue + orange, glassmorphism ringan (tanpa animasi berat), mode gelap.

## Fitur
- **Role**: Superadmin, Admin, Operator (RBAC per halaman & aksi; dicek ulang ke database di setiap request).
- **Dashboard**: jumlah router online, CPU, pengguna aktif (hotspot+PPP), **pengguna DHCP (bound)** beserta grafiknya, trafik real-time & kumulatif, log berisiko, peringatan, grafik CPU/memori/trafik/pengguna (1 jam – 30 hari), interface tersibuk.
- **Router**: tambah/ubah/hapus, tes koneksi, detail live (resource, interface, pengguna aktif, DHCP, log), putus sesi, aktif/nonaktif interface, reboot (Superadmin + konfirmasi password).
- **Penyimpanan trafik permanen**: sampel mentah (retensi dapat diatur) + **rekap per jam permanen** → **Laporan harian, mingguan, bulanan, tahunan** (grafik, tabel, ekspor CSV, cetak).
- **Notifikasi Telegram**: router down/pulih, CPU/memori tinggi, WAN mati, lonjakan/penurunan trafik, log berisiko, login gagal beruntun, backup gagal.
- **Keamanan**: prepared statement (anti SQL injection), output di-escape (anti XSS), CSRF, CSP dengan nonce, login throttle + captcha "Saya bukan robot" (bawaan atau Cloudflare Turnstile), kredensial router terenkripsi AES-256-GCM, `writable/` tidak bisa diakses via URL, ganti password wajib untuk akun baru.
- **Pagination** di semua tabel panjang: server-side (Pengguna, Router, Audit, Log, Peringatan, Tong Sampah; pilih 10/20/50/100 per halaman) dan client-side + pencarian di tab live router (Pengguna aktif, DHCP, Log live, Interface).
- **Top 10 perangkat** di Laporan Trafik (harian/mingguan/bulanan/tahunan, bisa diekspor CSV): perangkat Hotspot, PPP, dan DHCP dengan trafik tertinggi. Hotspot/PPP dibaca dari sesi aktif; perangkat DHCP/LAN memakai **Traffic Flow (NetFlow v5)** lewat collector `php spark mikrotik:flow` (RouterOS v7; lihat PANDUAN). Dapat dimatikan di Pengaturan.
- **PWA**: bisa dipasang sebagai aplikasi (tombol **Pasang** di bar atas/login; di iPhone: Bagikan → Tambah ke Layar Utama), ikon & favicon senada, halaman offline. **Wajib HTTPS** (atau localhost) agar tombol pasang muncul. Service worker hanya menyimpan aset statis, tidak pernah halaman/data.
- **Backup database** (murni PHP, .sql.gz, otomatis harian + manual, unduh/restore dengan konfirmasi password), **migrasi database lewat web** (tanpa `php spark migrate`), **tong sampah** (pulihkan/hapus permanen), **audit log** lengkap (siapa, apa, kapan, IP, nilai sebelum/sesudah, filter & ekspor CSV).

## Instalasi
1. Unggah & ekstrak ZIP. **Arahkan document root domain ke folder `public/`** (disarankan). Jika tidak bisa, file `.htaccess` di root sudah memblokir `app/`, `writable/`, `vendor/`, `.env`, dsb.
2. Pastikan `writable/` dapat ditulis (chmod 775) dan file `.env` dapat dibuat di root proyek.
3. Buat database kosong (MySQL/MariaDB) — atau biarkan wizard membuatnya bila user DB berhak.
4. Buka `https://domain-anda/install`:
   - Salin **kode instalasi** dari file `writable/install.token` (lewat File Manager/FTP).
   - Isi koneksi database → buat akun **Superadmin** → selesai (migrasi dijalankan otomatis). Wizard terkunci otomatis setelahnya.
5. Ikuti **PANDUAN-MIKROTIK.md** untuk menghubungkan router dan menjadwalkan cron (tiap 1 menit).

Jika memakai HTTPS (sangat disarankan), di `app/Config/App.php` set `forceGlobalSecureRequests = true` dan di `app/Config/Cookie.php` set `secure = true`.
Zona waktu bawaan `Asia/Jakarta` (ubah `appTimezone` di `app/Config/App.php` untuk WITA/WIT).

## Update ke versi baru
1. Backup dulu (menu **Sistem → Backup Database**) — jangan timpa `.env` dan folder `writable/`.
2. Unggah file versi baru (timpa `app/`, `public/`, `vendor/`).
3. Login sebagai Superadmin → **Sistem → Migrasi Database → Jalankan migrasi**. Selama ada migrasi tertunda, Admin/Operator melihat halaman pemeliharaan dan poller/cron menunggu (tidak error).
4. v1.1.0 menambah migrasi `AddDhcpToMetricsHourly` (kolom rekap DHCP per jam) — wajib dijalankan. Setelah update, tekan Ctrl+F5 sekali agar cache browser/service worker diperbarui.

## Akun & hak akses ringkas
| Fitur | Operator | Admin | Superadmin |
|---|:-:|:-:|:-:|
| Dashboard, router (lihat), laporan, log, peringatan | ✔ | ✔ | ✔ |
| Putus pengguna aktif, aktif/nonaktif interface | ✔ | ✔ | ✔ |
| Tambah/ubah/hapus router | – | ✔ | ✔ |
| Kelola pengguna | – | operator | semua |
| Audit log, tong sampah (lihat/pulihkan) | – | ✔ | ✔ |
| Hapus permanen, backup/restore, migrasi, pengaturan, reboot router | – | – | ✔ |

## Struktur penting
```
app/Libraries/RouterOSClient.php   klien RouterOS API (PHP murni)
app/Libraries/Poller.php           pengambilan data, rekap per jam, deteksi anomali
app/Libraries/BackupService.php    backup/restore
app/Libraries/MigrationService.php migrasi via web
app/Config/Access.php              matriks hak akses
writable/                          data privat (kunci, backup, log, sesi) — dikunci dari URL
```
Perintah CLI: `php spark mikrotik:poll [--force] [--loop 55]`. **Disarankan** cron tiap menit dengan `--loop 55`: polling bisa tiap 10 detik, koneksi API dipertahankan (hanya 1 login/menit di log MikroTik).

## Catatan v1.2.0–v1.2.1
- Migrasi baru `CreateDeviceTraffic` (tabel `device_state`, `device_traffic_daily`) — jalankan dari Sistem → Migrasi Database.
- Baris log "user <api-user> logged in/out ... via api" milik aplikasi ini tidak lagi disimpan ke log aplikasi.
- v1.2.1: tabel Top 10 perangkat menampilkan **puncak download/upload** (laju rata-rata tertinggi pada satu selang polling). Migrasi baru `AddPeakToDeviceTraffic` wajib dijalankan. Nilai puncak hanya terisi untuk data yang dikumpulkan setelah update.
- v1.3.0 (hampir realtime): mode `--loop`, interval polling minimal 10 detik, kartu dashboard "Perangkat tersibuk sekarang" (refresh tiap 10 detik), peringatan Telegram/aplikasi bila satu perangkat melewati ambang Mbps (Pengaturan → Peringatan perangkat tinggi, 0 = off). Tidak ada migrasi baru. **Ubah cron** menjadi `... mikrotik:poll --loop 55`.
- v1.3.1: tata letak dashboard — Status router dipendekkan (gulir bila router banyak); "Perangkat tersibuk sekarang" dan "Interface tersibuk" dipindah di bawahnya, Peringatan & Log berisiko di kolom kanan.
- v1.4.0: IP Accounting (tidak ada di RouterOS v7) diganti **Traffic Flow**. Collector `php spark mikrotik:flow` (jalankan sebagai layanan systemd) menerima NetFlow v5 lewat UDP dan memberi trafik per perangkat DHCP/LAN hampir realtime; status di Sistem → Pengaturan. Migrasi baru `AddTrafficFlow` wajib dijalankan. Setting lama `device_accounting` tidak dipakai lagi. Langkah konfigurasi lengkap di PANDUAN-MIKROTIK.md → "Traffic Flow".
- v1.4.1: hanya dokumentasi — PANDUAN-MIKROTIK.md (Traffic Flow) kini mencakup: collector wajib berjalan sebagai user web (bukan root), cron penjaga dengan `flock` di `writable/locks`, contoh aaPanel (Supervisor/Cron), aturan firewall inbound UDP, dan tabel pemecahan masalah tambahan.
- v1.5.0: **Grup Perangkat** — kumpulkan perangkat (MAC + hostname + IP) dari beberapa router dalam satu grup. Aksi serentak: blokir, buka, limit bandwidth per perangkat, reset, sinkron ulang; jadwal otomatis (termasuk lewat tengah malam); impor massal dari DHCP/Hotspot/PPP; trafik per grup (halaman grup, kartu dashboard, Laporan Trafik); notifikasi Telegram & audit log; grup ikut tong sampah. Admin mengelola penuh, operator hanya menjalankan aksi. **Wajib menjalankan migrasi 000010** (menu Migrasi Database) dan API user router memakai policy `write`. Lihat bagian "Grup Perangkat" di PANDUAN-MIKROTIK.md.
- v1.5.1: perbaikan **Ambang peringatan**. Faktor lonjakan trafik kini benar-benar dipakai sesuai isian (sebelumnya dikunci minimal 1,5 dan input di bawahnya ditolak diam-diam; pesan peringatan kini menyebut faktor dan batas minimum yang dipakai). Isi **0 = nonaktif** untuk CPU, memori, lonjakan trafik, trafik turun drastis (opsi baru, % dari rata-rata 24 jam), perangkat tinggi, dan login gagal. Desimal dengan koma (2,5) diterima. Setiap ambang kini punya keterangan fungsi; "Batas minimum lonjakan" dijelaskan sebagai lantai pengaman (ambang efektif = yang terbesar antara faktor × rata-rata dan batas minimum). Tidak perlu migrasi.
- v1.6.0: **Kelola DHCP & perangkat ber-IP statis.** Tab DHCP di detail router: jadikan lease dinamis → statis, ubah komentar, tambah/hapus lease statis — semuanya tersimpan langsung di MikroTik (admin saja; tercatat di audit log). Tab baru **ARP / IP statis** (komentar entri ARP statis bisa diubah). Peta perangkat kini juga membaca tabel ARP (kecuali interface WAN) dan lease statis offline, sehingga komputer ber-IP statis (mis. PC lab) punya MAC & nama (komentar), trafiknya terdata per perangkat, dan bisa diimpor ke Grup Perangkat (filter sumber "ARP / IP statis"). Komentar lease/ARP dipakai sebagai nama perangkat. Perbaikan: filter router/sumber pada halaman impor grup tertahan CSP. Tidak perlu migrasi; API user perlu policy `write` untuk fitur kelola.
- v1.7.0: **Mapping pengguna → router.** Admin/operator dapat dibatasi hanya pada router tertentu (form Pengguna → "Akses router"). Pengguna terbatas hanya melihat & mengelola router itu di Router, Dashboard, Laporan, Peringatan, Log, perangkat (DHCP/ARP) dan Grup; akses langsung ke router lain (URL/AJAX) ditolak (404). Superadmin selalu semua router; pengguna lama otomatis tetap "semua router". **Wajib menjalankan migrasi 000011.** Akun terbatas tidak bisa menambah router, mengelola Tong Sampah router/grup, atau memberi akses lebih luas dari miliknya. Grup lintas router: pengguna terbatas hanya melihat anggota di routernya; aksi seluruh-grup (blokir/limit/reset/jadwal/ubah/hapus) hanya bila seluruh anggota grup ada di routernya, agar router lain tidak ikut terpengaruh. Perbaikan: cache dashboard & tab live kini dipisah per cakupan/peran.
- v1.8.0: **Aktivitas Situs.** Mendeteksi *nama domain* (bukan URL lengkap — HTTPS terenkripsi) yang diakses perangkat, secara pasif dari DNS cache router + Traffic Flow. Menu baru "Aktivitas Situs": top domain, grafik kategori (Media Sosial, Video & Streaming, Game, dst.), 10 domain teratas, trafik per hari, per router/grup/perangkat, ekspor CSV, dan kategori yang bisa diatur admin. Tab "Situs" di detail grup. Pengaturan: `Deteksi domain/situs` dan retensi (bawaan 90 hari). **Wajib migrasi 000012 dan collector `mikrotik:flow` berjalan.** Bersifat perkiraan: DNS cache router tidak per-klien, situs di CDN bersama bisa tertukar, DoH/DoT tidak terdeteksi, hanya IPv4.
- v1.8.1: Panel **Diagnostik** di halaman Aktivitas Situs (migrasi, pengaturan, status collector & versinya, pembacaan DNS cache per router, jumlah data) agar penyebab data kosong terlihat. Collector kini melaporkan kegagalan simpan domain; poller mencatat status/galat baca DNS cache. **Collector (mikrotik:flow) dan poller harus di-restart setelah update.**
