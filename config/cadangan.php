<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cadangan harian (NF-04, Rancangan r2 6.3, Langkah 6b)
    |--------------------------------------------------------------------------
    |
    | cadangan:jalankan (01.30 WITA) membuat dump basis data dengan mysqldump
    | --single-transaction lalu menyimpannya bersama folder disk berkas dalam
    | satu snapshot restic. Repositori restic ada di Shared Drive cadangan
    | lewat rclone (service account sebagai Content manager). Folder
    | /etc/spi-vidatra, termasuk kunci enkripsi berkas Rahasia, tidak ikut.
    | Cadangan nonaktif sampai repositori dan berkas sandi diisi. Lihat README
    | bagian Deploy.
    |
    */

    'restic_path' => env('BACKUP_RESTIC_PATH', 'restic'),

    'mysqldump_path' => env('BACKUP_MYSQLDUMP_PATH', 'mysqldump'),

    'mysql_path' => env('BACKUP_MYSQL_PATH', 'mysql'),

    /*
    | Misalnya rclone:spi-cadangan:restic, dengan remote spi-cadangan di berkas
    | konfigurasi rclone. Berkas sandi dan konfigurasi rclone di luar folder
    | proyek, milik pengguna spi dengan izin 0400.
    */

    'repository' => env('BACKUP_RESTIC_REPOSITORY'),

    'password_file' => env('BACKUP_RESTIC_PASSWORD_FILE'),

    'rclone_config' => env('BACKUP_RCLONE_CONFIG'),

    /*
    | Folder kerja untuk dump dan hasil uji pulihkan; dikosongkan setelah
    | setiap perintah.
    */

    'work_directory' => storage_path('app/cadangan'),

    /*
    | Retensi P4: harian 30 hari, bulanan 12 bulan, tahunan 10 tahun. forget
    | berjalan setiap hari; prune (menghapus data yang tidak dipakai lagi)
    | seminggu sekali pada hari ini (0 = Minggu, WITA).
    */

    'keep' => ['daily' => 30, 'monthly' => 12, 'yearly' => 10],

    'prune_weekday' => 0,

    /*
    | Batas waktu satu proses restic, mysqldump, atau mysql, dalam detik.
    */

    'process_timeout' => 3 * 3600,

    /*
    | sistem:cek-produksi gagal bila cadangan terakhir yang berhasil lebih tua
    | dari ini.
    */

    'max_age_hours' => 26,

    /*
    |--------------------------------------------------------------------------
    | Uji pulihkan (cadangan:uji-pulihkan, tiap 3 bulan)
    |--------------------------------------------------------------------------
    |
    | Snapshot terakhir dipulihkan ke basis data uji (pengguna MySQL aplikasi
    | punya hak penuh hanya di basis data ini, dibuat deploy/install.sh) dan
    | folder sementara; rantai log audit diverifikasi dan hash contoh versi
    | berkas dicocokkan, lalu keduanya dikosongkan. Nama basis data uji wajib
    | berbeda dari basis data aplikasi.
    |
    */

    'restore_database' => env('BACKUP_RESTORE_DATABASE', 'spi_vidatra_uji_pulih'),

    'restore_sample_size' => 20,

];
