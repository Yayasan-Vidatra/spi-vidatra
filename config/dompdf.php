<?php

/*
 * PDF laporan gabungan (US-60). HTML-nya hanya dari templat aplikasi, jadi PHP, JavaScript, dan alamat luar di dalam dokumen
 * dimatikan. Kunci yang tidak ditulis memakai bawaan barryvdh/laravel-dompdf.
 */
return [

    'show_warnings' => false,

    'public_path' => null,

    'convert_entities' => true,

    'options' => [
        'font_dir' => storage_path('framework/cache/dompdf'),
        'font_cache' => storage_path('framework/cache/dompdf'),
        'temp_dir' => storage_path('framework/cache/dompdf'),
        'chroot' => public_path('images'),
        'allowed_protocols' => ['data://' => ['rules' => []]],
        'enable_font_subsetting' => true,
        'pdf_backend' => 'CPDF',
        'default_media_type' => 'print',
        'default_paper_size' => 'a4',
        'default_paper_orientation' => 'portrait',
        'default_font' => 'DejaVu Sans',
        'dpi' => 96,
        'enable_php' => false,
        'enable_javascript' => false,
        'enable_remote' => false,
        'font_height_ratio' => 1.1,
    ],

];
