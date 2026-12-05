# Panduan Menghubungkan Website ke MikroTik (sampai terhubung)

Aplikasi ini terhubung ke MikroTik lewat **RouterOS API** (TCP **8728**, atau **8729** untuk API-SSL).
Website bertindak sebagai *client* yang login ke router dengan sebuah user khusus, lalu mengambil
CPU, memori, trafik interface, pengguna aktif (Hotspot/PPP), DHCP, dan log secara berkala.

> Alur singkat: **(1)** pastikan server bisa menjangkau router → **(2)** aktifkan service API →
> **(3)** buat user khusus monitoring → **(4)** izinkan di firewall → **(5)** tes dari server →
> **(6)** tambah router di aplikasi → **(7)** jadwalkan cron.

---

## 0. Pahami topologi Anda dulu

Server aplikasi (tempat website ini di-hosting) **harus bisa membuka koneksi TCP ke IP router** pada port API.

| Situasi | Yang perlu dilakukan |
|---|---|
| Server di LAN yang sama dengan router (mis. mini-PC / VM kantor) | Pakai IP LAN router, mis. `192.168.88.1`. Paling mudah. |
| Server di VPS/hosting internet, router di kantor/ISP | **Jangan** membuka port 8728 ke internet. Buat tunnel **WireGuard/OpenVPN/IPsec** antara router dan VPS, lalu pakai IP tunnel router. |
| Shared hosting (cPanel) | Biasanya **tidak bisa** koneksi keluar ke port 8728 / dan router harus punya IP publik. Gunakan VPS, atau minta penyedia membuka koneksi keluar. |

⚠️ **Jangan pernah** membiarkan port API (8728/8729) terbuka untuk seluruh internet. Batasi selalu ke IP server aplikasi.

---

## 1. Aktifkan service API di MikroTik

**Winbox**: `IP → Services` → klik `api` → *Enable* → isi **Available From** dengan IP server aplikasi (mis. `192.168.88.10/32`) → OK.

**Terminal**:
```
/ip service set api disabled=no port=8728 address=192.168.88.10/32
/ip service print
```
Ganti `192.168.88.10/32` dengan IP server aplikasi Anda. (Jika server memakai IP publik, isi IP publik itu.)

---

## 2. Buat user khusus monitoring (jangan pakai `admin`)

### Opsi A — Hanya lihat (read-only, paling aman)
Cukup untuk dashboard, grafik, laporan, log, dan daftar pengguna aktif.
```
/user group add name=monitor policy=read,api
/user add name=monitor group=monitor password=GantiPasswordKuat123 address=192.168.88.10/32
```

### Opsi B — Bisa mengelola (putus pengguna, aktif/nonaktif interface)
Dibutuhkan bila Admin/Operator ingin memakai tombol **Putus** (kick hotspot/PPP) dan **Aktif/Nonaktifkan interface**.
```
/user group add name=monitor-rw policy=read,write,api,test
/user add name=monitor group=monitor-rw password=GantiPasswordKuat123 address=192.168.88.10/32
```
Fitur **Reboot router** (hanya Superadmin di aplikasi) tambahan butuh policy `reboot` pada grup.

> `address=` pada `/user add` membatasi user ini hanya boleh login dari IP server aplikasi.

---

## 3. Izinkan di firewall router (jika ada aturan drop di chain input)

Jika router Anda memakai firewall default yang menolak akses ke router dari luar LAN, tambahkan aturan **di atas** aturan drop:
```
/ip firewall filter add chain=input protocol=tcp dst-port=8728 src-address=192.168.88.10 action=accept comment="API monitoring" place-before=0
/ip firewall filter print
```
Pastikan aturan ini berada **di atas** rule `drop`. Di Winbox: *IP → Firewall → Filter Rules* → seret ke atas.

---

## 4. Tes konektivitas dari server aplikasi

Di server (SSH ke server aplikasi):
```bash
# salah satu:
nc -zv 192.168.88.1 8728
timeout 5 bash -c '</dev/tcp/192.168.88.1/8728' && echo "PORT TERBUKA"
```
- `succeeded` / `PORT TERBUKA` → lanjut ke langkah 5.
- `Connection refused` → service API belum aktif / port salah.
- `timed out` → firewall/route memblokir, atau IP salah / tidak terjangkau dari server.

---

## 5. Tambahkan router di aplikasi

