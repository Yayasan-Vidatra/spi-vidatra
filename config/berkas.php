<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Penyimpanan berkas (Rancangan 6.3)
    |--------------------------------------------------------------------------
    |
    | Disk privat di luar web root. Versi berkas disimpan di "versi/<uuid>",
    | versi terinfeksi dipindah ke "karantina/<uuid>".
    |
    */

    'disk' => env('BERKAS_DISK', 'berkas'),

    /*
    |--------------------------------------------------------------------------
    | Batas unggahan (US-09, Rancangan 6.4)
    |--------------------------------------------------------------------------
    |
    | Batas ukuran dan jenis berkas sementara diatur di sini, lalu dipindah ke
    | Pengaturan (US-29). Jenis berkas harus bagian dari yang dikenali
    | App\Services\FileTypeDetector.
    |
    */

    'max_size_mb' => (int) env('BERKAS_MAX_SIZE_MB', 50),

    'max_files_per_upload' => 20,

    'allowed_extensions' => ['pdf', 'docx', 'xlsx', 'pptx', 'jpg', 'jpeg', 'png', 'zip'],

    'preview_mime_types' => ['application/pdf', 'image/jpeg', 'image/png'],

    /*
    | ZIP bersandi ditolak karena isinya tidak bisa dipindai (Rancangan r2
    | Bagian 6.4, P6). Batas jumlah entri dan ukuran total hasil ekstrak
    | menolak ZIP bom sebelum sampai ke clamd, dan tidak boleh melebihi
    | MaxFiles (bawaan 10000) dan MaxScanSize (105M) di clamd.conf agar seluruh
    | isi ZIP terpindai. ZIP bersandi di dalam ZIP ditangkap clamd
    | (AlertEncryptedArchive yes). Lihat README bagian ClamAV.
    */

    'zip_max_entries' => 10_000,

    'zip_max_uncompressed_mb' => 100,

    /*
    |--------------------------------------------------------------------------
    | Format slot permintaan dokumen (US-15)
    |--------------------------------------------------------------------------
    |
    | Kelompok format yang bisa dipilih auditor per dokumen. Kelompok yang
    | ekstensinya tidak semuanya ada di allowed_extensions tidak ditawarkan.
    |
    */

    'request_format_groups' => [
        'pdf' => ['label' => 'PDF', 'extensions' => ['pdf']],
        'word' => ['label' => 'Word', 'extensions' => ['docx']],
        'excel' => ['label' => 'Excel', 'extensions' => ['xlsx']],
        'powerpoint' => ['label' => 'PowerPoint', 'extensions' => ['pptx']],
        'gambar' => ['label' => 'Gambar', 'extensions' => ['jpg', 'jpeg', 'png']],
        'zip' => ['label' => 'ZIP', 'extensions' => ['zip']],
    ],

    /*
    |--------------------------------------------------------------------------
    | Tautan unduh (US-11, Rancangan 6.2)
    |--------------------------------------------------------------------------
    */

    'signed_url_ttl_minutes' => 5,

    /*
    | Peringatan unduhan tidak wajar (Rancangan r2 6.7, US-23): lebih dari
    | sekian unduhan dalam jendela waktu oleh satu akun memicu satu peringatan
    | per jendela ke Dewan Pengawas dan tim SPI.
    */

    'download_alert' => [
        'threshold' => (int) env('BERKAS_UNDUHAN_PERINGATAN_BATAS', 50),
        'window_minutes' => (int) env('BERKAS_UNDUHAN_PERINGATAN_MENIT', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Enkripsi berkas Rahasia (US-12, Rancangan 6.3)
    |--------------------------------------------------------------------------
    |
    | Kunci AES-256 terpisah dari APP_KEY, disimpan di berkas di luar folder
    | aplikasi agar tidak ikut cadangan. Server: /etc/spi-vidatra/berkas-rahasia.key
    | (milik pengguna spi, 0400). Buat dengan: php artisan berkas:buat-kunci
    |
    */

    'encryption' => [
        'key_path' => env('BERKAS_KEY_PATH') ?: storage_path('berkas-rahasia.key'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Tempat Sampah (US-13)
    |--------------------------------------------------------------------------
    |
    | Berkas terhapus berstatus "Siap dihapus permanen" setelah sekian hari
    | sejak dihapus. Tidak ada penghapusan otomatis: hapus permanen dilakukan
    | Dewan Pengawas (F-12, Rancangan r2).
    |
    */

    'trash_retention_days' => 30,

    /*
    |--------------------------------------------------------------------------
    | Pemindai antivirus (US-09)
    |--------------------------------------------------------------------------
    |
    | "clamav" memindai lewat clamd (protokol INSTREAM). "lokal" menandai semua
    | berkas bersih dan hanya boleh dipakai di APP_ENV local atau testing.
    |
    */

    'scanner' => env('BERKAS_SCANNER', 'clamav'),

    'clamav' => [
        // tcp://host:port atau unix:///path/ke/clamd.ctl
        'socket' => env('CLAMAV_SOCKET', 'tcp://127.0.0.1:3310'),
        'timeout' => (int) env('CLAMAV_TIMEOUT', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Baca saja dengan watermark (US-21, F-14, KF-11)
    |--------------------------------------------------------------------------
    |
    | Halaman PDF dirender ke PNG oleh Ghostscript (program sistem: apt install
    | ghostscript; di Windows gswin64c.exe) lalu diberi watermark identitas
    | pembaca dengan GD, sehingga PDF asli tidak pernah dikirim ke browser.
    | Ghostscript dijalankan dengan -dSAFER, hanya untuk halaman yang diminta,
    | dan dihentikan setelah batas waktu.
    |
    */

    'read_only' => [
        'ghostscript_path' => env('GHOSTSCRIPT_PATH', 'gs'),
        'dpi' => 110,
        'timeout_seconds' => 20,
        // Gambar yang lebih lebar dari ini diperkecil sebelum diberi watermark.
        'max_image_width' => 2000,
        'font_path' => resource_path('fonts/DejaVuSans.ttf'),
        // Salinan sementara yang sudah didekripsi; hanya ada selama halaman dirender.
        'temporary_directory' => storage_path('app/baca-saja'),
    ],

];
