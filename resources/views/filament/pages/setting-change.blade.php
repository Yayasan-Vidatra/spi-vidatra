<x-filament-panels::page>
    <x-filament::section heading="Yang berlaku sekarang">
        <div class="whitespace-pre-line text-sm">{{ $this->currentLabel() }}</div>
        <p class="mt-3 text-sm text-gray-500">{{ $this->explanation() }}</p>
    </x-filament::section>

    @if ($pending = $this->pendingRequest())
        <x-filament::section heading="Menunggu persetujuan Dewan Pengawas">
            <div class="whitespace-pre-line text-sm">{{ $pending->details() }}</div>
            <p class="mt-2 text-sm text-gray-500">Diajukan {{ $pending->requester->name }}, batal {{ $pending->expires_at->timezone(config('app.business_timezone'))->format('d-m-Y H:i') }} WITA bila tidak diputuskan.</p>
        </x-filament::section>
    @endif
</x-filament-panels::page>