1. Login sebagai **Admin** atau **Superadmin**.
2. Menu **Router MikroTik → Tambah router**.
3. Isi:
   - **Nama**: bebas, mis. `RB4011 Kantor Pusat`
   - **IP / Hostname**: `192.168.88.1`
   - **Port API**: `8728` (atau `8729` bila API-SSL)
   - **Username API**: `monitor`
   - **Password API**: password yang Anda buat di langkah 2
   - **Interface WAN** *(sangat disarankan)*: nama interface uplink ke ISP, mis. `ether1` atau `pppoe-out1`. Dipakai sebagai dasar **total trafik** di dashboard dan laporan. Jika dikosongkan, aplikasi menjumlah semua interface fisik (ether/sfp/wlan/lte).
   - **Interval polling**: 60 detik (minimal 30).
4. Klik **Tes koneksi**. Jika berhasil, muncul Identity, versi RouterOS, uptime, dan CPU router.
5. Klik **Simpan**, lalu di halaman detail klik **Poll sekarang** untuk mengambil data pertama.

Password router disimpan **terenkripsi (AES-256-GCM)**; kunci ada di `writable/keys/app.key` (tidak dapat diakses lewat URL). **Jangan hapus file kunci ini** (sertakan saat memindahkan aplikasi), karena tanpa kunci password router tidak bisa didekripsi dan harus diisi ulang.

---

## 6. Jadwalkan pengambilan data (cron) — wajib agar grafik & laporan terisi

Aplikasi mengumpulkan data setiap kali cron berjalan. Jadwalkan **setiap 1 menit**. Pilih salah satu:

**A. Cron CLI (disarankan; VPS/cPanel → Cron Jobs) — mode "hampir realtime"**
```
* * * * * php /path/ke/mikrotik-app/spark mikrotik:poll --loop 55 >/dev/null 2>&1
```
Dengan `--loop 55`, satu proses cron berjalan ±55 detik dan memoll router sesuai interval masing-masing (boleh sampai **10 detik**). Koneksi API ke router dipertahankan selama proses berjalan, jadi MikroTik hanya mencatat **1 login/logout per menit** (bukan tiap polling) — log router tidak menumpuk. Atur *Interval polling* tiap router (mis. 10–15 detik) di menu Router → Ubah. Dengan pengaturan ini perangkat berlalu-lintas tinggi muncul di dashboard ("Perangkat tersibuk sekarang") dalam hitungan detik dan memicu peringatan (Pengaturan → "Peringatan perangkat tinggi").
Catatan: interval sangat pendek memperbanyak data mentah; pertimbangkan menurunkan "Simpan sampel trafik mentah" di Pengaturan menjadi 7 hari. Log router dibaca paling sering 1× per menit.

Tanpa `--loop` (cron biasa tiap menit) polling hanya terjadi 1× per menit sehingga grafik bisa tertinggal 1–2 menit.
**B. Cron web** (tidak mendukung mode loop, hanya 1× polling per panggilan; jika hanya bisa memanggil URL; mis. layanan cron-job.org / cPanel `curl`)
```
* * * * * curl -s "https://domain-anda.com/cron/poll?token=TOKEN_RAHASIA" >/dev/null
```
URL + token lengkap ada di **Sistem → Pengaturan → Jadwal polling**. Token bersifat rahasia dan bisa dibuat ulang.

Setiap router di-poll sesuai interval masing-masing (cron yang jalan tiap menit hanya memproses router yang sudah waktunya).
Pekerjaan pembersihan data lama dan backup otomatis harian ikut berjalan lewat cron yang sama.

Cek berhasil: di halaman router kolom **Terakhir poll** terus berubah, dan grafik dashboard mulai terisi dalam beberapa menit.

---

## 7. (Opsional) API-SSL (terenkripsi, port 8729)

Menghindari password/data lewat jaringan tanpa enkripsi. Cocok jika koneksi melewati jaringan yang tidak sepenuhnya Anda percayai.
```
/certificate add name=api-cert common-name=router.local days-valid=3650 key-usage=key-cert-sign,crl-sign,digital-signature,key-encipherment,tls-server
/certificate sign api-cert
/ip service set api-ssl certificate=api-cert disabled=no address=192.168.88.10/32
```
Di aplikasi: centang **Gunakan API-SSL** (port otomatis 8729). Biarkan **Verifikasi sertifikat** *nonaktif* untuk sertifikat self-signed.
(Jika tanpa sertifikat, RouterOS memakai cipher anonim; aplikasi sudah menanganinya. Menyertakan sertifikat lebih aman.)

Bila memakai tunnel VPN (WireGuard), lalu lintas sudah terenkripsi; API biasa (8728) di dalam tunnel sudah memadai.

---

## 8. Agar fitur lengkap bekerja

