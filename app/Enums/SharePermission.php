<?php

namespace App\Enums;

/**
 * Hak berbagi (F-06), berurutan dari yang paling sempit. Unggah dan kelola hanya untuk penerima di tim SPI; kelola
 * setara auditor yang ditunjuk di folder itu, tanpa membagikan ulang.
 */
enum SharePermission: string
{
    case Baca = 'baca';
    case Unggah = 'unggah';
    case Kelola = 'kelola';

    public function label(): string
    {
        return match ($this) {
            self::Baca => 'Baca',
            self::Unggah => 'Unggah',
            self::Kelola => 'Kelola',
        };
    }

    public function includes(self $permission): bool
    {
        return $this->rank() >= $permission->rank();
    }

    private function rank(): int
    {
        return array_search($this, self::cases(), true);
    }
}
