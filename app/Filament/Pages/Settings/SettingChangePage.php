<?php

namespace App\Filament\Pages\Settings;

use App\Actions\SubmitApprovalRequest;
use App\Enums\ApprovalType;
use App\Enums\SettingType;
use App\Filament\Resources\Users\Tables\UsersTable;
use App\Models\ApprovalRequest;
use App\Services\SettingChanges;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Halaman H-13 untuk pengaturan yang berlaku setelah pengajuan ubah_pengaturan disetujui Dewan Pengawas di H-09
 * (US-29, r2 6.8): menampilkan isi sekarang, pengajuan yang menunggu, dan tombol mengajukan perubahan.
 */
abstract class SettingChangePage extends Page
{
    protected string $view = 'filament.pages.setting-change';

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    abstract public static function settingType(): SettingType;

    /**
     * @return list<Component>
     */
    abstract protected function changeFields(): array;

    /**
     * Isi formulir dari pengaturan sekarang.
     *
     * @return array<string, mixed>
     */
    abstract protected function currentFormData(): array;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed> payload without the setting key
     */
    abstract protected function payload(array $data): array;

    /**
     * Keterangan di bawah isi sekarang.
     */
    abstract public function explanation(): string;

    public function currentLabel(): string
    {
        return app(SettingChanges::class)->currentLabel(static::settingType());
    }

    public function pendingRequest(): ?ApprovalRequest
    {
        return ApprovalRequest::query()
            ->awaitingDecision()
            ->where('type', ApprovalType::UbahPengaturan)
            ->where('payload->setting', static::settingType()->value)
            ->with('requester')
            ->latest('id')
            ->first();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('ajukanPerubahan')
                ->label('Ajukan perubahan')
                ->modalHeading('Ajukan perubahan '.static::settingType()->label())
                ->modalDescription('Perubahan berlaku setelah disetujui Ketua Dewan Pengawas dengan kode 2FA di halaman Persetujuan. Pengajuan dicatat di log dan diperingatkan ke Dewan Pengawas dan tim SPI.')
                ->modalSubmitActionLabel('Ajukan')
                ->modalWidth('3xl')
                ->hidden(fn (): bool => $this->pendingRequest() !== null)
                ->fillForm(fn (): array => $this->currentFormData())
                ->schema([
                    ...$this->changeFields(),
                    Textarea::make('reason')
                        ->label('Alasan (wajib, tercatat di log dan dikirim ke Dewan Pengawas)')
                        ->required()
                        ->maxLength(500)
                        ->rows(3),
                ])
                ->action(function (array $data, Schema $schema): void {
                    $payload = ['setting' => static::settingType()->value, ...$this->payload($data)];

                    // Penolakan tampil di bawah kolomnya dan modal tetap terbuka.
                    try {
                        if (($refusal = app(SettingChanges::class)->refusal($payload)) !== null) {
                            throw ValidationException::withMessages([array_key_first($this->currentFormData()) => $refusal]);
                        }

                        app(SubmitApprovalRequest::class)->handle(auth()->user(), ApprovalType::UbahPengaturan, null, $data['reason'], $payload);
                    } catch (ValidationException $exception) {
                        throw UsersTable::onFormFields($schema, $exception);
                    }

                    Notification::make()->title('Pengajuan dikirim ke Dewan Pengawas')->body('Perubahan berlaku setelah disetujui di halaman Persetujuan.')->success()->send();
                }),
        ];
    }
}
