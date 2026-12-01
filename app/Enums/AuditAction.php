<?php

namespace App\Enums;

/**
 * Jenis aksi yang dicatat di log audit (F-09, US-24).
 */
enum AuditAction: string
{
    case LogGenesis = 'log.genesis';
    case LogVerified = 'log.diverifikasi';
    case LogExported = 'log.diekspor';
    case LogCopied = 'log.disalin';
    case LogCopyFailed = 'log.salinan_gagal';
    case LogHashRecipientsChanged = 'log.penerima_hash_diubah';
    case GoogleAdminLogReviewReminded = 'log.pengingat_tinjauan_google';
    case GoogleAdminLogReviewed = 'log.tinjauan_google_dicatat';
    case DemoRoleAssigned = 'akun.peran_demo_ditetapkan';
    case DemoUnitAssigned = 'akun.unit_demo_ditetapkan';
    case UserLoggedIn = 'akun.masuk';
    case AccountRolesChanged = 'akun.peran_diubah';
    case TwoFactorReset = 'akun.2fa_direset';
    case AccountDeactivated = 'akun.dinonaktifkan';
    case ApprovalRequested = 'persetujuan.diajukan';
    case ApprovalApproved = 'persetujuan.disetujui';
    case ApprovalRejected = 'persetujuan.ditolak';
    case ApprovalExpired = 'persetujuan.kedaluwarsa';
    case UnusualDownloadVolume = 'berkas.unduhan_tidak_wajar';
    case AssignmentCreated = 'penugasan.dibuat';
    case AssignmentClosed = 'penugasan.ditutup';
    case AssignmentReopened = 'penugasan.dibuka_kembali';
    case AuditorAssigned = 'penugasan.auditor_ditunjuk';
    case AuditorRevoked = 'penugasan.auditor_dicabut';
    case ConfidentialAccessChanged = 'penugasan.akses_rahasia_diubah';
    case FolderCreated = 'folder.dibuat';
    case FolderRenamed = 'folder.diubah_nama';
    case FolderMoved = 'folder.dipindah';
    case FolderArchived = 'folder.diarsipkan';
    case FolderLabelChanged = 'folder.label_diubah';
    case FileUploaded = 'berkas.diunggah';
    case FileVersionAdded = 'berkas.versi_baru';
    case FileVersionRestored = 'berkas.versi_dipulihkan';
    case FileLabelChanged = 'berkas.label_diubah';
    case FileViewed = 'berkas.dibuka';
    case FileDownloaded = 'berkas.diunduh';
    case FileReadOnlyViewed = 'berkas.dibaca_baca_saja';
    case FileScanned = 'berkas.dipindai';
    case FileQuarantined = 'berkas.dikarantina';
    case FileEncrypted = 'berkas.dienkripsi';
    case FileDecrypted = 'berkas.didekripsi';
    case FileEncryptionRescheduled = 'berkas.enkripsi_dijadwalkan_ulang';
    case FileDeleted = 'berkas.dihapus';
    case FileRestored = 'berkas.dipulihkan';
    case FilePurged = 'berkas.dihapus_permanen';
    case DocumentRequestCreated = 'permintaan.dibuat';
    case RequestItemUploaded = 'permintaan.slot_diunggah';
    case RequestItemInfected = 'permintaan.slot_terinfeksi';
    case RequestItemReviewed = 'permintaan.slot_diperiksa';
    case RequestItemCopiedToEvidence = 'permintaan.slot_disalin_ke_bukti';
    case DocumentRequestCompleted = 'permintaan.selesai';
    case DocumentRequestDueDateChanged = 'permintaan.tenggat_diubah';
    case RequestItemEscalated = 'permintaan.slot_dieskalasi';
    case RequestItemEscalationResolved = 'permintaan.eskalasi_selesai';
    case ShareCreated = 'berbagi.dibuat';
    case ShareApproved = 'berbagi.disetujui';
    case ShareRejected = 'berbagi.ditolak';
    case ShareRevoked = 'berbagi.dicabut';
    case ShareExpired = 'berbagi.kedaluwarsa';

    /**
     * Label aksi berkas untuk riwayat akses di H-06.
     */
    public function label(): string
    {
        return match ($this) {
            self::FileUploaded => 'Mengunggah',
            self::FileVersionAdded => 'Mengunggah versi baru',
            self::FileVersionRestored => 'Memulihkan versi',
            self::FileLabelChanged => 'Mengubah label',
            self::FileViewed => 'Membuka pratinjau',
            self::FileDownloaded => 'Mengunduh',
            self::FileReadOnlyViewed => 'Membaca (baca saja, ber-watermark)',
            self::FileScanned => 'Pemindaian antivirus: bersih',
            self::FileQuarantined => 'Pemindaian antivirus: terinfeksi, dikarantina',
            self::FileEncrypted => 'Isi dienkripsi',
            self::FileDecrypted => 'Isi didekripsi',
            self::FileEncryptionRescheduled => 'Enkripsi ulang tertahan, dijadwalkan ulang',
            self::FileDeleted => 'Memindah ke Tempat Sampah',
            self::FileRestored => 'Memulihkan dari Tempat Sampah',
            self::FilePurged => 'Menghapus permanen',
            default => $this->value,
        };
    }
}
