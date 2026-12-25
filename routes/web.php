<?php

use App\Http\Controllers\ActiveRoleController;
use App\Http\Controllers\ActiveSessionController;
use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\AssignmentClosureController;
use App\Http\Controllers\AssignmentController;
use App\Http\Controllers\AssignmentMemberController;
use App\Http\Controllers\AssignmentReportController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\ConfidentialityStatementController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FileContentController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\FileDeletionRequestController;
use App\Http\Controllers\FileLinkController;
use App\Http\Controllers\FileVersionController;
use App\Http\Controllers\FolderArchiveController;
use App\Http\Controllers\FolderController;
use App\Http\Controllers\FollowUpController;
use App\Http\Controllers\GeneralFolderController;
use App\Http\Controllers\LegacyRequestUrlController;
use App\Http\Controllers\NotificationReadController;
use App\Http\Controllers\ReadOnlyFileController;
use App\Http\Controllers\RequestAdditionController;
use App\Http\Controllers\RequestBatchController;
use App\Http\Controllers\RequestBatchDueDateController;
use App\Http\Controllers\RequestBatchReportController;
use App\Http\Controllers\RequestFileController;
use App\Http\Controllers\RequestFolderController;
use App\Http\Controllers\RequestItemReopenController;
use App\Http\Controllers\RequestItemReviewController;
use App\Http\Controllers\RequestItemUploadController;
use App\Http\Controllers\RequestRoomCompletionController;
use App\Http\Controllers\RequestRoomController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\ShareApprovalController;
use App\Http\Controllers\ShareController;
use App\Http\Controllers\SharedWithMeController;
use App\Http\Controllers\TrashController;
use App\Http\Controllers\TwoFactorChallengeController;
use App\Http\Controllers\TwoFactorRecoveryCodeController;
use App\Http\Controllers\TwoFactorSetupController;
use App\Http\Controllers\UnitDivisionController;
use App\Http\Controllers\UnitDivisionHolderController;
use App\Http\Middleware\EnsureAccountHasAccess;
use App\Http\Middleware\EnsureActiveRoleIsChosen;
use App\Http\Middleware\EnsureConfidentialityStatementAccepted;
use App\Http\Middleware\EnsureTwoFactorIsVerified;
use App\Services\FileContentUrl;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dasbor')->name('beranda');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');

    Route::middleware('throttle:login')->group(function () {
        Route::get('/auth/google/redirect', [GoogleController::class, 'redirect'])->name('auth.google.redirect');
        Route::get('/auth/google/callback', [GoogleController::class, 'callback'])->name('auth.google.callback');
    });
});

Route::inertia('/belum-diberi-akses', 'Auth/BelumDiberiAkses')->name('akses.belum-diberi');

