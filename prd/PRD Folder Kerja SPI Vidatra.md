# PRD Folder Kerja SPI Vidatra

Nov 23, 2026 · @Luthfianda Salsabila

Dokumen kebutuhan produk untuk **Folder Kerja SPI Vidatra** (spi.vidatra.sch.id). Acuan: Rancangan Website Folder Kerja SPI (r0, 20 Nov 2026) dan Daftar Revisi Rancangan (r1, 23 Nov 2026, disetujui Pak Randy). Setiap kebutuhan diberi kode agar progres bisa dicocokkan dengan rancangan secara berkala.

## 1. Ringkasan Produk

**Masalah.** Dokumen audit dan bukti pendukung SPI tersebar di surel, WhatsApp, dan flashdisk. Versinya sulit dilacak, tidak ada jejak siapa yang membuka atau mengunduh dokumen sensitif, dan SPI tidak punya satu tempat untuk meminta dokumen ke unit serta memantau mana yang sudah diserahkan.

**Solusi.** Folder Kerja SPI adalah ruang kerja dokumen tertutup untuk Satuan Pengawas Internal. Dokumen disimpan per tahun, unit, dan penugasan; dibagikan sesuai peran; diminta ke unit lewat slot unggah bertenggat; dan setiap aksi tercatat di log audit yang tidak bisa diubah. Login hanya dengan akun @vidatra.sch.id.

**Tujuan:**

1. Semua dokumen penugasan SPI tersimpan terpusat dengan struktur folder baku.
2. Dokumen hanya bisa diakses oleh yang berhak (akses default ditolak).
3. Permintaan dan penyerahan dokumen antara SPI dan unit (SD YPVDP, SMP YPVDP, SMA YPVDP, Pelaksana Harian) berjalan di sistem, bukan di WhatsApp.
4. Kewenangan Super Admin terkendali: perubahan peran disetujui Dewan Pengawas, dan setiap aksi admin terdeteksi.

**Bukan tujuan (di luar cakupan):**

- Kanal pengaduan dan whistleblowing (ditangani SIGAP Vidatra).
- Penyuntingan dokumen langsung di browser; dokumen disunting di aplikasi masing-masing lalu diunggah sebagai versi baru.
- Akses pihak di luar yayasan dan aplikasi seluler native.
- Penilaian atau penjatuhan sanksi; sistem hanya menyimpan dokumen dan jejaknya.

## 2. Pengguna

Peran mengikuti Daftar Revisi r1: Kepala SPI dirangkap Dewan Pengawas (R1), Super Admin dipegang Admin IT Yayasan dengan pengendalian (R2, R3).

| Pengguna | Kebutuhan utama | Halaman |
| --- | --- | --- |
| Dewan Pengawas (Kepala SPI) | Memiliki seluruh ruang kerja SPI: membuat penugasan, mengatur akses, menyetujui berbagi dokumen Rahasia dan perubahan peran, meninjau log | H-03–H-12 |
| Auditor SPI | Mengelola dokumen penugasan yang ditugaskan dan meminta dokumen ke unit | H-03–H-09, H-14 |
| PIC Unit (kepala sekolah / staf TU / Pelaksana Harian) | Melihat permintaan untuk unitnya, mengunggah bukti, membaca laporan untuk unitnya | H-03, H-08, H-10 |
| Pengurus Yayasan | Membaca laporan final dan ringkasan temuan yang dibagikan, tanpa unduh (R7) | H-03, H-10 |
| Peninjau Tamu | Akses baca sementara ke folder tertentu | H-03, H-05, H-06 |
| Super Admin (Admin IT Yayasan) | Mengelola akun, unit, dan pengaturan; tidak membuka isi folder Rahasia | H-12, H-13 |

Dewan Pengawas dan Pengurus Yayasan dibuatkan akun @vidatra.sch.id lewat formulir permintaan akun terpisah (R4).

## 3. Peta Halaman

| Kode | Halaman | Isi pokok |
| --- | --- | --- |
| H-01 | Login | Tombol masuk dengan Google; tolak akun di luar domain atau tanpa peran |
| H-02 | Keamanan Akun | Aktivasi 2FA aplikasi, pernyataan kerahasiaan saat login pertama |
| H-03 | Dasbor | Ringkasan sesuai peran, pencarian global |
| H-04 | Penugasan | Daftar penugasan aktif dan arsip; buat penugasan baru |
| H-05 | Ruang Penugasan | Penjelajah folder baku, unggah, label klasifikasi, anggota tim |
| H-06 | Detail File | Pratinjau, versi, berbagi, riwayat akses |
| H-07 | Permintaan Dokumen (SPI) | Buat permintaan, pantau status slot, terima atau minta perbaikan |
| H-08 | Permintaan untuk Unit Saya | Daftar slot unggah untuk unit PIC |
| H-09 | Persetujuan | Antrean persetujuan Dewan Pengawas: berbagi Rahasia, perubahan peran, reset 2FA |
| H-10 | Laporan untuk Saya | Laporan final yang dibagikan, mode baca saja |
| H-11 | Log Audit | Penelusuran, verifikasi rantai hash, ekspor |
| H-12 | Pengguna dan Peran | Pengajuan perubahan peran, status persetujuan, cabut sesi |
| H-13 | Pengaturan | Unit, data pejabat, templat folder, jenis berkas yang diizinkan, batas ukuran |
| H-14 | Tempat Sampah | Berkas terhapus 30 hari terakhir |

## 4. Ukuran Keberhasilan

Target diukur dari data sistem sendiri, 3 bulan setelah peluncuran.

| Ukuran | Target |
| --- | --- |
| Penugasan baru yang dibuat dan dikelola di sistem | 100% |
| Permintaan dokumen ke unit yang lewat sistem (bukan WhatsApp/surel) | ≥ 90% |
| Slot permintaan yang diterima sebelum tenggat | ≥ 80% |
| Akses ke dokumen tanpa izin yang berhasil | 0 |
| Verifikasi rantai hash log audit yang gagal tanpa penjelasan | 0 |
| Uji pemulihan cadangan triwulanan yang berhasil | 100% |

## 5. Kebutuhan Fungsional

Kebutuhan ditulis sebagai user story dengan kriteria penerimaan yang bisa diuji. Kode US dipakai di matriks keterlacakan (Bagian 8). US-01 sampai US-30 masuk Tahap 1 (MVP); US-31 sampai US-34 masuk Tahap 2.

### M1 Akses dan akun

| Kode | User story | Kriteria penerimaan |
| --- | --- | --- |
| US-01 | Sebagai pengguna, saya ingin masuk dengan akun Google yayasan agar tidak perlu kata sandi baru | Hanya akun @vidatra.sch.id yang diterima; akun tanpa peran melihat pesan "belum diberi akses"; tidak ada login kata sandi lokal |
| US-02 | Sebagai Dewan Pengawas, Auditor SPI, atau Super Admin, saya wajib memakai 2FA aplikasi agar akun tetap aman walau admin Google mereset kata sandi | Aktivasi TOTP wajib saat login pertama sebelum halaman lain bisa dibuka; kunci TOTP disimpan terenkripsi; kode cadangan sekali pakai diberikan; reset 2FA hanya lewat persetujuan (US-22) |
| US-03 | Sebagai pengguna baru, saya diminta menyetujui pernyataan kerahasiaan sebelum memakai sistem | Pernyataan tampil sekali saat login pertama; persetujuan tercatat dengan waktu; teks pernyataan bisa diganti dari Pengaturan |
| US-04 | Sebagai pengguna, sesi saya berakhir otomatis jika tidak aktif | Sesi habis setelah 30 menit tidak aktif; Super Admin dan Dewan Pengawas bisa mencabut sesi aktif pengguna lain |

