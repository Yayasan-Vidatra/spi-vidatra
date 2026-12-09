<x-filament-panels::page>
    <p class="text-sm text-gray-500">
        Nama dan surel diambil dari akun Google. Pergantian pejabat, termasuk Ketua Dewan Pengawas dan PIC unit, diajukan di
        <x-filament::link :href="$this->usersUrl()">Pengguna dan Peran</x-filament::link>
        dan berlaku setelah disetujui Dewan Pengawas.
    </p>

    <x-filament::section heading="Peran">
        <dl class="space-y-3 text-sm">
            @foreach ($this->roleHolders() as $holder)
                <div>
                    <dt class="font-medium">{{ $holder['role'] }}</dt>
                    <dd class="text-gray-600">{{ $holder['users'] === [] ? 'Belum ada' : implode('; ', $holder['users']) }}</dd>
                </div>
            @endforeach
        </dl>
    </x-filament::section>

    <x-filament::section heading="PIC per unit">
        <dl class="space-y-3 text-sm">
            @foreach ($this->unitPics() as $unit)
                <div>
                    <dt class="font-medium">{{ $unit['unit'] }}</dt>
                    <dd class="text-gray-600">{{ $unit['users'] === [] ? 'Belum ada PIC' : implode('; ', $unit['users']) }}</dd>
                </div>
            @endforeach
        </dl>
    </x-filament::section>
</x-filament-panels::page>