Route::middleware(['auth', EnsureAccountHasAccess::class])->group(function () {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::prefix('keamanan/dua-faktor')->name('dua-faktor.')->group(function () {
        Route::get('/aktivasi', [TwoFactorSetupController::class, 'show'])->name('aktivasi');
        Route::post('/aktivasi', [TwoFactorSetupController::class, 'store'])
            ->middleware('throttle:two-factor')
            ->name('aktivasi.store');

        Route::get('/verifikasi', [TwoFactorChallengeController::class, 'show'])->name('verifikasi');
        Route::post('/verifikasi', [TwoFactorChallengeController::class, 'store'])
            ->middleware('throttle:two-factor')
            ->name('verifikasi.store');
    });

    Route::middleware(EnsureTwoFactorIsVerified::class)->group(function () {
        Route::get('/keamanan/dua-faktor/kode-cadangan', [TwoFactorRecoveryCodeController::class, 'show'])
            ->name('dua-faktor.kode-cadangan');

        Route::get('/keamanan/pernyataan-kerahasiaan', [ConfidentialityStatementController::class, 'show'])
            ->name('kerahasiaan.show');
        Route::post('/keamanan/pernyataan-kerahasiaan', [ConfidentialityStatementController::class, 'store'])
            ->name('kerahasiaan.store');

        // H-20 untuk pemegang dua peran (US-55, US-56); akun satu peran langsung dialihkan ke Dasbor.
        Route::middleware(EnsureConfidentialityStatementAccepted::class)->group(function () {
            Route::get('/keamanan/pilih-peran', [ActiveRoleController::class, 'show'])->name('peran.show');
            Route::post('/keamanan/pilih-peran', [ActiveRoleController::class, 'store'])->name('peran.store');
        });

        Route::middleware([EnsureConfidentialityStatementAccepted::class, EnsureActiveRoleIsChosen::class])->group(function () {
            Route::get('/dasbor', [DashboardController::class, 'show'])->name('dasbor');
            Route::post('/notifikasi/dibaca', [NotificationReadController::class, 'storeAll'])->name('notifikasi.dibaca-semua');
            Route::get('/notifikasi/{notification}/buka', [NotificationReadController::class, 'show'])
                ->whereUuid('notification')
                ->name('notifikasi.buka');
            Route::post('/notifikasi/{notification}/dibaca', [NotificationReadController::class, 'store'])
                ->whereUuid('notification')
                ->name('notifikasi.dibaca');

            Route::get('/penugasan', [AssignmentController::class, 'index'])->name('penugasan.index');
            Route::get('/penugasan/buat', [AssignmentController::class, 'create'])->name('penugasan.create');
            Route::post('/penugasan', [AssignmentController::class, 'store'])->name('penugasan.store');
            Route::get('/penugasan/{assignment}', [AssignmentController::class, 'show'])
                ->whereNumber('assignment')
                ->name('penugasan.show');

            // H-19 laporan penugasan (US-59, US-60); daftarnya untuk Pengurus Yayasan.
            Route::get('/laporan/penugasan', [AssignmentReportController::class, 'index'])->name('laporan.penugasan.index');

            // Scoped binding: auditor atau folder dari penugasan lain menghasilkan 404.
            Route::prefix('penugasan/{assignment}')
                ->whereNumber('assignment')
                ->name('penugasan.')
                ->scopeBindings()
                ->group(function () {
                    Route::get('/laporan', [AssignmentReportController::class, 'show'])->name('laporan');
                    Route::get('/laporan/pdf', [AssignmentReportController::class, 'export'])->middleware('throttle:berkas-unduh')->name('laporan.pdf');

                    Route::post('/penutupan', [AssignmentClosureController::class, 'store'])->name('penutupan.store');
                    Route::delete('/penutupan', [AssignmentClosureController::class, 'destroy'])->name('penutupan.destroy');

                    Route::post('/auditor', [AssignmentMemberController::class, 'store'])->name('auditor.store');
                    Route::patch('/auditor/{member}', [AssignmentMemberController::class, 'update'])->name('auditor.update');
                    Route::delete('/auditor/{member}', [AssignmentMemberController::class, 'destroy'])->name('auditor.destroy');

                    Route::post('/folder', [FolderController::class, 'store'])->name('folder.store');
                    Route::patch('/folder/{folder}', [FolderController::class, 'update'])->name('folder.update');
                    Route::post('/folder/{folder}/arsip', [FolderArchiveController::class, 'store'])->name('folder.arsip.store');

                    // Tautan bukti ke dokumen unit (US-51, US-52); tautan dari penugasan lain menghasilkan 404.
                    Route::get('/folder/{folder}/tautkan', [FileLinkController::class, 'create'])->name('tautan.create');
                    Route::post('/folder/{folder}/tautan', [FileLinkController::class, 'store'])->name('tautan.store');
                    Route::patch('/tautan/{fileLink}', [FileLinkController::class, 'update'])
                        ->whereNumber('fileLink')
                        ->name('tautan.update');
                    Route::delete('/tautan/{fileLink}', [FileLinkController::class, 'destroy'])
                        ->whereNumber('fileLink')
                        ->name('tautan.destroy');

                    // Alamat lama H-07; permintaan dari penugasan lain menghasilkan 404.
                    Route::get('/permintaan', [LegacyRequestUrlController::class, 'assignmentIndex'])->name('permintaan.index');
                    Route::get('/permintaan/buat', [LegacyRequestUrlController::class, 'assignmentCreate'])->name('permintaan.create');
                    Route::get('/permintaan/{documentRequest}', [LegacyRequestUrlController::class, 'assignmentShow'])
                        ->whereNumber('documentRequest')
                        ->name('permintaan.show');

                    // F-21: tindak lanjut bertenggat Piagam, juga setelah penugasan ditutup.
                    Route::post('/tindak-lanjut', [FollowUpController::class, 'store'])->name('tindak-lanjut.store');
                    Route::patch('/tindak-lanjut/{followUp}', [FollowUpController::class, 'update'])
                        ->whereNumber('followUp')
                        ->name('tindak-lanjut.update');
                    Route::post('/tindak-lanjut/{followUp}/selesai', [FollowUpController::class, 'complete'])
                        ->whereNumber('followUp')
                        ->name('tindak-lanjut.selesai');
                });

            // Permintaan Dokumen (US-38 sampai US-48): H-15 daftar, H-16 buat, H-17 ruang. Scoped binding: ruang, folder,
            // berkas, atau dokumen dari permintaan atau unit lain menghasilkan 404.
            Route::prefix('permintaan-dokumen')
                ->whereNumber(['batch', 'documentRequest', 'folder', 'item', 'file'])
                ->name('permintaan-dokumen.')
                ->scopeBindings()
                ->group(function () {
                    Route::get('/', [RequestBatchController::class, 'index'])->name('index');
                    Route::get('/buat', [RequestBatchController::class, 'create'])->name('create');
                    Route::post('/', [RequestBatchController::class, 'store'])->name('store');
                    Route::get('/{batch}', [RequestBatchController::class, 'show'])->name('show');
                    Route::get('/{batch}/laporan', [RequestBatchReportController::class, 'show'])->name('laporan');
                    Route::get('/{batch}/laporan/pdf', [RequestBatchReportController::class, 'export'])->middleware('throttle:berkas-unduh')->name('laporan.pdf');
                    Route::get('/{batch}/tambah', [RequestAdditionController::class, 'create'])->name('tambah.create');
                    Route::post('/{batch}/tambah', [RequestAdditionController::class, 'store'])->name('tambah.store');
                    Route::patch('/{batch}/tenggat', [RequestBatchDueDateController::class, 'update'])->name('tenggat.update');

                    Route::prefix('{batch}/ruang/{documentRequest}')->name('ruang.')->group(function () {
                        Route::get('/', [RequestRoomController::class, 'show'])->name('show');
                        Route::get('/folder/{folder}', [RequestRoomController::class, 'folder'])->name('folder.show');
                        Route::post('/folder/{folder}', [RequestFolderController::class, 'store'])->name('folder.store');
                        Route::patch('/folder/{folder}', [RequestFolderController::class, 'update'])->name('folder.update');
                        Route::delete('/folder/{folder}', [RequestFolderController::class, 'destroy'])->name('folder.destroy');
                        Route::patch('/berkas/{file}', [RequestFileController::class, 'update'])->name('berkas.update');
                        Route::post('/dokumen/{item}', [RequestItemUploadController::class, 'store'])
                            ->middleware('throttle:berkas-unggah')
                            ->name('dokumen.unggah');
                        Route::post('/dokumen/{item}/periksa', [RequestItemReviewController::class, 'store'])->name('dokumen.periksa');
                        Route::post('/dokumen/{item}/buka-lagi', [RequestItemReopenController::class, 'store'])->name('dokumen.buka-lagi');
                        Route::post('/selesai', [RequestRoomCompletionController::class, 'store'])->name('selesai');
                    });
                });

            // Alamat lama H-08.
            Route::get('/permintaan-unit', [LegacyRequestUrlController::class, 'unitIndex'])->name('permintaan-unit.index');
            Route::get('/permintaan-unit/{documentRequest}', [LegacyRequestUrlController::class, 'unitShow'])
                ->whereNumber('documentRequest')
                ->name('permintaan-unit.show');

            Route::get('/folder-umum', [GeneralFolderController::class, 'index'])->name('folder-umum.index');

            Route::get('/cari', [SearchController::class, 'index'])->name('cari.index');

            // H-11 Log Audit (US-24 sampai US-27).
            Route::get('/log-audit', [AuditLogController::class, 'index'])->name('log-audit.index');
            Route::get('/log-audit/ekspor', [AuditLogController::class, 'export'])->middleware('throttle:berkas-unduh')->name('log-audit.ekspor');
            Route::post('/log-audit/verifikasi', [AuditLogController::class, 'verify'])->middleware('throttle:berkas-unduh')->name('log-audit.verifikasi');
            Route::post('/log-audit/tinjauan-google', [AuditLogController::class, 'storeGoogleReview'])->name('log-audit.tinjauan-google');

            // H-18 Bidang PIC (US-35, US-36). Scoped binding: pengguna yang bukan pemegang bidang itu menghasilkan 404.
            Route::prefix('bidang-pic')
                ->whereNumber(['division', 'user'])
                ->name('bidang-pic.')
                ->scopeBindings()
                ->group(function () {
                    Route::get('/', [UnitDivisionController::class, 'index'])->name('index');
                    Route::post('/', [UnitDivisionController::class, 'store'])->name('store');
                    Route::patch('/{division}', [UnitDivisionController::class, 'update'])->name('update');
                    Route::delete('/{division}', [UnitDivisionController::class, 'destroy'])->name('destroy');
                    Route::post('/{division}/pemegang', [UnitDivisionHolderController::class, 'store'])->name('pemegang.store');
                    Route::delete('/{division}/pemegang/{user}', [UnitDivisionHolderController::class, 'destroy'])->name('pemegang.destroy');
                });

            // US-19: berbagi folder atau berkas dan H-10 Dibagikan kepada Saya.
            Route::post('/folder/{folder}/bagikan', [ShareController::class, 'storeForFolder'])->whereNumber('folder')->name('folder.bagikan');
            Route::delete('/bagikan/{share}', [ShareController::class, 'destroy'])->whereNumber('share')->name('bagikan.destroy');
            Route::get('/dibagikan', [SharedWithMeController::class, 'index'])->name('dibagikan.index');

            // US-21: baca saja ber-watermark untuk penerima di luar tim SPI; halaman lewat signed URL milik sesi.
            Route::prefix('dibagikan/berkas/{file}')
                ->whereNumber('file')
                ->name('dibagikan.')
                ->scopeBindings()
                ->group(function () {
                    Route::get('/', [ReadOnlyFileController::class, 'show'])->name('baca');
                    Route::get('/versi/{version}/halaman/{page}', [ReadOnlyFileController::class, 'page'])
                        ->whereNumber(['version', 'page'])
                        ->middleware(['signed', 'throttle:baca-saja'])
                        ->name('halaman');
                });

            // US-20, US-22: H-09 Persetujuan oleh Dewan Pengawas dengan kode 2FA.
            Route::get('/persetujuan', [ApprovalController::class, 'index'])->name('persetujuan.index');
            Route::post('/persetujuan/pengajuan/{approvalRequest}', [ApprovalController::class, 'store'])
                ->whereNumber('approvalRequest')
                ->middleware('throttle:two-factor')
                ->name('persetujuan.pengajuan.store');
            Route::post('/persetujuan/berbagi/{share}', [ShareApprovalController::class, 'store'])
                ->whereNumber('share')
                ->middleware('throttle:two-factor')
                ->name('persetujuan.berbagi.store');

            // US-04: sesi aktif dan pencabutannya oleh Dewan Pengawas (Super Admin lewat H-12 di panel).
            Route::get('/sesi-aktif', [ActiveSessionController::class, 'index'])->name('sesi-aktif.index');
            Route::post('/sesi-aktif/{user}/cabut', [ActiveSessionController::class, 'destroy'])
                ->whereNumber('user')
                ->name('sesi-aktif.cabut');

            // H-14: rute ini memuat berkas di Tempat Sampah; controller menolak berkas yang belum dihapus.
            Route::get('/tempat-sampah', [TrashController::class, 'index'])->name('tempat-sampah.index');
            Route::post('/tempat-sampah/{file}/pulihkan', [TrashController::class, 'restore'])
                ->whereNumber('file')
                ->withTrashed()
                ->name('tempat-sampah.pulihkan');
            Route::delete('/tempat-sampah/{file}', [TrashController::class, 'destroy'])
                ->whereNumber('file')
                ->withTrashed()
                ->name('tempat-sampah.destroy');

            Route::post('/folder/{folder}/berkas', [FileController::class, 'store'])
                ->whereNumber('folder')
                ->middleware('throttle:berkas-unggah')
                ->name('folder.berkas.store');

            // Scoped binding: versi dari berkas lain menghasilkan 404.
            Route::prefix('berkas/{file}')
                ->whereNumber('file')
                ->name('berkas.')
                ->scopeBindings()
                ->group(function () {
                    Route::get('/', [FileController::class, 'show'])->name('show');
                    Route::patch('/', [FileController::class, 'update'])->name('update');
                    Route::delete('/', [FileController::class, 'destroy'])->name('destroy');
                    Route::post('/bagikan', [ShareController::class, 'storeForFile'])->name('bagikan');
                    Route::post('/pengajuan-hapus', [FileDeletionRequestController::class, 'store'])->name('pengajuan-hapus');

                    Route::post('/versi/{version}/pulihkan', [FileVersionController::class, 'restore'])
                        ->whereNumber('version')
                        ->name('versi.pulihkan');
                    Route::get('/versi/{version}/unduh', [FileVersionController::class, 'download'])
                        ->whereNumber('version')
                        ->name('versi.unduh');
                    Route::get('/versi/{version}/pratinjau', [FileVersionController::class, 'preview'])
                        ->whereNumber('version')
                        ->name('versi.pratinjau');

                    // Satu-satunya jalur isi berkas: signed URL 5 menit milik pengguna dan sesinya (US-11).
                    Route::get('/versi/{version}/konten/{mode}', [FileContentController::class, 'show'])
                        ->whereNumber('version')
                        ->whereIn('mode', [FileContentUrl::ModePreview, FileContentUrl::ModeDownload])
                        ->middleware(['signed', 'throttle:berkas-unduh'])
                        ->name('konten');
                });
        });
    });
});