| Fitur | Syarat di MikroTik |
|---|---|
| Pengguna aktif Hotspot | Paket/fitur **Hotspot** dikonfigurasi (`/ip hotspot`). Jika tidak ada, angkanya 0. |
| Pengguna aktif PPP | PPPoE/L2TP/PPTP server aktif (`/ppp active`). |
| DHCP lease | DHCP server aktif. |
| Log berisiko | Log ke memory aktif (default sudah: `info, error, warning, critical`). Tambah mis. `account` bila ingin log login: `/system logging add topics=account action=memory` |
| Putus pengguna / aktif-nonaktif interface | User memakai grup dengan policy `write` (Opsi B). |

---

## 9. Notifikasi Telegram

1. Di Telegram, chat **@BotFather** → `/newbot` → ikuti petunjuk → salin **token** (format `123456789:AA...`).
2. Kirim pesan apa saja ke bot Anda (atau tambahkan bot ke grup lalu kirim pesan di grup).
3. Buka di browser: `https://api.telegram.org/bot<TOKEN>/getUpdates` → cari `"chat":{"id":...}`.
   Itulah **Chat ID** (grup biasanya diawali minus, mis. `-1001234567890`).
4. Di aplikasi: **Sistem → Pengaturan → Notifikasi Telegram** → isi token & Chat ID → aktifkan → **Simpan** → **Kirim pesan tes**.

Notifikasi dikirim untuk: router tidak bisa dihubungi / kembali online, CPU & memori tinggi, interface WAN mati,
lonjakan atau penurunan drastis trafik (dibanding rata-rata 24 jam), log berisiko (error/critical/kata kunci),
login gagal beruntun ke aplikasi, dan backup otomatis gagal. Ada *cooldown* agar tidak membanjiri.

---

## 10. Pemecahan masalah

| Pesan / gejala | Penyebab & solusi |
|---|---|
| `Tidak bisa terhubung ... (Connection refused)` | Service API belum aktif, atau port salah. Cek `/ip service print`. |
| `Tidak bisa terhubung ... (Connection timed out)` | Firewall/route memblokir, IP salah, atau server tidak punya jalur ke router. Ulangi langkah 3–4. Pastikan `address=` di `/ip service` mencakup IP **yang dilihat router** (bila server di belakang NAT, itu IP publik/NAT server). |
| `Login API ditolak: invalid user name or password` | Username/password salah, atau `address=` pada user tidak mencakup IP server, atau grup tidak punya policy `api`. |
| `Router tidak merespons (timeout)` setelah terhubung | Router sibuk / link lambat. Naikkan kualitas link; coba interval polling lebih besar. |
| Tes koneksi sukses tapi grafik kosong | Cron belum berjalan. Lihat langkah 6. Data grafik mulai muncul setelah ≥ 2 kali polling. |
| Trafik di laporan 0 / terlalu besar | Isi **Interface WAN** dengan benar. Tanpa itu aplikasi menjumlah semua interface fisik. |
| Hotspot/PPP selalu 0 | Fitur tersebut tidak dipakai di router, atau user tidak punya policy `read`. |
| Tombol "Putus"/"Nonaktifkan" gagal | User API tidak punya policy `write` (pakai Opsi B). |
| API-SSL gagal | Pastikan `api-ssl` aktif dengan sertifikat, port 8729, dan centang API-SSL di aplikasi. |

---

## 11. Checklist keamanan

- [x] Port API hanya dibuka untuk IP server (`/ip service` **dan** firewall).
- [x] User khusus (bukan `admin`), password kuat, `address=` dibatasi.
- [x] Gunakan VPN/tunnel bila server berada di internet.
- [x] Pakai **read-only** (Opsi A) bila tidak butuh kontrol dari web.
- [x] Backup `writable/keys/app.key` bersama backup database.


## Trafik per perangkat (Top 10 perangkat) & log login yang menumpuk

**Seberapa sering aplikasi login ke MikroTik?** Bukan tiap detik. Aplikasi melakukan **satu kali login + logout per siklus polling** per router (interval diatur per router, minimal 30 detik; bawaan 60 detik). Tiap login/logout API dicatat MikroTik sebagai `user monitor logged in/out ... via api`, sehingga ±2 baris per menit. Buffer log MikroTik hanya ±1000 baris, jadi log penting cepat tergeser. Cara mengurangi:
1. Naikkan interval polling router (mis. 120–300 detik) di menu Router → Ubah.
2. Sembunyikan topik `account` dari log memori router (login/logout semua user ikut tersembunyi):
   ```
   /system logging print
   /system logging set 0 topics=info,!firewall,!account
   ```
   (ganti `0` dengan nomor aturan `info` pada hasil `print`).
