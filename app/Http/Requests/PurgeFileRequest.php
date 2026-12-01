<?php

namespace App\Http\Requests;

use App\Models\File;

/**
 * Pengajuan hapus permanen berkas di Tempat Sampah (F-12 r2, Langkah 4a).
 */
class PurgeFileRequest extends ApprovalReasonRequest
{
    public function authorize(): bool
    {
        abort_unless($this->targetFile()->trashed(), 404);

        return $this->user()->can('forceDelete', $this->targetFile());
    }

    public function targetFile(): File
    {
        return $this->route('file');
    }
}
