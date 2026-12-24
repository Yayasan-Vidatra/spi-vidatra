<?php

namespace App\Enums;

/**
 * Subfolder baku penugasan yang dikenali aplikasi, ditandai di folder_templates. Kode memakai penanda ini, bukan nama atau
 * nomor foldernya, karena keduanya bisa berubah: permintaan dokumen dan tautan bukti (US-50, US-53), serta keluaran audit dan
 * laporan (US-49).
 */
enum FolderPurpose: string
{
    case PermintaanDokumen = 'permintaan-dokumen';
    case BuktiUnit = 'bukti-unit';
    case KeluaranAudit = 'keluaran-audit';
    case Laporan = 'laporan';
}