3. Atau simpan log penting ke tujuan lain (disk/remote) lewat `/system logging action`.

## Traffic Flow — mendeteksi perangkat DHCP/LAN tersibuk (RouterOS v7)

RouterOS v7 tidak lagi punya `/ip accounting`, jadi trafik per perangkat DHCP/LAN diambil lewat **Traffic Flow** (NetFlow). Router mengirim ringkasan "siapa ↔ siapa, berapa byte" lewat UDP ke server aplikasi; proses **collector** di server menerimanya, menghitung laju tiap perangkat, lalu menampilkannya di dashboard ("Perangkat tersibuk"), Laporan (Top 10 + puncak), dan memicu peringatan.

> Hotspot dan PPP **tidak** butuh Traffic Flow (dibaca langsung dari sesi aktif). Traffic Flow dibutuhkan untuk perangkat DHCP/LAN biasa.

**Syarat:** server aplikasi harus bisa menjalankan proses yang hidup terus (VPS / server sendiri). Di shared hosting yang hanya punya cron, bagian ini tidak bisa dipakai.

### Langkah 1 — Siapkan server aplikasi
1. Pastikan migrasi terbaru sudah dijalankan (Sistem → Migrasi Database). Migrasi `AddTrafficFlow` menambah kolom "IP sumber Traffic Flow" dan tabel peta perangkat.
2. Jalankan collector untuk uji coba (biarkan terminal terbuka; sebagai user web, mis. `su -s /bin/bash www -c "php ..."`):
   ```
   php /path/ke/mikrotik-app/spark mikrotik:flow
   ```
   Harus tampil: `Collector Traffic Flow aktif di udp://0.0.0.0:2055 (NetFlow v5)`. Bila gagal membuka port, port 2055 dipakai proses lain: ubah di Sistem → Pengaturan ("Port UDP Traffic Flow") dan jalankan dengan `--port`.
3. Buka port UDP 2055 **inbound saja** dan **hanya untuk IP router** (router hanya mengirim; collector tidak membalas, jadi tidak perlu aturan outbound khusus; pada router, chain `output` bawaan tidak memblokir). Contoh UFW (ganti `203.0.113.10` dengan IP router): `ufw allow from 203.0.113.10 to any port 2055 proto udp`. Jika memakai firewall cloud (security group), buka juga UDP 2055 dari IP router di sana.
4. Jadikan layanan permanen dengan systemd. Buat `/etc/systemd/system/mikrotik-flow.service`:
   ```
   [Unit]
   Description=MikroTik Monitor - Traffic Flow collector
   After=network.target

   [Service]
   User=www-data
   WorkingDirectory=/var/www/mikrotik-app
   ExecStart=/usr/bin/php /var/www/mikrotik-app/spark mikrotik:flow
   Restart=always
   RestartSec=5

   [Install]
   WantedBy=multi-user.target
   ```
   lalu `systemctl daemon-reload && systemctl enable --now mikrotik-flow` (cek: `systemctl status mikrotik-flow`). Jalankan ulang layanan bila mengganti port.

> **PENTING — jalankan collector sebagai user web server, bukan root.** Collector menulis file cache ke `writable/cache` (untuk kartu "Perangkat tersibuk") dan file log. Jika dijalankan sebagai `root`, file itu dimiliki root dan **tidak bisa dibaca web server**: status Pengaturan menampilkan "Collector aktif", tetapi dashboard tetap "Belum ada data perangkat". User web server: `www` (aaPanel/Debian: `www-data`, `www`/`nginx`/`apache` di distro lain — cek dengan `ps aux | grep -E "nginx|apache|php-fpm"`).

### Alternatif tanpa systemd: cron penjaga
Cron tidak menjalankan collector berulang kali; cron hanya **memastikan prosesnya hidup** (jika mati, dinyalakan lagi dalam ≤1 menit). Jadwal tiap 1 menit, **dijalankan sebagai user web** dengan file lock di folder milik user itu (bukan `/tmp`):
```
su -s /bin/bash www -c "flock -n /path/ke/mikrotik-app/writable/locks/flow.lock /usr/bin/php /path/ke/mikrotik-app/spark mikrotik:flow >> /path/ke/mikrotik-app/writable/logs/flow.log 2>&1"
```
- `flock -n` mencegah dua collector berjalan bersamaan (dua proses akan berebut port UDP).
- Pakai **path lengkap** ke PHP (`which php`), karena cron sering tidak punya PATH.
- Lock di `/tmp` bermasalah: jika pernah dibuat root, user `www` mendapat `flock: cannot open lock file ... Permission denied` dan collector tidak pernah mulai. Bersihkan sekali: `rm -f /tmp/mikrotik-flow.lock`.
- Pastikan folder `writable` dimiliki user web: `chown -R www:www /path/ke/mikrotik-app/writable`.

