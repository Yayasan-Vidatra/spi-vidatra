<x-filament-panels::page>
    <x-filament::section heading="Penerima sekarang">
        @forelse ($this->recipients() as $email)
            <p class="text-sm">{{ $email }}</p>
        @empty
            <p class="text-sm text-gray-500">Belum ada penerima. Isi LOG_HASH_RECIPIENTS di .env untuk isi awal, atau ajukan perubahan.</p>
        @endforelse
        <p class="mt-3 text-sm text-gray-500">Setiap hari pukul 00.15 WITA, hash ujung rantai log audit dikirim ke alamat ini. Alamat harus di luar domain yayasan agar tidak bisa diubah admin Google Workspace.</p>
    </x-filament::section>

    @if ($pending = $this->pendingRequest())
        <x-filament::section heading="Menunggu persetujuan Dewan Pengawas">
            <p class="text-sm">{{ implode(', ', $pending->payload['emails']) }}</p>
            <p class="mt-1 text-sm text-gray-500">Diajukan {{ $pending->requester->name }}, batal {{ $pending->expires_at->timezone(config('app.business_timezone'))->format('d-m-Y H:i') }} WITA bila tidak diputuskan.</p>
        </x-filament::section>
    @endif
</x-filament-panels::page>
