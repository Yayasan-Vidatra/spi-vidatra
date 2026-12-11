# Rencana Pengerjaan sampai Deploy

Nov 24, 2026 · @Luthfianda Salsabila

Urutan kerja setelah Demo 1 (US-01 sampai US-11, selesai) sampai aplikasi siap dipakai di VPS. Setiap langkah dikerjakan di branch sendiri, diuji manual di browser, lalu masuk lewat PR. Acuan isi: PRD Folder Kerja SPI Vidatra dan Rancangan r1. Dokumen ini hanya mengatur urutan, keputusan yang sudah diambil, dan hal yang perlu diputuskan sebelum mulai.

## Cara memakai dokumen ini

Untuk setiap langkah, minta Claude Code: "Baca prd/Rencana Pengerjaan sampai Deploy.md, kerjakan Langkah N. Mulai dengan rencana singkat dan daftar keputusan yang perlu saya ambil sebelum menulis kode."

Aturan yang berlaku untuk semua langkah:

- Ikuti CLAUDE.md, skills di `.claude/skills`, dan pola yang sudah ada (Policy, AuditLogger di transaksi yang sama, enum, factory, test di MySQL).
- Jangan tambah dependensi tanpa persetujuan.
- Feature test untuk setiap kriteria penerimaan, termasuk akses antar-peran dan URL langsung. Lalu `vendor/bin/pint --dirty --format agent` dan `npm run build`.
- Perbedaan dari PRD atau Rancangan: berhenti dan tanya dulu. Rincian implementasi tidak perlu log deviasi; perubahan perilaku atau aturan akses perlu.
- Setelah selesai: perbarui kolom Catatan di matriks PRD, commit dengan pesan berbahasa Indonesia yang menyebut kode US, push, lalu PR.

## Ringkasan urutan

| Langkah | Isi | User story | Rilis |
| --- | --- | --- | --- |
| 1 | Enkripsi Rahasia, tempat sampah, pencarian | US-12, US-13, US-14 | Demo 2 |
| 2 | Unit pengguna dan permintaan dokumen | US-15 sampai US-18 | Demo 2 |
| 2b | Pemisahan Kepala SPI dan Pengawas SPI, peran ganda, penanda Ketua, ZIP bersandi | Rancangan r2 P1, P4, P6 | Demo 2 |
| 3 | Berbagi, persetujuan Rahasia, laporan baca saja | US-19, US-20, US-21 | Demo 2 |
| 4 | Pengendalian Super Admin dan log audit | US-22 sampai US-27 | Serah terima |
| 5 | Dasbor, pengaturan, notifikasi, cabut sesi | US-28, US-29, US-30, US-04 | Serah terima |
| 6 | Kesiapan rilis: keamanan, cadangan, CI, skrip deploy | NF-01 sampai NF-09 | Serah terima |
| 7 | Deploy ke VPS (staging untuk UAT, lalu produksi) | Semua Tahap 1 | Peluncuran |

## Langkah 1: Enkripsi Rahasia, tempat sampah, pencarian (US-12 sampai US-14)

