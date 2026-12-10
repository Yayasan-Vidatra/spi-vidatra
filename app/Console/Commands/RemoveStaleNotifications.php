<?php

namespace App\Console\Commands;

use App\Enums\AuditAction;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\StaleNotifications;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;

/**
 * Pembersihan sekali jalan untuk notifikasi yang tersimpan sebelum Langkah 6a, ketika perubahan peran belum menghapus
 * notifikasi peran lama. Hanya menampilkan surel, jenis, dan jumlah, tidak pernah isi notifikasinya. Tanpa --dry-run,
 * notifikasi dihapus per akun dan satu baris log audit mencatat jumlahnya.
 */
#[Signature('notifikasi:bersihkan-peran-lama {--dry-run : Tampilkan yang akan dihapus tanpa menghapus}')]
#[Description('Menghapus notifikasi yang tidak lagi berhak diterima peran pengguna saat ini')]
class RemoveStaleNotifications extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(StaleNotifications $staleNotifications, AuditLogger $auditLogger): int
    {
        $isDryRun = (bool) $this->option('dry-run');
        $rows = [];
        $removedPerUser = [];

        // Penghapusan dan baris log auditnya dalam satu transaksi: tidak ada notifikasi hilang tanpa jejak.
        DB::transaction(function () use ($staleNotifications, $auditLogger, $isDryRun, &$rows, &$removedPerUser): void {
            $this->collect($staleNotifications, $isDryRun, $rows, $removedPerUser);

            if (! $isDryRun && $removedPerUser !== []) {
                $auditLogger->record(AuditAction::StaleNotificationsRemoved, null, [
                    'source' => 'notifikasi:bersihkan-peran-lama',
                    'removed_notifications' => array_sum($removedPerUser),
                    'per_user' => $removedPerUser,
                ]);
            }
        });

        if ($removedPerUser === []) {
            $this->components->info('Tidak ada notifikasi peran lama.');

            return self::SUCCESS;
        }

        $this->table(['Surel', 'Jenis', 'Jumlah'], $rows);
        $total = array_sum($removedPerUser);
        $this->components->info($isDryRun
            ? "{$total} notifikasi dari ".count($removedPerUser).' akun akan dihapus. Jalankan tanpa --dry-run untuk menghapus.'
            : "{$total} notifikasi dari ".count($removedPerUser).' akun dihapus.');

        return self::SUCCESS;
    }

    /**
     * @param  list<array{string, string, int}>  $rows
     * @param  array<int, int>  $removedPerUser
     */
    private function collect(StaleNotifications $staleNotifications, bool $isDryRun, array &$rows, array &$removedPerUser): void
    {
        User::query()->whereHas('notifications')->with('roles')->orderBy('id')->each(function (User $user) use ($staleNotifications, $isDryRun, &$rows, &$removedPerUser): void {
            $stale = $staleNotifications->of($user);

            if ($stale->isEmpty()) {
                return;
            }

            foreach ($stale->countBy(fn (DatabaseNotification $notification): string => class_basename($notification->type)) as $type => $count) {
                $rows[] = [$user->email, $type, $count];
            }

            $removedPerUser[$user->id] = $isDryRun ? $stale->count() : DatabaseNotification::query()->whereKey($stale->modelKeys())->delete();
        });
    }
}