### Contoh di aaPanel
PHP CLI aaPanel ada di `/www/server/php/<versi>/bin/php` (mis. PHP 8.3 → `/www/server/php/83/bin/php`; lihat `ls /www/server/php/`).
- **Supervisor (disarankan):** App Store → *Supervisor* → Add Daemon → Name `mikrotik-flow`; **Run User `www`**; Run Dir `/www/wwwroot/situs-anda`; Start Command `/www/server/php/83/bin/php /www/wwwroot/situs-anda/spark mikrotik:flow`; Processes `1` (jangan lebih). Setelah update aplikasi/ganti port klik *Restart*.
- **Atau Cron:** Cron → Add Task → Shell Script → tiap 1 menit:
  ```
  su -s /bin/bash www -c "flock -n /www/wwwroot/situs-anda/writable/locks/flow.lock /www/server/php/83/bin/php /www/wwwroot/situs-anda/spark mikrotik:flow >> /www/wwwroot/situs-anda/writable/logs/flow.log 2>&1"
  ```
- Peringatan `PHP Warning: Module "mbstring" is already loaded` di log hanya karena `php.ini` memuat ekstensi dua kali; tidak berbahaya.
- Firewall: Security → tambah aturan port `2055` protokol **UDP** (inbound), batasi sumber ke IP router; di VPS cloud buka juga di security group penyedia.

### Langkah 2 — Atur di aplikasi
- Sistem → Pengaturan: pastikan **Lacak trafik per perangkat** dan **Terima Traffic Flow** aktif; isi **Peringatan perangkat tinggi** (Mbps) sesuai kebutuhan.
- Router → Ubah: kolom **IP sumber Traffic Flow** boleh dikosongkan bila IP yang dipakai aplikasi untuk API (Host) sama dengan IP yang dipakai router mengirim flow. Isi bila berbeda (router di belakang NAT/VPN). Paket dari IP yang tidak dikenal **diabaikan** (itu pengamanan: UDP tidak punya password).

### Langkah 3 — Atur di MikroTik (Winbox → New Terminal)
Ganti `IP_SERVER` dengan alamat server aplikasi (yang terjangkau dari router):
```
/ip traffic-flow
set enabled=yes interfaces=all cache-entries=16k active-flow-timeout=10s inactive-flow-timeout=10s
/ip traffic-flow target
add dst-address=IP_SERVER port=2055 version=5
```
- `version=5` wajib (collector hanya mengerti NetFlow v5, IPv4).
- `active-flow-timeout=10s` membuat download panjang dilaporkan tiap 10 detik, sehingga laju yang tampil halus dan "hampir realtime". Nilai lebih besar (mis. 30s) membuat laju tampil sebagai lonjakan putus-putus.
- `interfaces=all` aman: aplikasi hanya menghitung flow antara **satu alamat lokal (LAN) dan satu alamat luar**; sisi WAN yang sudah ter-NAT (alamat router) dan trafik LAN↔LAN otomatis diabaikan, jadi tidak terhitung ganda. Jika hanya ingin LAN tertentu, isi `interfaces=bridge1` (atau interface LAN Anda) — untuk PPP gunakan `all`.
- Bila ingin menentukan IP pengirim flow: tambahkan `src-address=IP_ROUTER` pada target.

### Langkah 4 — Verifikasi (urut)
1. Di router: `/ip traffic-flow print` → `enabled: yes`; `/ip traffic-flow target print` → ada target ke IP server.
2. Di server: `tcpdump -n -i any udp port 2055` → tampil paket dari IP router tiap beberapa detik. Tidak ada paket = masalah jaringan/firewall (router→server UDP 2055).
3. Di aplikasi: Sistem → Pengaturan → kartu **Status Traffic Flow** → "Collector aktif", router Anda terdaftar, "Paket terakhir" beberapa detik lalu, dan jumlah Flow bertambah.
4. Lakukan unduhan besar dari satu perangkat; dalam ±10–20 detik perangkat itu muncul di dashboard "Perangkat tersibuk". Data harian/puncak muncul di Laporan setelah ±1 menit (ditulis ke database tiap 60 detik).