- **US-12:** isi berkas berlabel Rahasia, dan semua berkas di bawah folder Rahasia, dienkripsi saat disimpan (AES-256-GCM, kunci dari berkas terpisah dari `APP_KEY` dan tidak ikut cadangan). Mengubah label berkas atau folder ke atau dari Rahasia, atau memindah folder ke dalam atau keluar dari induk Rahasia, mengenkripsi atau mendekripsi ulang semua versi di job antrean, tercatat di log. Isi Rahasia dienkripsi langsung saat unggah; job pindai mendekripsi sambil mengalirkan isi asli ke clamd, sehingga clamd memindai isi asli tanpa salinan polos di disk. Super Admin tidak pernah bisa membuka isi folder atau berkas Rahasia.
- **US-13:** hapus berkas memindahkannya ke Tempat Sampah (H-14) selama 30 hari. Auditor hanya bisa menghapus berkas yang semua versinya ia unggah; hanya Dewan Pengawas yang memulihkan atau menghapus permanen. Penghapusan permanen otomatis setelah 30 hari lewat scheduler. Semua tercatat di log.
- **US-14:** pencarian global di header berdasarkan nama berkas, label, unit, tahun, penugasan; hasil hanya yang boleh diakses pencari (difilter di query, bukan setelah diambil).
- **Keputusan (24 Nov 2026):**
  1. Kunci di server: `/etc/spi-vidatra/berkas-rahasia.key`, milik pengguna `spi`, hak 0400, salinannya dipegang Dewan Pengawas. Lokal: `storage/berkas-rahasia.key`. Dibuat dengan `php artisan berkas:buat-kunci`.
  2. Yang dienkripsi: berkas berlabel Rahasia dan semua berkas di bawah folder Rahasia, termasuk lewat ubah label folder dan pindah folder. Ini memperketat PRD, jadi cukup dicatat di matriks US-12, tanpa log deviasi.
  3. Isi Rahasia dienkripsi langsung saat unggah; pemindaian mendekripsi sambil mengalirkan isi asli ke clamd.
  4. Auditor hanya bisa menghapus berkas jika semua versinya diunggah olehnya.
  5. Auditor melihat H-14 untuk penugasannya saja (aturan Rahasia sama), tanpa pulihkan atau hapus permanen. Sesuai Peta Halaman PRD.
  6. Unggahan baru dengan nama sama seperti berkas di Tempat Sampah menjadi berkas terpisah (nama unik hanya untuk berkas aktif). Saat pulihkan bentrok nama, berkas dipulihkan dengan akhiran "(dipulihkan YYYY-MM-DD)".
  - Tambahan: tanpa kunci, unggah dan buka berkas Rahasia, ubah label ke atau dari Rahasia, pindah folder ke dalam atau keluar dari induk Rahasia, serta pulihkan versi berkas Rahasia ditolak, agar job enkripsi ulang tidak gagal di tengah.

## Langkah 2: Unit pengguna dan permintaan dokumen (US-15 sampai US-18)

- Tambah `users.unit_id` (wajib untuk PIC Unit) dan cara menetapkannya. Sampai US-22/US-29 selesai, unit ditetapkan lewat DemoAccountSeeder (format `email:peran:kode-unit`) di non-produksi.
- **US-15:** auditor membuat permintaan ke satu unit: daftar dokumen (nama, keterangan, format yang diterima), tenggat. Slot unggah per dokumen terbentuk di folder 02 Permintaan Dokumen.
- **US-16:** PIC hanya melihat permintaan unitnya (H-08), mengunggah ke slot memakai alur unggah M3 (MIME, ukuran, antivirus, versi). Status slot menjadi Diunggah.
- **US-17:** auditor menandai Diterima atau Perlu Perbaikan (catatan wajib). Unggahan ulang menjadi versi baru. Slot Diterima disalin ke 04 Bukti Unit dan terkunci untuk PIC.
- **US-18:** status Terlambat dihitung dari tenggat; pengingat H-3 (3 hari kerja) dan hari-H lewat scheduler. Surel dikirim di Langkah 5; di sini cukup event/notifikasi yang nanti dipakai surel, plus tampilan di dasbor sementara.
  - Tambahan r2 (P5, F-21, KF-12, UC-17): slot yang belum Diterima 10 hari kerja setelah tenggat diteruskan ke Dewan Pengawas, tercatat di tabel escalations dan log, tampil di dasbor Dewan Pengawas sampai Diterima. Hari kerja = Senin–Jumat dikurangi tabel holidays (diisi HolidaySeeder sampai Pengaturan di US-29).
  - Ubah tenggat dengan alasan wajib, untuk sementara oleh Auditor penugasan dan Dewan Pengawas. Kepala SPI (pemberitahuan eskalasi dan ubah tenggat) menyusul di Langkah 2b.
- **Perlu diputuskan:** apakah satu unit boleh punya lebih dari satu PIC (rekomendasi: boleh).

## Langkah 2b: Pemisahan Kepala SPI dan Pengawas SPI (Rancangan r2)

