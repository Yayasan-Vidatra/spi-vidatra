<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Salinan log harian ke luar server (US-25, F-20, Rancangan r2 6.7)
    |--------------------------------------------------------------------------
    |
    | log:salin-harian (00.15 WITA) memverifikasi rantai, menulis log hari
    | sebelumnya ke storage/app/log-harian, mengunggahnya ke folder Shared
    | Drive lewat service account, dan mengirim hash ujung rantai ke alamat
    | Dewan Pengawas di luar domain. Lihat README bagian Deploy.
    |
    */

    'daily_copy_directory' => storage_path('app/log-harian'),

    'daily_copy_retention_days' => 30,

    /*
    | Isi awal daftar penerima hash ujung rantai, dipakai hanya saat tabel
    | log_hash_recipients masih kosong. Perubahan berikutnya lewat pengajuan
    | yang disetujui Dewan Pengawas. Pisahkan dengan koma.
    */

    'initial_head_hash_recipients' => env('LOG_HASH_RECIPIENTS', ''),

    /*
    | Service account Google Cloud sebagai Kontributor di folder Shared Drive.
    | Unggah nonaktif sampai keduanya diisi. Berkas kunci disimpan di luar
    | folder proyek, misalnya /etc/spi-vidatra/drive-log.json dengan izin 0400.
    */

    'google_drive' => [
        'credentials_path' => env('LOG_DRIVE_CREDENTIALS_PATH'),
        'folder_id' => env('LOG_DRIVE_FOLDER_ID'),
    ],

];
