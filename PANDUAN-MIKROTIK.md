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

**Mengaktifkan pelacakan perangkat DHCP.**
- Hotspot dan PPP langsung terlacak tanpa pengaturan tambahan.
- Untuk DHCP aplikasi memakai *IP Accounting*: `/ip accounting set enabled=yes threshold=8192`. User API wajib grup dengan policy `write` (Opsi B), karena aplikasi menjalankan `snapshot/take`.
- Keterbatasan: trafik yang di-FastTrack tidak tercatat; hanya trafik yang melewati router.
- Mematikan fitur: Pengaturan → "Lacak trafik per perangkat" / "Pakai IP Accounting".
