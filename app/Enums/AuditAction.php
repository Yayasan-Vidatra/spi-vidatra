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
    case BackupCompleted = 'cadangan.berhasil';
    case BackupFailed = 'cadangan.gagal';
    case RestoreTestPassed = 'cadangan.uji_pulih_berhasil';
    case RestoreTestFailed = 'cadangan.uji_pulih_gagal';
    case DemoRoleAssigned = 'akun.peran_demo_ditetapkan';
    case DemoUnitAssigned = 'akun.unit_demo_ditetapkan';
    case UserLoggedIn = 'akun.masuk';
    case ActiveRoleChosen = 'akun.peran_aktif_dipilih';
    case ConfidentialityStatementAccepted = 'akun.kerahasiaan_disetujui';
    case AccountRolesChanged = 'akun.peran_diubah';
    case InitialAccountsImported = 'akun.impor_awal';
    case TwoFactorReset = 'akun.2fa_direset';
    case AccountDeactivated = 'akun.dinonaktifkan';
    case SessionRevoked = 'akun.sesi_dicabut';
    case StaleNotificationsRemoved = 'akun.notifikasi_peran_lama_dihapus';
    case ApprovalRequested = 'persetujuan.diajukan';
    case ApprovalApproved = 'persetujuan.disetujui';
    case ApprovalRejected = 'persetujuan.ditolak';
    case ApprovalExpired = 'persetujuan.kedaluwarsa';
    case SettingChanged = 'pengaturan.diubah';
    case UnitCreated = 'pengaturan.unit_dibuat';
    case UnitUpdated = 'pengaturan.unit_diubah';
    case UnitDeleted = 'pengaturan.unit_dihapus';
    case UnitMerged = 'pengaturan.unit_digabung';
    case DivisionCreated = 'bidang.dibuat';
    case DivisionRenamed = 'bidang.diubah_nama';
    case DivisionDeactivated = 'bidang.dinonaktifkan';
    case DivisionActivated = 'bidang.diaktifkan';
    case DivisionDeleted = 'bidang.dihapus';
    case DivisionHolderAdded = 'bidang.pemegang_ditambah';
    case DivisionHolderRemoved = 'bidang.pemegang_dilepas';
    case HolidayCreated = 'pengaturan.libur_ditambah';
    case HolidayUpdated = 'pengaturan.libur_diubah';
    case HolidayDeleted = 'pengaturan.libur_dihapus';
    case UnusualDownloadVolume = 'berkas.unduhan_tidak_wajar';
    case AssignmentCreated = 'penugasan.dibuat';
    case AssignmentClosed = 'penugasan.ditutup';
    case AssignmentReopened = 'penugasan.dibuka_kembali';
    case AuditorAssigned = 'penugasan.auditor_ditunjuk';
    case AuditorRevoked = 'penugasan.auditor_dicabut';
    case ConfidentialAccessChanged = 'penugasan.akses_rahasia_diubah';
    case FollowUpRecorded = 'penugasan.tindak_lanjut_dicatat';
    case FollowUpDateChanged = 'penugasan.tindak_lanjut_diubah';
    case FollowUpCompleted = 'penugasan.tindak_lanjut_selesai';
    case FollowUpEscalated = 'penugasan.tindak_lanjut_dieskalasi';
    case FollowUpEscalationResolved = 'penugasan.eskalasi_tindak_lanjut_selesai';
    case AssignmentReportViewed = 'penugasan.laporan_dibuka';
    case AssignmentReportExported = 'penugasan.laporan_diekspor';
    case FolderCreated = 'folder.dibuat';
    case FolderRenamed = 'folder.diubah_nama';
    case FolderMoved = 'folder.dipindah';
    case FolderArchived = 'folder.diarsipkan';
    case FolderLabelChanged = 'folder.label_diubah';
    case StandardFoldersRearranged = 'folder.susunan_diperbarui';
    case FileUploaded = 'berkas.diunggah';
    case FileVersionAdded = 'berkas.versi_baru';
    case FileImported = 'berkas.diimpor';
    case FileVersionRestored = 'berkas.versi_dipulihkan';
    case FileLabelChanged = 'berkas.label_diubah';
    case FileRenamed = 'berkas.diubah_nama';
    case FileMoved = 'berkas.dipindah';
    case FileLinked = 'berkas.ditautkan';
    case FileLinkUpdated = 'berkas.tautan_diperbarui';
    case FileLinkRemoved = 'berkas.tautan_dilepas';
    case EvidenceCopiesReplaced = 'berkas.salinan_diganti_tautan';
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
    case DocumentRequestExtended = 'permintaan.isi_ditambah';
    case DocumentRequestsMigrated = 'permintaan.dipindah_ke_ruang';
    case RequestItemUploaded = 'permintaan.slot_diunggah';
    case RequestItemInfected = 'permintaan.slot_terinfeksi';
    case RequestItemReviewed = 'permintaan.slot_diperiksa';
    case RequestItemReopened = 'permintaan.slot_dibuka_lagi';
    case RequestItemCopiedToEvidence = 'permintaan.slot_disalin_ke_bukti';
    case DocumentRequestCompleted = 'permintaan.selesai';
    case DocumentRequestDueDateChanged = 'permintaan.tenggat_diubah';
    case RequestItemEscalated = 'permintaan.slot_dieskalasi';
    case DocumentRequestEscalated = 'permintaan.ruang_dieskalasi';
    case RequestItemEscalationResolved = 'permintaan.eskalasi_selesai';
    case RequestReportViewed = 'permintaan.laporan_dibuka';
    case RequestReportExported = 'permintaan.laporan_diekspor';
    case ShareCreated = 'berbagi.dibuat';
    case ShareApproved = 'berbagi.disetujui';
    case ShareRejected = 'berbagi.ditolak';
    case ShareRevoked = 'berbagi.dicabut';
    case ShareCancelled = 'berbagi.dibatalkan';
    case ShareExpired = 'berbagi.kedaluwarsa';

    /**
     * Label bahasa Indonesia untuk H-11 dan riwayat akses berkas di H-06. Label berkas tidak menyebut "berkas" karena di
     * H-06 sudah jelas dan di H-11 tampil bersama objeknya.
     */
    public function label(): string
    {
        return match ($this) {
            self::LogGenesis => 'Awal rantai log',
            self::LogVerified => 'Memverifikasi rantai log',
            self::LogExported => 'Mengekspor log',
            self::LogCopied => 'Menyalin log harian ke luar server',
            self::LogCopyFailed => 'Salinan log harian bermasalah',
            self::LogHashRecipientsChanged => 'Mengubah penerima hash log',
            self::GoogleAdminLogReviewReminded => 'Mengingatkan tinjauan log admin Google',
            self::GoogleAdminLogReviewed => 'Mencatat tinjauan log admin Google',
            self::BackupCompleted => 'Mencadangkan basis data dan berkas',
            self::BackupFailed => 'Cadangan gagal',
            self::RestoreTestPassed => 'Uji pulihkan cadangan berhasil',
            self::RestoreTestFailed => 'Uji pulihkan cadangan gagal',
            self::DemoRoleAssigned => 'Menetapkan peran demo',
            self::DemoUnitAssigned => 'Menetapkan unit demo',
            self::UserLoggedIn => 'Masuk',
            self::ActiveRoleChosen => 'Memilih peran aktif',
            self::ConfidentialityStatementAccepted => 'Menyetujui pernyataan kerahasiaan',
            self::AccountRolesChanged => 'Mengubah peran akun',
            self::InitialAccountsImported => 'Mengimpor akun awal peluncuran',
            self::TwoFactorReset => 'Mereset 2FA',
            self::AccountDeactivated => 'Menonaktifkan akun',
            self::SessionRevoked => 'Mencabut sesi',
            self::StaleNotificationsRemoved => 'Menghapus notifikasi peran lama',
            self::ApprovalRequested => 'Mengajukan persetujuan',
            self::ApprovalApproved => 'Menyetujui pengajuan',
            self::ApprovalRejected => 'Menolak pengajuan',
            self::ApprovalExpired => 'Pengajuan kedaluwarsa',
            self::SettingChanged => 'Mengubah pengaturan',
            self::UnitCreated => 'Menambah unit',
            self::UnitUpdated => 'Mengubah unit',
            self::UnitDeleted => 'Menghapus unit',
            self::UnitMerged => 'Menggabungkan unit',
            self::DivisionCreated => 'Menambah bidang',
            self::DivisionRenamed => 'Mengganti nama bidang',
            self::DivisionDeactivated => 'Menonaktifkan bidang',
            self::DivisionActivated => 'Mengaktifkan bidang',
            self::DivisionDeleted => 'Menghapus bidang',
            self::DivisionHolderAdded => 'Menambah pemegang bidang',
            self::DivisionHolderRemoved => 'Melepas pemegang bidang',
            self::HolidayCreated => 'Menambah hari libur',
            self::HolidayUpdated => 'Mengubah hari libur',
            self::HolidayDeleted => 'Menghapus hari libur',
            self::UnusualDownloadVolume => 'Unduhan dalam jumlah tidak wajar',
            self::AssignmentCreated => 'Membuat penugasan',
            self::AssignmentClosed => 'Menutup penugasan',
            self::AssignmentReopened => 'Membuka kembali penugasan',
            self::AuditorAssigned => 'Menunjuk auditor',
            self::AuditorRevoked => 'Mencabut auditor',
            self::ConfidentialAccessChanged => 'Mengubah akses Rahasia',
            self::FollowUpRecorded => 'Mencatat tindak lanjut',
            self::FollowUpDateChanged => 'Mengubah tanggal tindak lanjut',
            self::FollowUpCompleted => 'Menandai tindak lanjut selesai',
            self::FollowUpEscalated => 'Mengeskalasi tindak lanjut',
            self::FollowUpEscalationResolved => 'Eskalasi tindak lanjut selesai',
            self::AssignmentReportViewed => 'Membuka laporan penugasan',
            self::AssignmentReportExported => 'Mengekspor laporan penugasan',
            self::FolderCreated => 'Membuat folder',
            self::FolderRenamed => 'Mengubah nama folder',
            self::FolderMoved => 'Memindah folder',
            self::FolderArchived => 'Mengarsipkan folder',
            self::StandardFoldersRearranged => 'Menambah folder Daftar Keluaran Audit',
            self::FolderLabelChanged => 'Mengubah label folder',
            self::DocumentRequestCreated => 'Membuat permintaan dokumen',
            self::DocumentRequestExtended => 'Menambah isi permintaan dokumen',
            self::DocumentRequestsMigrated => 'Memindahkan permintaan lama ke ruang unit',
            self::RequestItemUploaded => 'Mengunggah ke slot permintaan',
            self::RequestItemInfected => 'Unggahan slot terinfeksi',
            self::RequestItemReviewed => 'Memeriksa slot permintaan',
            self::RequestItemReopened => 'Membuka lagi dokumen yang diterima',
            self::RequestItemCopiedToEvidence => 'Menyalin slot ke folder bukti',
            self::DocumentRequestCompleted => 'Permintaan dokumen selesai',
            self::DocumentRequestDueDateChanged => 'Mengubah tenggat permintaan',
            self::RequestItemEscalated => 'Mengeskalasi slot permintaan',
            self::DocumentRequestEscalated => 'Mengeskalasi unit yang belum selesai',
            self::RequestItemEscalationResolved => 'Eskalasi permintaan selesai',
            self::RequestReportViewed => 'Membuka laporan permintaan',
            self::RequestReportExported => 'Mengekspor laporan permintaan',
            self::ShareCreated => 'Membagikan',
            self::ShareApproved => 'Menyetujui berbagi',
            self::ShareRejected => 'Menolak berbagi',
            self::ShareRevoked => 'Mencabut berbagi',
            self::ShareCancelled => 'Membatalkan pengajuan berbagi',
            self::ShareExpired => 'Berbagi kedaluwarsa',
            self::FileUploaded => 'Mengunggah',
            self::FileVersionAdded => 'Mengunggah versi baru',
            self::FileImported => 'Mengimpor dari Shared Drive sementara',
            self::FileVersionRestored => 'Memulihkan versi',
            self::FileLabelChanged => 'Mengubah label',
            self::FileRenamed => 'Mengubah nama berkas',
            self::FileMoved => 'Memindahkan berkas',
            self::FileLinked => 'Menautkan dokumen',
            self::FileLinkUpdated => 'Memperbarui tautan dokumen',
            self::FileLinkRemoved => 'Melepas tautan dokumen',
            self::EvidenceCopiesReplaced => 'Mengganti penyalinan bukti dengan tautan',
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
        };
    }

    /**
     * Kelompok di pilihan filter Aksi H-11, dari awalan nilainya.
     */
    public function group(): string
    {
        return match (strstr($this->value, '.', true)) {
            'log' => 'Log audit',
            'cadangan' => 'Cadangan',
            'akun' => 'Akun',
            'persetujuan' => 'Persetujuan',
            'pengaturan' => 'Pengaturan',
            'bidang' => 'Bidang PIC',
            'penugasan' => 'Penugasan',
            'folder' => 'Folder',
            'berkas' => 'Berkas',
            'permintaan' => 'Permintaan dokumen',
            'berbagi' => 'Berbagi',
        };
    }
}
