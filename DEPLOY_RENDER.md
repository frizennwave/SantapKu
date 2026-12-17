# Deploy SantapKu API: Render + filess.io + Cloudinary (semua gratis)

| Layanan | Fungsi | Batas gratis yang perlu diketahui |
|---|---|---|
| **Render** (Web Service, Docker) | Menjalankan Laravel | Tidur setelah 15 menit tanpa trafik (bangun ± 1 menit), 750 jam/bulan, filesystem sementara, tanpa shell dan one-off job |
| **filess.io** (MySQL) | Database | 2 database per akun, **10 MB** per database, **5 koneksi** bersamaan, backup tiap 7 hari |
| **Cloudinary** | Gambar menu, foto profil, QRIS, bukti bayar | Kuota bulanan gratis (cek dashboard) |

Batas di atas berasal dari dokumentasi masing-masing layanan per Desember 2026 dan bisa berubah.

## 0. Yang sudah disiapkan di kode

- `Dockerfile` memakai PHP 8.3 + Apache (package `kreait/laravel-firebase` 7.x mensyaratkan PHP 8.3 atau lebih baru, sedangkan Dockerfile lama memakai 8.2 sehingga `composer install` gagal).
- `docker/entrypoint.sh` menjalankan `config:cache`, `migrate --force` (diulang bila DB belum siap), dan seeding awal bila tabel `users` kosong.
- `render.yaml` adalah Blueprint Render (daftar environment variable).
- Perbaikan integrasi Cloudinary (lihat bagian 7).

## 1. Siapkan nilai rahasia di komputer

```bash
# APP_KEY
php artisan key:generate --show
# Linux
base64 -w0 storage/firebase/service-account.json
# macOS
base64 -i storage/firebase/service-account.json | tr -d '\n'
```

Windows PowerShell:

```powershell
[Convert]::ToBase64String([IO.File]::ReadAllBytes("storage\firebase\service-account.json"))
```

Simpan hasilnya sementara; nilainya dimasukkan sebagai environment variable (bukan ke GitHub).

## 2. filess.io (MySQL)

1. Daftar di https://filess.io, lalu **Create Database**, pilih **MySQL** dan paket **Free**.
2. Salin dari dashboard: **Host**, **Port**, **Database name**, **Username**, **Password**. (Port filess.io biasanya bukan 3306, pakai persis yang tertera.)
3. Database hanya 10 MB. Karena itu project memakai `SESSION_DRIVER=file`, `CACHE_STORE=file`, dan `QUEUE_CONNECTION=sync` supaya tidak ada tabel session/cache/jobs yang memenuhi database.

## 3. Cloudinary

1. Daftar di https://cloudinary.com, buka **Dashboard → API Keys** (atau Programmable Media → Dashboard).
2. Salin **API environment variable** berbentuk `cloudinary://API_KEY:API_SECRET@CLOUD_NAME`. Itulah nilai `CLOUDINARY_URL`.
3. Upload preset tidak diperlukan (upload memakai tanda tangan API secret).

## 4. Push ke GitHub

```bash
git status                 # pastikan .env dan service-account.json TIDAK ikut
git add -A
git commit -m "chore: deploy Render (Docker), Cloudinary fix"
git push
```

`.env` sudah di `.gitignore`, dan `storage/firebase/service-account.json` ditambahkan ke `.gitignore`. Jika `.env` atau kunci pernah terkirim ke pihak lain, buat ulang API secret Cloudinary dan kunci service account Firebase.

## 5. Render

1. https://dashboard.render.com → **New + → Blueprint** → pilih repository → Render membaca `render.yaml`.
   (Cara manual: **New + → Web Service** → repository → **Runtime: Docker**, **Instance Type: Free**, **Health Check Path: `/up`**.)
2. Isi environment variable yang bertanda `sync: false`:

| Key | Isi |
|---|---|
| `APP_KEY` | hasil `php artisan key:generate --show` (berawalan `base64:`) |
| `APP_URL` | `https://<nama-service>.onrender.com` (isi setelah service dibuat, lalu **Manual Deploy**) |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | dari filess.io |
| `CLOUDINARY_URL` | dari Cloudinary |
| `FIREBASE_CREDENTIALS_BASE64` | hasil base64 service-account.json |

   Variable lain (`APP_ENV=production`, `QUEUE_CONNECTION=sync`, `LOG_CHANNEL=stderr`, `SEED_ON_BOOT=true`, dan seterusnya) sudah terisi lewat `render.yaml`.
3. Tunggu build selesai (pertama kali sekitar 5–10 menit). Di tab **Logs** harus muncul `INFO  Running migrations` lalu Apache berjalan.

## 6. Uji

