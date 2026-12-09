<x-filament-widgets::widget>
    <x-filament::section heading="Notifikasi">
        @php($notifications = $this->notifications())
        @if ($notifications === [])
            <p class="text-sm text-gray-500">Belum ada notifikasi.</p>
        @else
            <ul class="divide-y divide-gray-200 text-sm dark:divide-white/10">
                @foreach ($notifications as $notification)
                    <li class="py-2 {{ $notification['is_read'] ? 'text-gray-500' : 'font-medium' }}">
                        @if ($notification['url'])
                            <x-filament::link :href="$notification['url']">{{ $notification['message'] }}</x-filament::link>
                        @else
                            {{ $notification['message'] }}
                        @endif
                        <p class="text-xs font-normal text-gray-500">{{ \Carbon\CarbonImmutable::parse($notification['created_at'])->setTimezone(config('app.business_timezone'))->format('d-m-Y H:i') }} WITA</p>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
