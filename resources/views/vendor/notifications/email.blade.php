{{-- Templat surel notifikasi berbahasa Indonesia (US-30). Tema dan tata letak memakai bawaan Laravel; footer di vendor/mail. --}}
<x-mail::message>
# {{ $greeting ?? 'Halo,' }}

@foreach ($introLines as $line)
{{ $line }}

@endforeach

@isset($actionText)
<x-mail::button :url="$actionUrl" color="primary">
{{ $actionText }}
</x-mail::button>
@endisset

@foreach ($outroLines as $line)
{{ $line }}

@endforeach

{{ $salutation ?? 'Salam,' }}<br>
{{ config('app.name') }}

@isset($actionText)
<x-slot:subcopy>
Bila tombol "{{ $actionText }}" tidak bisa diklik, salin alamat berikut ke peramban. Anda mungkin diminta masuk lebih dulu.
<span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-slot:subcopy>
@endisset
</x-mail::message>
