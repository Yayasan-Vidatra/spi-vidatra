# Folder Kerja SPI Vidatra

Ruang kerja dokumen tertutup untuk Satuan Pengawas Internal (SPI) Yayasan Vidatra, di `spi.vidatra.sch.id`. Dipakai untuk menyimpan dokumen penugasan audit, meminta dokumen ke unit (SD YPVDP, SMP YPVDP, SMA YPVDP, Pelaksana Harian), membagikan laporan sesuai peran, dan mencatat setiap akses di log audit.

Login hanya dengan akun Google Workspace `@vidatra.sch.id`.

> Alamat aplikasi ini tidak dipublikasikan dan tidak ditautkan dari website yayasan.

## Dokumen Acuan

- [PRD Folder Kerja SPI Vidatra](prd/PRD%20Folder%20Kerja%20SPI%20Vidatra.md): user story, kriteria penerimaan, rilis, matriks keterlacakan, dan log deviasi.
- Rancangan Website Folder Kerja SPI (r0) dan Daftar Revisi Rancangan (r1): disimpan di Claude Docs yayasan.

Project ini dibangun dari [laravel-react-starter](https://github.com/ssblthfnd/laravel-react-starter). Panduan di bawah mengikuti starter tersebut.

## Tech Stack

| Technology | Version |
|---|---|
| Laravel | 13 |
| PHP | 8.3+ |
| React | 19 |
| Vite | 8 |
| Tailwind CSS | 4 |
| Inertia.js | 3 |
| Filament | 5 |
| MySQL | 8.x / compatible |
| Node.js | 22+ |
| Composer | 2.x |
| Git | Latest stable |

## Prerequisites

Pastikan software berikut sudah terinstall:

- PHP 8.3+
- Composer 2.x
- Node.js 22+
- npm 10+
- MySQL 8.x atau compatible
- Git

## Clone Repository

Clone repository ke komputer lokal.

### 1. Clone repository

Buka terminal, lalu jalankan:

```bash
git clone https://github.com/Yayasan-Vidatra/spi-vidatra.git
```

### 2. Masuk ke folder project

```bash
cd spi-vidatra
```

### 3. Install dependency Laravel

```bash
composer install
```

Command ini akan menginstall seluruh dependency PHP yang dibutuhkan oleh Laravel berdasarkan file `composer.json`.

### 4. Install dependency React

```bash
npm install
```

Command ini akan menginstall seluruh dependency JavaScript yang dibutuhkan oleh React, Inertia.js, Vite, dan Tailwind CSS berdasarkan file `package.json`.

Setelah proses selesai, project siap untuk dikonfigurasi.

### Alur Setup

```text
GitHub
   ↓
git clone
   ↓
Folder project
   ↓
composer install
   ↓
Dependency Laravel/PHP
   ↓
npm install
   ↓
Dependency React/JavaScript
```

> **Catatan:** Database, file `.env`, migration, dan menjalankan aplikasi akan dijelaskan pada langkah berikutnya.

## Configure Environment

Laravel menggunakan file `.env` untuk menyimpan konfigurasi environment seperti database, application key, dan pengaturan lainnya.

### 1. Copy `.env.example`

Setelah repository berhasil di-clone, buat file `.env` dari template yang sudah disediakan:

```bash
cp .env.example .env
```

> **Windows:** Jika command di atas tidak bekerja, file `.env.example` dapat disalin secara manual menjadi `.env`.

### 2. Generate Application Key

Jalankan:

```bash
php artisan key:generate
```

Command ini akan membuat `APP_KEY` baru di dalam file `.env`.

Application key digunakan Laravel untuk kebutuhan enkripsi aplikasi.

### 3. Configure Database

Buka file `.env`, kemudian sesuaikan konfigurasi database:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=nama_database
DB_USERNAME=root
DB_PASSWORD=
```

Sesuaikan nilai berikut dengan konfigurasi MySQL pada komputer masing-masing:

- `DB_DATABASE` → nama database yang digunakan aplikasi
- `DB_USERNAME` → username MySQL
- `DB_PASSWORD` → password MySQL

Contoh konfigurasi untuk development lokal:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=spi_vidatra
DB_USERNAME=root
DB_PASSWORD=
```

> **Catatan:** Jangan memasukkan file `.env` ke repository Git. File `.env` dapat berisi informasi sensitif dan konfigurasi yang hanya berlaku untuk environment tertentu.

## Database Setup

Sebelum menjalankan migration, pastikan database MySQL sudah dibuat.

### 1. Create Database

Buat database baru melalui MySQL, phpMyAdmin, atau database management tool lainnya.

Contoh nama database:

```text
spi_vidatra
```

Nama database harus sama dengan nilai `DB_DATABASE` di file `.env`.

Contoh:

```env
DB_DATABASE=spi_vidatra
```

### 2. Run Migration

Setelah database dibuat dan konfigurasi `.env` sudah benar, jalankan:

```bash
php artisan migrate
```

Migration akan membuat tabel-tabel database yang dibutuhkan oleh aplikasi berdasarkan file migration yang tersedia di:

```text
database/migrations/
```

Jika migration berhasil, Laravel akan menampilkan daftar migration yang telah dijalankan.

### 3. Reset Database

Jika ingin menghapus seluruh tabel dan menjalankan kembali semua migration dari awal, gunakan:

```bash
php artisan migrate:fresh
```

> **Warning:** `migrate:fresh` akan menghapus seluruh tabel dalam database. Jangan gunakan command ini pada database production kecuali memang memahami konsekuensinya.

### 4. Test Database

Test memakai database MySQL terpisah bernama `spi_vidatra_test`, bukan SQLite, agar batasan MySQL (misalnya panjang nama index maksimal 64 karakter) ikut teruji. Konfigurasinya sudah diatur di `phpunit.xml` (`root` tanpa password di `127.0.0.1:3306`), jadi tidak bergantung pada `.env`.

Buat database test sekali saja:

```sql
CREATE DATABASE spi_vidatra_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Lalu jalankan test:

```bash
php artisan test --compact
```

> **Penting:** MySQL di Laragon harus menyala saat `php artisan test` dijalankan. Test menjalankan `migrate:fresh` di `spi_vidatra_test` sehingga seluruh tabelnya dihapus dan dibuat ulang; jangan arahkan `DB_DATABASE` di `phpunit.xml` ke database development.

### Database Workflow

```text
Create Database
       ↓
Configure .env
       ↓
php artisan migrate
       ↓
Database Tables
```
## Running the Application

Setelah dependency, environment, dan database selesai dikonfigurasi, aplikasi dapat dijalankan dalam mode development.

### 1. Start Laravel Development Server

Buka terminal pertama, lalu jalankan:

```bash
php artisan serve
```

Secara default, Laravel akan berjalan pada:

```text
http://127.0.0.1:8000
```

Biarkan terminal ini tetap berjalan selama development.

### 2. Start Vite Development Server

Buka terminal kedua pada folder project yang sama, lalu jalankan:

```bash
npm run dev
```

Vite akan menjalankan development server dan menangani asset frontend seperti:

- React
- Tailwind CSS
- JavaScript
- CSS

Biarkan terminal ini tetap berjalan selama development.

### 3. Open the Application

Buka browser dan akses:

```text
http://127.0.0.1:8000
```

Jika konfigurasi berhasil, aplikasi Laravel dan React akan berjalan melalui development environment.

### Development Workflow

Saat development, dua terminal biasanya perlu tetap aktif:

```text
Terminal 1
php artisan serve
        ↓
Laravel Backend
        ↓
http://127.0.0.1:8000


Terminal 2
npm run dev
        ↓
Vite Development Server
        ↓
React + Tailwind CSS
```

> **Catatan:** `php artisan serve` menjalankan aplikasi Laravel, sedangkan `npm run dev` menjalankan Vite untuk development frontend. Keduanya memiliki fungsi yang berbeda dan biasanya dijalankan secara bersamaan.

## Project Structure

Berikut adalah struktur folder utama pada starter:

```text
laravel-react-starter/
├── app/
│   ├── Http/
│   ├── Models/
│   └── Providers/
│
├── database/
│   ├── factories/
│   ├── migrations/
│   └── seeders/
│
├── public/
│
├── resources/
│   ├── css/
│   │   └── app.css
│   │
│   ├── js/
│   │   ├── components/
│   │   ├── layouts/
│   │   │   └── MainLayout.jsx
│   │   ├── pages/
│   │   │   ├── Dashboard.jsx
│   │   │   └── Users.jsx
│   │   └── app.jsx
│   │
│   └── views/
│       └── welcome.blade.php
│
├── routes/
│   └── web.php
│
├── .env
├── .env.example
├── artisan
├── composer.json
├── package.json
├── vite.config.js
└── README.md
```

### Important Directories

| Directory | Description |
|---|---|
| `app/` | Backend application code Laravel |
| `app/Http/` | Controllers, middleware, dan request handling |
| `app/Models/` | Model untuk berinteraksi dengan database |
| `database/migrations/` | Definisi struktur tabel database |
| `database/seeders/` | Data awal atau dummy data |
| `public/` | File yang dapat diakses secara langsung oleh browser |
| `resources/css/` | File CSS dan konfigurasi styling |
| `resources/js/` | Source code React |
| `resources/js/components/` | Komponen React yang reusable |
| `resources/js/layouts/` | Layout utama aplikasi |
| `resources/js/pages/` | Halaman-halaman React |
| `resources/views/` | Blade views Laravel |
| `routes/` | Definisi route Laravel |
| `.env` | Konfigurasi environment lokal |
| `.env.example` | Template konfigurasi environment |
| `composer.json` | Dependency dan konfigurasi PHP |
| `package.json` | Dependency dan konfigurasi JavaScript |
| `vite.config.js` | Konfigurasi Vite |

### Frontend Structure

Source code React berada di:

```text
resources/js/
```

Strukturnya menggunakan pembagian sederhana:

```text
resources/js/
├── components/
├── layouts/
├── pages/
└── app.jsx
```

**`components/`**

Digunakan untuk komponen UI yang dapat digunakan kembali.

Contoh:

```text
Button.jsx
Modal.jsx
Table.jsx
Navbar.jsx
```

**`layouts/`**

Digunakan untuk layout yang digunakan oleh beberapa halaman.

Contoh:

```text
MainLayout.jsx
```

**`pages/`**

Digunakan untuk halaman aplikasi.

Contoh:

```text
Dashboard.jsx
Users.jsx
```

**`app.jsx`**

Merupakan entry point utama React. File ini menangani inisialisasi React, routing, dan rendering aplikasi.

> **Catatan:** Struktur ini sengaja dibuat sederhana. Ketika aplikasi berkembang, folder dan arsitektur dapat dikembangkan sesuai kebutuhan tanpa harus mengubah fondasi starter secara keseluruhan.

## React Pages & Routing

Starter ini menggunakan React Router untuk menangani navigasi antar halaman.

Routing React didefinisikan di:

```text
resources/js/app.jsx
```

### 1. Create a New Page

Untuk membuat halaman baru, buat file `.jsx` di:

```text
resources/js/pages/
```

Contoh membuat halaman `Products`:

```text
resources/js/pages/Products.jsx
```

Isi file:

```jsx
export default function Products() {
    return (
        <div>
            <h1 className="text-2xl font-semibold">Products</h1>
            <p className="mt-2 text-gray-600">
                Product management page.
            </p>
        </div>
    );
}
```

### 2. Import the Page

Buka:

```text
resources/js/app.jsx
```

Tambahkan import:

```jsx
import Products from './pages/Products';
```

### 3. Add the Route

Di dalam `<Routes>`, tambahkan:

```jsx
<Route path="/products" element={<Products />} />
```

Contoh:

```jsx
<Routes>
    <Route path="/dashboard" element={<Dashboard />} />
    <Route path="/users" element={<Users />} />
    <Route path="/products" element={<Products />} />
    <Route path="/" element={<Navigate to="/dashboard" replace />} />
</Routes>
```

Halaman tersebut sekarang dapat diakses melalui:

```text
/products
```

Dengan Laravel development server aktif, buka:

```text
http://127.0.0.1:8000/products
```

### 4. Add Navigation

Jika halaman perlu ditampilkan pada sidebar, tambahkan `Link` pada:

```text
resources/js/layouts/MainLayout.jsx
```

Contoh:

```jsx
<Link
    to="/products"
    className="block px-4 py-2 mt-1 rounded hover:bg-gray-100"
>
    Products
</Link>
```

### Page Creation Workflow

```text
Create Page
    ↓
resources/js/pages/Products.jsx
    ↓
Import Page
    ↓
resources/js/app.jsx
    ↓
Add Route
    ↓
Add Navigation
    ↓
/products
```

> **Catatan:** Gunakan `Link` dari React Router untuk navigasi antar halaman React. Hindari menggunakan `<a href="">` untuk navigasi internal karena dapat menyebabkan browser melakukan full page reload.

## Laravel Artisan Commands

Laravel menyediakan Artisan CLI untuk menjalankan berbagai perintah development, seperti membuat controller, model, migration, menjalankan server, dan mengelola database.

### Run Development Server

```bash
php artisan serve
```

Menjalankan Laravel development server.

### Clear Application Cache

```bash
php artisan optimize:clear
```

Membersihkan berbagai cache Laravel seperti configuration, route, view, dan application cache.

### Create Controller

```bash
php artisan make:controller ProductController
```

Membuat controller baru di:

```text
app/Http/Controllers/
```

Untuk membuat resource controller:

```bash
php artisan make:controller ProductController --resource
```

Resource controller menyediakan method standar untuk operasi CRUD:

```text
index()
create()
store()
show()
edit()
update()
destroy()
```

### Create Model

```bash
php artisan make:model Product
```

Membuat model baru di:

```text
app/Models/
```

Untuk membuat model sekaligus migration:

```bash
php artisan make:model Product -m
```

### Create Migration

```bash
php artisan make:migration create_products_table
```

Membuat file migration baru di:

```text
database/migrations/
```

### Run Migration

```bash
php artisan migrate
```

Menjalankan migration yang belum dijalankan.

### Rollback Migration

```bash
php artisan migrate:rollback
```

Membatalkan batch migration terakhir.

### Reset and Re-run Migration

```bash
php artisan migrate:fresh
```

Menghapus seluruh tabel dan menjalankan seluruh migration dari awal.

> **Warning:** Command ini akan menghapus data dalam database. Jangan digunakan pada production tanpa memahami konsekuensinya.

### Create Seeder

```bash
php artisan make:seeder ProductSeeder
```

Membuat seeder baru di:

```text
database/seeders/
```

### Run Database Seeder

```bash
php artisan db:seed
```

Menjalankan database seeder.

### List Available Routes

```bash
php artisan route:list
```

Menampilkan seluruh route Laravel yang terdaftar.

### List Available Artisan Commands

```bash
php artisan list
```

Menampilkan seluruh command Artisan yang tersedia.

### Common Artisan Workflow

Contoh ketika membuat fitur baru:

```text
Create Model
    ↓
php artisan make:model Product -m
    ↓
Create Migration
    ↓
Edit Migration
    ↓
php artisan migrate
    ↓
Create Controller
    ↓
php artisan make:controller ProductController --resource
    ↓
Implement Application Logic
```

> **Tip:** Gunakan `php artisan list` atau `php artisan help <command>` jika ingin melihat opsi lengkap dari sebuah command.

## NPM Commands

Project ini menggunakan npm untuk mengelola dependency dan menjalankan proses development frontend.

### Install Dependencies

```bash
npm install
```

Menginstall seluruh dependency yang tercantum di `package.json`.

Command ini biasanya dijalankan setelah:

- pertama kali clone repository
- dependency berubah
- `package.json` diperbarui

### Start Vite Development Server

```bash
npm run dev
```

Menjalankan Vite development server.

Vite akan menangani proses development untuk:

- React
- JavaScript
- CSS
- Tailwind CSS

Biarkan command ini tetap berjalan selama development.

### Build for Production

```bash
npm run build
```

Membuat production build dari asset frontend.

Hasil build akan berada di:

```text
public/build/
```

Build ini digunakan ketika aplikasi akan dipersiapkan untuk production.

### Check Installed Dependencies

```bash
npm list --depth=0
```

Menampilkan dependency utama yang terinstall pada project.

### Update Dependencies

Untuk memperbarui dependency berdasarkan konfigurasi `package.json`, gunakan:

```bash
npm update
```

> **Catatan:** Hindari menjalankan update dependency secara sembarangan pada project production. Perubahan versi package dapat menyebabkan perubahan behavior atau compatibility issue.

### Common NPM Workflow

Saat pertama kali menjalankan project:

```text
Clone Repository
       ↓
npm install
       ↓
npm run dev
       ↓
Development
```

Saat menyiapkan frontend untuk production:

```text
Development
       ↓
npm run build
       ↓
public/build/
       ↓
Production
```

## Deploy

Syarat server untuk modul berkas (US-09 sampai US-11). Server uji coba dipakai bersama SIGAP Vidatra (NF-08).

### Ekstensi PHP

`fileinfo` dan `zip` wajib ada (dicek `composer install`). Di Ubuntu: `sudo apt install php8.3-zip`; `fileinfo` sudah bawaan PHP.

### Penyimpanan berkas

- Berkas disimpan di disk `berkas` (`storage/app/berkas`), di luar `public/`, dengan nama UUID. Pastikan folder ini milik pengguna sistem PHP-FPM aplikasi ini dan tidak bisa dibaca pengguna SIGAP.
- Berkas terinfeksi dipindah ke `storage/app/berkas/karantina/`.
- Jangan membuat symlink atau alias Nginx ke `storage/app/berkas`. Isi berkas hanya disajikan lewat signed URL aplikasi.

### Kunci enkripsi berkas Rahasia (US-12)

Isi berkas berlabel Rahasia dan semua berkas di bawah folder Rahasia dienkripsi AES-256-GCM dengan kunci terpisah dari `APP_KEY`. Kunci disimpan di luar folder aplikasi agar tidak ikut cadangan.

```env
BERKAS_KEY_PATH=/etc/spi-vidatra/berkas-rahasia.key
```

Buat sekali saat pemasangan, sebagai pengguna sistem aplikasi (`spi`):

```bash
sudo install -d -o spi -g spi -m 0700 /etc/spi-vidatra
sudo -u spi php artisan berkas:buat-kunci
```

Perintah ini membuat berkas kunci dengan hak 0400 dan tidak pernah menimpa kunci yang sudah ada. Salin isi kunci ke tempat aman yang dipegang Dewan Pengawas, terpisah dari cadangan server. **Tanpa kunci ini, berkas Rahasia tidak bisa dibuka lagi.**

Selama kunci belum terpasang, aplikasi menolak mengunggah dan membuka berkas Rahasia, mengubah label ke atau dari Rahasia, memindah folder ke dalam atau keluar dari induk Rahasia, dan memulihkan versi berkas Rahasia. Berkas lain tetap bisa dipakai.

Jika ada berkas Rahasia yang diunggah sebelum fitur enkripsi aktif, jalankan sekali (job berjalan di queue worker):

```bash
php artisan berkas:enkripsi-rahasia
```

Di lokal, `php artisan berkas:buat-kunci` membuat `storage/berkas-rahasia.key` (sudah diabaikan Git).

### Batas unggahan

`.env`:

```env
BERKAS_MAX_SIZE_MB=50
BERKAS_SCANNER=clamav
CLAMAV_SOCKET=unix:///var/run/clamav/clamd.ctl
CLAMAV_TIMEOUT=30
```

`BERKAS_SCANNER=lokal` hanya untuk `APP_ENV=local`; aplikasi menolak memakainya di server.

Nginx dan PHP harus menerima berkas sebesar batas unggah:

```nginx
client_max_body_size 55M;
```

```ini
upload_max_filesize = 50M
post_max_size = 55M
```

### ClamAV (clamd)

ClamAV dipakai bersama SIGAP, jadi batas di `/etc/clamav/clamd.conf` harus **minimal sebesar batas unggah terbesar dari semua aplikasi yang memakainya**. SIGAP menerima video sampai 100 MB, sehingga:

```conf
StreamMaxLength 105M
MaxFileSize 105M
MaxScanSize 105M
AlertEncryptedArchive yes
```

Lalu `sudo systemctl restart clamav-daemon`. Jika batas ini lebih kecil dari berkas yang diunggah, clamd membalas `INSTREAM size limit exceeded` dan berkas tetap berstatus **Menunggu pindai** (tidak pernah dianggap bersih), sehingga tidak bisa dibuka atau diunduh.

ZIP bersandi (Rancangan r2 Bagian 6.4, P6): aplikasi menolak ZIP yang entrinya bersandi saat validasi unggah, juga ZIP yang berisi lebih dari 10.000 entri atau lebih dari 100 MB setelah diekstrak (`berkas.zip_max_entries`, `berkas.zip_max_uncompressed_mb`; keduanya tidak boleh melebihi `MaxFiles` dan `MaxScanSize` di atas agar seluruh isi ZIP terpindai). ZIP bersandi yang tersembunyi di dalam ZIP lain hanya terlihat oleh clamd, jadi `AlertEncryptedArchive yes` wajib: clamd melaporkannya sebagai `Heuristics.Encrypted.Zip` dan berkas dikarantina. Skrip deploy Langkah 6 harus memeriksa baris ini. Karena clamd dipakai bersama, opsi ini juga berlaku untuk unggahan SIGAP.

### Salinan log harian ke Shared Drive dan hash ujung rantai (US-25, F-20)

Setiap hari pukul 00.15 WITA, `log:salin-harian` memverifikasi rantai log audit, menulis log hari sebelumnya ke `storage/app/log-harian/` (disimpan 30 hari untuk dicoba ulang), mengunggahnya ke folder Shared Drive, lalu mengirim hash ujung rantai ke alamat Dewan Pengawas di luar domain yayasan. Kegagalan apa pun dicatat di log audit dan diperingatkan ke Dewan Pengawas dan tim SPI. Jalankan manual dengan `php artisan log:salin-harian --tanggal=YYYY-MM-DD`; periksa rantai kapan saja dengan `php artisan log:verifikasi`.

**Penyiapan service account (sekali, oleh Admin IT bersama Dewan Pengawas):**

1. Di Google Cloud Console, project Vidatra Internal Apps: aktifkan **Google Drive API**.
2. Buat service account, misalnya `salin-log-spi`, tanpa peran di project. Di tab **Keys**, buat kunci JSON dan unduh sekali.
3. Di Google Drive, buat **Shared Drive** khusus, misalnya "Log Audit SPI", dengan Dewan Pengawas sebagai **Pengelola** (Manager). Buat folder di dalamnya dan catat ID folder dari URL (`https://drive.google.com/drive/folders/<ID>`).
4. Tambahkan surel service account ke Shared Drive dengan peran **Kontributor** (Contributor), bukan Pengelola atau Pengelola konten. Kontributor bisa menambah berkas tetapi tidak bisa menghapusnya, sehingga server tidak bisa menghapus salinan yang sudah terkirim.
5. Salin berkas kunci ke server di luar folder proyek, milik pengguna aplikasi, hanya bisa dibaca pemiliknya:

   ```bash
   sudo install -d -o spi -g spi -m 0500 /etc/spi-vidatra
   sudo install -o spi -g spi -m 0400 salin-log-spi.json /etc/spi-vidatra/drive-log.json
   shred -u salin-log-spi.json
   ```

   Jangan pernah meng-commit berkas kunci atau menyimpannya di folder proyek.
6. Isi `.env` server:

   ```dotenv
   LOG_DRIVE_CREDENTIALS_PATH=/etc/spi-vidatra/drive-log.json
   LOG_DRIVE_FOLDER_ID=<ID folder>
   ```

   Selama salah satu kosong, unggah dilewati dan H-11 menampilkan "belum dikonfigurasi".

**Penerima hash ujung rantai:** disimpan di basis data. `LOG_HASH_RECIPIENTS` (alamat di luar domain, pisahkan koma) hanya isi awal saat daftar masih kosong. Perubahan berikutnya diajukan Super Admin di panel (`/panel/penerima-hash-log`) dan berlaku setelah disetujui Ketua Dewan Pengawas di H-09; alamat lama dan baru diberi tahu saat diajukan dan saat berlaku. Daftar penerima tercantum di setiap surel harian dan di log audit. Surel membutuhkan pengirim surel (bagian Surel notifikasi di bawah) dan queue worker untuk pemberitahuan perubahan.

### Reset darurat akun (r2 6.8 butir 7)

Bila persetujuan di H-09 tidak bisa dipakai (misalnya Ketua dan anggota Dewan Pengawas tidak bisa masuk), reset 2FA atau nonaktifkan akun dilakukan dua orang di server:

```bash
php artisan akun:reset-darurat <surel-akun> --2fa        # hapus 2FA dan keluarkan semua sesi
php artisan akun:reset-darurat <surel-akun> --nonaktif   # nonaktifkan, cabut semua peran, keluarkan semua sesi
```

- Admin IT menjalankannya lewat SSH, lalu mengetik surel dan kode 2FA miliknya. Seorang anggota Dewan Pengawas yang hadir mengetik sendiri surel dan kode 2FA atau kode cadangannya. Kode diketik di input tersembunyi, jadi tidak masuk riwayat shell maupun log.
- Akun yang direset tidak boleh akun Admin IT atau anggota Dewan Pengawas yang hadir. Perintah menolak dijalankan tanpa terminal interaktif, dan terkunci 15 menit setelah 3 kegagalan.
- Hasilnya dicatat di log audit (kedua orang, pengguna OS, dan host) dan log aplikasi, lalu diperingatkan otomatis ke Dewan Pengawas dan tim SPI.
- Bila tidak ada anggota Dewan Pengawas yang bisa membuktikan diri dengan kode, ikuti prosedur segel root di Rancangan r2 6.8.

### Ghostscript (baca saja ber-watermark, US-21)

Laporan yang dibagikan ke Pengurus Yayasan, PIC Unit, dan Peninjau Tamu dibaca per halaman sebagai gambar ber-watermark. Halaman PDF dirender oleh program Ghostscript (bukan paket composer), lalu diberi watermark dengan ekstensi GD.

- Ubuntu: `sudo apt install ghostscript php8.3-gd`, lalu `GHOSTSCRIPT_PATH=gs` di `.env` (atau path lengkap, misalnya `/usr/bin/gs`). Skrip deploy Langkah 6 wajib memeriksa `gs --version` dan memasangnya bila belum ada. Ghostscript dipanggil langsung oleh aplikasi, jadi pengaturan PDF ImageMagick milik SIGAP tidak perlu diubah.
- Windows/Laragon: pasang Ghostscript, lalu isi path `gswin64c.exe` dalam **tanda kutip tunggal**, misalnya `GHOSTSCRIPT_PATH='C:\Program Files\gs\gs10.08.0\bin\gswin64c.exe'`. Tanda kutip ganda membuat backslash dibaca sebagai escape dan `.env` gagal dibaca.
- Ghostscript dijalankan dengan `-dSAFER`, hanya untuk halaman yang diminta, 110 dpi, dan dihentikan setelah 20 detik (`config/berkas.php`, `read_only`). Isi berkas Rahasia didekripsi sementara ke `storage/app/baca-saja/` dan langsung dihapus setelah render; folder ini harus milik pengguna PHP-FPM aplikasi ini saja.
- Bila Ghostscript tidak ada, halaman baca saja menampilkan pesan dan log aplikasi mencatat `Ghostscript tidak ditemukan di "..."`.

### Queue worker

Pemindaian antivirus berjalan lewat antrean. Tanpa worker, semua berkas tetap **Menunggu pindai**. Jalankan worker dengan Supervisor:

```bash
php artisan queue:work --tries=5 --timeout=60
```

Batas waktu worker (`--timeout`) harus lebih kecil dari `retry_after` koneksi antrean (90 detik).

Enkripsi ulang berkas saat label berubah (US-12) juga berjalan lewat worker yang sama.

**Jalankan ulang worker di setiap deploy.** Worker memuat kode sekali saat mulai, jadi setelah `git pull` worker lama tetap menjalankan kode lama dan bisa melewatkan job baru, misalnya enkripsi ulang berkas yang labelnya diubah ke Rahasia. Skrip deploy (Langkah 6) wajib menjalankan, setelah `migrate --force`:

```bash
php artisan queue:restart
```

Supervisor lalu menyalakan worker baru dengan kode terbaru. Selama enkripsi ulang belum selesai, H-05 dan H-06 menampilkan **Menunggu enkripsi** atau **Menunggu dekripsi**; akses tetap mengikuti label baru.

### Surel notifikasi (US-30)

Setiap notifikasi di aplikasi juga dikirim lewat surel dari `noreply-spi@vidatra.sch.id`, termasuk pengingat tenggat H-3 dan hari-H, eskalasi, berbagi, pengajuan, dan peringatan aksi sensitif. Notifikasi di aplikasi langsung tersimpan; surelnya lewat antrean setelah aksinya selesai, jadi **butuh queue worker** di atas. Surel yang gagal dicoba ulang 3 kali (jeda 1 lalu 10 menit) tanpa menggagalkan aksinya, lalu masuk tabel `failed_jobs` dan log aplikasi (`Notifikasi gagal terkirim.`). Kirim ulang dengan `php artisan queue:retry all`.

Untuk objek Rahasia, surel hanya berisi "Ada pembaruan pada dokumen Rahasia di Folder Kerja SPI." dan tautan, tanpa nama berkas, judul, penugasan, atau alasan. Tautan surel membuka notifikasinya di aplikasi (`/notifikasi/{id}/buka`), yang memeriksa hak pengguna saat diklik. Tautan dibentuk dari `APP_URL`, jadi isi `APP_URL=https://spi.vidatra.sch.id` di server.

Di lokal dan tes, `MAIL_MAILER=log` (surel ditulis ke `storage/logs/laravel.log`). Jangan simpan kredensial surel di repo.

**Penyiapan di server** (dikerjakan admin Google Workspace yayasan):

1. Di Google Admin Console, buat pengguna `noreply-spi@vidatra.sch.id` (Direktori > Pengguna). Akun ini hanya alamat pengirim: tidak dipakai login aplikasi dan tidak butuh sandi aplikasi. Bila ada surel balasan yang masuk, atur penerusan atau balasan otomatis "surel otomatis, jangan dibalas" di akun itu.
2. Buka Aplikasi > Google Workspace > Gmail > Pemilihan rute (Routing) > **Layanan relay SMTP**, lalu Tambahkan:
   - Pengirim yang diizinkan: **Hanya alamat di domain saya**.
   - Autentikasi: centang **Hanya terima surel dari alamat IP yang ditentukan**, isi IP publik VPS (`srv1.vidatra.sch.id`). Jangan centang autentikasi SMTP, karena aplikasi tidak menyimpan sandi.
   - Enkripsi: centang **Wajibkan enkripsi TLS**.
   - Simpan. Perubahan bisa butuh hingga 24 jam untuk berlaku.
3. Isi `.env` server:

   ```dotenv
   APP_URL=https://spi.vidatra.sch.id
   MAIL_MAILER=smtp
   MAIL_SCHEME=smtp
   MAIL_HOST=smtp-relay.gmail.com
   MAIL_PORT=587
   MAIL_USERNAME=null
   MAIL_PASSWORD=null
   MAIL_EHLO_DOMAIN=vidatra.sch.id
   MAIL_FROM_ADDRESS="noreply-spi@vidatra.sch.id"
   MAIL_FROM_NAME="Folder Kerja SPI"
   ```

   Port 587 memakai STARTTLS. `MAIL_EHLO_DOMAIN` wajib: relay Google menolak sapaan EHLO dengan nama host VPS atau `localhost`.
4. Jalankan `php artisan config:cache` lalu `php artisan queue:restart`.
5. Uji kirim dari server ke alamat Anda sendiri:

   ```bash
   php artisan tinker --execute 'Illuminate\Support\Facades\Mail::raw("Uji surel Folder Kerja SPI.", fn ($message) => $message->to("alamat-anda@vidatra.sch.id")->subject("Uji surel"));'
   ```

   Surel harus tiba dari `noreply-spi@vidatra.sch.id`. Galat `550 5.7.0 Mail relay denied` berarti IP VPS belum diizinkan di langkah 2 atau perubahannya belum berlaku; `530 5.7.0 Must issue a STARTTLS command first` berarti `MAIL_SCHEME`/`MAIL_PORT` salah. Setelah itu picu satu notifikasi sungguhan (misalnya buat permintaan dokumen uji) dan pastikan surelnya tiba lewat worker.

### Scheduler

Tugas terjadwal:

- `log:ingatkan-tinjauan-google` pada 1 Januari, April, Juli, dan Oktober pukul 08.00 WITA: pengingat ke Dewan Pengawas untuk meninjau log admin Google dan mencatat hasilnya di H-11 (US-27).
- `log:salin-harian` setiap hari pukul 00.15 WITA: salinan log ke Shared Drive dan hash ujung rantai ke Dewan Pengawas (US-25).
- `persetujuan:batalkan-kedaluwarsa` setiap jam: pengajuan H-09 yang tidak diputuskan dalam 7 hari dibatalkan, dicatat, dan pengajunya diberi tahu (US-22).
- `berbagi:akhiri-kedaluwarsa` setiap hari pukul 00.05 WITA: share yang lewat tanggal kedaluwarsanya ditandai Kedaluwarsa dan dicatat di log audit (US-19). Akses sendiri sudah berhenti saat tanggalnya lewat; perintah ini bisa dijalankan manual.
- `berkas:periksa-enkripsi` setiap 5 menit: berkas yang isinya belum mengikuti label lebih dari 10 menit (misalnya karena worker mati atau masih kode lama) dijadwalkan ulang, dicatat di log audit (`berkas.enkripsi_dijadwalkan_ulang`) dan log aplikasi (US-12). Jika peringatan ini sering muncul, periksa queue worker.
- `permintaan:periksa-salinan` setiap 15 menit: salinan slot Diterima ke "04 Bukti Unit" yang tertahan dijadwalkan ulang (US-17).
- `permintaan:kirim-pengingat` setiap hari pukul 07.00 WITA: pengingat tenggat H-3 (3 hari kerja) dan hari-H ke PIC unit, di aplikasi dan lewat surel (US-18, US-30).
- `permintaan:eskalasi` dan `tindak-lanjut:eskalasi` pada hari kerja pukul 07.00 WITA: slot dan tindak lanjut yang melewati tenggat Piagam diteruskan ke Dewan Pengawas (F-21).

Tambahkan cron untuk pengguna `spi`:

```cron
* * * * * cd /path/ke/spi-vidatra && php artisan schedule:run >> /dev/null 2>&1
```

Di lokal: `php artisan schedule:work`.

## Git Workflow

Project ini menggunakan Git untuk version control dan GitHub sebagai remote repository.

### Check Git Status

Sebelum melakukan perubahan atau commit, cek status repository:

```bash
git status
```

Command ini menunjukkan:

- file yang berubah
- file baru
- file yang belum di-track
- branch yang sedang digunakan

### Create a New Branch

Untuk mengembangkan fitur baru, buat branch:

```bash
git checkout -b feature/nama-fitur
```

Contoh:

```bash
git checkout -b feature/inventory
```

Gunakan nama branch yang menggambarkan pekerjaan yang sedang dilakukan.

Contoh:

```text
feature/inventory
feature/attendance
feature/user-management
fix/login-error
```

### Add Changes

Setelah selesai melakukan perubahan:

```bash
git add .
```

Command ini memasukkan seluruh perubahan ke staging area.

Untuk melihat kembali perubahan yang akan di-commit:

```bash
git status
```

### Commit Changes

Buat commit dengan message yang menjelaskan perubahan:

```bash
git commit -m "feat: add inventory module"
```

Contoh commit message:

```text
feat: add user management
fix: resolve login validation
refactor: simplify dashboard component
docs: update README
style: improve sidebar layout
```

### Push Branch

Kirim branch ke GitHub:

```bash
git push -u origin feature/nama-fitur
```

Contoh:

```bash
git push -u origin feature/inventory
```

### Pull Latest Changes

Sebelum mulai bekerja, ambil perubahan terbaru dari remote repository:

```bash
git pull
```

### Switch Branch

Untuk berpindah branch:

```bash
git checkout main
```

atau:

```bash
git checkout feature/inventory
```

### View Commit History

Untuk melihat riwayat commit:

```bash
git log --oneline
```

### Recommended Development Workflow

Gunakan workflow berikut ketika mengembangkan fitur:

```text
Update local repository
        ↓
git pull
        ↓
Create feature branch
        ↓
git checkout -b feature/nama-fitur
        ↓
Develop
        ↓
Test
        ↓
git status
        ↓
git add .
        ↓
git commit -m "feat: ..."
        ↓
git push
        ↓
Create Pull Request
        ↓
Code Review
        ↓
Merge to main
```

### Simple Workflow for Personal Development

Jika repository digunakan sendiri tanpa Pull Request, workflow dapat dibuat lebih sederhana:

```text
git pull
   ↓
Develop
   ↓
Test
   ↓
git add .
   ↓
git commit -m "feat: ..."
   ↓
git push
```

> **Tip:** Hindari melakukan commit langsung ke `main` ketika mengembangkan fitur besar. Gunakan feature branch agar perubahan dapat diuji dan ditinjau terlebih dahulu.
