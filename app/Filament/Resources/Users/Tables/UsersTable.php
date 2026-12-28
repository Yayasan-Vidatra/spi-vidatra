<?php

namespace App\Filament\Resources\Users\Tables;

use App\Actions\SubmitApprovalRequest;
use App\Enums\ApprovalStatus;
use App\Enums\ApprovalType;
use App\Enums\RoleSlug;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Services\AccountChanges;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Tabel H-12 (US-22): Super Admin mengajukan perubahan peran, reset 2FA, atau nonaktifkan akun. Semua pengajuan menunggu
 * persetujuan Dewan Pengawas di H-09 dan tidak berlaku sebelum disetujui.
 */
class UsersTable
{
    private const int MaxReasonLength = 500;

    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['roles', 'unit', 'latestApprovalRequest']))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Nama')->description(fn (User $record): string => $record->email)->searchable(['name', 'email'])->sortable(),
                TextColumn::make('roles_label')
                    ->label('Peran')
                    ->state(fn (User $record): string => self::rolesLabel($record))
                    ->placeholder('Belum ada peran'),
                TextColumn::make('unit.name')->label('Unit')->placeholder('-'),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
                IconColumn::make('two_factor_confirmed_at')
                    ->label('2FA')
                    ->state(fn (User $record): bool => $record->hasConfirmedTwoFactor())
                    ->boolean(),
                TextColumn::make('last_login_at')->label('Login terakhir')->dateTime('d-m-Y H:i', config('app.business_timezone'))->placeholder('Belum pernah')->sortable(),
                TextColumn::make('latest_request')
                    ->label('Pengajuan terakhir')
                    ->state(fn (User $record): ?string => self::latestRequestLabel($record))
                    ->placeholder('-')
                    ->wrap(),
            ])
            ->filters([
                SelectFilter::make('role')
                    ->label('Peran')
                    ->options(fn (): array => self::roleOptions())
                    ->query(fn (Builder $query, array $data): Builder => $data['value'] === null || $data['value'] === ''
                        ? $query
                        : $query->whereRelation('roles', 'slug', $data['value'])),
                TernaryFilter::make('is_active')->label('Aktif'),
            ])
            ->recordActions([
                ActionGroup::make([
                    self::roleChangeAction(),
                    self::twoFactorResetAction(),
                    self::deactivationAction(),
                ])->label(fn (User $record): string => "Tindakan untuk {$record->name}"),
            ]);
    }

    private static function roleChangeAction(): Action
    {
        return Action::make('ajukanPerubahanPeran')
            ->label('Ajukan perubahan peran')
            ->icon('heroicon-o-identification')
            ->modalHeading(fn (User $record): string => "Ajukan perubahan peran untuk {$record->name}")
            ->modalDescription('Peran baru berlaku setelah disetujui Ketua Dewan Pengawas dengan kode 2FA, atau anggota lain bila akun ini milik Ketua. Pengajuan batal bila ditolak atau tidak diputuskan dalam 7 hari.')
            ->modalSubmitActionLabel('Ajukan')
            ->fillForm(fn (User $record): array => [
                'roles' => $record->roles->pluck('slug')->map->value->all(),
                'is_chair' => $record->isOversightChair(),
                'unit_id' => $record->unit_id,
            ])
            ->schema([
                CheckboxList::make('roles')
                    ->label('Peran baru')
                    ->options(fn (): array => self::roleOptions())
                    ->helperText('Satu akun memegang satu peran, kecuali Kepala SPI + Auditor SPI.')
                    ->live()
                    ->required()
                    ->rule(fn (User $record, Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record, $get): void {
                        // Unit PIC yang kosong sudah ditolak di kolom Unit; aturan lain ditampilkan di bawah daftar peran.
                        $roleSlugs = RoleSlug::tryFromCombination(implode('+', (array) $value)) ?? [];
                        $isPicWithoutUnit = in_array(RoleSlug::PicUnit, $roleSlugs, true) && blank($get('unit_id'));
                        $refusal = $isPicWithoutUnit
                            ? RoleSlug::combinationRefusal($roleSlugs)
                            : app(AccountChanges::class)->roleChangeRefusal($record, $roleSlugs, self::isChair($roleSlugs, $get('is_chair')), self::unitId($roleSlugs, $get('unit_id')));

                        if ($refusal !== null) {
                            $fail($refusal);
                        }
                    }),
                Toggle::make('is_chair')
                    ->label('Ketua Dewan Pengawas (menggantikan Ketua saat ini)')
                    ->visible(fn (Get $get): bool => in_array(RoleSlug::DewanPengawas->value, $get('roles') ?? [], true)),
                Select::make('unit_id')
                    ->label('Unit')
                    ->options(fn (): array => Unit::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->visible(fn (Get $get): bool => in_array(RoleSlug::PicUnit->value, $get('roles') ?? [], true))
                    ->required(fn (Get $get): bool => in_array(RoleSlug::PicUnit->value, $get('roles') ?? [], true)),
                self::reasonField(),
            ])
            ->action(function (array $data, User $record, Schema $schema): void {
                $roleSlugs = RoleSlug::tryFromCombination(implode('+', $data['roles'])) ?? [];
                $isChair = self::isChair($roleSlugs, $data['is_chair'] ?? false);
                $unitId = self::unitId($roleSlugs, $data['unit_id'] ?? null);

                self::submit($schema, app(AccountChanges::class)->roleChangeRefusal($record, $roleSlugs, $isChair, $unitId), $record, ApprovalType::PerubahanPeran, $data['reason'], [
                    'roles' => array_map(fn (RoleSlug $roleSlug): string => $roleSlug->value, $roleSlugs),
                    'is_chair' => $isChair,
                    'unit_id' => $unitId,
                ]);
            });
    }

    private static function twoFactorResetAction(): Action
    {
        return Action::make('ajukanResetDuaFaktor')
            ->label('Ajukan reset 2FA')
            ->icon('heroicon-o-key')
            ->modalHeading(fn (User $record): string => "Ajukan reset 2FA untuk {$record->name}")
            ->modalDescription('Setelah disetujui, kunci 2FA dan kode cadangan dihapus dan semua sesi akun ini dikeluarkan. Pengguna mengaktifkan 2FA lagi saat masuk.')
            ->modalSubmitActionLabel('Ajukan')
            ->schema([self::reasonField()])
            ->action(fn (array $data, User $record, Schema $schema) => self::submit($schema, null, $record, ApprovalType::ResetDuaFaktor, $data['reason']));
    }

    private static function deactivationAction(): Action
    {
        return Action::make('ajukanNonaktifkanAkun')
            ->label('Ajukan nonaktifkan akun')
            ->icon('heroicon-o-no-symbol')
            ->color('danger')
            ->visible(fn (User $record): bool => $record->is_active)
            ->modalHeading(fn (User $record): string => "Ajukan nonaktifkan akun {$record->name}")
            ->modalDescription('Setelah disetujui, akun ditandai tidak aktif, semua perannya dicabut, dan semua sesinya dikeluarkan. Untuk mengaktifkan lagi, ajukan perubahan peran.')
            ->modalSubmitActionLabel('Ajukan')
            ->schema([self::reasonField()])
            ->action(fn (array $data, User $record, Schema $schema) => self::submit($schema, app(AccountChanges::class)->deactivationRefusal($record), $record, ApprovalType::NonaktifkanAkun, $data['reason']));
    }

    /**
     * @param  list<RoleSlug>  $roleSlugs
     */
    private static function isChair(array $roleSlugs, mixed $isChair): bool
    {
        return (bool) $isChair && in_array(RoleSlug::DewanPengawas, $roleSlugs, true);
    }

    /**
     * @param  list<RoleSlug>  $roleSlugs
     */
    private static function unitId(array $roleSlugs, mixed $unitId): ?int
    {
        return in_array(RoleSlug::PicUnit, $roleSlugs, true) && filled($unitId) ? (int) $unitId : null;
    }

    private static function reasonField(): Textarea
    {
        return Textarea::make('reason')
            ->label('Alasan (wajib, tercatat di log dan dikirim ke Dewan Pengawas)')
            ->required()
            ->maxLength(self::MaxReasonLength)
            ->rows(3);
    }

    /**
     * Penolakan tampil di bawah kolom Alasan dan modal tetap terbuka.
     *
     * @param  array<string, mixed>|null  $payload
     */
    private static function submit(Schema $schema, ?string $refusal, User $record, ApprovalType $type, string $reason, ?array $payload = null): void
    {
        try {
            if ($refusal !== null) {
                throw ValidationException::withMessages(['reason' => $refusal]);
            }

            app(SubmitApprovalRequest::class)->handle(auth()->user(), $type, $record, $reason, $payload);
        } catch (ValidationException $exception) {
            throw self::onFormFields($schema, $exception);
        }

        Notification::make()
            ->title('Pengajuan dikirim ke Dewan Pengawas')
            ->body("{$type->label()} untuk {$record->name} berlaku setelah disetujui di halaman Persetujuan.")
            ->success()
            ->send();
    }

    /**
     * Kunci galat dipindah ke path kolom form aksi agar Filament menampilkannya di bawah kolom itu.
     */
    public static function onFormFields(Schema $schema, ValidationException $exception): ValidationException
    {
        return ValidationException::withMessages(collect($exception->errors())
            ->mapWithKeys(fn (array $messages, string $field): array => ["{$schema->getStatePath()}.{$field}" => $messages])
            ->all());
    }

    /**
     * @return array<string, string> slug => nama peran, urut seperti RoleSlug
     */
    private static function roleOptions(): array
    {
        return Role::query()->get()
            ->sortBy(fn (Role $role): int => array_search($role->slug, RoleSlug::cases(), true))
            ->mapWithKeys(fn (Role $role): array => [$role->slug->value => $role->name])
            ->all();
    }

    private static function rolesLabel(User $user): string
    {
        return $user->roles
            ->sortBy(fn (Role $role): int => array_search($role->slug, RoleSlug::cases(), true))
            ->map(fn (Role $role): string => $role->name.($role->pivot->is_chair ? ' (Ketua)' : ''))
            ->implode(', ');
    }

    private static function latestRequestLabel(User $user): ?string
    {
        $approvalRequest = $user->latestApprovalRequest;

        if ($approvalRequest === null) {
            return null;
        }

        $status = $approvalRequest->status === ApprovalStatus::Menunggu && ! $approvalRequest->expires_at->isFuture()
            ? ApprovalStatus::Kedaluwarsa
            : $approvalRequest->status;

        return "{$approvalRequest->type->label()}: {$status->label()}";
    }
}
