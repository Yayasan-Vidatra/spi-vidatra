<?php

namespace App\Services;

use App\Models\AuditLog;

/**
 * Memeriksa rantai hash log audit (US-24, Rancangan r2 6.7): setiap baris harus menyimpan hash baris sebelumnya, dan
 * hash-nya harus sama dengan hash yang dihitung ulang dari isinya. Baris yang diubah atau dihapus di tengah rantai
 * membuat rantai putus. Penghapusan baris paling akhir hanya terdeteksi dengan membandingkan hash ujung rantai yang
 * dikirim harian ke luar server (US-25).
 */
class AuditChainVerifier
{
    /**
     * @param  string|null  $connection  another connection, such as the restored copy checked by cadangan:uji-pulihkan
     * @return array{is_valid: bool, checked_rows: int, head_id: int|null, head_hash: string|null, broken_at_id: int|null, problem: string|null}
     */
    public function verify(?string $connection = null): array
    {
        $checkedRows = 0;
        $previous = null;

        foreach (AuditLog::on($connection)->lazyById(1000) as $row) {
            $problem = match (true) {
                $row->previous_hash !== $previous?->hash => $previous === null
                    ? 'Baris pertama seharusnya tanpa previous_hash.'
                    : "previous_hash tidak cocok dengan hash baris {$previous->id}; ada baris yang diubah, dihapus, atau disisipkan.",
                $row->calculateHash() !== $row->hash => 'Isi baris tidak cocok dengan hash-nya; baris ini diubah.',
                default => null,
            };

            if ($problem !== null) {
                return $this->result(false, $checkedRows, $previous, $row->id, $problem);
            }

            $checkedRows++;
            $previous = $row;
        }

        return $this->result(true, $checkedRows, $previous, null, null);
    }

    /**
     * @return array{is_valid: bool, checked_rows: int, head_id: int|null, head_hash: string|null, broken_at_id: int|null, problem: string|null}
     */
    private function result(bool $isValid, int $checkedRows, ?AuditLog $head, ?int $brokenAtId, ?string $problem): array
    {
        return [
            'is_valid' => $isValid,
            'checked_rows' => $checkedRows,
            'head_id' => $head?->id,
            'head_hash' => $head?->hash,
            'broken_at_id' => $brokenAtId,
            'problem' => $problem,
        ];
    }
}
