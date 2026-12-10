<x-filament-widgets::widget>
    <x-filament::section heading="Log audit">
        @php(['lastVerification' => $verification, 'dailyCopy' => $dailyCopy] = $this->status())
        <dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-sm">
            <dt class="text-gray-500">Verifikasi rantai</dt>
            <dd>
                @if ($verification === null)
                    <span class="text-danger-600">Belum pernah diverifikasi</span>
                @elseif ($verification['is_valid'])
                    Utuh, {{ $verification['checked_rows'] }} baris · {{ $this->formatTime($verification['occurred_at']) }}
                @else
                    <span class="text-danger-600">Putus di baris {{ $verification['broken_at_id'] }} · {{ $this->formatTime($verification['occurred_at']) }}</span>
                @endif
            </dd>
            <dt class="text-gray-500">Salinan harian</dt>
            <dd>
                @if ($dailyCopy['last'] === null)
                    <span class="text-danger-600">Belum ada salinan</span>
                @elseif ($dailyCopy['last']['failed'])
                    <span class="text-danger-600">Bermasalah ({{ $dailyCopy['last']['date'] }}): {{ implode(' ', $dailyCopy['last']['problems']) }}</span>
                @else
                    Berhasil untuk {{ $dailyCopy['last']['date'] }} · {{ $this->formatTime($dailyCopy['last']['occurred_at']) }}
                @endif
            </dd>
        </dl>
        <p class="mt-2 text-sm">
            <x-filament::link :href="route('log-audit.index')">Buka Log Audit</x-filament::link>
        </p>
    </x-filament::section>
</x-filament-widgets::widget>