### Pemecahan masalah
| Gejala | Penyebab & solusi |
|---|---|
| Status "Collector mati" | Proses `mikrotik:flow` tidak berjalan → cek `systemctl status mikrotik-flow` / log `writable/logs/flow.log` (path PHP salah, `flock ... Permission denied`, port dipakai proses lain). |
| "Collector aktif" tetapi dashboard "Belum ada data perangkat" | Collector berjalan sebagai **root** → file `writable/cache/topnow_flow_*` dimiliki root dan tak terbaca web. Cek `ls -l writable/cache \| grep topnow_flow`. Perbaiki: `pkill -f mikrotik:flow`, `rm -f /tmp/mikrotik-flow.lock`, `rm -f writable/cache/topnow_flow_*`, `chown -R www:www writable`, lalu jalankan ulang sebagai user web (lihat bagian cron/Supervisor di atas). |
| `flock: failed to execute /php` di flow.log | Path PHP di cron tidak lengkap. Pakai path penuh (`/www/server/php/83/bin/php` di aaPanel atau hasil `which php`). |
| `flock: cannot open lock file ... Permission denied` | Lock dibuat user lain (root). Pakai lock di `writable/locks/flow.lock` dan hapus `/tmp/mikrotik-flow.lock`. |
| Paket terlihat di `tcpdump` dari **dua IP** berbeda | Router punya lebih dari satu alamat pengirim, atau ada dua router. Setiap IP pengirim harus cocok dengan Host / "IP sumber Traffic Flow" sebuah router; lainnya diabaikan (terlihat sebagai "sumber tak dikenal" di kartu status). |
| Collector aktif, tidak ada paket | Firewall server/cloud memblokir UDP 2055, `dst-address` salah, atau target belum dibuat. Cek dengan `tcpdump`. |
| "paket dari sumber tak dikenal" | IP pengirim ≠ Host router (NAT/VPN). Isi "IP sumber Traffic Flow" di Router → Ubah dengan IP yang tertera pada peringatan. |
| "Versi NetFlow 9/10 tidak didukung" | Ubah target ke `version=5`. |
| Perangkat tidak muncul / angka terlalu kecil | Trafik yang di-FastTrack kemungkinan tidak dilaporkan penuh oleh Traffic Flow: coba nonaktifkan sementara aturan fasttrack di `/ip firewall filter` untuk membuktikan. Pastikan `interfaces` mencakup interface LAN. |
| Perangkat tampil sebagai IP (bukan nama) | Perangkat tidak punya lease DHCP/sesi hotspot/PPP; peta nama diperbarui tiap 60 detik dari lease DHCP. |

Yang dihitung: hanya trafik antara perangkat LAN (alamat privat atau terdaftar di DHCP/hotspot/PPP) dan alamat luar (internet). Trafik antar-perangkat LAN dan trafik ke/dari alamat router sendiri tidak dihitung.

---

## Grup Perangkat — blokir / limit / reset serentak lintas router (v1.5.0)

**Menu:** *Grup Perangkat*. Admin membuat grup, mengisi anggota, dan mengatur jadwal; operator hanya menjalankan aksi (blokir, buka, limit, reset, sinkron).

### Prasyarat
1. Jalankan migrasi **000010** lewat menu *Migrasi Database*.
2. User API di router **harus punya policy `write`** (selain `read`, `api`). Tanpa itu aksi gagal dengan pesan "not enough permissions" dan muncul peringatan `group_sync`.
   ```
   /user group add name=mtm-api policy=read,write,api,test
   /user set monitor group=mtm-api
   ```
3. Poller harus berjalan (cron / `--loop`): dari situlah jadwal dievaluasi dan aturan dijaga tetap sinkron (maks. beberapa detik sampai 1 menit).
4. Aktifkan **Lacak perangkat** di Pengaturan bila ingin memakai fitur impor (daftar kandidat diambil dari tabel DHCP/Hotspot/PPP yang di-refresh poller tiap 60 dtk).

### Cara kerja di router
Semua objek buatan aplikasi diberi komentar `mtm-grp:<id grup>:<MAC>:<jenis>` sehingga aman dibedakan dari aturan Anda sendiri dan tidak pernah menyentuhnya.
- **Blokir** → dua aturan `/ip firewall filter` chain `forward` aksi `drop`: berdasarkan `src-mac-address` (jenis `m`) dan `dst-address` bila IP diketahui (jenis `d`). Diletakkan di paling atas (`place-before`). Sesi hotspot aktif perangkat itu otomatis di-kick.
- **Limit** → `/queue simple` per perangkat (`target=IP/32`, `max-limit=upload/download`), jenis `q`. Limit berlaku **per perangkat**, bukan total grup.
- **Normal/Reset** → seluruh objek `mtm-grp:` milik grup dihapus dari router.
- **IP perangkat** dicari dari peta DHCP/Hotspot/PPP, lalu ARP berdasarkan MAC. Jika IP berubah, aturan mengikuti otomatis. Jika IP belum diketahui, blokir tetap bekerja lewat MAC, sedangkan limit menunggu sampai perangkat terlihat (tidak pernah memakai IP lama agar tidak mengenai perangkat lain).