- Peran disimpan di `role_user` (satu pengguna bisa memegang lebih dari satu peran), dengan penanda Ketua Dewan Pengawas `role_user.is_chair`. Migrasi menyalin `users.role_id` dulu, baru menghapus kolomnya; rollback menyimpan satu peran per pengguna.
- Peran baru Kepala SPI (2FA wajib). Kepala SPI membuat, menutup, dan mengatur tim penugasan, memeriksa slot, mengubah tenggat, memulihkan berkas, dan diberi tahu eskalasi; Dewan Pengawas mengawasi, diberi tahu saat penugasan dibuat dan ditutup, dan menghapus permanen.
- **Keputusan (30 Nov 2026):**
  1. Kepala SPI melihat dan mengelola semua penugasan termasuk Rahasia; "Jika ditunjuk" berlaku untuk Auditor SPI.
  2. Satu-satunya peran ganda adalah kepala-spi+auditor-spi. Kombinasi lain ditolak dengan pesan yang jelas di DemoAccountSeeder, `akun:tetapkan-peran`, dan nanti di US-22.
  3. Semua peran hanya menghapus berkas yang semua versinya ia unggah; penghapusan berkas milik orang lain menunggu alur pengajuan hapus di Langkah 4 (log deviasi).
  4. Untuk sementara Dewan Pengawas membuka kembali penugasan langsung, dengan alasan wajib, tercatat di log, dan Kepala SPI diberi tahu (log deviasi, sampai Langkah 4).
  5. Hapus permanen manual hanya oleh Dewan Pengawas sampai Langkah 4, dan baru setelah 30 hari di Tempat Sampah (F-12 r2; diputuskan 30 Nov 2026).
  6. `berkas:kosongkan-sampah` dan jadwalnya dihapus; "Siap dihapus permanen" dihitung dari tanggal hapus + 30 hari; berkas buangan dari penugasan yang kemudian ditutup tetap di Tempat Sampah sampai penugasan dibuka kembali.
  7. `config/peran.php` `dewan_pengawas_operasional` = true: Dewan Pengawas tetap membuat subfolder, mengunggah, dan membuat permintaan dokumen. Nilainya menunggu keputusan pimpinan (r2 Bagian 10.3). Memeriksa slot dan mengubah tenggat tidak termasuk.
  8. DEMO_ACCOUNTS memakai `email:peran[+peran][:kode-unit|ketua]`, misalnya `salsa@vidatra.sch.id:dewan-pengawas:ketua`, `adminyayasan2@vidatra.sch.id:kepala-spi+auditor-spi`. Bootstrap: `akun:tetapkan-peran <email> super-admin` atau `akun:tetapkan-peran <email> dewan-pengawas:ketua`. Kepala SPI di produksi lewat US-22.
  9. ZIP bersandi ditolak saat validasi unggah, juga ZIP dengan lebih dari 10.000 entri atau lebih dari 100 MB setelah diekstrak. ZIP bersandi bertingkat ditangkap clamd (`AlertEncryptedArchive yes`, README bagian ClamAV dan skrip deploy Langkah 6).

## Langkah 3: Berbagi, persetujuan Rahasia, laporan baca saja (US-19 sampai US-21)

- **US-19:** bagikan folder atau berkas ke pengguna atau peran, hak baca/unggah/kelola, tanggal kedaluwarsa wajib. Auditor hanya ke sesama tim SPI. Akses berakhir otomatis. Penutupan penugasan mencabut akses Peninjau Tamu (melengkapi US-08).
- **US-20:** berbagi berkas/folder Rahasia ke luar tim SPI menunggu persetujuan Dewan Pengawas di H-09, disetujui dengan kode 2FA (memakai TwoFactorAuthenticator yang ada).
- **US-21:** Pengurus Yayasan dan PIC membaca laporan yang dibagikan di H-10 dalam mode baca saja: tanpa tombol unduh atau cetak, rute unduh menolak peran ini, watermark nama, surel, dan waktu di setiap halaman (R7).
- **Perlu diputuskan:** cara watermark tanpa dependensi baru. Pilihan: (a) render halaman PDF ke gambar di server dengan Imagick/Ghostscript lalu tumpuk teks, (b) pdf.js di browser dengan lapisan watermark (lebih ringan tetapi isi PDF asli tetap terkirim ke browser). Rekomendasi: (a) bila Imagick tersedia di VPS, karena PDF asli tidak pernah sampai ke browser Pengurus. Keduanya butuh persetujuan dependensi atau ekstensi.