```bash
curl https://<nama-service>.onrender.com/up
curl -X POST https://<nama-service>.onrender.com/api/auth/login \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"email":"admin@santapku.id","password":"<lihat README>"}'
```

- **Postman:** ubah variabel `base_url` menjadi `https://<nama-service>.onrender.com/api`.
- **Flutter:** jalankan atau build dengan
  `flutter run --dart-define=API_URL=https://<nama-service>.onrender.com/api`
- **Ganti password akun seeder segera** (lewat menu Profil), karena akun contoh ada di README repository.

## 7. Perubahan kode yang perlu diketahui

| File | Masalah | Perbaikan |
|---|---|---|
| `Traits/HasCloudinaryUpload.php` | Regex `\upload` tidak valid; API facade versi 3 belum teruji | Memakai SDK `cloudinary_php` langsung (`uploadApi()->upload / destroy`), regex diperbaiki, gagal hapus hanya dicatat di log |
| `ProfileController`, `PaymentAccountController` | `$this->destroy($path)` (method salah) saat ganti/hapus foto atau QRIS | Diganti `$this->deleteImage(...)` |
| `Models/Item`, `User`, `PaymentAccount` | `image_url`, `photo_url`, `qris_image_url` masih memakai `Storage::url()` (jadi `/storage/https://...`) atau accessor di-comment | Mengembalikan URL Cloudinary apa adanya |
| `TransactionController` | Bukti bayar dibaca dari disk lokal, padahal sudah di Cloudinary; penghapusan lewat `Storage` | Bukti diteruskan dari Cloudinary lewat API (tetap hanya untuk pemilik dan admin), penghapusan lewat `deleteImage` |
| `routes/api.php` | `{payment-account}` membuat unduh QRIS 404 (BUG-002) | `{paymentAccount}` |
| `NotificationService` | Tanpa worker, `dispatch` akan memblokir request dan error FCM bisa membuat respons 500 | `dispatchAfterResponse` bila queue `sync`, ditambah try/catch |
| `Console/Commands/SeedIfEmpty.php` (baru) | Seeder tidak aman dijalankan ulang | Seeding hanya bila tabel `users` kosong |

Flutter: `lib/core/config.dart` fungsi `fixUrl` sebelumnya mengganti host **semua** URL gambar dengan host API. Itu akan merusak URL Cloudinary. File pengganti ada di folder `mobile/`.

## 8. Batasan dan tips

- **Cold start:** setelah 15 menit sepi, request pertama butuh sekitar 1 menit. Timeout klien Flutter saat ini 25 detik (`lib/core/api_client.dart`, `_run`), jadi login pertama bisa gagal dengan pesan "Server tidak merespons". Naikkan menjadi 70 detik atau buka `/up` di browser sebelum demo.
- **Agar tidak tidur:** layanan ping gratis (UptimeRobot, cron-job.org) ke `/up` tiap 10 menit. Satu service aktif 24 jam sebulan memakai ± 744 dari 750 jam gratis, jadi jangan menjalankan service Render gratis lain di workspace yang sama.
- **Tanpa shell:** perintah `artisan` tidak bisa dijalankan di Render gratis. Data diubah lewat aplikasi (admin) atau langsung lewat panel/klien MySQL filess.io.
- **Database 10 MB:** cukup untuk demo; pantau pertumbuhan tabel `notifications` dan `personal_access_tokens`.
- **Email:** port SMTP (25/465/587) diblokir di Render gratis; project ini tidak mengirim email.
- **Push FCM:** berjalan setelah respons (tanpa worker). Jika kredensial salah, aplikasi tetap berjalan dan error tercatat di log.

## 9. Troubleshooting

| Gejala | Penyebab / solusi |
|---|---|
| Build gagal: `requires php ~8.3.0 ...` | Masih memakai Dockerfile lama (PHP 8.2); pakai Dockerfile baru |
| Log: `APP_KEY belum diisi` | Isi `APP_KEY` di Render (harus berawalan `base64:`) |
| Log: migrasi gagal berulang | Cek `DB_HOST/PORT/DATABASE/USERNAME/PASSWORD`; pastikan port sesuai dashboard filess.io |
| `Too many connections` / `max_user_connections` | Batas 5 koneksi; Apache sudah dibatasi 4 worker. Hindari menjalankan Postman Runner paralel |
| Gambar tidak tampil di aplikasi | Pakai `config.dart` dari folder `mobile/` |
| Upload gambar 500 | `CLOUDINARY_URL` salah atau kosong; lihat Logs |
| Push tidak muncul | `FIREBASE_CREDENTIALS_BASE64` salah; lihat log `Gagal mengirim FCM` |
