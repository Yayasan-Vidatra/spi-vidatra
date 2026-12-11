<?php

namespace App\Services\Backup;

use RuntimeException;

/**
 * Langkah cadangan atau uji pulihkan yang gagal; pesannya aman dicatat di log audit dan peringatan US-23.
 */
class BackupFailedException extends RuntimeException {}