### M2 Penugasan dan folder

| Kode | User story | Kriteria penerimaan |
| --- | --- | --- |
| US-05 | Sebagai Dewan Pengawas, saya ingin membuat penugasan agar folder bakunya terbentuk otomatis | Nama mengikuti format `<tahun>-<nomor urut>-<unit>-<topik>`; tujuh subfolder baku terbentuk dari templat di Pengaturan; penugasan muncul di daftar aktif |
| US-06 | Sebagai Dewan Pengawas, saya ingin menunjuk auditor ke penugasan | Auditor yang ditunjuk langsung melihat penugasan; auditor lain tidak; penunjukan dan pencabutan tercatat di log |
| US-07 | Sebagai Dewan Pengawas atau Auditor, saya ingin mengelola folder dan label klasifikasinya | Buat, ubah nama, pindah, arsipkan subfolder; label Umum/Internal/Rahasia per folder dan file; file mewarisi label folder kecuali diubah |
| US-08 | Sebagai Dewan Pengawas, saya ingin menutup penugasan agar isinya terkunci | Penugasan tertutup menjadi baca saja, akses Peninjau Tamu dicabut, pindah ke Arsip; hanya Dewan Pengawas yang bisa membuka kembali, dan itu tercatat |

### M3 Berkas

| Kode | User story | Kriteria penerimaan |
| --- | --- | --- |
| US-09 | Sebagai Auditor, saya ingin mengunggah banyak berkas sekaligus | Drag and drop; hanya PDF, DOCX, XLSX, PPTX, JPG, PNG, ZIP; tipe dicek dari isi (MIME); maks. 50 MB per berkas (bisa diatur); berkas dipindai ClamAV dan baru bisa diunduh setelah bersih; berkas terinfeksi dikarantina |
| US-10 | Sebagai Auditor, saya ingin unggahan ulang tersimpan sebagai versi baru | Berkas dengan nama sama di folder yang sama menjadi versi berikutnya; versi lama bisa dilihat dan dipulihkan; tiap versi menyimpan hash SHA-256 dan pengunggah |
| US-11 | Sebagai pengguna berhak, saya ingin melihat pratinjau dan mengunduh berkas | Pratinjau PDF dan gambar di browser; unduhan lewat signed URL berumur 5 menit yang terikat sesi; tidak ada URL publik; setiap buka dan unduh tercatat |
| US-12 | Sebagai Yayasan, saya ingin berkas Rahasia terenkripsi dan tidak bisa dibuka Super Admin | Berkas berlabel Rahasia dienkripsi saat disimpan (AES-256) dengan kunci terpisah dari cadangan; nama simpan acak (UUID) di luar web root; Super Admin tidak bisa membuka isi folder Rahasia lewat aplikasi |
| US-13 | Sebagai Dewan Pengawas, saya ingin berkas terhapus bisa dipulihkan | Berkas terhapus masuk Tempat Sampah 30 hari; hanya Dewan Pengawas yang memulihkan atau menghapus permanen; Auditor hanya bisa menghapus berkas miliknya |
| US-14 | Sebagai pengguna, saya ingin mencari berkas | Cari berdasarkan nama, label, unit, tahun, penugasan; hasil hanya memuat yang boleh diakses pencari |

### M4 Permintaan dokumen

| Kode | User story | Kriteria penerimaan |
| --- | --- | --- |
| US-15 | Sebagai Auditor, saya ingin meminta dokumen ke unit dengan tenggat | Pilih unit, isi daftar dokumen (nama, keterangan, format), tenggat; slot unggah per dokumen terbentuk; PIC unit menerima surel |
| US-16 | Sebagai PIC Unit, saya ingin mengunggah dokumen yang diminta | PIC hanya melihat permintaan untuk unitnya; unggah langsung ke slot; status slot menjadi Diunggah; auditor diberi tahu |
| US-17 | Sebagai Auditor, saya ingin menerima atau meminta perbaikan | Tandai Diterima atau Perlu Perbaikan dengan catatan wajib; unggahan ulang menjadi versi baru; slot Diterima disalin ke folder 04 Bukti Unit dan terkunci untuk PIC |
| US-18 | Sebagai sistem, saya harus mengingatkan tenggat | Pengingat surel ke PIC pada H-3 dan saat tenggat; slot lewat tenggat berstatus Terlambat di dasbor SPI; slot yang belum Diterima 10 hari kerja setelah tenggat diteruskan ke Dewan Pengawas dan Kepala SPI diberi tahu (F-21, KF-12, UC-17 Rancangan r2) |

### M5 Berbagi dan laporan

| Kode | User story | Kriteria penerimaan |
| --- | --- | --- |
| US-19 | Sebagai Dewan Pengawas atau Auditor, saya ingin membagikan folder atau berkas dengan batas waktu | Pilih penerima (orang atau peran), hak baca/unggah/kelola, tanggal kedaluwarsa; Auditor hanya bisa berbagi ke sesama tim SPI; akses berakhir otomatis pada tanggal kedaluwarsa |
| US-20 | Sebagai Dewan Pengawas, saya ingin menyetujui setiap berbagi dokumen Rahasia ke luar tim SPI | Berbagi Rahasia ke Pengurus, PIC, atau Peninjau Tamu berstatus Menunggu persetujuan di H-09; aktif hanya setelah disetujui dengan kode 2FA |
| US-21 | Sebagai Pengurus Yayasan atau PIC Unit, saya ingin membaca laporan final yang dibagikan kepada saya | Mode baca saja di browser: tanpa tombol unduh atau cetak, rute unduh menolak peran ini; watermark nama, surel, dan waktu di setiap halaman |

### M6 Pengendalian Super Admin dan audit

| Kode | User story | Kriteria penerimaan |
| --- | --- | --- |
| US-22 | Sebagai Ketua Dewan Pengawas, saya ingin setiap perubahan peran dan reset 2FA menunggu persetujuan saya | Super Admin hanya bisa mengajukan; status Menunggu persetujuan sampai disetujui dengan kode 2FA; ditolak atau lewat 7 hari → batal; sesuai Pasal 20 Peraturan WBS |
| US-23 | Sebagai Dewan Pengawas dan tim SPI, saya ingin diberi tahu otomatis atas aksi sensitif | Surel berisi siapa, apa, kapan, dan IP untuk: pengajuan/perubahan peran, reset 2FA, login Super Admin, pencabutan sesi; tetap tercatat di log walau surel gagal |
| US-24 | Sebagai Dewan Pengawas, saya ingin log audit tidak bisa diubah tanpa ketahuan | Log hanya bisa ditambah; tiap baris menyimpan hash baris sebelumnya; tidak ada fitur ubah atau hapus log di aplikasi, termasuk untuk Super Admin; verifikasi rantai bisa dijalankan dari H-11 |
| US-25 | Sebagai Dewan Pengawas, saya ingin salinan log tersimpan di luar server | Ekspor log harian otomatis ke folder Google Drive milik akun Dewan Pengawas; Super Admin tidak punya hak hapus di folder itu; kegagalan ekspor memicu surel peringatan |
| US-26 | Sebagai Dewan Pengawas, saya ingin menelusuri dan mengekspor log audit | Filter per pengguna, aksi, objek, rentang waktu; ekspor CSV/Excel; Auditor hanya melihat log penugasannya; Super Admin hanya melihat log sistem |
| US-27 | Sebagai Dewan Pengawas, saya ingin diingatkan meninjau log admin Google | Pengingat surel tiap 3 bulan; H-11 menyediakan kolom catatan hasil tinjauan yang tersimpan di log |

### M7 Dasbor, notifikasi, dan pengaturan

