# PRD Perubahan r3 Folder Kerja SPI

Dec 23, 2026 @Luthfianda Salsabila

PRD ini melanjutkan PRD Folder Kerja SPI Vidatra (US-01 sampai US-34) dan menerjemahkan [Rancangan Perubahan r3](https://claude.ai/artifact/Wxws8tdN1BnRR78wFyuHzY) menjadi kebutuhan yang bisa dikerjakan dan diuji. Bila keduanya berbeda, yang berlaku untuk perubahan ini adalah PRD ini.

## 1. Ringkasan

**Tujuan:**

1. Auditor meminta dokumen ke satu, beberapa, atau semua unit dari satu tempat, dengan cara kerja seperti Google Drive.
2. Kepala sekolah dan PIC mengelola folder dan dokumen unitnya sendiri, sesuai bidang masing-masing.
3. Auditor memakai dokumen itu sebagai bukti di penugasan tanpa menyalin berkas.
4. Kepala SPI, Auditor SPI, Dewan Pengawas, dan Pengurus Yayasan melihat rangkuman dalam satu laporan.
5. Pemegang peran Kepala SPI dan Auditor SPI bekerja dengan satu peran aktif.

**Di luar cakupan:**

- Menyunting dokumen langsung di browser.
- Sinkronisasi dengan Google Drive.
- Kombinasi peran selain Kepala SPI dan Auditor SPI.
- Akses untuk pihak di luar yayasan.
- Perubahan pada Tahap 2 lama (US-31 sampai US-34).

## 2. Keputusan dan asumsi

A-1 sampai A-4 sudah diputuskan pada 23 Desember 2026. A-5 sampai A-8 masih asumsi, dan pengerjaan tetap berjalan sambil menunggu konfirmasi.

| Kode | Isi | Status | Bila berubah |
| --- | --- | --- | --- |
| A-1 | Ketua Harian menjadi kepala unit Pelaksana Harian dan melihat semua bidang di unitnya | Diputuskan | Ubah penanda kepala unit; tanpa ubah kode |
| A-2 | Yayasan dan Pelaksana Harian adalah satu unit. Unit YYS digabung ke PH dengan nama Pelaksana Harian (Yayasan), di bawah Pengurus Yayasan | Diputuskan | Nama unit bisa diubah di panel |
| A-3 | Pengurus Yayasan hanya membaca PDF dan gambar. Berkas Office menampilkan nama dan status saja | Diputuskan | Tambah konversi ke PDF sebagai pekerjaan terpisah |
| A-4 | 06 Daftar Keluaran Audit berupa folder berkas biasa | Diputuskan | Tambah tabel isian sebagai pekerjaan terpisah |
| A-5 | Pengurus Yayasan membaca semua Permintaan Dokumen dan laporan gabungan | Menunggu pimpinan | Matikan lewat konfigurasi |
| A-6 | Auditor SPI melihat semua Permintaan Dokumen | Menunggu pimpinan | Batasi ke permintaan buatannya dan penugasannya lewat konfigurasi |
| A-7 | Kepala SPI mengatur jabatan dan bidang PIC tanpa persetujuan Dewan Pengawas | Menunggu pimpinan | Pengaturan ini dilewatkan ke alur Persetujuan |
| A-8 | Ekspor PDF laporan memakai pustaka PHP `barryvdh/laravel-dompdf` | Asumsi | Ganti dengan cetak dari browser |

A-5, A-6, dan A-7 mengubah aturan akses. Ketiganya boleh dikerjakan di lokal, tetapi **tidak diaktifkan di server sebelum pimpinan menyetujuinya**.

## 3. Peta halaman

| Kode | Halaman | Isi pokok | Pengguna |
| --- | --- | --- | --- |
| H-15 | Permintaan Dokumen | Daftar permintaan aktif dan arsip, tombol Buat permintaan | Kepala SPI, Auditor SPI, Dewan Pengawas, Pengurus Yayasan, PIC Unit |
| H-16 | Buat Permintaan | Nama, tenggat, unit, bidang, daftar dokumen, penugasan terkait | Kepala SPI, Auditor SPI |
| H-17 | Ruang Permintaan | Kartu per unit, lalu folder dan berkas di dalam unit | Sama dengan H-15; PIC langsung masuk ke ruang unitnya |
| H-18 | Jabatan dan Bidang PIC | Bidang per unit dan pemegangnya | Kepala SPI |
| H-19 | Laporan Gabungan | Rangkuman satu permintaan atau satu penugasan | Kepala SPI, Auditor SPI, Dewan Pengawas, Pengurus Yayasan |
| H-20 | Pilih Peran | Pilihan peran setelah masuk | Akun dengan dua peran |
| H-05 | Ruang Penugasan (berubah) | Empat tab: Dokumen, Permintaan, Tim, Tindak Lanjut | Seperti sekarang |
| H-07, H-08 | Halaman permintaan lama | Digantikan H-15 sampai H-17; alamat lama dialihkan agar tautan di surel lama tetap berfungsi | Tidak dipakai lagi |

Menu **Permintaan Dokumen** berada tepat sebelum **Penugasan** di bilah atas.

## 4. Kebutuhan fungsional

### M8 Jabatan dan bidang PIC

| Kode | User story | Kriteria penerimaan |
| --- | --- | --- |
| US-35 | Sebagai Kepala SPI, saya ingin mengatur bidang setiap PIC | Satu PIC bisa memegang beberapa bidang dan satu bidang bisa dipegang beberapa PIC; hanya PIC aktif dari unit itu yang bisa dipilih; setiap perubahan tercatat di log audit |
| US-36 | Sebagai Kepala SPI, saya ingin menambah bidang sendiri | Nama bidang baru berlaku untuk satu unit; nama kembar di unit yang sama ditolak; bidang yang sudah dipakai permintaan tidak bisa dihapus, hanya dinonaktifkan |
| US-37 | Sebagai kepala sekolah, saya ingin melihat semua bidang di unit saya | Pemegang bidang berpenanda kepala unit melihat dan mengunggah di semua bidang unitnya |

Bidang bawaan: Kepala Sekolah, Sarpras, Pendidikan, dan Bendahara untuk SD, SMP, dan SMA; Ketua Harian, Sarpras, Pendidikan, dan Keuangan untuk Pelaksana Harian (Yayasan). Kepala Sekolah dan Ketua Harian berpenanda kepala unit.

| Kode | User story | Kriteria penerimaan |
| --- | --- | --- |
| US-61 | Sebagai Kepala SPI, saya ingin Yayasan dan Pelaksana Harian menjadi satu unit | Pilihan unit hanya SD, SMP, SMA, dan Pelaksana Harian (Yayasan); PIC, penugasan, permintaan, dan berbagi milik YYS pindah ke PH tanpa ada yang hilang; kode penugasan dan nama folder lama yang memuat YYS tidak berubah |

### M9 Permintaan Dokumen

| Kode | User story | Kriteria penerimaan |
| --- | --- | --- |
| US-38 | Sebagai Auditor, saya ingin membuat satu permintaan untuk banyak unit | Bisa memilih satu, beberapa, atau semua unit, dan minimal satu bidang per unit; satu ruang terbentuk per unit; tenggat tidak boleh sebelum hari ini; daftar dokumen dan penugasan terkait boleh kosong; unit tanpa PIC diberi peringatan sebelum disimpan |
| US-39 | Sebagai Auditor, saya ingin melihat kemajuan semua unit | H-17 menampilkan satu kartu per unit berisi jumlah diterima, perlu perbaikan, terlambat, atau belum ada unggahan |
| US-40 | Sebagai PIC, saya ingin hanya melihat bagian saya | PIC hanya melihat bidangnya, kepala unit melihat semua bidang unitnya; membuka alamat ruang unit atau bidang lain menghasilkan 404 |
| US-41 | Sebagai PIC atau kepala sekolah, saya ingin membuat folder dan mengunggah | Bisa membuat folder bertingkat di dalam bidang, mengunggah banyak berkas dengan tombol atau seret; format, ukuran, dan pemindaian virus mengikuti aturan yang ada |
| US-42 | Sebagai PIC, saya ingin merapikan unggahan saya | Bisa mengganti nama, memindahkan di dalam bidang yang sama, dan menghapus unggahan sendiri selama belum Diterima; berkas terhapus masuk Tempat Sampah |
| US-43 | Sebagai PIC, saya ingin tahu dokumen apa yang diminta | Daftar dokumen tampil di atas folder beserta statusnya; setiap dokumen di daftar punya tombol unggah sendiri |
| US-44 | Sebagai Auditor, saya ingin memeriksa dokumen | Menandai Diterima atau Perlu Perbaikan; catatan wajib untuk keduanya seperti sekarang; dokumen yang belum lolos pemindaian tidak bisa diperiksa; PIC pengunggah dan kepala unit diberi tahu |
| US-45 | Sebagai Auditor, saya ingin membuka lagi dokumen yang sudah Diterima | Diterima bisa diubah menjadi Perlu Perbaikan dengan alasan; unit bisa mengunggah versi baru; versi yang pernah diterima tetap tersimpan |
| US-46 | Sebagai Auditor, saya ingin menambah unit, bidang, atau dokumen pada permintaan yang berjalan | Yang ditambahkan mendapat ruang atau baris baru dan pemberitahuan; unit dan dokumen yang sudah ada tidak berubah |
| US-47 | Sebagai sistem, saya harus menjaga tenggat | Pengingat 3 hari kerja sebelum tenggat dan pada hari tenggat; 10 hari kerja setelah tenggat diteruskan ke Dewan Pengawas (Piagam Pasal 17 ayat (2)) |
| US-48 | Sebagai Pengurus Yayasan, saya ingin memantau semua permintaan | Membaca PDF dan gambar per halaman dengan watermark; tanpa unduh, cetak, unggah, atau ubah status; isi Rahasia tidak tampil |

**Kapan unit dianggap selesai:** bila ada daftar dokumen, saat semua dokumen di daftar Diterima. Bila tidak ada daftar, saat auditor menekan Tandai unit selesai. Permintaan selesai saat semua unitnya selesai. US-45 dan US-46 membuka kembali status selesai itu.

### M10 Penugasan

| Kode | User story | Kriteria penerimaan |
| --- | --- | --- |
| US-49 | Sebagai Auditor, saya ingin folder Daftar Keluaran Audit | Penugasan baru dan yang masih aktif punya 8 folder dengan 06 Daftar Keluaran Audit, 07 Laporan, dan 08 Tindak Lanjut; berkas yang ada tidak hilang atau berpindah folder |
| US-50 | Sebagai Auditor, saya ingin melihat permintaan dari penugasan | Tab Permintaan dan folder 02 menampilkan permintaan yang terkait dengan penugasan itu, dengan data yang sama seperti menu Permintaan Dokumen |
| US-51 | Sebagai Auditor, saya ingin menautkan dokumen unit | Bisa memilih beberapa dokumen berstatus Diterima dari satu atau beberapa unit; tautan menampilkan unit asal, bidang, dan nomor versi; berkas tidak disalin |
| US-52 | Sebagai Auditor, saya ingin bukti tidak berubah setelah ditautkan | Tautan selalu membuka versi yang dipilih; auditor diberi tahu bila ada versi lebih baru dan bisa memperbaruinya sendiri; berkas yang ditautkan tidak bisa dihapus |
| US-53 | Sebagai Auditor, saya ingin bukti masuk otomatis ke 04 Bukti Unit | Dokumen yang Diterima pada permintaan terkait penugasan langsung ditautkan ke 04 Bukti Unit, menggantikan penyalinan berkas |
| US-54 | Sebagai Auditor, saya ingin halaman penugasan yang mudah dipahami | Empat tab; tampilan folder dan tombol sama dengan Permintaan Dokumen; folder kosong berisi satu kalimat penjelasan dan tombol mulai; tidak ada tindakan yang hanya tersedia lewat klik kanan |

### M11 Ganti peran

| Kode | User story | Kriteria penerimaan |
| --- | --- | --- |
| US-55 | Sebagai pemegang dua peran, saya ingin memilih peran saat masuk | H-20 tampil setelah 2FA dan pernyataan kerahasiaan; akun satu peran langsung ke Dasbor |
| US-56 | Sebagai pemegang dua peran, saya ingin mengganti peran tanpa keluar | Tersedia di menu akun; peran aktif selalu terlihat di bilah atas; menu dan hak akses langsung mengikuti; diarahkan ke Dasbor setelah berganti |
| US-57 | Sebagai Dewan Pengawas, saya ingin tahu peran yang dipakai | Log audit mencatat peran aktif pada setiap tindakan dan setiap pergantian peran |

### M12 Laporan gabungan

| Kode | User story | Kriteria penerimaan |
| --- | --- | --- |
| US-58 | Sebagai Kepala SPI, saya ingin laporan satu permintaan | Berisi identitas, orang yang terlibat, dokumen per unit dan bidang beserta versi dan status, keterlambatan, dan eskalasi |
| US-59 | Sebagai Kepala SPI, saya ingin laporan satu penugasan | Berisi identitas, tim, berkas dan tautan per folder, permintaan terkait, isi folder 06 dan 07, dan tindak lanjut |
| US-60 | Sebagai Dewan Pengawas, saya ingin mengekspor laporan | PDF untuk Kepala SPI, Auditor SPI, dan Dewan Pengawas, memuat nama pengekspor dan waktunya; Pengurus Yayasan membaca di layar dengan watermark; membuka dan mengekspor tercatat di log |

## 5. Aturan akses

Semua aturan dicek di server lewat policy, termasuk untuk unduh, pratinjau, dan pencarian.

| Aksi di Permintaan Dokumen | Kepala SPI | Auditor SPI | Dewan Pengawas | Pengurus Yayasan | Kepala unit | PIC bidang |
| --- | --- | --- | --- | --- | --- | --- |
| Buat dan tambah isi permintaan | Ya | Ya | Tidak | Tidak | Tidak | Tidak |
| Lihat | Semua | Semua (A-6) | Semua | Semua, baca saja (A-5) | Unitnya | Bidangnya |
| Unduh | Ya | Ya | Ya | Tidak | Unitnya | Bidangnya |
| Buat folder dan unggah | Ya | Ya | Tidak | Tidak | Unitnya | Bidangnya |
| Periksa dan ubah tenggat | Ya | Ya | Tidak | Tidak | Tidak | Tidak |
| Atur bidang PIC | Ya (A-7) | Tidak | Tidak | Tidak | Tidak | Tidak |
| Lihat laporan permintaan | Ya | Ya | Ya | Ya, baca saja (A-5) | Tidak | Tidak |

**Aturan tambahan:**

- **Rahasia:** hanya Kepala SPI, Dewan Pengawas, dan auditor yang punya akses Rahasia di penugasan terkait. Unit tetap bisa membuka dokumennya sendiri, seperti sekarang.
- **Rahasia di laporan:** pembaca tanpa akses Rahasia hanya melihat jumlahnya, tanpa nama berkas.
- **Tautan tidak memperluas akses:** membuka tautan tetap memerlukan hak atas dokumen aslinya. Membagikan folder penugasan tidak ikut membagikan dokumen yang ditautkan di dalamnya.
- **Penugasan ditutup:** permintaan terkait menjadi baca saja, dan dokumen yang ditautkan tersimpan 10 tahun.
- **PIC tanpa bidang:** tidak melihat permintaan apa pun, dan mendapat pesan untuk menghubungi Kepala SPI. Selama A-7 belum diaktifkan, PIC baru otomatis memegang bidang kepala unit supaya tetap bisa bekerja seperti sekarang.
- **Laporan penugasan:** Auditor SPI hanya melihat laporan penugasan tempat ia ditunjuk.
- **Super Admin:** tidak punya akses ke Permintaan Dokumen dan laporannya.

## 6. Data dan arahan teknis

Arahan ini disusun dari kode di `main` pada commit `21598d2`. Alur unggah, enkripsi, pemindaian virus, versi, log audit, dan watermark yang ada **dipakai ulang**, bukan dibuat baru.

### Perubahan data

| Tabel | Perubahan |
| --- | --- |
| `unit_divisions` (baru) | Bidang per unit: `unit_id`, `name`, `is_head`, `is_active`; unik per unit dan nama |
| `unit_division_user` (baru) | Pemegang bidang |
| `request_batches` (baru) | Induk permintaan: `name`, `description`, `due_date`, `assignment_id` (boleh kosong), `created_by`, `status` |
| `document_requests` | Menjadi ruang satu unit di dalam induk: tambah `request_batch_id`; `assignment_id` boleh kosong; tenggat mengikuti induk |
| `document_request_division` (baru) | Bidang yang diminta per ruang unit |
| `request_items` | Dipakai juga untuk unggahan bebas: tambah `unit_division_id` dan `is_requested`; aturan nama unik hanya untuk dokumen yang diminta |
| `folders` | Tambah `document_request_id` dan `unit_division_id` |
| `file_links` (baru) | Tautan bukti: `folder_id`, `file_id`, `file_version_id`, `created_by`; versi yang sama tidak bisa ditautkan dua kali di satu folder |

### Yang harus diwaspadai

1. **Folder tanpa penugasan dianggap folder umum.** `FolderPolicy`, `File::scopeVisibleTo`, `AuditLog`, `FolderFileList`, `SharedDriveImport`, `GeneralFolderController`, dan `Folder::isProtected` memakai `assignment_id` kosong sebagai tanda Regulasi dan Templat. Folder permintaan harus dibedakan lewat `document_request_id` di semua tempat itu. Bila terlewat, dokumen unit bocor ke daftar dan aturan folder umum.
2. **Peran aktif hanya untuk pengguna yang sedang masuk.** `hasRole()` juga dipakai untuk penerima notifikasi, perintah terjadwal, dan persetujuan. Peran aktif dipasang middleware pada pengguna yang masuk saja. Pengguna lain, antrean, dan perintah tetap memakai semua peran yang dimiliki.
3. **2FA dan larangan menyetujui pengajuan sendiri** memakai semua peran dan identitas orangnya, bukan peran aktif.
4. **Rantai hash log audit tidak boleh berubah.** Peran aktif disimpan di `properties`, bukan kolom baru, dan baris lama tidak disentuh.
5. **Jangan ada jeda bukti.** Penyalinan ke 04 Bukti Unit baru dihapus pada tahap yang sama dengan masuknya tautan otomatis (US-53).
6. **`dewan_pengawas_operasional` tidak berlaku** untuk modul baru. Dewan Pengawas hanya melihat.

### Konfigurasi baru di `config/peran.php`

| Kunci | Bawaan | Fungsi |
| --- | --- | --- |
| `pengurus_baca_permintaan` | `false` | Mengaktifkan A-5 |
| `auditor_lihat_semua_permintaan` | `false` | Mengaktifkan A-6 |
| `kepala_spi_atur_bidang` | `false` | Mengaktifkan A-7 |

Ketiganya dibaca dari `.env`, diisi `true` di lokal, dan tetap `false` di server sampai disetujui.

### Migrasi data yang ada

**Penggabungan unit berjalan lebih dulu.** Semua rujukan `unit_id` dan `recipient_unit_id` ke YYS dipindah ke PH, termasuk pengajuan peran yang masih menunggu, lalu YYS dihapus. Kode penugasan lama seperti `2026-NN-YYS-...`, nama folder, dan log audit tidak diubah.

- Setiap permintaan lama mendapat satu induk bernama “Permintaan NN” beserta kode penugasannya. Nomor, status, catatan, versi, dan eskalasi tidak berubah.
- PIC yang sudah ada menjadi pemegang bidang kepala unit di unitnya, supaya aksesnya tidak hilang. Kepala SPI merapikannya setelah pembaruan.
- Dokumen dan slot lama masuk ke bidang kepala unit.
- Penugasan aktif: folder 06 Laporan menjadi 07 dan 07 Tindak Lanjut menjadi 08, lalu 06 Daftar Keluaran Audit ditambahkan. Folder yang namanya sudah diubah sendiri tidak diganti namanya.
- Penugasan yang sudah ditutup mempertahankan susunan foldernya.
- Salinan lama di 04 Bukti Unit tetap ada sebagai berkas biasa.
- Migrasi berjalan di atas salinan data server lebih dulu. Jumlah permintaan, berkas, dan versi sebelum dan sesudah harus sama.

## 7. Tahap pengerjaan

Setiap tahap dikerjakan di branch sendiri dan digabung lewat PR setelah CI lolos dan alurnya dicoba di lokal.

| Tahap | Isi | Kebutuhan | Syarat lolos |
| --- | --- | --- | --- |
| 8a | Bidang PIC | US-35 sampai US-37, US-61 | Unit YYS sudah tergabung ke PH; bidang bisa diatur; PIC lama tetap bisa bekerja seperti sebelumnya |
| 8b | Permintaan Dokumen: data, migrasi, buat, folder, unggah | US-38 sampai US-43, US-46 | Permintaan ke semua unit berhasil; SD tidak bisa membuka ruang SMP lewat alamat langsung; data lama utuh |
| 8c | Permintaan Dokumen: pemeriksaan, tenggat, Pengurus Yayasan | US-44, US-45, US-47, US-48 | Siklus unggah sampai selesai berjalan; pengingat dan eskalasi teruji |
| 8d | Penugasan: folder, tautan, empat tab | US-49 sampai US-54 | Tautan tetap membuka versi lama setelah unit mengunggah versi baru |
| 8e | Ganti peran | US-55 sampai US-57 | Sebagai Auditor SPI, penugasan yang tidak ditugaskan tidak terlihat; notifikasi untuk kedua peran tetap diterima |
| 8f | Laporan gabungan | US-58 sampai US-60 | Isi laporan cocok dengan data; isi Rahasia tidak muncul bagi yang tidak berhak |

Tahap 8b sampai 8d dipasang ke server sekaligus, supaya auditor tidak memakai versi setengah jadi. Tahap 8a boleh lebih dulu.

**Sebelum pemasangan ke server:**

- [ ] Pimpinan menyetujui A-5, A-6, dan A-7, atau ketiganya tetap dimatikan.
- [ ] Auditor sudah mencoba alur di Bagian 8 tanpa kendala besar.
- [ ] Cadangan baru dibuat dan uji pulihnya berhasil.
- [ ] Migrasi berhasil pada salinan data server.
- [ ] Panduan pengguna diperbarui.

## 8. Uji terima

Ukuran utamanya: auditor dan PIC menyelesaikan tugas di bawah **tanpa dibantu dan tanpa membaca panduan**.

| Kode | Penguji | Tugas | Lolos bila |
| --- | --- | --- | --- |
| UT-1 | Auditor SPI | Membuat permintaan untuk semua unit | Selesai tanpa bertanya |
| UT-2 | PIC Bendahara SD | Membuat folder dan mengunggah tiga berkas | Selesai tanpa bertanya; folder Sarpras tidak terlihat |
| UT-3 | Kepala sekolah SD | Melihat kemajuan semua bidang | Menemukan dokumen yang belum ada |
| UT-4 | Auditor SPI | Menerima dua dokumen dan meminta perbaikan satu dokumen | Status dan catatan sampai ke unit |
| UT-5 | Auditor SPI | Menautkan dokumen dari dua unit ke 03 Kertas Kerja | Tautan membuka versi yang benar |
| UT-6 | Pengurus Yayasan | Membuka dokumen SMP | Terbaca dengan watermark, tanpa tombol unduh |
| UT-7 | Kepala SPI | Mengganti peran ke Auditor SPI dan kembali | Menu berubah sesuai peran |
| UT-8 | Dewan Pengawas | Mengekspor laporan satu permintaan | PDF berisi semua unit yang diminta |

**Uji otomatis yang wajib ada:**

- Setiap baris tabel akses di Bagian 5, termasuk yang jawabannya Tidak.
- Akses silang antarunit dan antarbidang lewat alamat langsung, unduh, pratinjau, dan pencarian.
- Folder permintaan tidak muncul di Regulasi dan Templat.
- Versi pada tautan tidak berubah setelah ada versi baru.
- Migrasi data lama, termasuk penugasan yang sudah ditutup.
- Verifikasi rantai hash tetap utuh setelah migrasi.

## 9. Log deviasi

Baris ini disalin ke log deviasi PRD lama setelah disetujui.

| Kode terkait | Perubahan dari rancangan r2 | Alasan | Status |
| --- | --- | --- | --- |
| US-48, US-58, US-59 | Pengurus Yayasan membaca semua Permintaan Dokumen dan laporan gabungan, bukan hanya laporan yang dibagikan SPI | Posisi Pengurus Yayasan di atas Pelaksana Harian dan Kepala SPI | Menunggu pimpinan |
| US-39 | Auditor SPI melihat semua Permintaan Dokumen, termasuk di luar penugasannya | Satu tempat kerja bersama untuk tim SPI | Menunggu pimpinan |
| US-35, US-36 | Kepala SPI mengatur bidang PIC tanpa persetujuan Dewan Pengawas | Peran dan unit akun tidak berubah | Menunggu pimpinan |
| US-41, US-42 | PIC membuat folder dan mengunggah bebas, tidak hanya mengisi slot | Cara kerja seperti Google Drive | Menunggu pimpinan |
| US-45 | Dokumen yang sudah Diterima bisa dibuka lagi; sebelumnya bersifat final | Kesalahan pada dokumen bisa ditemukan belakangan | Menunggu pimpinan |
| US-53 | Bukti ditautkan ke 04 Bukti Unit, bukan disalin | Satu berkas, asal dan versinya jelas | Menunggu pimpinan |
| US-55, US-56 | Hak Kepala SPI dan Auditor SPI mengikuti satu peran aktif | Tampilan lebih sederhana dan jejak lebih jelas | Menunggu pimpinan |
