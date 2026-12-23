<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Hak operasional Dewan Pengawas
    |--------------------------------------------------------------------------
    |
    | Nilainya menunggu keputusan pimpinan (Rancangan r2 Bagian 10.3, "Hak
    | operasional Dewan Pengawas").
    |
    | true:  mengikuti matriks Rancangan r2 Bagian 4. Dewan Pengawas tetap
    |        membuat dan mengelola subfolder, mengunggah berkas, dan membuat
    |        permintaan dokumen di semua penugasan aktif dan folder umum.
    | false: usulan r2. Dewan Pengawas hanya melihat, menyetujui (buka kunci,
    |        hapus permanen), dan menerima eskalasi.
    |
    | Di kedua nilai, membuat, menutup, dan mengatur tim penugasan, memeriksa
    | slot, dan mengubah tenggat tetap milik Kepala SPI (dan auditor yang
    | ditunjuk untuk periksa dan tenggat).
    |
    */

    'dewan_pengawas_operasional' => true,

    /*
    |--------------------------------------------------------------------------
    | Kepala SPI mengatur bidang PIC
    |--------------------------------------------------------------------------
    |
    | Menunggu persetujuan pimpinan (PRD r3 A-7); tetap false di server sampai
    | disetujui.
    |
    | true:  halaman Bidang PIC terbuka untuk Kepala SPI. PIC baru tidak
    |        mendapat bidang otomatis, dan Kepala SPI diberi tahu.
    | false: halaman dan menunya tertutup. PIC baru otomatis memegang bidang
    |        kepala unit di unitnya.
    |
    */

    'kepala_spi_atur_bidang' => (bool) env('KEPALA_SPI_ATUR_BIDANG', false),

];