| Kode | User story | Kriteria penerimaan |
| --- | --- | --- |
| US-28 | Sebagai pengguna, saya ingin dasbor sesuai peran | Dewan Pengawas/Auditor: penugasan aktif, slot tertunda dan terlambat, persetujuan menunggu, berkas terbaru; PIC: permintaan untuk unitnya; Pengurus: laporan yang dibagikan |
| US-29 | Sebagai Super Admin, saya ingin mengelola unit, data pejabat, dan templat tanpa mengubah kode | Unit, nama dan surel pejabat, templat subfolder, jenis berkas, batas ukuran, dan teks pernyataan kerahasiaan tersimpan di basis data dan bisa diubah di H-13 |
| US-30 | Sebagai pengguna, saya ingin notifikasi surel yang relevan | Surel untuk permintaan baru, unggahan, tenggat, berbagi, dan persetujuan; dikirim lewat antrean dari akun notifikasi Google Workspace |

### Tahap 2

| Kode | User story | Kriteria penerimaan |
| --- | --- | --- |
| US-31 | Sebagai Auditor dan PIC, saya ingin berkomentar pada berkas untuk klarifikasi | Komentar per berkas, terlihat sesuai hak akses berkas, tercatat di log |
| US-32 | Sebagai Dewan Pengawas, saya ingin laporan aktivitas berkala | Ekspor Excel/PDF status permintaan dan aktivitas per penugasan dan per unit |
| US-33 | Sebagai pengguna, saya ingin mencari teks di dalam dokumen | Pencarian isi PDF dan dokumen Office, tetap dibatasi hak akses |
| US-34 | Sebagai Dewan Pengawas, saya ingin watermark pada unduhan PDF Rahasia | PDF Rahasia yang diunduh diberi watermark nama, surel, dan waktu pengunduh |

## 6. Kebutuhan Non-Fungsional

| Kode | Aspek | Kebutuhan |
| --- | --- | --- |
| NF-01 | Keamanan | HTTPS wajib (TLS 1.2+, HSTS); RBAC + izin folder dicek di server pada setiap permintaan; OWASP Top 10; rate limit login, unggah, unduh; CSP dan header keamanan |
| NF-02 | Privasi | Sesuai UU 27/2022; subdomain tidak ditautkan dari website yayasan; `noindex` dan `robots.txt` menolak mesin pencari (R5) |
| NF-03 | Kinerja | Halaman terbuka < 2 detik; unggah 10 MB < 30 detik di koneksi kantor |
| NF-04 | Ketersediaan | Uptime 99% pada jam kerja 07.00–17.00 WITA; cadangan harian terenkripsi di luar VPS, retensi 30 hari; RPO 24 jam, RTO < 4 jam; uji pemulihan tiap 3 bulan |
| NF-05 | Kegunaan | Responsif di laptop dan HP; bahasa Indonesia |
| NF-06 | Retensi | Log audit disimpan 10 tahun sesuai draf Piagam SPI (R6); masa simpan dokumen arsip menunggu keputusan |
| NF-07 | Audit | Log append-only dengan rantai hash dan salinan harian di luar server |
| NF-08 | Infrastruktur | VPS Rumahweb L (2 vCPU, 4 GB, 80 GB) bersama SIGAP pada srv1.vidatra.sch.id untuk uji coba (R8); pengguna sistem, database, dan pool PHP-FPM terpisah dari SIGAP; ClamAV dan Redis dipakai bersama; upgrade ke XL bila RAM rutin > 80%, disk > 70%, atau saat dipakai semua unit |
| NF-09 | Pemeliharaan | Laravel 13, Inertia v3 + React 19, Filament 5, MySQL 8, Laravel Socialite; kode di Yayasan-Vidatra/spi-vidatra dengan panduan instalasi |

## 7. Rilis dan Tahapan

Durasi mengikuti Rancangan Bagian 10 (pengembangan MVP 5 minggu). Minggu diganti tanggal kalender setelah tanggal mulai ditetapkan.

| Rilis | Isi | Kapan | Syarat lolos |
| --- | --- | --- | --- |
| Demo 1 | Fondasi, login SSO + 2FA, pernyataan kerahasiaan, penugasan dan folder baku, unggah dan versi berkas | Akhir minggu 2 | US-01–US-11 lolos |
| Demo 2 | Enkripsi Rahasia, tempat sampah, pencarian, permintaan dokumen, berbagi dan persetujuan, laporan baca saja | Akhir minggu 4 | US-12–US-21 lolos |
| Serah terima Tahap 1 | Pengendalian Super Admin, log audit berantai dan ekspor, dasbor, pengaturan, notifikasi; UAT bersama SPI dan satu unit | Akhir minggu 5, lalu UAT 2 minggu | US-01–US-30 lolos; berita acara UAT |
| Tahap 2 | Komentar, laporan aktivitas, pencarian isi, watermark unduhan | Setelah evaluasi 1 bulan | US-31–US-34 lolos |

## 8. Pemantauan Kesesuaian dengan Rancangan

Progres dicek pada tiga tingkat agar penyimpangan dari Rancangan r0 dan Daftar Revisi r1 ketahuan sebelum menumpuk. Status di matriks diperbarui langsung di dokumen ini.

### Jadwal pengecekan

| Kapan | Siapa | Yang dicek | Hasil |
| --- | --- | --- | --- |
| Setiap akhir hari kerja | Pengembang | Status US yang dikerjakan hari itu; hambatan | Matriks diperbarui |
| Demo 1, Demo 2, serah terima | Pengembang dan pimpinan | US target rilis dicoba langsung terhadap kriteria penerimaan dan daftar periksa di bawah | Status menjadi Sesuai rancangan atau Ada deviasi; catatan demo |
| Setiap ada perubahan dari rancangan | Pengembang, disetujui pimpinan | Alasan dan dampak perubahan | Baris baru di log deviasi sebelum dikerjakan |
| Sebelum dipakai semua unit | Pimpinan dan Dewan Pengawas | Semua US Tahap 1 Sesuai rancangan; uji akses antar-peran bersih | Berita acara serah terima |

### Daftar periksa setiap demo

- [ ] Setiap US target rilis lolos kriteria penerimaannya saat dicoba langsung, bukan hanya dilaporkan.
- [ ] Hak akses sesuai matriks (Rancangan Bagian 4 dengan revisi R1, R7): PIC tidak melihat unit lain; Super Admin tidak membuka isi Rahasia; Pengurus tidak bisa mengunduh, termasuk lewat URL langsung.
- [ ] Akses lewat URL langsung ke folder, berkas, dan rute unduh yang tidak dibagikan ditolak.
- [ ] Setiap aksi berkas, akses, dan peran tercatat di log; verifikasi rantai hash lolos.
- [ ] Struktur data sesuai Rancangan Bagian 9.2; perubahan tabel tercatat di log deviasi.
- [ ] Tidak ada fitur di luar cakupan yang ditambahkan tanpa log deviasi.

### Matriks keterlacakan

Acuan: F, UC, dan nomor bagian dari Rancangan r0; R dari Daftar Revisi r1.

