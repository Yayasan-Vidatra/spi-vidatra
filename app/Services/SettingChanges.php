<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Enums\Classification;
use App\Enums\SettingType;
use App\Models\ApprovalRequest;
use App\Models\ConfidentialityStatement;
use App\Models\Folder;
use App\Models\FolderTemplate;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Pengaturan H-13 yang berlaku setelah pengajuan ubah_pengaturan disetujui Dewan Pengawas (US-29, r2 6.8): teks
 * pernyataan kerahasiaan, jenis berkas dan batas ukuran unggahan, dan templat subfolder. Aturan penolakan dicek saat
 * diajukan dan dicek ulang saat diterapkan, seperti AccountChanges.
 *
 * Bentuk payload: {setting: "kerahasiaan", body}, {setting: "unggahan", max_size_mb, allowed_extensions}, atau
 * {setting: "templat", templates: [{id|null, name, description|null, default_classification}]} dengan urutan daftar
 * sebagai urutan templat.
 */
class SettingChanges
{
    public function __construct(private AuditLogger $auditLogger, private UploadRules $uploadRules) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function refusal(array $payload): ?string
    {
        return match (SettingType::from($payload['setting'])) {
            SettingType::Kerahasiaan => $this->confidentialityRefusal($payload['body']),
            SettingType::Unggahan => $this->uploadRefusal($payload['max_size_mb'], $payload['allowed_extensions']),
            SettingType::Templat => $this->templateRefusal($payload['templates']),
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function apply(array $payload, User $decider, ApprovalRequest $approvalRequest): void
    {
        $setting = SettingType::from($payload['setting']);
        $before = $this->current($setting);

        DB::transaction(function () use ($setting, $payload, $before, $decider, $approvalRequest): void {
            match ($setting) {
                // Baris baru menjadi versi yang berlaku; semua pengguna diminta menyetujuinya di permintaan berikutnya.
                SettingType::Kerahasiaan => ConfidentialityStatement::query()->create(['body' => $payload['body']]),
                SettingType::Unggahan => Setting::query()->updateOrCreate(['key' => SettingType::Unggahan->value], ['value' => [
                    'max_size_mb' => $payload['max_size_mb'],
                    'allowed_extensions' => $payload['allowed_extensions'],
                ]]),
                SettingType::Templat => $this->replaceTemplates($payload['templates']),
            };

            $this->auditLogger->record(AuditAction::SettingChanged, $approvalRequest, [
                'setting' => $setting->value,
                'from' => $before,
                'to' => $this->current($setting),
            ], $decider);
        });
    }

    /**
     * Isi pengaturan sekarang dan yang diajukan, untuk H-09 dan halaman H-13.
     *
     * @param  array<string, mixed>  $payload
     */
    public function details(array $payload): string
    {
        $setting = SettingType::from($payload['setting']);

        return match ($setting) {
            SettingType::Kerahasiaan => "Teks baru:\n{$payload['body']}",
            SettingType::Unggahan => "Sekarang: {$this->currentLabel($setting)}\nDiajukan: ".$this->uploadLabel($payload['max_size_mb'], $payload['allowed_extensions']),
            SettingType::Templat => "Sekarang:\n{$this->currentLabel($setting)}\n\nDiajukan:\n".$this->templatesLabel($payload['templates']),
        };
    }

    public function currentLabel(SettingType $setting): string
    {
        return match ($setting) {
            SettingType::Kerahasiaan => $this->current($setting),
            SettingType::Unggahan => $this->uploadLabel($this->uploadRules->maxSizeMb(), $this->uploadRules->allowedExtensions()),
            SettingType::Templat => $this->templatesLabel($this->current($setting)),
        };
    }

    /**
     * @return array<string, mixed>|string|list<array<string, mixed>>
     */
    public function current(SettingType $setting): array|string
    {
        return match ($setting) {
            SettingType::Kerahasiaan => (string) ConfidentialityStatement::current()?->body,
            SettingType::Unggahan => ['max_size_mb' => $this->uploadRules->maxSizeMb(), 'allowed_extensions' => $this->uploadRules->allowedExtensions()],
            SettingType::Templat => FolderTemplate::query()->orderBy('sort_order')->get()->map(fn (FolderTemplate $template): array => [
                'id' => $template->id,
                'name' => $template->name,
                'description' => $template->description,
                'default_classification' => $template->default_classification->value,
            ])->all(),
        };
    }

    private function confidentialityRefusal(string $body): ?string
    {
        return match (true) {
            trim($body) === '' => 'Isi teks pernyataan.',
            trim($body) === trim($this->current(SettingType::Kerahasiaan)) => 'Teks pernyataan tidak berubah.',
            default => null,
        };
    }

    /**
     * @param  list<string>  $extensions
     */
    private function uploadRefusal(int $maxSizeMb, array $extensions): ?string
    {
        return match (true) {
            $maxSizeMb < 1 || $maxSizeMb > UploadRules::CeilingMb => 'Batas ukuran antara 1 dan '.UploadRules::CeilingMb.' MB, sesuai batas unggahan di server.',
            $extensions === [] => 'Pilih minimal satu jenis berkas.',
            array_diff($extensions, FileTypeDetector::knownExtensions()) !== [] => 'Hanya jenis yang bisa diperiksa isinya oleh aplikasi yang bisa diizinkan.',
            $maxSizeMb === $this->uploadRules->maxSizeMb() && $this->sorted($extensions) === $this->sorted($this->uploadRules->allowedExtensions()) => 'Jenis berkas dan batas ukuran tidak berubah.',
            default => null,
        };
    }

    /**
     * Templat penanda modul permintaan dokumen (02 dan 04) tidak bisa dihapus, dan templat yang sudah dipakai penugasan
     * tidak bisa dihapus karena foldernya merujuk ke templat itu; keduanya tetap bisa diubah namanya.
     *
     * @param  list<array{id: int|null, name: string, description: string|null, default_classification: string}>  $templates
     */
    private function templateRefusal(array $templates): ?string
    {
        $names = array_map(fn (array $template): string => mb_strtolower(trim($template['name'])), $templates);
        $keptIds = array_values(array_filter(array_column($templates, 'id')));
        $existing = FolderTemplate::query()->get()->keyBy('id');
        $removed = $existing->except($keptIds);

        return match (true) {
            $templates === [] => 'Isi minimal satu templat.',
            in_array('', $names, true) => 'Nama templat wajib diisi.',
            count($names) !== count(array_unique($names)) => 'Nama templat tidak boleh sama.',
            collect($templates)->contains(fn (array $template): bool => Classification::tryFrom($template['default_classification']) === null) => 'Klasifikasi bawaan tidak dikenal.',
            array_diff($keptIds, $existing->modelKeys()) !== [] => 'Daftar templat sudah berubah sejak formulir dibuka. Muat ulang halaman dan ajukan lagi.',
            ($marked = $removed->first(fn (FolderTemplate $template): bool => $template->purpose !== null)) !== null => "Templat \"{$marked->name}\" dipakai modul permintaan dokumen dan tidak bisa dihapus.",
            ($used = $removed->first(fn (FolderTemplate $template): bool => Folder::query()->where('folder_template_id', $template->id)->exists())) !== null => "Templat \"{$used->name}\" sudah dipakai penugasan dan tidak bisa dihapus. Ubah namanya bila perlu.",
            $this->normalizedTemplates($templates) === $this->normalizedTemplates($this->current(SettingType::Templat)) => 'Templat tidak berubah.',
            default => null,
        };
    }

    /**
     * Templat yang ada diubah, yang baru dibuat, yang tidak ada di daftar dihapus. Penanda modul (purpose) tidak
     * termasuk payload, jadi tidak pernah berubah. Hanya berlaku untuk penugasan yang dibuat sesudahnya.
     *
     * @param  list<array{id: int|null, name: string, description: string|null, default_classification: string}>  $templates
     */
    private function replaceTemplates(array $templates): void
    {
        FolderTemplate::query()->whereKeyNot(array_values(array_filter(array_column($templates, 'id'))))->delete();

        foreach (array_values($templates) as $index => $template) {
            $attributes = [
                'name' => trim($template['name']),
                'description' => blank($template['description']) ? null : trim($template['description']),
                'default_classification' => $template['default_classification'],
                'sort_order' => $index + 1,
            ];

            $template['id'] === null
                ? FolderTemplate::query()->create($attributes)
                : FolderTemplate::query()->whereKey($template['id'])->update($attributes);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $templates
     * @return list<array<string, mixed>>
     */
    private function normalizedTemplates(array $templates): array
    {
        return array_map(fn (array $template): array => [
            $template['id'] ?? null,
            trim($template['name']),
            blank($template['description'] ?? null) ? null : trim($template['description']),
            $template['default_classification'],
        ], array_values($templates));
    }

    /**
     * @param  list<array<string, mixed>>  $templates
     */
    private function templatesLabel(array $templates): string
    {
        return collect($templates)->values()->map(fn (array $template, int $index): string => sprintf(
            '%d. %s (%s)%s',
            $index + 1,
            trim($template['name']),
            Classification::from($template['default_classification'])->label(),
            blank($template['description'] ?? null) ? '' : ': '.trim($template['description']),
        ))->implode("\n");
    }

    /**
     * @param  list<string>  $extensions
     */
    private function uploadLabel(int $maxSizeMb, array $extensions): string
    {
        return implode(', ', array_map(strtoupper(...), $extensions))." · maks. {$maxSizeMb} MB per berkas";
    }

    /**
     * @param  list<string>  $values
     * @return list<string>
     */
    private function sorted(array $values): array
    {
        sort($values);

        return $values;
    }
}
