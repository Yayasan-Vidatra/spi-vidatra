# Folder Kerja SPI Vidatra

Ruang kerja dokumen tertutup untuk Satuan Pengawas Internal (SPI) Yayasan Vidatra, di `spi.vidatra.sch.id`. Dipakai untuk menyimpan dokumen penugasan audit, meminta dokumen ke unit (SD YPVDP, SMP YPVDP, SMA YPVDP, Pelaksana Harian (Yayasan)), membagikan laporan sesuai peran, dan mencatat setiap akses di log audit.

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

Server Ubuntu 24.04 `srv1.vidatra.sch.id` dipakai bersama SIGAP Vidatra (NF-08, Rancangan r2 6.6). Pemasangan memakai dua skrip di `deploy/`: `install.sh` sekali dengan sudo, lalu `update.sh` sebagai pengguna `spi` di setiap deploy. Urutan lengkap sampai peluncuran ada di [Urutan peluncuran](#urutan-peluncuran). Subbagian sesudahnya menjelaskan tiap komponen.

### Pemasangan pertama (`deploy/install.sh`)

Dijalankan Admin IT dengan akun sudo atas nama sendiri (r2 6.8 butir 6), dari salinan repositori mana pun:

```bash
sudo LETSENCRYPT_EMAIL=admin-it@vidatra.sch.id bash deploy/install.sh
```

Skrip aman dijalankan ulang; yang sudah ada dilewati. Yang dikerjakan:

- **Paket** yang belum ada dipasang lewat apt: Nginx, PHP 8.3 (FPM, CLI, dan ekstensi mysql, gd, mbstring, xml, zip, bcmath, intl, curl, redis), MySQL (hanya bila belum ada), Redis, ClamAV, Ghostscript, restic, rclone, Supervisor, Certbot, Composer. Paket yang sudah terpasang untuk SIGAP tidak diubah. Node.js 20+ harus sudah ada (paket `nodejs` Ubuntu 24.04 masih versi 18); skrip berhenti dengan petunjuk bila belum.
- **MySQL 8 wajib, bukan MariaDB:** `cadangan:jalankan` memakai `mysqldump --set-gtid-purged=OFF`, yang hanya ada di klien MySQL. Skrip berhenti dengan pesan jelas bila mendeteksi MariaDB atau versi MySQL selain 8.
- **Pemeriksaan bagian bersama, tanpa mengubahnya:** baris ClamAV di bawah (`StreamMaxLength`, `MaxFileSize`, `MaxScanSize` 105M, `AlertEncryptedArchive yes`, soket bisa dipakai `spi`), Redis memakai `requirepass` dan nomor basis data SPI (`REDIS_DB=4`, `REDIS_CACHE_DB=5`; ganti dengan `REDIS_DB_NUMBER`/`REDIS_CACHE_DB_NUMBER`) tidak dipakai SIGAP (dibaca dari `SIGAP_ENV`, bawaan `/var/www/sigap/.env`), dan MySQL hanya mendengar di 127.0.0.1. Yang belum sesuai dicetak di akhir untuk diatur bersama pengelola SIGAP.
- **Pengguna sistem `spi`** tanpa sudo. Folder `/var/www/spi-vidatra` milik `spi` dengan grup `www-data` (mode 2750) agar Nginx bisa membaca `public/` dan pengguna lain, termasuk SIGAP, tidak bisa masuk; `storage/` hanya untuk `spi` (0700). `/etc/spi-vidatra` (0700, milik `spi`) untuk kunci enkripsi, berkas service account, konfigurasi rclone, dan sandi restic.
- **Kode** di-clone sebagai `spi` lewat deploy key GitHub. Pada jalan pertama skrip membuat kunci SSH `spi`, mencetak kunci publiknya, dan berhenti; tambahkan sebagai Deploy key **tanpa izin tulis** di Settings > Deploy keys repositori, lalu jalankan ulang.
- **MySQL:** basis data `spi_vidatra` dan pengguna `spi@localhost` dengan sandi acak (ditulis ke `.env`), hak penuh hanya di `spi_vidatra` dan basis data uji pulihkan `spi_vidatra_uji_pulih`.
- **`.env` awal** (0600) dari `.env.example` dengan `APP_ENV=staging` untuk UAT, `APP_DEBUG=false`, HTTPS, Redis untuk antrean dan cache, ClamAV, dan jalur di `/etc/spi-vidatra`. `composer install --no-dev` dan `APP_KEY` dibuat.
- **Pool PHP-FPM `spi-vidatra`** (`/etc/php/8.3/fpm/pool.d/spi-vidatra.conf`) dengan pengguna `spi`, `open_basedir` ke folder aplikasi dan `/etc/spi-vidatra`, folder sementara di `storage/tmp` (bukan `/tmp` bersama), `disable_functions` (exec, passthru, shell_exec, system, popen, pcntl_exec; `proc_open` tetap untuk Ghostscript), upload 50M/post 55M, dan OPcache yang memeriksa ulang berkas setiap 2 detik (lihat bagian berikut). Menambah pool membutuhkan satu `reload` PHP-FPM saat pemasangan; reload itu halus dan tidak mengubah pool SIGAP.
- **Vhost Nginx** `spi.vidatra.sch.id` dengan `client_max_body_size 55M`, `X-Robots-Tag: noindex`, dan Let's Encrypt lewat Certbot (A record harus sudah mengarah ke server). Header keamanan lain (CSP, HSTS, X-Frame-Options) dikirim aplikasi; `public/robots.txt` menolak semua mesin pencari.
- **Worker Supervisor** `spi-vidatra-worker` dan **cron** `/etc/cron.d/spi-vidatra` untuk scheduler, keduanya sebagai `spi`.

### Pembaruan (`deploy/update.sh`) dan OPcache

```bash
sudo -u spi bash /var/www/spi-vidatra/deploy/update.sh
```

Skrip berjalan sebagai `spi` tanpa sudo dan tanpa reload PHP-FPM: mode pemeliharaan, `git merge --ff-only origin/main` (menolak bila ada perubahan lokal di server), `composer install --no-dev`, `npm ci` dan build aset, `migrate --force`, `db:seed --force`, `optimize` dan `filament:optimize`, `queue:restart`, keluar dari mode pemeliharaan, lalu `sistem:cek-produksi`. Bila satu langkah gagal, aplikasi tetap dalam mode pemeliharaan sampai diperbaiki dan `php artisan up` dijalankan. Bila kode sudah terbaru, skrip berhenti tanpa mengubah apa pun (`FORCE=1` untuk tetap menjalankan).

**Data referensi (`db:seed --force`).** Instalasi baru tidak bisa dipakai tanpa data referensi dari `DatabaseSeeder`, jadi `update.sh` menjalankannya di setiap deploy. Semua seeder aman dijalankan ulang dan tidak menimpa perubahan dari H-13:

- Peran: `updateOrCreate` per slug. Peran dan kewajiban 2FA-nya hanya diatur di seeder, tidak bisa diubah dari panel.
- Unit, templat subfolder, dan pernyataan kerahasiaan: hanya diisi bila tabelnya masih kosong, karena ketiganya diubah (dan unit serta templat bisa dihapus) di H-13.
- Bidang bawaan per unit: hanya dibuat untuk unit yang belum punya bidang, karena bidang diganti nama dan dihapus di halaman Bidang PIC (H-18).
- Hari libur: hanya diisi untuk tahun yang belum punya satu pun hari libur. Tahun baru yang ditambahkan ke `HolidaySeeder` ikut masuk, tetapi hari libur tahun berjalan yang diubah atau dihapus di H-13 tidak dimunculkan lagi.
- Folder umum ("Regulasi dan Pedoman", "Templat"): dibuat bila folder tingkat atas bernama itu belum ada.

`DemoAccountSeeder` tidak termasuk dan tidak pernah dijalankan oleh skrip deploy.

**Trade-off OPcache.** Pool SPI memakai `opcache.validate_timestamps=1` dan `opcache.revalidate_freq=2`, hanya di pool ini; pool SIGAP tidak disentuh. Dengan begitu deploy tidak membutuhkan sudo untuk me-reload PHP-FPM, sesuai r2 6.8 butir 6 (aplikasi di-deploy lewat akun tanpa hak sudo).

- Kelebihan: pengguna `spi` cukup untuk deploy; tidak ada reload yang ikut menyentuh proses SIGAP; perubahan kode terbaca otomatis paling lambat 2 detik.
- Kekurangan: PHP memeriksa waktu ubah berkas paling sering tiap 2 detik per berkas (beban kecil untuk 30 pengguna bersamaan); selama sampai 2 detik setelah `php artisan up`, satu proses PHP-FPM bisa masih memakai sebagian bytecode lama bersama berkas baru, yang terburuk menghasilkan galat 500 sekali pada permintaan di jendela itu. Mode pemeliharaan selama `git merge` sampai `optimize` mempersempit jendela ini. Bytecode lama tidak dibuang sampai memori OPcache penuh, lalu OPcache memulai ulang sendiri.
- Bila suatu saat butuh pergantian yang benar-benar atomik, pilihannya `opcache.validate_timestamps=0` dengan reload PHP-FPM lewat sudo terbatas (sudoers untuk satu perintah), yang berarti `spi` mendapat hak sudo.

### Ekstensi PHP

`fileinfo` dan `zip` wajib ada (dicek `composer install`). `deploy/install.sh` memasang `php8.3-zip` dan ekstensi lain yang dibutuhkan bila belum ada; `fileinfo` sudah bawaan PHP.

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

ZIP bersandi (Rancangan r2 Bagian 6.4, P6): aplikasi menolak ZIP yang entrinya bersandi saat validasi unggah, juga ZIP yang berisi lebih dari 10.000 entri atau lebih dari 100 MB setelah diekstrak (`berkas.zip_max_entries`, `berkas.zip_max_uncompressed_mb`; keduanya tidak boleh melebihi `MaxFiles` dan `MaxScanSize` di atas agar seluruh isi ZIP terpindai). ZIP bersandi yang tersembunyi di dalam ZIP lain hanya terlihat oleh clamd, jadi `AlertEncryptedArchive yes` wajib: clamd melaporkannya sebagai `Heuristics.Encrypted.Zip` dan berkas dikarantina. Karena clamd dipakai bersama, opsi ini juga berlaku untuk unggahan SIGAP. `deploy/install.sh` memeriksa keempat baris ini dan mencetak yang belum ada; skrip tidak mengubah `clamd.conf` karena dipakai SIGAP.

### Salinan log harian ke Shared Drive dan hash ujung rantai (US-25, F-20)

Setiap hari pukul 00.15 WITA, `log:salin-harian` memverifikasi rantai log audit, menulis log hari sebelumnya ke `storage/app/log-harian/` (disimpan 30 hari untuk dicoba ulang), mengunggahnya ke folder Shared Drive, lalu mengirim hash ujung rantai ke alamat Dewan Pengawas di luar domain yayasan. Kegagalan apa pun dicatat di log audit dan diperingatkan ke Dewan Pengawas dan tim SPI. Jalankan manual dengan `php artisan log:salin-harian --tanggal=YYYY-MM-DD`; periksa rantai kapan saja dengan `php artisan log:verifikasi`.

**Penyiapan service account (sekali, oleh Admin IT bersama Dewan Pengawas):**

1. Di Google Cloud Console, project Vidatra Internal Apps: aktifkan **Google Drive API**.
2. Buat service account, misalnya `spi-vidatra-drive`, tanpa peran di project. Di tab **Keys**, buat kunci JSON dan unduh sekali. Service account yang sama dipakai untuk cadangan (bagian Cadangan di bawah), di Shared Drive lain dengan peran lain.
3. Di Google Drive, buat **Shared Drive** khusus, misalnya "Log Audit SPI", dengan Dewan Pengawas sebagai **Pengelola** (Manager). Buat folder di dalamnya dan catat ID folder dari URL (`https://drive.google.com/drive/folders/<ID>`).
4. Tambahkan surel service account ke Shared Drive dengan peran **Kontributor** (Contributor), bukan Pengelola atau Pengelola konten. Kontributor bisa menambah berkas tetapi tidak bisa menghapusnya, sehingga server tidak bisa menghapus salinan yang sudah terkirim.
5. Salin berkas kunci ke server di luar folder proyek, milik pengguna aplikasi, hanya bisa dibaca pemiliknya (`/etc/spi-vidatra` dibuat `deploy/install.sh`):

   ```bash
   sudo install -o spi -g spi -m 0400 spi-vidatra-drive.json /etc/spi-vidatra/drive-service-account.json
   shred -u spi-vidatra-drive.json
   ```

   Jangan pernah meng-commit berkas kunci atau menyimpannya di folder proyek.
6. Isi `.env` server:

   ```dotenv
   LOG_DRIVE_CREDENTIALS_PATH=/etc/spi-vidatra/drive-service-account.json
   LOG_DRIVE_FOLDER_ID=<ID folder>
   ```

   Selama salah satu kosong, unggah dilewati dan H-11 menampilkan "belum dikonfigurasi".

**Penerima hash ujung rantai:** disimpan di basis data. `LOG_HASH_RECIPIENTS` (alamat di luar domain, pisahkan koma) hanya isi awal saat daftar masih kosong. Perubahan berikutnya diajukan Super Admin di panel (`/panel/penerima-hash-log`) dan berlaku setelah disetujui Ketua Dewan Pengawas di H-09; alamat lama dan baru diberi tahu saat diajukan dan saat berlaku. Daftar penerima tercantum di setiap surel harian dan di log audit. Surel membutuhkan pengirim surel (bagian Surel notifikasi di bawah) dan queue worker untuk pemberitahuan perubahan.

### Cadangan dan uji pulihkan (NF-04, Rancangan r2 6.3)

`cadangan:jalankan` berjalan setiap hari pukul 01.30 WITA: `mysqldump --single-transaction` dan folder disk berkas (`storage/app/berkas`, termasuk karantina) disimpan sebagai satu snapshot restic di Shared Drive cadangan lewat rclone, lalu retensi P4 diterapkan (`--keep-daily 30 --keep-monthly 12 --keep-yearly 10`; `forget` setiap hari, `prune` setiap Minggu). restic mengenkripsi seluruh isi repositori dengan sandinya sendiri. **Tidak ikut dicadangkan:** `/etc/spi-vidatra`, termasuk kunci enkripsi berkas Rahasia, berkas service account, konfigurasi rclone, dan sandi restic, serta `.env`. Kunci enkripsi berkas dipegang Dewan Pengawas terpisah (bagian Kunci enkripsi di atas).

`cadangan:uji-pulihkan` berjalan otomatis pada 1 Januari, April, Juli, dan Oktober pukul 03.00 WITA, dan bisa dijalankan manual kapan saja: snapshot terakhir dipulihkan ke basis data `spi_vidatra_uji_pulih` dan folder sementara di `storage/app/cadangan`, rantai log audit salinan diverifikasi dan ujungnya dicocokkan dengan baris yang sama di basis data aplikasi, SHA-256 20 contoh versi berkas acak dicocokkan (isi Rahasia didekripsi dengan kunci di server), lalu basis data uji dan folder sementara dihapus.

Hasil kedua perintah tercatat di log audit (kelompok Cadangan, juga terlihat Super Admin sebagai log sistem) dan tampil di dasbor Dewan Pengawas dan dasbor panel Super Admin. Kegagalan memicu peringatan ke Dewan Pengawas dan tim SPI (US-23). Hasil uji pulihkan, berhasil atau gagal, dikirim ke Dewan Pengawas dan Super Admin untuk ditinjau. `sistem:cek-produksi` gagal bila cadangan terakhir yang berhasil lebih tua dari 26 jam. Selama `BACKUP_RESTIC_REPOSITORY` atau `BACKUP_RESTIC_PASSWORD_FILE` kosong, cadangan nonaktif; di staging dan produksi itu dicatat dan diperingatkan sebagai kegagalan setiap malam.

**Penyiapan (sekali, Admin IT bersama Ketua Dewan Pengawas):**

1. Buat **Shared Drive cadangan** terpisah dari Shared Drive salinan log harian, misalnya "Cadangan Folder Kerja SPI". **Pengelola** (Manager): Ketua Dewan Pengawas. Admin IT **bukan anggota**.
2. Tambahkan service account yang sama dengan salinan log sebagai **Pengelola konten** (Content manager). restic harus bisa menghapus berkas kunci (lock) miliknya di setiap jalan dan paket lama saat `prune`; Kontributor tidak bisa menghapus apa pun. Pengelola konten hanya bisa memindahkan ke Sampah, tidak menghapus permanen atau mengosongkan Sampah; itu hanya bisa dilakukan Pengelola.
   - Akibatnya, isi yang dihapus server yang diretas (atau Admin IT lewat server) masih bisa dipulihkan Pengelola dari Sampah Shared Drive selama 30 hari.
   - Sampah ikut memakan kuota penyimpanan sampai 30 hari setelah `prune` memindahkannya. Sediakan kuota minimal 2× ukuran data ditambah cadangan bulanan dan tahunan (r2 7.4).
3. Catat ID Shared Drive dari URL (`https://drive.google.com/drive/folders/<ID>`), lalu buat konfigurasi rclone:

   ```bash
   sudo -u spi tee /etc/spi-vidatra/rclone.conf > /dev/null << 'EOF'
   [spi-cadangan]
   type = drive
   scope = drive
   service_account_file = /etc/spi-vidatra/drive-service-account.json
   team_drive = <ID Shared Drive cadangan>
   EOF
   sudo chmod 0400 /etc/spi-vidatra/rclone.conf
   ```

4. Buat sandi repositori restic dan inisialisasi repositorinya:

   ```bash
   sudo -u spi sh -c 'umask 077; openssl rand -base64 48 > /etc/spi-vidatra/restic.pass'
   sudo chmod 0400 /etc/spi-vidatra/restic.pass
   sudo -u spi env RESTIC_REPOSITORY=rclone:spi-cadangan:restic RESTIC_PASSWORD_FILE=/etc/spi-vidatra/restic.pass \
       RCLONE_CONFIG=/etc/spi-vidatra/rclone.conf restic init
   ```

   Serahkan isi `restic.pass` kepada Dewan Pengawas untuk **disegel** (amplop bertanda tangan atau brankas password manager milik Dewan Pengawas, seperti kata sandi root di r2 6.8), bukan disimpan Admin IT. Tanpa sandi ini cadangan tidak bisa dipulihkan.
5. Isi `.env` (dua yang lain sudah diisi `install.sh`), lalu uji:

   ```dotenv
   BACKUP_RESTIC_REPOSITORY=rclone:spi-cadangan:restic
   BACKUP_RESTIC_PASSWORD_FILE=/etc/spi-vidatra/restic.pass
   BACKUP_RCLONE_CONFIG=/etc/spi-vidatra/rclone.conf
   ```

   ```bash
   sudo -u spi php artisan config:cache
   sudo -u spi php artisan cadangan:jalankan
   sudo -u spi php artisan cadangan:uji-pulihkan
   ```

**Batasan yang perlu diketahui pimpinan:**

- **Sandi restic ada di server.** Cadangan harian berjalan tanpa orang, jadi server harus menyimpan salinan `restic.pass`. Admin IT dengan sudo bisa membacanya. Segel Dewan Pengawas menjaga pemulihan bila server hilang, bukan merahasiakan sandi dari Admin IT. Yang mencegah penyalahgunaan adalah poin berikut: Admin IT tidak punya akses ke Shared Drive cadangan.
- **Super admin Google Workspace tetap bisa menambahkan dirinya** ke Shared Drive mana pun, termasuk Shared Drive cadangan. Mitigasinya: (1) isi repositori terenkripsi restic, jadi tanpa sandi yang disegel isinya tidak terbaca; (2) sandi disegel Dewan Pengawas, bukan Admin IT; (3) penambahan anggota Shared Drive tercatat di log admin Google yang ditinjau Dewan Pengawas tiap 3 bulan (pengingat `log:ingatkan-tinjauan-google`, catatan hasil di H-11). Lewat server, Admin IT tetap bisa membaca sandi (poin di atas), jadi kombinasi akses server dan penambahan diri ke Shared Drive hanya terdeteksi lewat tinjauan itu, tidak dicegah.

**Pemulihan sungguhan (RTO < 4 jam, RPO 24 jam):** di server baru jalankan `install.sh`, pasang kembali kunci enkripsi berkas dari salinan Dewan Pengawas, berkas service account, `rclone.conf`, dan `restic.pass` dari segel. Lalu, sebagai `spi` dengan variabel `RESTIC_*` dan `RCLONE_CONFIG` seperti langkah 4, `restic restore latest --target /home/spi/pulih`; salin isi `/home/spi/pulih/var/www/spi-vidatra/storage/app/berkas/` ke `storage/app/berkas/` yang masih kosong, impor `/home/spi/pulih/var/www/spi-vidatra/storage/app/cadangan/dump/basis-data.sql` ke `spi_vidatra` dengan `mysql` memakai kredensial `.env`, hapus `/home/spi/pulih`, lalu jalankan `update.sh` dan `sistem:cek-produksi`. Pembukaan segel dicatat dan sandi diganti sesudahnya (r2 6.8).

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

- Ubuntu: `deploy/install.sh` memasang `ghostscript` dan `php8.3-gd` bila belum ada dan mengisi `GHOSTSCRIPT_PATH=/usr/bin/gs`; `sistem:cek-produksi` memeriksa `gs --version`. Ghostscript dipanggil langsung oleh aplikasi, jadi pengaturan PDF ImageMagick milik SIGAP tidak perlu diubah.
- Windows/Laragon: pasang Ghostscript, lalu isi path `gswin64c.exe` dalam **tanda kutip tunggal**, misalnya `GHOSTSCRIPT_PATH='C:\Program Files\gs\gs10.08.0\bin\gswin64c.exe'`. Tanda kutip ganda membuat backslash dibaca sebagai escape dan `.env` gagal dibaca.
- Ghostscript dijalankan dengan `-dSAFER`, hanya untuk halaman yang diminta, 110 dpi, dan dihentikan setelah 20 detik (`config/berkas.php`, `read_only`). Isi berkas Rahasia didekripsi sementara ke `storage/app/baca-saja/` dan langsung dihapus setelah render; folder ini harus milik pengguna PHP-FPM aplikasi ini saja.
- Bila Ghostscript tidak ada, halaman baca saja menampilkan pesan dan log aplikasi mencatat `Ghostscript tidak ditemukan di "..."`.

### PDF laporan gabungan (US-60)

- Laporan permintaan dan penugasan diekspor ke PDF dengan `barryvdh/laravel-dompdf`, langsung saat diminta dan tanpa menyimpan salinan di server. Tidak ada program tambahan yang perlu dipasang; ekstensi `php-xml` dan `php-mbstring` sudah ada di `deploy/install.sh`.
- Metrik huruf disimpan di `storage/framework/cache/dompdf` dan dibuat ulang sendiri bila terhapus. PHP, JavaScript, dan alamat luar di dalam dokumen dimatikan (`config/dompdf.php`).
- Satu PDF paling banyak 600 baris, karena seluruh dokumen disusun di memori dan `memory_limit` server 256M. Laporan yang lebih besar tetap bisa dibaca di layar. Batasnya di `App\Services\Reports\ReportPdf::MaxRows`.
- Pengurus Yayasan membaca laporan di layar dengan watermark, tanpa ekspor, selama `PENGURUS_BACA_PERMINTAAN=true`.

### Queue worker

Pemindaian antivirus berjalan lewat antrean. Tanpa worker, semua berkas tetap **Menunggu pindai**. `deploy/install.sh` memasang program Supervisor `spi-vidatra-worker` (log di `/var/log/supervisor/spi-vidatra-worker.log`) yang menjalankan:

```bash
php artisan queue:work --tries=5 --timeout=60
```

Batas waktu worker (`--timeout`) harus lebih kecil dari `retry_after` koneksi antrean (90 detik).

Enkripsi ulang berkas saat label berubah (US-12) juga berjalan lewat worker yang sama.

**Jalankan ulang worker di setiap deploy.** Worker memuat kode sekali saat mulai, jadi setelah `git pull` worker lama tetap menjalankan kode lama dan bisa melewatkan job baru, misalnya enkripsi ulang berkas yang labelnya diubah ke Rahasia. `deploy/update.sh` menjalankan, setelah `migrate --force`:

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
- `permintaan:susulkan-tautan` setiap 15 menit: dokumen Diterima yang belum bisa ditautkan ke "04 Bukti Unit" (misalnya karena foldernya terkunci atau diarsipkan) ditautkan begitu foldernya bisa menerima (US-53). Dokumen yang ditautkan tidak bisa dihapus lewat jalur mana pun selama tautannya ada.
- `permintaan:kirim-pengingat` setiap hari pukul 07.00 WITA: pengingat tenggat H-3 (3 hari kerja) dan hari-H ke PIC unit, di aplikasi dan lewat surel (US-18, US-30).
- `permintaan:eskalasi` dan `tindak-lanjut:eskalasi` pada hari kerja pukul 07.00 WITA: slot dan tindak lanjut yang melewati tenggat Piagam diteruskan ke Dewan Pengawas (F-21).
- `cadangan:jalankan` setiap hari pukul 01.30 WITA dan `cadangan:uji-pulihkan` pada 1 Januari, April, Juli, dan Oktober pukul 03.00 WITA, keduanya di latar (bagian Cadangan).

`deploy/install.sh` memasang cron untuk pengguna `spi` di `/etc/cron.d/spi-vidatra`:

```cron
* * * * * spi cd /var/www/spi-vidatra && umask 027 && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

Di lokal: `php artisan schedule:work`.

### Impor Shared Drive sementara (Rancangan r2 9.3)

Saat peluncuran, isi Shared Drive sementara SPI dipindah ke aplikasi dengan `impor:shared-drive`. Sumbernya bukan Drive langsung, melainkan **folder ekspor yang diunduh Kepala SPI** (unduh folder dari Drive atau Google Takeout), bukan service account.

1. Kepala SPI mengunduh isi Shared Drive dan menyerahkannya ke Admin IT, bila ada beserta **manifest CSV** `jalur;sha256;md5` (BOM boleh). `jalur` relatif terhadap folder ekspor dengan pemisah `/`; `md5` adalah `md5Checksum` dari Drive (lewat Drive API atau alat daftar berkas), `sha256` bila Kepala SPI menghitungnya sendiri. Satu baris minimal berisi salah satu. Google Docs dan Sheets asli tidak punya MD5 di Drive.
2. Penugasan dibuat lebih dulu di aplikasi oleh Kepala SPI dengan **kode yang sama persis dengan nama folder** penugasan di Drive (format `<tahun>-<nomor>-<unit>-<topik>`). Impor tidak membuat penugasan.
3. Salin folder ekspor ke server (misalnya `/home/spi/ekspor`), lalu uji coba tanpa mengubah apa pun:

   ```bash
   sudo -u spi php artisan impor:shared-drive /home/spi/ekspor --pengunggah=<surel Kepala SPI> --manifest=/home/spi/manifest.csv --dry-run
   ```

   Argumen folder adalah folder yang langsung berisi folder tahun, `Regulasi dan Pedoman`, `Templat`, dan `Arsip`.
4. Tinjau laporan di `storage/app/impor-shared-drive/` (CSV, BOM, pemisah `;`, hanya terbaca `spi`), perbaiki yang perlu (misalnya ganti nama folder ekspor agar sesuai kode penugasan), lalu jalankan tanpa `--dry-run`. Menjalankan ulang aman: berkas dengan nama dan SHA-256 yang sama dilewati (`sudah-ada`).

Pemetaan dan aturan:

- `<tahun>/<kode penugasan>/0N …/…` masuk ke subfolder baku penugasan itu; subfolder di bawahnya dibuat dengan label induknya dan tercatat di log. Isi `02 Permintaan Dokumen/<subfolder permintaan>/` masuk ke `04 Bukti Unit/<subfolder permintaan>/`, karena folder 02 di aplikasi berisi slot permintaan. `Regulasi dan Pedoman` dan `Templat` masuk ke folder umum.
- Masuk laporan tanpa diimpor: `Arsip/` (`arsip`), penugasan yang kodenya tidak ada (`penugasan-tidak-dikenal`) atau sudah ditutup (`penugasan-ditutup`), subfolder baku yang tidak ada (`subfolder-tidak-dikenal`), dan jalur lain (`jalur-tidak-dikenal`).
- Setiap berkas lewat jalur unggah biasa: jenis dari isi dan batas ukuran (`ditolak` beserta alasannya, misalnya pintasan `.gdoc`), pemindaian ClamAV lewat queue worker, dan enkripsi bila di folder Rahasia. Pengunggahnya Kepala SPI (`--pengunggah`, wajib Kepala SPI aktif). Setiap berkas tercatat satu baris log `berkas.diimpor` dengan jalur asal dan hash sebelum.
- **Hash sebelum:** MD5 dari Drive diutamakan dan harus sama dengan MD5 berkas ekspor (`drive-md5`); tanpa MD5, SHA-256 manifest dicocokkan (`manifest-sha256`); tanpa keduanya dihitung dari berkas ekspor (`dihitung-dari-ekspor`). Berkas tanpa MD5 Drive ditandai "tanpa hash asal". Ketidakcocokan (`hash-asal-tidak-cocok`) tidak diimpor. **Hash sesudah** dihitung ulang dari isi yang tersimpan (didekripsi untuk isi Rahasia) dan harus sama dengan SHA-256 berkas ekspor.
- Nama sama di folder tujuan dengan isi berbeda dilaporkan `bentrok` dan tidak diimpor. Manifest yang mencantumkan berkas yang tidak ada di ekspor dilaporkan `tidak-ada-di-ekspor`.
- Kolom `status_pindai` menunjukkan status saat laporan dibuat; jalankan ulang setelah antrean selesai untuk laporan dengan status pindai akhir.

Laporan uji coba (sebelum) dan laporan akhir (sesudah) dicetak dan **ditandatangani Kepala SPI dan Dewan Pengawas** sebelum Shared Drive dijadikan baca saja selama 3 bulan, lalu diarsipkan (r2 9.3 butir 5). Kode keluar perintah 1 selama masih ada baris yang perlu ditinjau.

### Bootstrap peran dan akun awal

- `akun:tetapkan-peran <surel> super-admin` dan `akun:tetapkan-peran <surel> dewan-pengawas:ketua`: Super Admin dan Ketua Dewan Pengawas pertama, sekali per peran, di luar alur persetujuan (log deviasi PRD).
- Kepala SPI lewat pengajuan perubahan peran di panel oleh Super Admin dan persetujuan Ketua Dewan Pengawas di H-09. Akunnya harus sudah tercatat, jadi Kepala SPI login sekali lebih dulu (akan melihat "belum diberi akses").
- `akun:impor-awal <csv> --disetujui-oleh=<surel Kepala SPI> --dokumen="<nomor/nama dokumen persetujuan>" [--dry-run]`: akun awal Auditor SPI, PIC Unit, dan Pengurus Yayasan dari daftar yang **disetujui Kepala SPI** (deviasi dari r2, tercatat di log deviasi PRD untuk persetujuan pimpinan). CSV `nama;surel;peran;unit` (BOM boleh), unit berupa kode unit dan hanya untuk `pic-unit`, misalnya:

  ```csv
  nama;surel;peran;unit
  Rina Auditor;rina@vidatra.sch.id;auditor-spi;
  Budi Santoso;budi@vidatra.sch.id;pic-unit;SMP
  Sari Pengurus;sari@vidatra.sch.id;pengurus-yayasan;
  ```

  - Kepala SPI, Dewan Pengawas (termasuk Ketua), Super Admin, dan Peninjau Tamu ditolak di CSV, sehingga Kepala SPI tidak menyetujui perannya sendiri. Peninjau Tamu cukup lewat berbagi berkedaluwarsa.
  - Satu baris yang salah (domain, peran, unit, surel ganda, akun yang sudah berperan atau tidak aktif) menggagalkan seluruh impor. `--dry-run` menampilkan tabel tanpa mengubah apa pun.
  - Akun dibuat berdasarkan surel; login Google pertama menautkan akun Google ke akun itu. Akun yang pernah login tanpa peran diberi peran.
  - **Sekali per instalasi, sebelum peluncuran:** ditolak bila log audit sudah memuat ringkasan `akun.impor_awal`, atau sudah ada pengguna aktif dengan peran selain Super Admin, Ketua Dewan Pengawas, dan Kepala SPI (dengan atau tanpa Auditor SPI). Log audit hanya bisa ditambah dan berantai hash, jadi penanda ini tidak bisa dihapus tanpa terdeteksi.
  - Setiap akun tercatat di log audit (pelaku Sistem, sumber `akun:impor-awal`, penyetuju, dokumen) beserta satu baris ringkasan, dan satu peringatan berisi daftar akun dikirim ke Dewan Pengawas dan tim SPI (US-23).
  - Setelah impor, semua perubahan peran kembali lewat Super Admin dan persetujuan Dewan Pengawas di H-09.

### Bidang PIC (US-35, PRD r3 A-7)

`KEPALA_SPI_ATUR_BIDANG` di `.env` membuka halaman Bidang PIC untuk Kepala SPI. `.env.example` mengisinya `true` untuk lokal; di server nilainya `false` (diisi `install.sh`, dan juga bawaan bila barisnya tidak ada) **sampai pimpinan menyetujuinya**.

`AUDITOR_LIHAT_SEMUA_PERMINTAAN` membuat Auditor SPI melihat semua permintaan dokumen, bukan hanya buatannya dan yang terkait penugasannya. `PENGURUS_BACA_PERMINTAAN` memberi Pengurus Yayasan akses baca ber-watermark ke Permintaan Dokumen. Nilai lokal, server, dan bawaannya sama seperti `KEPALA_SPI_ATUR_BIDANG`.

- `false`: halaman dan menunya tertutup, dan PIC baru otomatis memegang bidang kepala unit di unitnya.
- `true`: PIC baru tidak mendapat bidang otomatis, dan Kepala SPI diberi tahu untuk memilihkannya.

### Urutan peluncuran

1. **Server:** `deploy/install.sh`, lengkapi `.env` (Google OAuth, surel, Redis, Drive, penerima hash), kunci enkripsi berkas (salinan ke Dewan Pengawas), service account dan Shared Drive salinan log, Shared Drive cadangan, rclone, dan `restic init` (sandi disegel Dewan Pengawas). Lalu `deploy/update.sh` (termasuk migrasi dan data referensi `db:seed --force`) dan `sistem:cek-produksi`.
2. **UAT di staging** (`APP_ENV=staging`, 2 minggu) dengan akun uji dari DemoAccountSeeder. Jangan jalankan `akun:impor-awal` di staging bila instalasinya akan dipakai untuk produksi. Sebelum peluncuran, data dan akun uji dihapus atau dinonaktifkan (Rencana Langkah 7) dan `APP_ENV=production`. Saran: kosongkan basis data dan folder berkas UAT (`php artisan migrate:fresh --seed --force` dan isi `storage/app/berkas` dihapus; `--seed` mengisi ulang data referensi), sehingga log audit produksi dimulai dari baris genesis. Bila akun uji hanya dinonaktifkan, `akun:impor-awal` tetap bisa dijalankan karena hanya pengguna aktif yang dihitung.
3. **Bootstrap:** `akun:tetapkan-peran <surel> super-admin`, lalu `akun:tetapkan-peran <surel> dewan-pengawas:ketua`. Keduanya login dan memasang 2FA.
4. **Kepala SPI:** Kepala SPI login sekali; Super Admin mengajukan peran `kepala-spi` (atau `kepala-spi+auditor-spi` untuk Auditor Internal) di panel; Ketua Dewan Pengawas menyetujui di H-09 dengan kode 2FA. Kepala SPI login dan memasang 2FA. Pemegang `kepala-spi+auditor-spi` memilih satu peran setiap kali masuk dan bisa menggantinya di menu akun; hak aksesnya mengikuti peran itu saja, dan log audit mencatatnya (US-55 sampai US-57).
5. **Akun awal:** Kepala SPI menyetujui daftar akun awal (surel, peran, unit) dalam dokumen bernomor. Admin IT menjalankan `akun:impor-awal ... --dry-run`, memperlihatkan tabelnya kepada Kepala SPI, lalu menjalankan tanpa `--dry-run`. Dewan Pengawas dan tim SPI menerima peringatan berisi daftar akun.
6. **Anggota Dewan Pengawas lain** lewat pengajuan Super Admin dan persetujuan Ketua di H-09 (setelah impor akun awal, karena anggota Dewan Pengawas aktif menandai instalasi sudah diluncurkan).
7. **Impor Shared Drive sementara:** Kepala SPI membuat penugasan dengan kode yang sama, menyerahkan folder ekspor dan manifest; `impor:shared-drive --dry-run`, lalu impor; laporan ditandatangani Kepala SPI dan Dewan Pengawas; Shared Drive dijadikan baca saja 3 bulan.
8. **Cadangan:** pastikan `cadangan:jalankan` semalam berhasil, jalankan `cadangan:uji-pulihkan` sekali dan tinjau hasilnya di dasbor, lalu `sistem:cek-produksi` lolos semua.
9. Pelatihan pengguna dan SOP disahkan (Rencana Langkah 7).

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