| Kode | Acuan rancangan | Halaman | Target | Status | Catatan |
| --- | --- | --- | --- | --- | --- |
| US-01 | F-01, UC-01, R4 | H-01 | Demo 1 | Sesuai rancangan |  |
| US-02 | Bagian 6.1, R3 | H-02 | Demo 1 | Sesuai rancangan |  |
| US-03 | Bagian 6.8 | H-02 | Demo 1 | Sesuai rancangan | Penyuntingan teks via H-13 menyusul di US-29 |
| US-04 | Bagian 6.1 | H-12 | Demo 1 | Sebagian | Cabut sesi dipindah ke Serah terima (H-12). Langkah 5a: daftar sesi aktif (30 menit terakhir) per pengguna dan pencabutan satu atau semua sesi dengan alasan wajib, lewat satu service (ActiveSessions) untuk H-12 Sesi Aktif di panel (Super Admin) dan halaman Sesi Aktif di aplikasi (Dewan Pengawas; panel tetap khusus Super Admin). ID sesi tidak dikirim ke browser (dikenali dari hash SHA-256). Sesi yang sedang dipakai pencabut tidak bisa dicabut. Tercatat di log (akun.sesi_dicabut) dan memicu peringatan US-23 |
| US-05 | F-03, UC-03, Bagian 9.1 | H-04, H-05 | Demo 1 | Sesuai rancangan | Langkah 2b (r2 P1): dibuat Kepala SPI; Dewan Pengawas diberi tahu (notifikasi basis data, surel di US-30) |
| US-06 | UC-04 | H-05 | Demo 1 | Sesuai rancangan | Langkah 2b: penunjukan dan akses Rahasia auditor oleh Kepala SPI |
| US-07 | F-03, F-07 | H-05 | Demo 1 | Sesuai rancangan |  |
| US-08 | UC-13 | H-04 | Demo 1 | Sesuai rancangan | Cabut akses Peninjau Tamu selesai di Langkah 3 (US-19): share Peninjau Tamu dicabut saat ditutup dan tidak dipulihkan saat dibuka kembali. Langkah 2b: ditutup Kepala SPI dengan Dewan Pengawas diberi tahu. Langkah 4a: buka kembali diajukan Kepala SPI dengan alasan wajib dan berlaku setelah disetujui Dewan Pengawas di H-09; Kepala SPI diberi tahu |
| US-09 | F-04, Bagian 6.4 | H-05 | Demo 1 | Sesuai rancangan | Batas ukuran dan jenis berkas dari config (BERKAS_MAX_SIZE_MB) sampai US-29; syarat clamd.conf dan queue worker di README bagian Deploy. Langkah 2b (r2 P6): ZIP bersandi ditolak saat unggah, juga ZIP dengan lebih dari 10.000 entri atau lebih dari 100 MB setelah diekstrak (tidak melebihi MaxFiles/MaxScanSize clamd); ZIP bersandi bertingkat ditangkap clamd dengan AlertEncryptedArchive yes |
| US-10 | F-05 | H-06 | Demo 1 | Sesuai rancangan |  |
| US-11 | F-04, Bagian 6.2 | H-06 | Demo 1 | Sesuai rancangan | "Buka" dicatat saat isi berkas ditampilkan di pratinjau |
| US-12 | Bagian 6.3, R2 | H-05, H-06 | Demo 2 | Belum mulai | Diperketat: semua berkas di bawah folder Rahasia juga dienkripsi, termasuk lewat ubah label folder dan pindah folder. Isi dienkripsi saat unggah; pemindaian mendekripsi sambil mengalirkan ke clamd. Tanpa kunci, aksi yang mengenkripsi atau mendekripsi ditolak. Kunci di /etc/spi-vidatra/berkas-rahasia.key (README bagian Deploy) |
| US-13 | F-12 | H-14 | Demo 2 | Belum mulai | "Berkas miliknya" = semua versi diunggah auditor itu. Auditor melihat H-14 untuk penugasannya tanpa pulihkan/hapus permanen. Nama berkas di Tempat Sampah bisa dipakai lagi; pulihkan yang bentrok diberi akhiran "(dipulihkan YYYY-MM-DD)". Langkah 2b: pembersihan otomatis (berkas:kosongkan-sampah) dihapus; berkas berstatus "Siap dihapus permanen" sejak tanggal hapus + 30 hari dan baru saat itu bisa dihapus permanen, manual oleh Dewan Pengawas saja; Kepala SPI dan Dewan Pengawas memulihkan; semua peran hanya menghapus berkas miliknya; berkas di penugasan yang ditutup tidak bisa dihapus, dan berkas buangannya tetap di Tempat Sampah tanpa pulihkan atau hapus permanen sampai penugasan dibuka kembali (KF-13) |
| US-14 | F-11 | H-03 | Demo 2 | Belum mulai | Kotak cari di header (/cari) untuk Dewan Pengawas dan Auditor; disaring di query dengan aturan yang sama seperti FilePolicy. Kata kunci tidak dicatat di log |
| US-15 | F-08, UC-06 | H-07 | Demo 2 | Belum mulai |  |
| US-16 | F-08, UC-07 | H-08 | Demo 2 | Belum mulai |  |
| US-17 | UC-08 | H-07 | Demo 2 | Belum mulai | Salinan di 04 Bukti Unit mengikuti label folder 04 dan dipindai ulang; asal-usulnya (nomor permintaan, PIC pengunggah, auditor penerima) tercatat di log penyalinan dan tampil di H-05/H-06. Tambahan yang disetujui: permintaan:periksa-salinan menjadwalkan ulang salinan tertahan (butuh cron, Langkah 6); hasil periksa ditolak bila PIC sudah mengunggah versi lebih baru; auditor tanpa akses Rahasia tidak bisa memeriksa slot berlabel Rahasia. Langkah 2b: pemeriksa adalah Kepala SPI dan auditor yang ditunjuk; Dewan Pengawas tidak memeriksa (r2 Bagian 11) |
| US-18 | F-10, KF-08; F-21, KF-12, UC-17 (r2) | H-03, H-07 | Demo 2 | Belum mulai | H-3 dihitung 3 hari kerja sebelum tenggat (Senin–Jumat dikurangi libur nasional dan cuti bersama), diputuskan 27 November 2026; H-3 tidak dikirim bila tenggat dibuat atau diubah pada atau setelah tanggal H-3-nya, hari-H tetap. Eskalasi: slot yang belum Diterima setelah hari kerja ke-10 sesudah tenggat diteruskan ke Dewan Pengawas sekali per slot (termasuk Diunggah, ditandai tertahan di SPI), tampil di dasbor Dewan Pengawas sampai Diterima; slot penugasan ditutup tidak dieskalasi. Ubah tenggat di H-07 dengan alasan wajib. Pengingat dan eskalasi lewat scheduler pukul 07:00 WITA (butuh cron, Langkah 6); notifikasi masih di basis data dan tampil di H-03 sementara, surel di US-30. Langkah 2b: Kepala SPI diberi tahu setiap eskalasi dan melihat daftar eskalasi di H-03; ubah tenggat oleh Kepala SPI dan auditor yang ditunjuk, tidak lagi oleh Dewan Pengawas. Langkah 5a (F-21 tindak lanjut, keputusan 9 Des 2026): Kepala SPI mencatat di H-04 tanggal penyampaian rancangan LHA, LHA final, dan temuan berisiko tinggi (tanggal temuan disampaikan ke unit, dengan judul singkat), juga setelah penugasan ditutup; tenggat dihitung +10 hari kerja, +30 hari kalender, dan +10 hari kerja lalu disimpan; ubah tanggal dengan alasan wajib dan tandai selesai hanya oleh Kepala SPI. tindak-lanjut:eskalasi pukul 07.00 WITA di hari kerja meneruskan yang belum selesai sesudah tenggat ke Dewan Pengawas dan memberi tahu Kepala SPI (tabel escalations, jenis tindak_lanjut), tampil di H-03 sampai selesai; tanggal baru yang tenggatnya belum lewat mengakhiri eskalasi, dan eskalasi dibuka lagi bila tenggat baru juga lewat. Tanpa pengingat H-3 |
| US-19 | F-06, UC-09 | H-05, H-06, H-10 | Demo 2 | Belum mulai | Langkah 3 (keputusan 1 Des 2026): penerima satu pengguna (Auditor SPI, Pengurus Yayasan, PIC Unit, Peninjau Tamu), satu peran (Auditor SPI, Pengurus Yayasan), atau semua PIC satu unit; pemegang peran dan PIC yang ditambahkan belakangan ikut menerima. Dewan Pengawas dan Kepala SPI tidak dipilih karena sudah melihat semua. Kepala SPI dan Dewan Pengawas berbagi ke siapa saja; auditor yang ditunjuk hanya ke sesama Auditor SPI dan tanpa isi Rahasia. Penerima di luar tim SPI hanya hak baca; izin unduh hanya untuk Peninjau Tamu. Kelola setara auditor yang ditunjuk di folder itu, tanpa membagikan ulang. Share folder tidak membuka isi Rahasia di dalamnya, kecuali folder Rahasia itu sendiri yang dibagikan. Berlaku sampai akhir tanggal kedaluwarsa (WITA), dicek di setiap permintaan; `berbagi:akhiri-kedaluwarsa` pukul 00.05 WITA merapikan status dan log (butuh cron, Langkah 6). Penerima melihat daftarnya di H-10 Dibagikan kepada Saya. Notifikasi masih di basis data, surel di US-30 |
| US-20 | UC-10, R1 | H-09 | Demo 2 | Belum mulai | Langkah 3 (keputusan 1 Des 2026): pengajuan dibuat saat isi Rahasia (folder Rahasia atau di bawahnya, berkas berlabel Rahasia atau di folder Rahasia) dibagikan ke pengguna di luar Kepala SPI/Auditor SPI, ke peran Pengurus Yayasan, atau ke unit; semua anggota Dewan Pengawas selain pengaju diberi tahu. Diputuskan dengan kode 2FA aplikasi (kode cadangan tidak diterima), dibatasi 5 percobaan per menit. Ketua memutuskan; anggota lain memutuskan sebagai pengganti dengan alasan wajib dan Ketua diberi tahu; pengajuan Ketua sendiri diputuskan anggota lain tanpa alasan pengganti; pengaju tidak memutuskan pengajuannya sendiri. Tolak wajib beralasan; pengaju diberi tahu keputusan dan alasannya, penerima diberi tahu saat disetujui. Pengajuan yang belum diputuskan sampai tanggal kedaluwarsanya batal (Kedaluwarsa) |
| US-21 | UC-11, R7 | H-10 | Demo 2 | Belum mulai | Langkah 3 (keputusan 1 Des 2026): setiap halaman disajikan sebagai PNG ber-watermark nama, surel, dan waktu baca (WITA), dirender di server dengan Ghostscript (program sistem, `GHOSTSCRIPT_PATH`) dan GD; PDF asli tidak dikirim ke browser. Halaman lewat signed URL 5 menit yang terikat pengguna dan sesi, dibatasi 90 halaman per menit per pengguna. Rute unduh, pratinjau biasa, dan H-06 menolak Pengurus Yayasan dan PIC Unit untuk berkas yang dibagikan (berkas slot unit tetap bisa diunduh PIC, US-16); Peninjau Tamu mengunduh hanya bila diizinkan pembagi. Hanya PDF dan gambar yang bisa dibagikan ke luar tim SPI. Pembacaan dicatat di log audit sekali per sesi per versi (`berkas.dibaca_baca_saja`). Cetak menyembunyikan isi; tangkapan layar tidak bisa dicegah sepenuhnya |
| US-22 | R3 | H-09, H-12 | Serah terima | Belum mulai | Langkah 2b menyiapkan role_user (peran ganda) dan penanda Ketua Dewan Pengawas (role_user.is_chair). Satu-satunya peran ganda yang diizinkan adalah kepala-spi+auditor-spi; kombinasi lain ditolak di DemoAccountSeeder, akun:tetapkan-peran, dan nanti di pengajuan peran (RoleSlug::combinationRefusal). Bootstrap: super-admin atau dewan-pengawas:ketua; Kepala SPI di produksi lewat US-22. Langkah 4a (keputusan 1 Des 2026): H-12 di panel Filament (/panel/pengguna, berbahasa Indonesia) hanya untuk mengajukan perubahan peran (termasuk penanda Ketua dan unit PIC), reset 2FA, dan nonaktifkan akun (akun tidak aktif, semua peran dicabut, semua sesi dikeluarkan); tidak ada pengubahan akun langsung. Pengajuan disimpan di approval_requests dan diputuskan di H-09 dengan kode 2FA: Ketua memutuskan, anggota lain sebagai pengganti dengan alasan wajib (Ketua diberi tahu), pengajuan atas akun Ketua diputuskan anggota lain (P3), pemilik akun tidak memutuskan pengajuan atas akunnya sendiri. combinationRefusal, Super Admin aktif terakhir, dan Ketua satu-satunya dicek saat diajukan dan saat disetujui. Penanda Ketua dipindah saat Ketua baru disetujui. Batal bila ditolak atau tidak diputuskan dalam 7 hari (persetujuan:batalkan-kedaluwarsa setiap jam). Reset darurat lewat server: akun:reset-darurat dengan kode 2FA Admin IT dan anggota Dewan Pengawas yang hadir (r2 6.8 butir 7, README). Langkah 6b: akun awal peluncuran (Auditor SPI, PIC Unit, Pengurus Yayasan) lewat akun:impor-awal dari daftar yang disetujui Kepala SPI, sekali per instalasi sebelum peluncuran (log deviasi 11 Des 2026); sesudahnya semua perubahan peran lewat H-09 |
| US-23 | R3 | — | Serah terima | Belum mulai | Langkah 4a: SensitiveActionAlert (notifikasi basis data dan surel lewat antrean, MAIL_MAILER=log di lokal sampai US-30) ke Dewan Pengawas, Kepala SPI, dan Auditor SPI aktif untuk pengajuan, keputusan, dan pembatalan perubahan akun, login Super Admin, reset darurat, dan unduhan tidak wajar (berkas.download_alert, bawaan lebih dari 50 dalam 10 menit, r2 6.7). Setiap login tercatat (akun.masuk). Pencabutan sesi menyusul di Langkah 5. Langkah 5a: pencabutan sesi dan perubahan hari libur H-13 ikut diperingatkan |
| US-24 | F-09, Bagian 6.7, R3 | H-11 | Serah terima | Belum mulai | Tabel audit_logs dan pencatatan dasar berantai hash sudah dibuat di M2. Langkah 4b: baris genesis lewat migrasi menutup race condition pada tabel kosong (hanya baris pertama tanpa previous_hash); log:verifikasi (sinkron, untuk terminal) dan tombol "Verifikasi sekarang" di H-11 (Dewan Pengawas, dijalankan di antrean dengan status "sedang memverifikasi" sampai hasilnya tampil) memeriksa previous_hash dan hash setiap baris, mencatat hasilnya (log.diverifikasi), dan memperingatkan Dewan Pengawas dan tim SPI bila putus. Penghapusan baris paling akhir hanya terdeteksi lewat hash ujung yang dikirim ke luar server (US-25) |
| US-25 | Bagian 6.7, R3 | H-11 | Serah terima | Belum mulai | Langkah 4b: log:salin-harian pukul 00.15 WITA memverifikasi rantai, menulis log hari sebelumnya (WITA) ke JSON beserta hash ujung, menyimpan salinan lokal 30 hari, mengunggah ke folder Shared Drive lewat service account berperan Kontributor (tidak bisa menghapus; nonaktif sampai LOG_DRIVE_CREDENTIALS_PATH dan LOG_DRIVE_FOLDER_ID diisi; token JWT ditandatangani sendiri tanpa paket), dan mengirim hash ujung ke penerima di luar domain (F-20). Penerima disimpan di basis data (log_hash_recipients), LOG_HASH_RECIPIENTS hanya isi awal; perubahan lewat pengajuan Super Admin yang disetujui Ketua Dewan Pengawas di H-09, dengan pemberitahuan ke alamat lama dan baru saat diajukan dan saat berlaku. Daftar penerima tercantum di surel harian dan di log audit. Kegagalan (rantai putus, unggah gagal, surel gagal, tanpa penerima) dicatat (log.salinan_gagal) dan diperingatkan. Status salinan terakhir dan penerima tampil di H-11. Langkah penyiapan di README |
| US-26 | UC-12 | H-11 | Serah terima | Belum mulai | Langkah 4b: filter pengguna, aksi, jenis objek, dan rentang tanggal (WITA); Dewan Pengawas melihat semua, Kepala SPI semua log penugasan dan folder umum (Regulasi dan Templat, termasuk berkas yang sudah dihapus permanen), Auditor SPI log penugasan tempat ia ditunjuk, Super Admin hanya log sistem (akun, log, dan pengajuan perubahan akun). Penyaringan memakai kolom audit_logs.assignment_id turunan yang tidak ikut di-hash, diisi mundur untuk baris lama. "Excel" dipenuhi ekspor CSV ber-BOM UTF-8 dengan pemisah ";" yang terbuka di Excel; isi yang diawali =, +, -, @ diberi tanda kutip; setiap ekspor tercatat (log.diekspor). Tampilan H-11: aksi berlabel bahasa Indonesia (pilihan filter dikelompokkan), objek ditampilkan dengan namanya bila masih ada beserta #id, rincian sebagai pasangan kunci-nilai berlabel dengan hash dipendekkan (lengkap di tooltip) dan opsi JSON mentah; ekspor CSV tetap memuat nilai mentah |
| US-27 | R3 | H-11 | Serah terima | Belum mulai | Langkah 4b: log:ingatkan-tinjauan-google pada 1 Januari, April, Juli, dan Oktober pukul 08.00 WITA mengirim notifikasi basis data dan surel (lewat antrean) ke Dewan Pengawas aktif dan mencatatnya. Di H-11 Dewan Pengawas mencatat tanggal tinjauan, ada atau tidaknya temuan, dan catatan (wajib); tersimpan sebagai baris log audit (log.tinjauan_google_dicatat). H-11 menampilkan tinjauan terakhir dan peringatan bila belum pernah atau lebih dari 3 bulan |
| US-28 | F-02 | H-03 | Serah terima | Belum mulai | Langkah 5b (keputusan 9 Des 2026): dasbor per peran menggantikan dasbor sementara; semua peran melihat notifikasinya. Dewan Pengawas: eskalasi terbuka (slot dan tindak lanjut), pengajuan dan berbagi Rahasia yang menunggu di H-09, penugasan aktif per unit, status rantai log dan salinan harian, 10 berkas terbaru. Kepala SPI (juga peran ganda Kepala SPI + Auditor SPI): semua penugasan aktif dengan jumlah slot terlambat dan menunggu diperiksa, tindak lanjut yang lewat tenggat (ditandai merah) atau tenggatnya dalam 5 hari kerja, eskalasi terbuka, 10 berkas terbaru. Auditor SPI: penugasan tempat ia ditunjuk, slot yang menunggu diperiksa, slot terlambat, 10 berkas terbaru. PIC Unit: permintaan terbuka untuk unitnya (belum diunggah, terlambat, tenggat terdekat dulu, tanpa kode penugasan) dan yang dibagikan kepadanya. Pengurus Yayasan dan Peninjau Tamu: yang dibagikan kepadanya beserta tanggal kedaluwarsa. Berkas terbaru memakai aturan lihat berkas (Rahasia hanya bagi yang berhak). Super Admin dialihkan ke dasbor panel |
| US-29 | UC-14 | H-13 | Serah terima | Belum mulai | Langkah 5a (keputusan 9 Des 2026): grup Pengaturan di panel Filament (/panel/pengaturan, Super Admin). Unit (kode tetap setelah dibuat; unit yang dipakai PIC, penugasan, permintaan, atau berbagi tidak bisa dihapus) dan hari libur (pengganti HolidaySeeder untuk koreksi) diubah langsung dan tercatat di log; perubahan hari libur juga memicu peringatan US-23 karena menggeser tenggat dan eskalasi. Teks pernyataan kerahasiaan, jenis berkas dan batas ukuran (tabel settings, bawaan dari config/berkas.php, plafon 50 MB sesuai PHP 50M dan Nginx 55M), serta templat subfolder (penanda 02 dan 04 tidak bisa dihapus atau diubah penandanya; templat yang sudah dipakai penugasan tidak bisa dihapus; hanya berlaku untuk penugasan baru) lewat pengajuan ubah_pengaturan di H-09, satu pengajuan menunggu per pengaturan, isi lengkapnya tampil di H-09. Teks kerahasiaan berversi: versi baru diminta disetujui semua pengguna di permintaan berikutnya, termasuk yang sedang login. Data pejabat baca saja dengan tautan ke H-12. roles.requires_two_factor tidak bisa diubah lewat UI |
| US-30 | F-10 | — | Serah terima | Belum mulai | Langkah 5b (keputusan 9 Des 2026): semua notifikasi dalam aplikasi juga dikirim lewat surel dari noreply-spi@vidatra.sch.id (SMTP relay Google Workspace dibatasi IP VPS, wajib TLS, MAIL_EHLO_DOMAIN=vidatra.sch.id; langkah di README), termasuk pengingat H-3 dan hari-H, eskalasi dan selesainya eskalasi slot dan tindak lanjut, berbagi, pengajuan, dan peringatan US-23. Notifikasi dalam aplikasi langsung tersimpan; surel lewat antrean setelah transaksi selesai, dicoba 3 kali, lalu failed_jobs dan log aplikasi tanpa menggagalkan aksinya. Templat berbahasa Indonesia dengan tautan absolut ke notifikasi (hak diperiksa saat diklik) dan footer "Surel otomatis, jangan dibalas". Objek Rahasia (folder permintaan Rahasia, berbagi Rahasia, pengajuan hapus berkas Rahasia): surel hanya kalimat umum dan tautan; di aplikasi nama berkas Rahasia diganti "berkas Rahasia" bagi penerima yang tidak boleh melihatnya. Belum ada pengaturan berhenti berlangganan |
| US-31 | F-13 | H-06 | Tahap 2 | Belum mulai |  |
| US-32 | F-15 | H-11 | Tahap 2 | Belum mulai |  |
| US-33 | F-16 | H-03 | Tahap 2 | Belum mulai |  |
| US-34 | F-14 | H-06 | Tahap 2 | Belum mulai |  |