- **Keputusan (1 Des 2026):**
  1. Watermark: halaman PDF dirender di server dengan Ghostscript (program sistem, bukan paket composer; path di `GHOSTSCRIPT_PATH`) lalu teks ditumpuk dengan GD. `-dSAFER -dBATCH -dNOPAUSE`, batas waktu proses, sekitar 110 dpi, hanya halaman yang diminta. Berkas Rahasia didekripsi ke berkas sementara di storage privat dan dihapus di `finally`; tidak ada cache PNG tanpa watermark. Rute render dibatasi per pengguna; tampilan halaman pertama per sesi dicatat di log audit. Skrip deploy Langkah 6 memeriksa dan memasang `ghostscript`.
  2. Huruf watermark DejaVu Sans disertakan di `resources/fonts`.
  3. Penerima baca saja hanya dibagikan PDF dan gambar.
  4. Pengurus Yayasan selalu baca saja; PIC baca saja untuk laporan yang dibagikan (berkas slot unitnya tetap bisa diunduh, US-16); Peninjau Tamu baca saja kecuali pembagi mencentang izinkan unduh.
  5. Persetujuan berbagi Rahasia oleh Ketua Dewan Pengawas; anggota lain boleh menyetujui dengan alasan wajib (Ketua berhalangan), tercatat dan Ketua diberi tahu; bila pembaginya Ketua, anggota lain menyetujui. Pengaju tidak menyetujui pengajuannya sendiri.
  6. Akses berlaku sampai akhir tanggal kedaluwarsa (23.59 WITA); `berbagi:akhiri-kedaluwarsa` berjalan 00.05 WITA; pengajuan yang belum diputuskan sampai tanggal itu batal (Kedaluwarsa).
  7. Penerima: pengguna, peran (Auditor SPI, Pengurus Yayasan), atau semua PIC satu unit (PIC yang ditambahkan belakangan ikut). Unggah dan kelola hanya untuk penerima di tim SPI.
  8. Share folder tidak membuka isi Rahasia di dalamnya; isi Rahasia dibagikan langsung, hanya oleh Kepala SPI dan Dewan Pengawas.
  9. Penutupan penugasan hanya mencabut share Peninjau Tamu, tidak dipulihkan saat dibuka kembali.

Setelah Langkah 3: **Demo 2** ke pimpinan (lokal atau staging).

## Langkah 4: Pengendalian Super Admin dan log audit (US-22 sampai US-27)

- **US-22:** pengajuan perubahan peran dan reset 2FA oleh Super Admin (H-12), persetujuan Ketua Dewan Pengawas dengan kode 2FA (H-09), batal setelah 7 hari. Setelah ini ada, DemoAccountSeeder tidak dibutuhkan lagi untuk produksi.
- **US-23:** surel peringatan untuk pengajuan/perubahan peran, reset 2FA, login Super Admin, pencabutan sesi. Tetap tercatat walau surel gagal.
- **US-24:** perintah dan halaman verifikasi rantai hash (H-11). Tutup celah dua baris pertama tanpa `previous_hash` saat tabel masih kosong (misalnya baris genesis saat migrasi).
- **US-25:** ekspor log harian ke folder Google Drive milik akun Dewan Pengawas; kegagalan memicu surel.
- **US-26:** H-11 Log Audit: filter, ekspor CSV/Excel; Auditor hanya log penugasannya, Super Admin hanya log sistem.
- **US-27:** pengingat tinjauan log admin Google tiap 3 bulan dan catatan hasil tinjauan.
- **Perlu diputuskan:** cara ekspor ke Google Drive. Pilihan: (a) service account Google Cloud di project Vidatra Internal Apps, folder Drive milik Dewan Pengawas dibagikan ke service account dengan hak Editor (bukan pemilik), upload lewat REST API dengan JWT yang ditandatangani sendiri (tanpa paket), (b) paket `google/apiclient` (besar). Rekomendasi: (a). Catatan: dengan hak Editor, service account bisa menghapus berkas yang ia unggah; untuk benar-benar mencegah penghapusan oleh server, aktifkan versi berkas di Drive atau gunakan Shared Drive dengan peran Contributor.

