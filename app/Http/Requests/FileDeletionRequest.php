<?php

namespace App\Http\Requests;

use App\Models\File;

/**
 * Pengajuan hapus berkas milik orang lain (Langkah 4a).
 */
class FileDeletionRequest extends ApprovalReasonRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('requestDeletion', $this->targetFile());
    }

    public function targetFile(): File
    {
        return $this->route('file');
    }
}
