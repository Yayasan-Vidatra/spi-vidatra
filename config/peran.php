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

];