- **Keputusan (1 Des 2026):** dikerjakan dalam dua bagian, 4a (persetujuan) lalu 4b (log).
  1. Satu tabel `approval_requests` dan satu antrean H-09 untuk perubahan peran, reset 2FA, nonaktifkan akun, buka kunci penugasan, hapus permanen, dan hapus berkas milik orang lain; berbagi Rahasia tetap di `shares` dan tampil di antrean yang sama (log deviasi).
  2. Aturan penyetuju sama untuk semua jenis: Ketua; anggota lain sebagai pengganti dengan alasan wajib dan Ketua diberi tahu; pengajuan oleh atau atas akun Ketua diputuskan anggota lain (P3); pengaju dan pemilik akun tidak memutuskan; batal setelah 7 hari.
  3. Pengaju: perubahan akun oleh Super Admin; buka kunci oleh Kepala SPI; hapus permanen oleh Kepala SPI atau Dewan Pengawas (disetujui anggota Dewan Pengawas lain); hapus berkas milik orang lain oleh Kepala SPI dan auditor yang ditunjuk.
  4. Nonaktifkan akun: tidak aktif, semua peran dicabut, semua sesi dikeluarkan; Super Admin aktif terakhir dan Ketua satu-satunya tidak bisa dinonaktifkan atau dicabut perannya. Penanda Ketua lewat pengajuan perubahan peran.
  5. H-12 di panel Filament berbahasa Indonesia.
  6. Reset darurat `akun:reset-darurat`: kode 2FA Admin IT dan anggota Dewan Pengawas yang hadir, diketik sendiri di input tersembunyi; akun yang direset bukan akun keduanya.
  7. US-23: notifikasi basis data dan surel lewat antrean (MAIL_MAILER=log di lokal), termasuk unduhan tidak wajar (`berkas.download_alert`, bawaan lebih dari 50 dalam 10 menit).
  8. 4b: baris genesis lewat migrasi; isi H-11 per peran dengan kolom `assignment_id` turunan yang tidak ikut di-hash; ekspor CSV saja (BOM UTF-8, pemisah `;`), "Excel" di PRD dipenuhi CSV yang terbuka di Excel; unggah salinan log ke folder Shared Drive dengan service account sebagai Kontributor, berkas kunci di luar folder proyek (misalnya `/etc/spi-vidatra/`, izin 0400), path di `.env`; pengingat tinjauan log admin Google 1 Januari, April, Juli, Oktober pukul 08.00 WITA dengan catatan hasil tinjauan di H-11.

## Langkah 5: Dasbor, pengaturan, notifikasi, cabut sesi (US-28 sampai US-30, US-04)

- **US-28:** dasbor per peran (Dewan Pengawas/Auditor, PIC, Pengurus) menggantikan placeholder.
- **US-29:** H-13 Pengaturan di panel Filament (Super Admin): unit, data pejabat, templat subfolder, jenis berkas dan batas ukuran (pindahkan dari config ke basis data dengan nilai default dari config), teks pernyataan kerahasiaan (versi baru setiap diubah). `roles.requires_two_factor` tetap tidak bisa diubah lewat UI.
- **US-30:** surel lewat antrean untuk permintaan baru, unggahan, tenggat (H-3 dan hari-H), berbagi, dan persetujuan, dari akun notifikasi Google Workspace.
- **US-04 (sisa):** H-12 daftar sesi aktif dan cabut sesi oleh Super Admin dan Dewan Pengawas, tercatat di log dan memicu surel US-23.
- **Perlu diputuskan:** akun pengirim surel (rekomendasi: buat `noreply-spi@vidatra.sch.id` di Google Workspace; kirim lewat SMTP relay Google Workspace yang dibatasi IP VPS, atau sandi aplikasi bila relay tidak bisa diatur).

- **Keputusan (9 Des 2026):** dikerjakan dalam dua bagian, 5a (Pengaturan H-13, sesi aktif, eskalasi tindak lanjut F-21) lalu 5b (dasbor per peran, surel).
  1. Unit dan hari libur diubah langsung oleh Super Admin dan tercatat di log; hari libur juga memicu peringatan US-23. Templat subfolder, jenis berkas dan batas ukuran, serta teks kerahasiaan lewat pengajuan `ubah_pengaturan` di H-09 (log deviasi).
  2. Data pejabat baca saja di H-13 dengan tautan ke H-12, tanpa tabel pejabat.
  3. Versi baru teks kerahasiaan diminta disetujui di permintaan berikutnya, termasuk oleh pengguna yang sedang login.
  4. Jenis berkas hanya dari yang dikenali FileTypeDetector; plafon batas ukuran 50 MB (PHP 50M, Nginx 55M untuk situs SPI).
  5. Sesi aktif: satu service untuk daftar dan pencabutan, dipakai halaman H-12 di Filament (Super Admin) dan halaman Inertia untuk Dewan Pengawas; panel tetap khusus Super Admin. Alasan wajib, per sesi atau semua sesi seorang pengguna, sesi sendiri yang sedang dipakai tidak bisa dicabut; tercatat di log dan memicu US-23.
  6. F-21: Kepala SPI saja yang mencatat tanggal penyampaian rancangan LHA, LHA final, dan temuan berisiko tinggi (tanggal temuan disampaikan ke unit), mengubahnya dengan alasan, dan menandai selesai. Tenggat: +10 hari kerja, +30 hari kalender, +10 hari kerja. Eskalasi sehari setelah tenggat terlewat dan belum selesai, memakai tabel escalations; tetap berjalan setelah penugasan ditutup. Tanpa pengingat H-3.
  7. Surel untuk semua notifikasi; untuk objek Rahasia isinya kalimat umum dan tautan, tanpa nama berkas atau judul. Peninjau Tamu di dasbor melihat yang dibagikan kepadanya. Langkah SMTP relay (MAIL_EHLO_DOMAIN, pembatasan IP VPS) di README.
