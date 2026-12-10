<x-filament-widgets::widget>
    <x-filament::section heading="Pengajuan Anda yang menunggu keputusan">
        @php($requests = $this->requests())
        @if ($requests === [])
            <p class="text-sm text-gray-500">Tidak ada pengajuan yang menunggu.</p>
        @else
            <ul class="divide-y divide-gray-200 text-sm dark:divide-white/10">
                @foreach ($requests as $request)
                    <li class="py-2">
                        <p class="font-medium">{{ $request['summary'] }}</p>
                        <p class="text-xs text-gray-500">Diajukan {{ $request['created_at'] }} WITA · batal otomatis {{ $request['expires_at'] }} WITA bila tidak diputuskan</p>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