### Prioritas status
Status efektif = aksi manual + jadwal yang sedang aktif: **blokir > limit > normal**. Bila beberapa limit aktif, dipakai yang terkecil per arah. *Buka blokir/limit* hanya membatalkan aksi manual; jadwal yang sedang berjalan tetap berlaku. *Reset* membatalkan aksi manual, menonaktifkan semua jadwal, dan menghapus objek di router.

### Jadwal
Pilih aksi (blokir/limit), hari, jam mulai–selesai (zona waktu server). Jam selesai ≤ mulai berarti melewati tengah malam (hari yang dihitung adalah hari mulai). Contoh: Sen–Jum 22:00–05:00 limit 1 Mbps.

### Aturan & batasan
- Satu perangkat (router + MAC) hanya boleh di **satu grup**.
- Menghapus anggota/grup langsung melepas aturannya dari router; jika router sedang mati, dibersihkan otomatis saat terjangkau lagi (selama grup masih ada atau flag pembersihan aktif). Grup di tong sampah tidak diberlakukan; memulihkannya memberlakukan kembali statusnya.
- **FastTrack:** trafik yang di-FastTrack melewati Simple Queue sehingga limit tidak efektif. Tambahkan pengecualian pada aturan fasttrack Anda atau nonaktifkan fasttrack untuk jaringan yang dibatasi. Blokir (firewall filter drop) tidak terpengaruh.
- Perangkat dengan MAC acak/privat (Wi-Fi Private Address) dapat berganti MAC; daftarkan MAC yang sedang dipakai.
- Aturan blokir berdasarkan MAC bekerja pada trafik yang melewati router (chain forward); perangkat tetap bisa mengakses router itu sendiri (chain input) kecuali Anda menambah aturan sendiri.

### Trafik per grup
Tab *Trafik* pada grup, kartu *Grup perangkat — hari ini* di Dashboard, dan tabel *Trafik per grup perangkat* di Laporan Trafik. Data berasal dari rekap harian trafik perangkat (butuh Lacak perangkat; Traffic Flow memberi cakupan paling lengkap). Perangkat yang tercatat dari beberapa sumber tidak dihitung ganda.

### Pemecahan masalah
| Gejala | Penyebab / solusi |
|---|---|
| Status anggota ⚠ "Menunggu IP" | Perangkat belum terlihat di DHCP/ARP router; limit dipasang otomatis saat muncul. |
| "not enough permissions" | API user belum punya policy `write`. |
| "Router tidak terjangkau" | Router offline; aturan diterapkan otomatis saat polling berhasil. |
| Limit tidak terasa | Trafik di-FastTrack, atau ada queue lain yang lebih dulu cocok. |

---

## DHCP statis, komentar, dan perangkat ber-IP statis (v1.6.0)

### Kelola DHCP dari aplikasi (admin)
Menu *Router MikroTik → detail router → tab DHCP*:
- **Statis** — mengubah lease dinamis menjadi statis (`/ip dhcp-server lease make-static`); komentar boleh diisi sekalian (mis. nama komputer).
- **Komentar** (ikon balon) — mengubah `comment` lease. Komentar ini dipakai aplikasi sebagai **nama perangkat** (menggantikan hostname) di Top 10, laporan, dan grup.
- **Tambah lease statis** — IP + MAC + DHCP server + komentar. Ditolak bila IP/MAC sudah punya lease.
- **Hapus** — hanya untuk lease statis; perangkat lalu mendapat IP dinamis.
Semua perubahan langsung tersimpan di MikroTik (bukan hanya di aplikasi) dan tercatat di Audit Log. Butuh API user dengan policy `write`; operator tidak diberi akses ini.

### Perangkat ber-IP statis (tanpa DHCP)
Komputer yang IP-nya diset manual tidak punya lease DHCP, tetapi **terlihat di tabel ARP** selama aktif. Sejak v1.6.0 poller membaca `/ip arp` (interface WAN diabaikan) tiap ±60 detik sehingga:
1. MAC perangkat dikenali → trafik (Traffic Flow) tercatat per perangkat, bukan hanya per IP.
2. Perangkat muncul di **Grup Perangkat → Impor** (filter *ARP / IP statis*), lalu bisa diblokir/dilimit massal.
3. Beri nama lewat kolom **comment** pada entri ARP statis (tab *ARP / IP statis*), atau tambahkan `/ip arp add address=… mac-address=… interface=… comment="PC Lab 01"` di router (sekaligus mengunci IP↔MAC dan mencegah IP ganda bila `arp=reply-only` dipakai).