- **Keputusan 5b (9 Des 2026):**
  1. Dasbor per peran sesuai US-28; 10 berkas terbaru untuk Dewan Pengawas, Kepala SPI, dan Auditor SPI lewat aturan lihat berkas; peran ganda Kepala SPI + Auditor SPI mendapat bagian Kepala SPI.
  2. Tindak lanjut "mendekati tenggat" di dasbor Kepala SPI: 5 hari kerja sebelum tenggat; yang lewat tenggat ditandai merah.
  3. Nama objek Rahasia di notifikasi dalam aplikasi ditentukan per penerima: yang boleh melihat berkas itu tetap melihat namanya, yang lain melihat "berkas Rahasia"; surel selalu kalimat umum. Log audit H-11 tidak diubah.
  4. Super Admin: /dasbor dialihkan ke /panel; dasbor panel menampilkan notifikasinya, ringkasan akun, pengajuan miliknya yang menunggu, dan status log.
  5. Permintaan dokumen di folder Rahasia: surel ke PIC juga kalimat umum; notifikasi dalam aplikasi untuk PIC tetap lengkap.
  6. Belum ada pengaturan berhenti berlangganan per pengguna; notifikasi keamanan dan tenggat wajib.

## Langkah 6: Kesiapan rilis

- **Keamanan:** Content-Security-Policy, HSTS, X-Frame-Options, Referrer-Policy lewat middleware; halaman galat 403/404/419/429/500 berbahasa Indonesia tanpa detail teknis, mengikuti tampilan aplikasi (saat ini masih halaman bawaan Laravel, misalnya "This action is unauthorized.", temuan uji browser US-15); cek `APP_DEBUG=false` di produksi; `composer audit` dan `npm audit` bersih.
- **Cadangan (NF-04):** cadangan harian basis data dan berkas, terenkripsi, ke luar VPS, retensi 30 hari; perintah uji pulihkan; kunci enkripsi berkas Rahasia tidak ikut cadangan. **Perlu diputuskan:** tujuan cadangan (rekomendasi: Google Drive Shared Drive yayasan lewat mekanisme yang sama dengan Langkah 4, atau object storage) dan apakah memakai paket (`spatie/laravel-backup`) atau skrip sendiri.
- **CI:** GitHub Actions dengan service MySQL 8 menjalankan seluruh test, Pint (`--test`), dan `npm run build` di setiap PR. **Perlu diputuskan:** test komponen React dengan dependensi dev `vitest`, `@testing-library/react`, dan `jsdom` (ditunda dari Langkah 3, 1 Des 2026), dijalankan di CI yang sama; kandidat pertama penampil baca saja H-10: hanya halaman di dekat layar yang diberi `src`, dan placeholder memesan tinggi halaman selama gambar dimuat.
- **Skrip deploy:** folder `deploy/` berisi skrip pemasangan untuk Ubuntu 24.04 yang **berbagi server dengan SIGAP** (srv1.vidatra.sch.id): pengguna sistem `spi`, basis data dan pengguna MySQL sendiri, pool PHP-FPM sendiri, vhost Nginx `spi.vidatra.sch.id` dengan `client_max_body_size 55M` dan PHP `upload_max_filesize = 50M` dan `post_max_size = 55M` (sama dengan README; plafon batas ukuran di H-13 50 MB), Let's Encrypt, Supervisor untuk queue worker, cron untuk scheduler, `robots.txt` dan header noindex. Skrip tidak boleh mengubah konfigurasi SIGAP; bagian bersama (PHP dengan GD, MySQL, Redis, ClamAV dengan StreamMaxLength 105M dan AlertEncryptedArchive yes, Ghostscript untuk baca saja US-21) hanya diperiksa, dan dipasang bila belum ada. Skrip pembaruan (pull, composer install --no-dev, migrate --force, build, `php artisan queue:restart` wajib di setiap deploy agar worker tidak menjalankan kode lama) terpisah dari skrip pemasangan.
- **Dokumen operasional:** README bagian Deploy dilengkapi langkah lengkap, termasuk bootstrap Super Admin dan Dewan Pengawas pertama dan tempat menyimpan kunci enkripsi.
- **Keputusan 6a (10 Des 2026):** Langkah 6 dibagi dua: 6a (keamanan aplikasi, cek produksi, audit dependensi, CI) dikerjakan sekarang; 6b (cadangan, skrip deploy, README Deploy, alat impor Shared Drive) baru rencana.
  1. Notifikasi dari peran lama dihapus di setiap perubahan peran (persetujuan H-09, penonaktifan termasuk reset darurat, `akun:tetapkan-peran`, DemoAccountSeeder) berdasarkan satu peta jenis notifikasi → peran (`StaleNotifications`), dipersempit per jenis pengajuan, per pihak share, dan per unit untuk notifikasi PIC. Penonaktifan menghapus semua notifikasi akun. Jumlahnya (bukan isinya) dicatat sebagai `removed_notifications`; data lama dibersihkan sekali dengan `notifikasi:bersihkan-peran-lama --dry-run` lalu tanpa `--dry-run`.
  2. `akun:tetapkan-peran` tercatat di log audit (Mengubah peran akun, pelaku Sistem, sumber `akun:tetapkan-peran`) dan memicu peringatan US-23 bila sudah ada penerimanya.
  3. CSP bernonce: aplikasi Inertia tanpa `unsafe-inline` dan `unsafe-eval`; panel Filament dan Livewire memakai `unsafe-eval` (Alpine) dan `style-src 'unsafe-inline'`. Panel memakai font lokal dan avatar inisial (data URI), tanpa permintaan ke layanan luar yang membawa nama pengguna, juga di produksi.
  4. `sistem:cek-produksi` memeriksa scheduler dan queue worker lewat detak setiap menit (ambang 3 menit).
  5. Dependensi diperbarui dalam batasan versi (minor/patch); `composer audit` dan `npm audit` bersih per 10 Des 2026.
  6. CI memasang Ghostscript; ClamAV tetap palsu. Tes komponen React memakai vitest, @testing-library/react, dan jsdom.
