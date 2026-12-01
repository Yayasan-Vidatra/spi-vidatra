<?php

namespace App\Services\Watermark;

use RuntimeException;

/**
 * Halaman baca saja tidak bisa dirender: Ghostscript tidak ada, melewati batas waktu, atau isi berkas tidak terbaca.
 */
class PageRenderFailedException extends RuntimeException {}
