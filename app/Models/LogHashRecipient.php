<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Penerima hash ujung rantai log harian (F-20, US-25). Diubah hanya lewat HeadHashRecipients setelah pengajuan disetujui.
 */
#[Fillable(['email'])]
class LogHashRecipient extends Model {}