- **Keputusan 6b (11 Des 2026):**
  1. Cadangan ke Shared Drive yayasan lewat rclone dengan restic (paket sistem apt, dipasang deploy/install.sh), retensi P4 `--keep-daily 30 --keep-monthly 12 --keep-yearly 10`. Shared Drive cadangan terpisah dari Shared Drive salinan log; Pengelola Ketua Dewan Pengawas; Admin IT bukan anggota; service account yang sama dengan salinan log sebagai Pengelola konten (restic harus menghapus berkas kunci dan paket lama; Pengelola konten hanya memindahkan ke Sampah, dipulihkan Pengelola dalam 30 hari). Sandi repositori disegel Dewan Pengawas; batasan salinannya di server dan kemampuan super admin Workspace menambahkan diri ditulis di README (log deviasi).
  2. `cadangan:jalankan` 01.30 WITA (mysqldump --single-transaction dan folder disk berkas dalam satu snapshot; /etc/spi-vidatra dan kunci enkripsi tidak ikut). `cadangan:uji-pulihkan` otomatis 1 Januari, April, Juli, Oktober 03.00 WITA dan manual: snapshot terakhir ke basis data uji dan folder sementara, verifikasi rantai log dan ujungnya terhadap basis data aplikasi, hash 20 contoh versi berkas, lalu dihapus. Hasil di log audit (log sistem Super Admin), dasbor Dewan Pengawas, dan panel Super Admin; kegagalan memicu US-23; hasil uji pulihkan dikirim ke Dewan Pengawas dan Super Admin. `sistem:cek-produksi` memeriksa cadangan terakhir berhasil dalam 26 jam.
  3. deploy/install.sh (sekali, sudo) dan deploy/update.sh (pengguna spi, tanpa sudo dan tanpa reload PHP-FPM). Pool SPI memakai `opcache.validate_timestamps=1` dan `opcache.revalidate_freq=2`, hanya di pool SPI; trade-off di README. Kode di /var/www/spi-vidatra milik spi, clone lewat deploy key baca saja; Redis hanya diperiksa (requirepass, nomor basis data terpisah dari SIGAP).
  4. Impor Shared Drive sementara dari folder ekspor Kepala SPI: `impor:shared-drive {folder} --pengunggah=<Kepala SPI aktif> [--manifest=] [--dry-run]`, manifest `jalur;sha256;md5` dengan MD5 Drive diutamakan, impor tidak membuat penugasan (kode harus cocok), 02 ke 04 Bukti Unit/<subfolder permintaan>/, Arsip masuk laporan, nama sama isi beda dilaporkan bentrok, laporan CSV ditandatangani Kepala SPI dan Dewan Pengawas (log deviasi).
  5. Akun awal peluncuran lewat `akun:impor-awal` dari daftar yang disetujui Kepala SPI (log deviasi). Sekali per instalasi tanpa tabel atau penanda baru: ditolak bila log audit sudah memuat ringkasan `akun.impor_awal` atau sudah ada pengguna aktif dengan peran selain Super Admin, Ketua Dewan Pengawas, dan Kepala SPI (+Auditor SPI). Kepala SPI lebih dulu lewat H-09; `akun:tetapkan-peran` tidak diperluas. Hanya Auditor SPI, PIC Unit, dan Pengurus Yayasan; satu peringatan ringkasan, log audit per akun.
  6. Belum diputuskan, tidak dikerjakan: usulan pemberian peran langsung oleh Kepala SPI untuk Auditor SPI dan PIC Unit setelah peluncuran.

