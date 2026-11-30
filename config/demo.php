<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Akun Demo (non-produksi)
    |--------------------------------------------------------------------------
    |
    | Daftar "email:peran[+peran][:kode-unit|ketua]" dipisah koma untuk
    | DemoAccountSeeder, misalnya:
    |
    |   salsa@vidatra.sch.id:dewan-pengawas:ketua
    |   adminyayasan1@vidatra.sch.id:auditor-spi
    |   adminyayasan2@vidatra.sch.id:kepala-spi+auditor-spi
    |   adminyayasan3@vidatra.sch.id:pic-unit:SMP
    |
    | Satu-satunya peran ganda adalah kepala-spi+auditor-spi (Auditor Internal).
    | PIC Unit wajib memakai kode unit dari tabel units (SD, SMP, SMA, PH, YYS);
    | "ketua" menandai Ketua Dewan Pengawas. Jalur sementara sampai alur
    | persetujuan peran (US-22) selesai; seeder hanya berjalan di APP_ENV local
    | atau staging. Di produksi, Kepala SPI ditetapkan lewat US-22.
    |
    */

    'accounts' => env('DEMO_ACCOUNTS', ''),

    'allowed_environments' => ['local', 'staging'],

];
