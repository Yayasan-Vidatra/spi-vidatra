<?php

namespace Tests\Feature\Policies;

use App\Enums\Classification;
use App\Enums\FolderPurpose;
use App\Enums\RoleSlug;
use App\Models\Assignment;
use App\Models\DocumentRequest;
use App\Models\File;
use App\Models\Folder;
use App\Models\RequestBatch;
use App\Models\RequestItem;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsRequestBatches;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Tabel akses Permintaan Dokumen (PRD r3 Bagian 5) baris demi baris, untuk kedua nilai konfigurasinya. Policy dan scope
 * SQL-nya selalu dibandingkan, agar daftar, pencarian, dan halaman tidak berbeda.
 */
class RequestAccessTest extends TestCase
{
    use BuildsRequestBatches;
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeFileDisk();
    }

    private const array Full = ['view' => true, 'folder' => true, 'download' => true, 'contribute' => true, 'conduct' => true];

    private const array ReadOnly = ['view' => true, 'folder' => true, 'download' => true, 'contribute' => false, 'conduct' => false];

    private const array OwnUnit = ['view' => true, 'folder' => true, 'download' => true, 'contribute' => true, 'conduct' => false];

    private const array None = ['view' => false, 'folder' => false, 'download' => false, 'contribute' => false, 'conduct' => false];

    /**
     * Ruang SMP bidang Bendahara, dalam permintaan yang terkait penugasan.
     *
     * @return array<string, array{string, bool, array<string, bool>}>
     */
    public static function accessTable(): array
    {
        $rows = [
            'kepala spi' => [self::Full, self::Full],
            'auditor pembuat' => [self::Full, self::Full],
            'auditor ditunjuk' => [self::Full, self::Full],
            'auditor lain' => [self::None, self::Full],
            'dewan pengawas' => [self::ReadOnly, self::ReadOnly],
            'pengurus yayasan' => [self::None, self::None],
            'kepala unit' => [self::OwnUnit, self::OwnUnit],
            'pic bidang' => [self::OwnUnit, self::OwnUnit],
            // Ia melihat ruangnya karena bidangnya juga diminta, tetapi bukan isi bidang lain.
            'pic bidang lain' => [[...self::None, 'view' => true], [...self::None, 'view' => true]],
            'pic bidang yang tidak diminta' => [self::None, self::None],
            'kepala unit lain' => [self::None, self::None],
            'super admin' => [self::None, self::None],
            'peninjau tamu' => [self::None, self::None],
        ];

        return collect($rows)->flatMap(fn (array $expected, string $actor): array => [
            "{$actor}, auditor melihat miliknya" => [$actor, false, $expected[0]],
            "{$actor}, auditor melihat semua" => [$actor, true, $expected[1]],
        ])->all();
    }

    private function actor(string $actor, User $creator, Assignment $assignment): User
    {
        return match ($actor) {
            'kepala spi' => $this->userWithRole(RoleSlug::KepalaSpi),
            'auditor pembuat' => $creator,
            'auditor ditunjuk' => $assignment->members()->sole()->user,
            'auditor lain' => $this->userWithRole(RoleSlug::AuditorSpi),
            'dewan pengawas' => $this->userWithRole(RoleSlug::DewanPengawas),
            'pengurus yayasan' => $this->userWithRole(RoleSlug::PengurusYayasan),
            'kepala unit' => $this->picOf('SMP', 'Kepala Sekolah'),
            'pic bidang' => $this->picOf('SMP', 'Bendahara'),
            'pic bidang lain' => $this->picOf('SMP', 'Sarpras'),
            'pic bidang yang tidak diminta' => $this->picOf('SMP', 'Pendidikan'),
            'kepala unit lain' => $this->picOf('SD', 'Kepala Sekolah'),
            'super admin' => $this->userWithRole(RoleSlug::SuperAdmin),
            'peninjau tamu' => $this->userWithRole(RoleSlug::PeninjauTamu),
        };
    }

    /**
     * @param  array<string, bool>  $expected
     */
    private function assertAccess(array $expected, User $user, DocumentRequest $room, File $file): void
    {
        $room = $room->fresh();
        $file = $file->fresh();
        $folder = $file->folder;
        $item = $file->requestItem;

        $this->assertSame($expected, [
            'view' => $user->can('view', $room),
            'folder' => $user->can('view', $folder),
            'download' => $user->can('download', [$file, $file->currentVersion]),
            'contribute' => $user->can('uploadFile', $folder),
            'conduct' => $user->can('conduct', $room),
        ]);
        $this->assertSame($expected['download'], $user->can('view', $file));
        $this->assertSame($expected['download'], $user->can('preview', [$file, $file->currentVersion]));
        $this->assertSame($expected['contribute'], $user->can('createSubfolder', $folder));
        $this->assertSame($expected['contribute'], $user->can('upload', $item));
        $this->assertSame($expected['conduct'], $user->can('review', $item));
        $this->assertFalse($user->can('share', $folder));
        $this->assertFalse($user->can('share', $file));

        $this->assertSame($expected['view'], DocumentRequest::query()->visibleTo($user)->whereKey($room->id)->exists());
        $this->assertSame($user->can('view', $room->batch), RequestBatch::query()->visibleTo($user)->whereKey($room->request_batch_id)->exists());
        $this->assertSame($expected['download'], File::query()->visibleTo($user)->whereKey($file->id)->exists());
    }

    /**
     * Berkas dokumen yang diminta di bidang Bendahara SMP, diunggah orang yang bukan pelaku mana pun di tabel.
     */
    private function requestedFile(DocumentRequest $room): File
    {
        $file = $this->freeUpload($this->divisionFolder($room, 'Bendahara'), $this->picOf('SMP', 'Bendahara'));
        $file->requestItem->forceFill(['is_requested' => true])->save();

        return $file;
    }

    /**
     * @param  array<string, bool>  $expected
     */
    #[DataProvider('accessTable')]
    public function test_every_row_of_the_access_table(string $actor, bool $auditorSeesAll, array $expected): void
    {
        config(['peran.auditor_lihat_semua_permintaan' => $auditorSeesAll, 'peran.dewan_pengawas_operasional' => true]);
        $creator = $this->userWithRole(RoleSlug::AuditorSpi);
        $assignment = Assignment::factory()->withAuditor($this->userWithRole(RoleSlug::AuditorSpi))->create();
        $room = $this->room($this->requestBatch($creator, ['SMP' => ['Kepala Sekolah', 'Sarpras', 'Bendahara'], 'SD' => ['Sarpras']], assignment: $assignment));
        $user = $this->actor($actor, $creator, $assignment);

        $this->assertAccess($expected, $user, $room, $this->requestedFile($room));
        $this->assertSame(in_array($actor, ['kepala spi', 'auditor pembuat', 'auditor ditunjuk', 'auditor lain'], true), $user->can('create', RequestBatch::class));
    }

    /**
     * Penugasan terkait yang ditutup membuat permintaannya baca saja.
     */
    #[DataProvider('accessTable')]
    public function test_a_closed_assignment_leaves_the_request_readable_only(string $actor, bool $auditorSeesAll, array $expected): void
    {
        config(['peran.auditor_lihat_semua_permintaan' => $auditorSeesAll]);
        $creator = $this->userWithRole(RoleSlug::AuditorSpi);
        $assignment = Assignment::factory()->withAuditor($this->userWithRole(RoleSlug::AuditorSpi))->create();
        $room = $this->room($this->requestBatch($creator, ['SMP' => ['Kepala Sekolah', 'Sarpras', 'Bendahara'], 'SD' => ['Sarpras']], assignment: $assignment));
        $file = $this->requestedFile($room);
        $assignment->forceFill(['status' => 'ditutup', 'closed_at' => now()])->save();

        $this->assertAccess([...$expected, 'contribute' => false, 'conduct' => false], $this->actor($actor, $creator, $assignment), $room, $file);
    }

    /**
     * Isi Rahasia: Kepala SPI, Dewan Pengawas, auditor dengan akses Rahasia di penugasan terkait, dan unit pemiliknya.
     *
     * @return array<string, array{string, bool, array<string, bool>}>
     */
    public static function confidentialAccess(): array
    {
        return [
            'kepala spi' => ['kepala spi', self::Full],
            'dewan pengawas' => ['dewan pengawas', self::ReadOnly],
            'auditor pembuat tanpa akses rahasia' => ['auditor pembuat', self::None],
            'auditor ditunjuk dengan akses rahasia' => ['auditor ditunjuk', self::Full],
            'auditor lain' => ['auditor lain', self::None],
            'kepala unit' => ['kepala unit', self::OwnUnit],
            'pic bidang' => ['pic bidang', self::OwnUnit],
            'kepala unit lain' => ['kepala unit lain', self::None],
            'pengurus yayasan' => ['pengurus yayasan', self::None],
            'super admin' => ['super admin', self::None],
        ];
    }

    /**
     * @param  array<string, bool>  $expected
     */
    #[DataProvider('confidentialAccess')]
    public function test_a_room_under_a_rahasia_folder_02_is_confidential(string $actor, array $expected): void
    {
        config(['peran.auditor_lihat_semua_permintaan' => true]);
        $creator = $this->userWithRole(RoleSlug::AuditorSpi);
        $assignment = Assignment::factory()->withAuditor($this->userWithRole(RoleSlug::AuditorSpi), canAccessConfidential: true)->create();
        Folder::factory()->for($assignment)->forPurpose(FolderPurpose::PermintaanDokumen)->confidential()->create();
        $room = $this->room($this->requestBatch($creator, ['SMP' => ['Kepala Sekolah', 'Bendahara']], assignment: $assignment));

        $this->assertSame(Classification::Rahasia, $room->folder->classification);
        $this->assertAccess($expected, $this->actor($actor, $creator, $assignment), $room, $this->requestedFile($room));
    }

    public function test_a_rahasia_file_without_a_related_assignment_is_only_for_the_overseers_and_the_owning_unit(): void
    {
        config(['peran.auditor_lihat_semua_permintaan' => true]);
        $creator = $this->userWithRole(RoleSlug::AuditorSpi);
        $room = $this->room($this->requestBatch($creator, ['SMP' => ['Kepala Sekolah', 'Bendahara']]));
        $file = $this->requestedFile($room);
        $file->forceFill(['classification' => Classification::Rahasia])->save();

        $canOpen = [
            [$this->userWithRole(RoleSlug::KepalaSpi), true],
            [$this->userWithRole(RoleSlug::DewanPengawas), true],
            [$this->picOf('SMP', 'Bendahara'), true],
            [$this->picOf('SMP', 'Kepala Sekolah'), true],
            [$creator, false],
            [$this->picOf('SMP', 'Sarpras'), false],
            [$this->picOf('SD', 'Bendahara'), false],
        ];

        foreach ($canOpen as [$user, $expected]) {
            $this->assertSame($expected, $user->can('view', $file->fresh()));
            $this->assertSame($expected, File::query()->visibleTo($user)->whereKey($file->id)->exists());
        }
    }

    public function test_pic_without_a_division_stands_for_the_whole_unit_only_while_divisions_are_not_managed(): void
    {
        $room = $this->room($this->requestBatch($this->userWithRole(RoleSlug::AuditorSpi), ['SMP' => ['Bendahara']]));
        $file = $this->requestedFile($room);
        $pic = $this->picOf('SMP');

        config(['peran.kepala_spi_atur_bidang' => false]);
        $this->assertAccess(self::OwnUnit, $pic, $room, $file);

        config(['peran.kepala_spi_atur_bidang' => true]);
        $this->assertAccess(self::None, $pic, $room, $file);
    }

    public function test_holder_of_an_inactive_division_keeps_access_to_requests_that_asked_for_it(): void
    {
        config(['peran.kepala_spi_atur_bidang' => true]);
        $room = $this->room($this->requestBatch($this->userWithRole(RoleSlug::AuditorSpi), ['SMP' => ['Bendahara']]));
        $holder = $this->picOf('SMP', 'Bendahara');
        $this->division('SMP', 'Bendahara')->update(['is_active' => false]);

        $this->assertAccess(self::OwnUnit, $holder->fresh(), $room, $this->requestedFile($room));
    }

    public function test_reviewer_cannot_review_a_version_they_uploaded_themselves(): void
    {
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $room = $this->room($this->requestBatch($auditor, ['SMP' => ['Bendahara']]));
        $item = $this->requestedFile($room)->requestItem;
        $this->assertTrue($auditor->can('review', $item));

        $item->file->currentVersion->forceFill(['uploaded_by' => $auditor->id])->save();

        $this->assertFalse($auditor->can('review', RequestItem::query()->findOrFail($item->id)));
        $this->assertTrue($this->userWithRole(RoleSlug::KepalaSpi)->can('review', RequestItem::query()->findOrFail($item->id)));
    }

    public function test_pengurus_yayasan_only_lists_and_reads_requests_that_are_not_rahasia(): void
    {
        config(['peran.pengurus_baca_permintaan' => true]);
        $creator = $this->userWithRole(RoleSlug::AuditorSpi);
        $pengurus = $this->userWithRole(RoleSlug::PengurusYayasan);
        $room = $this->room($this->requestBatch($creator, ['SMP' => ['Bendahara']]));
        $file = $this->requestedFile($room);

        // Melihat ruangnya, tetapi folder dan berkasnya tidak terbuka lewat hak yang juga memberi unduh.
        $this->assertAccess([...self::None, 'view' => true], $pengurus, $room, $file);
        $this->assertTrue($pengurus->can('browse', $file->folder));
        $this->assertTrue($pengurus->can('browse', $file));
        $this->assertTrue($pengurus->can('readShared', $file->fresh()));

        $file->forceFill(['classification' => Classification::Rahasia])->save();
        $this->assertFalse($pengurus->can('browse', $file->fresh()));
        $this->assertFalse($pengurus->can('readShared', $file->fresh()));

        $assignment = Assignment::factory()->create();
        Folder::factory()->for($assignment)->forPurpose(FolderPurpose::PermintaanDokumen)->confidential()->create();
        $confidentialRoom = $this->room($this->requestBatch($creator, ['SMP' => ['Bendahara']], assignment: $assignment));
        $confidentialFile = $this->requestedFile($confidentialRoom);
        $this->assertAccess(self::None, $pengurus, $confidentialRoom, $confidentialFile);
        $this->assertFalse($pengurus->can('browse', $confidentialFile->folder));
        $this->assertFalse($pengurus->can('readShared', $confidentialFile->fresh()));
    }

    public function test_only_who_conducts_the_request_reopens_documents_and_marks_a_unit_complete(): void
    {
        config(['peran.auditor_lihat_semua_permintaan' => false, 'peran.pengurus_baca_permintaan' => true, 'peran.dewan_pengawas_operasional' => true]);
        $creator = $this->userWithRole(RoleSlug::AuditorSpi);
        $assignment = Assignment::factory()->withAuditor($this->userWithRole(RoleSlug::AuditorSpi))->create();
        $room = $this->room($this->requestBatch($creator, ['SMP' => ['Kepala Sekolah', 'Sarpras', 'Bendahara'], 'SD' => ['Sarpras']], assignment: $assignment));
        $item = $this->requestedFile($room)->requestItem;
        $item->forceFill(['status' => 'diterima', 'accepted_version_id' => $item->file->current_version_id])->save();

        foreach (array_unique(array_column(self::accessTable(), 0)) as $actor) {
            $user = $this->actor($actor, $creator, $assignment);
            $conducts = in_array($actor, ['kepala spi', 'auditor pembuat', 'auditor ditunjuk'], true);

            $this->assertSame($conducts, $user->can('reopen', $item->fresh()), $actor);
            $this->assertSame($conducts, $user->can('complete', $room->fresh()), $actor);
        }

        $assignment->forceFill(['status' => 'ditutup', 'closed_at' => now()])->save();
        $this->assertFalse($creator->can('reopen', $item->fresh()));
        $this->assertFalse($creator->can('complete', $room->fresh()));
    }
}