Catatan penting:
- Perangkat yang **mati/tidak aktif** tidak ada di tabel ARP dinamis; ia muncul lagi begitu menyala dan mengirim trafik. Entri ARP *statis* selalu terdaftar.
- Trafik tetap membutuhkan **Traffic Flow** aktif; tanpanya hanya Hotspot/PPP yang terhitung.
- Komputer di jaringan yang tidak dilewati router (satu switch/VLAN tanpa melewati router) tidak terlihat oleh MikroTik, jadi tidak bisa dihitung.
- Untuk memperbarui peta sekarang juga, klik *Poll sekarang* atau tunggu ±1 menit.

---

## Mapping pengguna → router (v1.7.0)

1. Jalankan migrasi **000011** (menu Migrasi Database). Pengguna yang sudah ada tetap "Semua router".
2. *Pengguna → Tambah/Ubah*: bagian **Akses router** → pilih *Semua router* atau *Router tertentu saja* lalu centang routernya (minimal satu).
3. Efeknya untuk pengguna terbatas: daftar router, dashboard (kartu, grafik, peringatan, log berisiko, perangkat tersibuk), laporan trafik, peringatan, log, tab DHCP/ARP, dan grup hanya mencakup routernya. Mengakses router lain lewat URL menghasilkan 404.
4. Aturan:
   - Superadmin selalu mengakses semua router; cakupan akun sendiri tidak bisa diubah sendiri.
   - Admin terbatas hanya dapat memetakan operator ke router dalam cakupannya (tidak bisa memberi "semua router"); pemetaan operator di luar cakupannya dibiarkan.
   - Akun terbatas tidak dapat menambah router baru dan tidak dapat memakai Tong Sampah untuk router/grup.
   - Peringatan sistem (tanpa router, mis. login gagal) tidak ditampilkan ke akun terbatas.
5. **Grup Perangkat**: akun terbatas melihat grup yang punya anggota di routernya, hanya anggota di routernya, dan boleh menambah/mengeluarkan perangkat di routernya (admin). Aksi untuk seluruh grup (blokir, limit, reset, jadwal, ubah, hapus) hanya dapat dilakukan bila **semua** anggota grup ada di router miliknya; bila tidak, aplikasi menolak dan menjelaskan alasannya. Ini mencegah blokir/limit menyentuh router di luar akses akun.
6. Audit Log mencatat perubahan akses router pada pengguna.


## Aktivitas Situs — domain yang diakses perangkat (v1.8.0)

Fitur ini membaca **nama domain** (mis. `youtube.com`), bukan alamat URL lengkap, karena HTTPS terenkripsi. Cara kerja: Poller membaca `/ip/dns/cache` router (A + CNAME) untuk memetakan IP → domain; collector Traffic Flow mencocokkan IP tujuan/asal tiap flow ke domain tersebut dan menjumlahkan per perangkat per hari.

### Prasyarat
1. Traffic Flow aktif dan `php spark mikrotik:flow` berjalan (lihat bagian Traffic Flow); migrasi 000012 sudah dijalankan.
2. Router harus menjadi **DNS server klien**: `/ip dns set allow-remote-requests=yes`, DHCP server `dns-server=<IP router>`.
3. Agar klien tidak memakai DNS lain, paksa lewat router:
   `/ip firewall nat add chain=dstnat protocol=udp dst-port=53 in-interface-list=LAN action=redirect to-ports=53 comment="paksa DNS"` (ulangi untuk `protocol=tcp`).
4. Pengaturan → "Deteksi domain/situs yang diakses" aktif.

### Batasan (penting)
- DNS cache router bersifat global, bukan per klien: pemetaan IP→domain adalah **perkiraan**. Situs di balik CDN bersama bisa tertukar (nama terbaru menang).
- DNS-over-HTTPS/TLS di browser/aplikasi melewati router, sehingga domain tidak terdeteksi (tampil sebagai "(tidak dikenal)"). Kartu "Cakupan nama domain" menunjukkan persentase trafik yang berhasil dipetakan.
- Hanya IPv4 (NetFlow v5). URL/halaman spesifik tidak bisa dilihat.
- Kategori berdasarkan daftar domain bawaan; admin dapat menambah/mengubah di Aktivitas Situs → Kategori.
- **Privasi:** beri tahu pengguna jaringan bahwa aktivitas domain dipantau, sesuai kebijakan/regulasi setempat.