### Log deviasi

Setiap perbedaan dari Rancangan r0 dicatat di sini dan disetujui sebelum dikerjakan. Baris di bawah berasal dari Daftar Revisi r1.

| Tanggal | Kode terkait | Perubahan dari rancangan | Alasan | Disetujui oleh |
| --- | --- | --- | --- | --- |
| 2026-11-23 | US-20, US-22, semua peran | Peran Kepala SPI dirangkap Dewan Pengawas (R1) | Yayasan belum punya Kepala SPI | Pak Randy |
| 2026-11-23 | US-12, US-22 | Super Admin = Admin IT Yayasan dengan pengendalian (R2) | Penegasan pemegang peran | Pak Randy |
| 2026-11-23 | US-02, US-22–US-25, US-27 | Ditambah 2FA aplikasi, persetujuan peran oleh Ketua Dewan Pengawas, peringatan otomatis, log berantai hash dan salinan luar server, tinjauan log Google 3 bulanan (R3) | Mengendalikan kewenangan Super Admin; Pasal 20 Peraturan WBS | Pak Randy |
| 2026-11-23 | US-01 | Dewan Pengawas dan Pengurus dibuatkan akun @vidatra.sch.id lewat formulir terpisah (R4) | Login hanya untuk akun domain | Pak Randy |
| 2026-11-23 | NF-02 | Subdomain tidak dipublikasikan; noindex (R5) | Mengurangi paparan sistem internal | Pak Randy |
| 2026-11-23 | NF-06 | Log audit disimpan 10 tahun, bukan 5 tahun (R6) | Mengikuti draf Piagam SPI | Pak Randy |
| 2026-11-23 | US-21 | Pengurus Yayasan hanya melihat laporan final, tanpa unduh (R7) | Keputusan pimpinan | Pak Randy |
| 2026-11-23 | NF-08 | VPS dipakai bersama SIGAP, paket L untuk uji coba, upgrade ke XL bila perlu (R8) | Biaya awal lebih rendah; upgrade Rumahweb pro-rata tanpa migrasi data | Pak Randy |
| 2026-11-23 | US-22 | Perintah bootstrap akun:tetapkan-peran untuk Super Admin dan Dewan Pengawas pertama, di luar alur persetujuan | Belum ada Dewan Pengawas untuk menyetujui saat sistem pertama dipasang; hanya bisa dijalankan sekali per peran lewat SSH | (menunggu persetujuan) |
| 2026-11-23 | US-22 | DemoAccountSeeder menetapkan peran akun uji dari DEMO_ACCOUNTS di luar alur persetujuan, kecuali menetapkan atau mengubah peran super-admin; jalur sementara khusus non-produksi (hanya APP_ENV local/staging, menolak di production), setiap penetapan tercatat di audit_logs | Uji coba M2 butuh akun Auditor SPI sebelum alur persetujuan peran (US-22) selesai; dihapus setelah US-22 selesai | (menunggu persetujuan) |
| 2026-11-27 | US-18 | Ubah tenggat permintaan untuk sementara oleh Auditor penugasan dan Dewan Pengawas; pengalihan ke Kepala SPI di Langkah 2b (keputusan 5). Selesai di Langkah 2b (30 Nov 2026) | Peran Kepala SPI belum ada sampai Langkah 2b | (menunggu persetujuan) |
| 2026-11-27 | US-18 | Kepala SPI belum diberi tahu saat eskalasi (UC-17 langkah 2) dan belum melihat daftar eskalasi; titik ekstensi disiapkan untuk Langkah 2b. Selesai di Langkah 2b (30 Nov 2026) | Peran Kepala SPI belum ada sampai Langkah 2b | (menunggu persetujuan) |
| 2026-11-27 | US-18 | Daftar libur nasional dan cuti bersama diisi lewat HolidaySeeder (2026 dan 2027 sesuai SKB), belum dikelola di Pengaturan | Halaman Pengaturan dikerjakan di US-29; sejak Langkah 5a koreksi lewat H-13 Hari Libur, seeder tetap untuk isi awal | (menunggu persetujuan) |
| 2026-11-27 | US-18 | Pengingat H-3 tidak dikirim untuk tenggat yang dibuat atau diubah pada atau setelah tanggal H-3-nya; pengingat hari-H tetap dikirim | Notifikasi permintaan baru atau ubah tenggat sudah menjadi pemberitahuan pertama | (menunggu persetujuan) |
| 2026-11-30 | Semua peran, US-05–US-08, US-13, US-17, US-18 | Kepala SPI dipisah dari Dewan Pengawas (menggantikan R1): Kepala SPI membuat, menutup, dan mengatur tim semua penugasan termasuk yang Rahasia, memeriksa slot, mengubah tenggat, dan memulihkan berkas; Dewan Pengawas mengawasi dan menyetujui. Hak operasional Dewan Pengawas (subfolder, unggah, permintaan dokumen) dikendalikan config peran.dewan_pengawas_operasional, sementara true | Rancangan r2 P1 dan Bagian 4; hak operasional Dewan Pengawas menunggu keputusan r2 Bagian 10.3 | Pimpinan (Rancangan r2) |
| 2026-11-30 | US-08 | Untuk sementara Dewan Pengawas membuka kembali penugasan langsung, dengan alasan wajib yang tercatat di log dan dikirim ke Kepala SPI, bukan lewat pengajuan Kepala SPI yang disetujui Dewan Pengawas (r2 Bagian 4). Selesai di Langkah 4a (1 Des 2026): Kepala SPI mengajukan, Dewan Pengawas menyetujui di H-09 | Alur pengajuan dan persetujuan dibuat di Langkah 4 | (menunggu persetujuan) |
| 2026-11-30 | US-13 | Menghapus berkas milik orang lain belum bisa dilakukan siapa pun, termasuk Dewan Pengawas dan Kepala SPI; semua peran hanya menghapus berkas yang semua versinya ia unggah. Selesai di Langkah 4a (1 Des 2026): Kepala SPI dan auditor yang ditunjuk mengajukan hapus berkas milik orang lain, berkas pindah ke Tempat Sampah setelah disetujui Dewan Pengawas | Menunggu alur pengajuan hapus yang disetujui Dewan Pengawas di Langkah 4 | (menunggu persetujuan) |
| 2026-11-30 | US-13 | Hapus permanen manual langsung oleh Dewan Pengawas tanpa pengajuan, baru setelah 30 hari di Tempat Sampah; penghapusan otomatis dihapus, berkas hanya ditandai "Siap dihapus permanen" . Selesai di Langkah 4a (1 Des 2026): hapus permanen diajukan Kepala SPI atau Dewan Pengawas dan disetujui anggota Dewan Pengawas lain di H-09 | F-12 r2: hapus permanen atas persetujuan Dewan Pengawas; alur pengajuan di Langkah 4 | (menunggu persetujuan) |
| 2026-12-01 | US-19, US-21 | H-10 dipakai sebagai "Dibagikan kepada Saya" untuk semua penerima share (auditor, Pengurus Yayasan, PIC Unit, Peninjau Tamu), bukan hanya laporan final; Peninjau Tamu membaca lewat H-10, bukan H-05/H-06 | Satu daftar untuk semua share; penerima di luar tim SPI tidak membuka halaman penugasan | (menunggu persetujuan) |
| 2026-12-01 | US-19 | Ditambah penerima "semua PIC satu unit"; peran PIC Unit dan Peninjau Tamu tidak bisa dipilih sebagai peran penerima; auditor tidak membagikan isi Rahasia (matriks: "ke sesama SPI") | Mencegah share terbuka untuk semua PIC atau semua Peninjau Tamu; akses Rahasia auditor dikendalikan Kepala SPI (UC-04) | (menunggu persetujuan) |
| 2026-12-01 | US-22 | Satu tabel approval_requests untuk semua pengajuan yang disetujui Dewan Pengawas (perubahan peran, reset 2FA, nonaktifkan akun, buka kunci penugasan, hapus permanen, hapus berkas milik orang lain), menggantikan role_change_requests di Rancangan r2 Bagian 9.2; berbagi Rahasia tetap di shares dan tampil di antrean H-09 yang sama | Satu antrean dan satu aturan penyetuju untuk semua jenis pengajuan | (menunggu persetujuan) |
| 2026-12-01 | US-22 | Ditambah pengajuan nonaktifkan akun (akun tidak aktif, semua peran dicabut, semua sesi dikeluarkan) dengan persetujuan yang sama seperti perubahan peran; belum ada US tersendiri | Kebutuhan saat pegawai keluar atau pindah tugas | (menunggu persetujuan) |
| 2026-12-01 | US-22, US-20 | Anggota Dewan Pengawas selain Ketua boleh memutuskan semua jenis pengajuan sebagai pengganti Ketua dengan alasan wajib, dan Ketua diberi tahu; r2 hanya menyebut anggota lain untuk pengajuan atas akun Ketua (P3) | Persetujuan tidak tertahan bila Ketua berhalangan, misalnya kehilangan perangkat 2FA (risiko r2 10.2) | (menunggu persetujuan) |
| 2026-12-01 | US-25 | Alamat penerima hash ujung rantai (F-20) disimpan di basis data, bukan hanya .env (.env hanya isi awal); perubahan alamat lewat jenis pengajuan baru di approval_requests (diajukan Super Admin, diputuskan Ketua Dewan Pengawas dengan 2FA, aturan penyetuju sama), dengan pemberitahuan ke alamat lama dan baru saat diajukan dan saat berlaku; alamat di domain yayasan ditolak; daftar penerima dicantumkan di setiap surel harian dan di log audit | Mencegah alamat diganti diam-diam lewat server atau satu pihak, karena alamat ini bukti di luar jangkauan admin | (menunggu persetujuan) |
| 2026-12-01 | US-23 | Ditambah peringatan unduhan tidak wajar (lebih dari 50 dalam 10 menit oleh satu akun, diatur di config) dari r2 6.7, yang tidak tercantum di kriteria US-23 | Rancangan r2 6.7 | (menunggu persetujuan) |
| 2026-12-09 | US-29 | Teks pernyataan kerahasiaan, jenis berkas dan batas ukuran, serta templat subfolder tidak diubah langsung oleh Super Admin di H-13 seperti bunyi US-29, tetapi lewat pengajuan ubah_pengaturan yang disetujui Ketua Dewan Pengawas dengan 2FA di H-09 (aturan penyetuju sama dengan Langkah 4a); unit dan hari libur tetap langsung, dan perubahan hari libur memicu peringatan US-23 | Prinsip pengendalian Super Admin r2 6.8: pengaturan yang menyangkut kerahasiaan, keamanan unggahan (6.4), klasifikasi bawaan folder, dan struktur 9.1 yang sudah disahkan tidak diubah satu pihak; hari libur menggeser tenggat dan eskalasi F-21 | (menunggu persetujuan) |
| 2026-12-09 | US-18, F-21 | Sumber tenggat tindak lanjut (r2 10.3, masih terbuka di rancangan): tabel follow_ups baru per penugasan, diisi Kepala SPI; eskalasi tindak lanjut dikirim sehari kerja setelah tenggat terlewat (bukan setelah 10 hari kerja seperti slot permintaan), memakai tabel escalations dengan satu baris per tindak lanjut yang bisa dibuka lagi | Usulan r2 10.3; satu temuan berisiko tinggi per baris karena satu penugasan bisa punya beberapa temuan; F-21 menyebut "melewati tenggat" | (menunggu persetujuan) |
| 2026-12-09 | US-30 | Surel dikirim untuk semua notifikasi, bukan hanya permintaan baru, unggahan, tenggat, berbagi, dan persetujuan; ditambah notifikasi eskalasi slot selesai ke Dewan Pengawas dan tim SPI. Untuk objek Rahasia isi surel hanya kalimat umum dan tautan | Satu aturan untuk semua notifikasi; surel adalah saluran yang paling mudah bocor | (menunggu persetujuan) |
| 2026-12-11 | US-22, US-01 | Akun awal peluncuran (Auditor SPI, PIC Unit, Pengurus Yayasan) dibuat lewat perintah akun:impor-awal dari CSV yang disetujui Kepala SPI (--disetujui-oleh dan --dokumen persetujuan wajib), bukan lewat pengajuan Super Admin yang disetujui Dewan Pengawas di H-09 (r2 UC-15). Kepala SPI, Dewan Pengawas termasuk Ketua, Super Admin, dan Peninjau Tamu ditolak di CSV, sehingga Kepala SPI tidak menyetujui perannya sendiri; Kepala SPI dipasang lebih dulu lewat H-09. Hanya sekali per instalasi dan sebelum peluncuran (ditolak bila log audit sudah memuat ringkasan akun.impor_awal atau sudah ada pengguna aktif dengan peran selain Super Admin, Ketua Dewan Pengawas, dan Kepala SPI). Setiap akun tercatat di log audit dengan penyetuju dan dokumen, dan satu peringatan US-23 berisi daftar akun dikirim ke Dewan Pengawas dan tim SPI | Puluhan akun awal sekaligus tidak praktis lewat pengajuan satu per satu di H-09; daftar pegawai dan unit dikuasai Kepala SPI | (menunggu persetujuan) |
| 2026-12-11 | NF-04 | Cadangan harian ke Shared Drive yayasan lewat restic dan rclone (paket sistem apt), retensi P4, uji pulihkan otomatis tiap 3 bulan. Shared Drive cadangan terpisah dari Shared Drive salinan log; Pengelola Ketua Dewan Pengawas, Admin IT bukan anggota; service account sebagai Pengelola konten, bukan Kontributor seperti salinan log, karena restic harus menghapus berkas kuncinya dan paket lama saat prune. Pengelola konten hanya memindahkan ke Sampah, sehingga isi yang dihapus lewat server bisa dipulihkan Pengelola selama 30 hari. Sandi repositori disegel Dewan Pengawas tetapi salinannya ada di server untuk cadangan otomatis | Tanpa biaya penyimpanan tambahan (r2 10.3: tempat cadangan bulanan dan tahunan); mekanisme service account sama dengan Langkah 4 | (menunggu persetujuan) |
| 2026-12-11 | r2 9.3 | Isi Shared Drive sementara diekspor Kepala SPI ke folder lokal (unduh folder atau Google Takeout) beserta manifest hash bila ada, lalu diimpor dengan impor:shared-drive; alat impor tidak membaca Drive langsung lewat service account. Hash sebelum: MD5 dari Drive bila ada di manifest (dicocokkan dengan berkas ekspor), lalu SHA-256 manifest, lalu dihitung dari berkas ekspor; berkas tanpa MD5 Drive (misalnya Google Docs asli) ditandai tanpa hash asal. Isi 02 Permintaan Dokumen diimpor ke 04 Bukti Unit; Arsip dan penugasan yang tidak cocok kodenya masuk laporan tanpa diimpor | Service account tidak diberi akses ke Shared Drive SPI (Admin IT bukan anggota, r2 9.3 butir 2); pengekspor adalah pemilik isi | (menunggu persetujuan) |

