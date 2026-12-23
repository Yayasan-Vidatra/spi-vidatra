<?php

namespace App\Http\Requests;

use App\Models\File;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Pengajuan hapus permanen berkas di Tempat Sampah (F-12 r2, Langkah 4a).
 */
class PurgeFileRequest extends ApprovalReasonRequest
{
    public function authorize(): Response
    {
        abort_unless($this->targetFile()->trashed(), 404);

        return Gate::inspect('forceDelete', $this->targetFile());
    }

    public function targetFile(): File
    {
        return $this->route('file');
    }
}