## Langkah 7: Deploy ke VPS

1. **Beli VPS** Rumahweb paket L, 1 tahun, Ubuntu 24.04, lokasi DCI, hostname `srv1.vidatra.sch.id` (dipakai bersama SIGAP). Pembayaran oleh yayasan.
2. **DNS:** A record `spi.vidatra.sch.id` ke IP VPS. Surel Google Workspace tidak terpengaruh.
3. **Google Cloud:** di OAuth client, tambahkan redirect URI `https://spi.vidatra.sch.id/auth/google/callback` (atau buat client baru "SPI Vidatra (produksi)").
4. **Pasang** dengan skrip Langkah 6, `APP_ENV=staging` untuk UAT. Isi `.env` server (bukan dari repo), kunci enkripsi berkas, `BERKAS_SCANNER=clamav`.
5. **Bootstrap peran:** `akun:tetapkan-peran <email> super-admin` dan `akun:tetapkan-peran <email> dewan-pengawas:ketua` untuk Super Admin dan Ketua Dewan Pengawas yang sebenarnya; Kepala SPI lewat US-22; akun uji lewat DemoAccountSeeder (staging saja). Saat peluncuran, akun awal lewat `akun:impor-awal` dari daftar yang disetujui Kepala SPI; urutannya di README bagian Urutan peluncuran.
6. **UAT 2 minggu** bersama SPI dan satu unit memakai daftar periksa demo di PRD Bagian 8; hasilnya berita acara UAT.
7. **Peluncuran:** `APP_ENV=production`, `APP_DEBUG=false`; hapus atau tangguhkan akun uji dan data uji; aktifkan cadangan dan uji pulihkan sekali; pelatihan pengguna; SOP disahkan.

## Keputusan yang bisa diambil sekarang

Supaya pengerjaan tidak tertahan, keputusan berikut sebaiknya dijawab sebelum Langkah 1:

- [x] Penyimpanan kunci enkripsi berkas Rahasia di server (Langkah 1).
- [ ] Satu unit boleh punya lebih dari satu PIC (Langkah 2).
- [ ] Hak operasional Dewan Pengawas (Langkah 2b, r2 Bagian 10.3; sementara aktif lewat `config/peran.php`).
- [x] Cara watermark laporan untuk Pengurus (Langkah 3): Ghostscript (program sistem) + GD, diputuskan 1 Des 2026.
- [ ] Cara ekspor log ke Google Drive (Langkah 4).
- [ ] Akun pengirim surel dan cara kirimnya (Langkah 5).
- [x] Tujuan dan cara cadangan (Langkah 6): Shared Drive yayasan lewat rclone dengan restic, diputuskan 11 Des 2026.
- [ ] Pertanyaan terbuka PRD Bagian 9: masa simpan dokumen arsip; pemegang kata sandi root VPS; teks final pernyataan kerahasiaan; templat subfolder final.