## 9. Asumsi dan Pertanyaan Terbuka

**Asumsi:**

- Pengembang satu orang, mengerjakan MVP dalam 5 minggu di atas starter Laravel + Inertia + Filament yang sudah ada di repo.
- VPS SIGAP (paket L, srv1.vidatra.sch.id) tersedia sebelum Demo 1; selama belum ada, pengembangan berjalan lokal di Laragon.
- Nama pejabat, unit, dan anggota tim SPI diinput lewat Pengaturan, bukan ditanam di kode.
- Akun Google Workspace untuk Dewan Pengawas dan Pengurus sudah dibuat sebelum UAT.

**Pertanyaan terbuka:**

- [x] Peran Kepala SPI dipegang Ketua Dewan Pengawas saja, atau semua anggota Dewan Pengawas. Diputuskan di Rancangan r2 (P1): Kepala SPI dipegang Auditor Internal, terpisah dari Dewan Pengawas.
- [ ] Masa simpan dokumen arsip penugasan (log audit sudah 10 tahun).
- [ ] Pemegang kata sandi root VPS: Admin IT, atau disimpan tersegel oleh Dewan Pengawas.
- [ ] Templat subfolder dan jenis dokumen final dari SPI.
- [ ] Tanggal mulai pengerjaan, untuk mengganti minggu dengan tanggal kalender.
