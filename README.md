<img src="public/assets/img/nexa-logo.png" alt="Logo Nexa" width="96">

# Nexa

Nexa adalah portal anggota: pendaftaran dengan persetujuan admin, kartu anggota digital, direktori, pengumuman, agenda, tiket bantuan, dan chat dengan sistem tier. Dibangun dengan PHP native (`mysqli`, tanpa framework), MySQL/MariaDB, Bootstrap 5, dan AdminLTE 4. Antarmukanya berbahasa Inggris.

Proyek ini dikembangkan dan dijalankan secara lokal (Laragon). Belum ada panduan hosting produksi.

## Fitur

### Akun dan keamanan
- Registrasi dengan kode 6 digit lewat email, lalu menunggu persetujuan admin.
- Login dengan pembatasan percobaan (5 gagal per 15 menit per akun dan IP, 20 per IP).
- Verifikasi dua langkah lewat email: wajib untuk admin, opsional untuk member.
- Remember Me per perangkat, daftar perangkat, dan cabut sesi.
- Lupa password (tautan sekali pakai, 60 menit) dan ubah password.

### Keanggotaan
- Nomor anggota otomatis `MBR-YYYY-NNNN` saat akun disetujui.
- Kartu anggota digital dengan QR, bisa dicetak atau disimpan sebagai PDF.
- Verifikasi kartu publik lewat token acak; hanya menampilkan nama, status, dan tanggal bergabung.
- Direktori anggota aktif. Nomor HP dan alamat hanya tampil bila pemiliknya mengizinkan.
- Profil, kelengkapan profil, foto, halaman About yang diedit langsung, dan hapus akun.

### Interaksi
- Pengumuman dengan penanda belum dibaca dan notifikasi.
- Agenda dengan kuota opsional, pendaftaran, dan pencatatan kehadiran.
- Tiket bantuan antara anggota dan admin.
- Chat 1-ke-1 dan grup (maksimal 20 orang), blokir, hapus pesan sendiri, dan lapor pesan.

### XP dan tier
Anggota mendapat 1 XP per pesan chat (maksimal 1 per menit dan 50 per hari). Hak istimewa bersifat kumulatif.

| Tier | XP | Hak tambahan |
|---|---:|---|
| Bronze | 0 | Fitur dasar |
| Silver | 100 | Reaksi pesan dan warna nama |
| Gold | 500 | Tema kartu anggota dan kirim gambar |
| Platinum | 1.500 | Lencana di Directory |

### Admin
- Dashboard statistik dan grafik anggota baru.
- Kelola anggota: setujui, aktifkan, nonaktifkan, cari, filter, dan ekspor CSV.
- Activity Log, pengelolaan pengumuman dan agenda, balasan tiket, dan laporan chat.

Panduan pemakaian untuk anggota dan admin ada di [`PANDUAN.md`](PANDUAN.md).

## Kebutuhan

- PHP 8.1 atau lebih baru dengan ekstensi `mysqli`
- MySQL atau MariaDB
- Server SMTP; untuk lokal dipakai Mailpit
- Koneksi internet untuk aset CDN (Bootstrap, Bootstrap Icons, OverlayScrollbars, ApexCharts, font)

## Instalasi lokal (Laragon)

1. Clone ke folder `www` Laragon:
   ```bash
   git clone -b dev/portal-member-v2 https://github.com/HandikArdiansyah/adminlte.git
   ```
2. Nyalakan Apache, MySQL, dan Mailpit.
3. Pada database baru, impor `database/schema.sql`, lalu `database/seed.sql`.
4. Bila pengaturanmu berbeda dari bawaan, salin `.env.example` menjadi `.env`.
5. Buka `http://localhost/adminlte/`. Kotak masuk email uji ada di `http://localhost:8025`.

Akun admin awal: `admin` / `Admin#12345`. Kode loginnya dikirim ke `admin@example.test` (lihat Mailpit). **Akun ini hanya untuk lokal; ganti password setelah login pertama.**

`composer install` bersifat opsional karena PHPMailer sudah disertakan di `lib/`.

### Memperbarui database lama
Jangan impor ulang `schema.sql`. Jalankan hanya migrasi yang belum pernah dijalankan, berurutan, masing-masing sekali:

1. `2026-12-23_verify_token.sql`
2. `2027-01-01_announcements.sql`
3. `2027-01-01_events_tickets.sql`
4. `2027-01-01_chat.sql`
5. `2027-01-02_xp_tiers.sql`

Semuanya ada di `database/migrations/`.

## Konfigurasi (`.env`)

| Variabel | Keterangan | Bawaan |
|---|---|---|
| `APP_ENV` | `development` menampilkan detail error; `production` menyembunyikan | lihat `.env.example` |
| `APP_TIMEZONE` | Zona waktu aplikasi | `Asia/Jakarta` di contoh |
| `APP_URL` | Alamat folder `public/` untuk tautan email dan QR | deteksi otomatis |
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` | Koneksi database | `localhost`, `3306`, `adminlte_v2`, `root`, kosong |
| `MAIL_*` | Server SMTP dan pengirim | Mailpit `127.0.0.1:1025`, nama `Nexa` |
| `OTP_HMAC_KEY` | Kunci hash kode verifikasi | dibuat otomatis di `storage/otp.key` |

Agar QR bisa dipindai dari ponsel, isi `APP_URL` dengan alamat yang terjangkau ponsel, bukan `localhost`.

## Struktur folder

```text
public/     halaman, css, js, aset, dan unggahan (satu-satunya folder untuk web)
src/        bootstrap, autentikasi, helper, repositories/, services/
views/      layout bersama dan potongan tampilan
database/   schema.sql, seed.sql, migrations/
storage/    kunci OTP dan gambar chat (tidak dilacak Git)
lib/        PHPMailer dan qrcode-generator beserta lisensinya
tests/      smoke_test.py
```

## Aturan pengembangan
- Aksi yang mengubah data memakai POST dengan token CSRF.
- Output dari pengguna selalu lewat `e()`.
- Query memakai prepared statement.
- Halaman internal diawali `require_login()` atau `require_role('admin')`.
- Perubahan skema ditulis di `schema.sql` dan sebagai migrasi baru.

## Pengujian

Hanya untuk database pengembangan: skrip membuat dan menghapus akun berawalan `zt`.

```bash
php -S 127.0.0.1:8080 -t public   # terminal 1
pip install requests
python tests/smoke_test.py        # terminal 2
```

Persiapan lengkap dan variabel opsional dijelaskan di awal berkas skrip.

## Sebelum dipakai di luar lokal
- Gunakan HTTPS, `APP_ENV=production`, dan kredensial database sendiri.
- Arahkan web server ke `public/`. Perlindungan folder memakai `.htaccess` (Apache).
- Sesuaikan `terms.php`, yang masih berupa draf.
- Perbarui pustaka di `lib/` secara berkala.
- Di balik proxy atau CDN, pembatasan berbasis IP perlu disesuaikan.
