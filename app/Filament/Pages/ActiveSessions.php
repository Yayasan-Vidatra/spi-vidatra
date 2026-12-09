<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Users\Tables\UsersTable;
use App\Models\ActiveSession;
use App\Models\User;
use App\Services\ActiveSessions as ActiveSessionsService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

/**
 * H-12 Sesi Aktif (US-04) untuk Super Admin: sesi yang masih berlaku per pengguna, dicabut satu atau semuanya dengan
 * alasan wajib. Dewan Pengawas memakai halaman Sesi Aktif di aplikasi dengan service yang sama.
 */
class ActiveSessions extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.pages.active-sessions';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedComputerDesktop;

    protected static ?string $navigationLabel = 'Sesi Aktif';

    protected static ?string $title = 'Sesi Aktif';

    protected static ?string $slug = 'sesi-aktif';

    public function table(Table $table): Table
    {
        return $table
            ->query(app(ActiveSessionsService::class)->usersQuery())
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('email')->label('Surel')->searchable(),
                TextColumn::make('sessions')
                    ->label('Sesi')
                    ->state(fn (User $record): array => $record->activeSessions->map(fn (ActiveSession $session): string => $this->sessionLabel($session))->all())
                    ->listWithLineBreaks(),
            ])
            ->recordActions([
                Action::make('cabutSatu')
                    ->label('Cabut satu sesi')
                    ->color('danger')
                    ->modalHeading(fn (User $record): string => "Cabut satu sesi {$record->name}")
                    ->modalSubmitActionLabel('Cabut')
                    ->schema(fn (User $record): array => [
                        Select::make('session_key')
                            ->label('Sesi')
                            ->options($record->activeSessions
                                ->reject(fn (ActiveSession $session): bool => $this->isCurrent($session))
                                ->mapWithKeys(fn (ActiveSession $session): array => [$session->publicKey() => $this->sessionLabel($session)])
                                ->all())
                            ->required(),
                        $this->reasonField(),
                    ])
                    ->action(fn (User $record, array $data, Schema $schema) => $this->revoke($record, $data['session_key'], $data['reason'], $schema)),
                Action::make('cabutSemua')
                    ->label('Cabut semua sesi')
                    ->color('danger')
                    ->modalHeading(fn (User $record): string => "Cabut semua sesi {$record->name}")
                    ->modalDescription('Sesi yang sedang Anda pakai tidak ikut dicabut.')
                    ->modalSubmitActionLabel('Cabut semua')
                    ->schema([$this->reasonField()])
                    ->action(fn (User $record, array $data, Schema $schema) => $this->revoke($record, null, $data['reason'], $schema)),
            ]);
    }

    private function revoke(User $user, ?string $sessionKey, string $reason, Schema $schema): void
    {
        // Penolakan tampil di bawah kolomnya dan modal tetap terbuka.
        try {
            $count = app(ActiveSessionsService::class)->revoke(auth()->user(), $user, $sessionKey, $reason, session()->getId());
        } catch (ValidationException $exception) {
            throw UsersTable::onFormFields($schema, $exception);
        }

        Notification::make()->title("{$count} sesi dicabut")->body('Pencabutan tercatat di log dan diperingatkan ke Dewan Pengawas dan tim SPI.')->success()->send();
    }

    private function reasonField(): Textarea
    {
        return Textarea::make('reason')
            ->label('Alasan (wajib, tercatat di log dan diperingatkan ke Dewan Pengawas dan tim SPI)')
            ->required()
            ->maxLength(500)
            ->rows(3);
    }

    private function sessionLabel(ActiveSession $session): string
    {
        return "{$session->deviceLabel()} · IP {$session->ip_address} · {$session->lastActivityAt()->timezone(config('app.business_timezone'))->format('d-m-Y H:i')}"
            .($this->isCurrent($session) ? ' (sesi Anda)' : '');
    }

    private function isCurrent(ActiveSession $session): bool
    {
        return $session->id === session()->getId();
    }
}
