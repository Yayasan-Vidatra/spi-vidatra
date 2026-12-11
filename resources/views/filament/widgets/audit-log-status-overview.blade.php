<x-filament-widgets::widget>
    <x-filament::section heading="Log audit dan cadangan">
        @php(['lastVerification' => $verification, 'dailyCopy' => $dailyCopy, 'backup' => $backup] = $this->status())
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
            <dt class="text-gray-500">Cadangan harian</dt>
            <dd>
                @if ($backup['last'] === null)
                    <span class="text-danger-600">{{ $backup['configured'] ? 'Belum ada cadangan' : 'Belum dikonfigurasi' }}</span>
                @elseif ($backup['last']['failed'])
                    <span class="text-danger-600">Gagal · {{ $this->formatTime($backup['last']['occurred_at']) }}: {{ implode(' ', $backup['last']['problems']) }}</span>
                @else
                    Berhasil · {{ $this->formatTime($backup['last']['occurred_at']) }}
                @endif
            </dd>
            <dt class="text-gray-500">Uji pulihkan</dt>
            <dd>
                @if ($backup['restoreTest'] === null)
                    <span class="text-danger-600">Belum pernah diuji</span>
                @elseif ($backup['restoreTest']['failed'])
                    <span class="text-danger-600">Gagal · {{ $this->formatTime($backup['restoreTest']['occurred_at']) }}: {{ implode(' ', $backup['restoreTest']['problems']) }}</span>
                @else
                    Berhasil, {{ $backup['restoreTest']['sampled_files'] }} contoh berkas cocok · {{ $this->formatTime($backup['restoreTest']['occurred_at']) }}
                @endif
            </dd>
        </dl>
        <p class="mt-2 text-sm">
            <x-filament::link :href="route('log-audit.index')">Buka Log Audit</x-filament::link>
        </p>
    </x-filament::section>
</x-filament-widgets::widget>
