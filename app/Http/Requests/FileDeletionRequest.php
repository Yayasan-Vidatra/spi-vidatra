<?php

namespace App\Http\Requests;

use App\Models\File;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Pengajuan hapus berkas milik orang lain (Langkah 4a).
 */
class FileDeletionRequest extends ApprovalReasonRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('requestDeletion', $this->targetFile());
    }

    public function targetFile(): File
    {
        return $this->route('file');
    }
}
