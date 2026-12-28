<?php

namespace App\Filament\Pages;

use App\Actions\SubmitApprovalRequest;
use App\Enums\ApprovalType;
use App\Filament\Resources\Users\Tables\UsersTable;
use App\Models\ApprovalRequest;
use App\Services\HeadHashRecipients;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

/**
 * Penerima hash ujung rantai log (F-20, US-25) untuk Super Admin: melihat daftar sekarang dan mengajukan perubahan yang
 * berlaku setelah disetujui Dewan Pengawas di H-09. Alamat lama dan baru diberi tahu saat diajukan dan saat berlaku.
 */
class LogHashRecipients extends Page
{
    protected string $view = 'filament.pages.log-hash-recipients';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static ?string $navigationLabel = 'Penerima Hash Log';

    protected static ?string $title = 'Penerima Hash Log';

    protected static ?string $slug = 'penerima-hash-log';

    /**
     * @return list<string>
     */
    public function recipients(): array
    {
        return app(HeadHashRecipients::class)->emails();
    }

    public function pendingRequest(): ?ApprovalRequest
    {
        return ApprovalRequest::query()->awaitingDecision()->where('type', ApprovalType::PenerimaHashLog)->latest('id')->first();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('ajukanPerubahan')
                ->label('Ajukan perubahan penerima')
                ->modalHeading('Ajukan perubahan penerima hash log')
                ->modalDescription('Daftar baru menggantikan daftar sekarang setelah disetujui Ketua Dewan Pengawas dengan kode 2FA. Alamat lama dan baru diberi tahu saat diajukan dan saat berlaku.')
                ->modalSubmitActionLabel('Ajukan')
                ->fillForm(fn (): array => ['emails' => implode("\n", $this->recipients())])
                ->schema([
                    Textarea::make('emails')
                        ->label('Alamat penerima baru (satu per baris, di luar domain yayasan)')
                        ->rows(4)
                        ->required(),
                    Textarea::make('reason')
                        ->label('Alasan (wajib, tercatat di log dan dikirim ke Dewan Pengawas)')
                        ->required()
                        ->maxLength(500)
                        ->rows(3),
                ])
                ->action(function (array $data, Schema $schema): void {
                    $emails = HeadHashRecipients::parse($data['emails']);

                    // Penolakan tampil di bawah kolomnya dan modal tetap terbuka.
                    try {
                        if (($refusal = app(HeadHashRecipients::class)->refusal($emails)) !== null) {
                            throw ValidationException::withMessages(['emails' => $refusal]);
                        }

                        app(SubmitApprovalRequest::class)->handle(auth()->user(), ApprovalType::PenerimaHashLog, null, $data['reason'], ['emails' => $emails]);
                    } catch (ValidationException $exception) {
                        throw UsersTable::onFormFields($schema, $exception);
                    }

                    Notification::make()->title('Pengajuan dikirim ke Dewan Pengawas')->body('Daftar penerima baru berlaku setelah disetujui di halaman Persetujuan.')->success()->send();
                }),
        ];
    }
}
