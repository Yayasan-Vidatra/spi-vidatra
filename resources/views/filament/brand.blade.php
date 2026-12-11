{{-- Brand panel seperti BilahAtas aplikasi: logo 36px dan nama aplikasi. Atribut width/height menahan ukuran logo walau CSS belum termuat. --}}
<span class="flex items-center gap-2.5">
    <img src="{{ asset('images/logo-vidatra.png') }}" alt="Logo Yayasan Vidatra" width="36" height="36" class="size-9 shrink-0 object-contain" />
    <span class="text-[15px] leading-5 font-semibold tracking-normal text-gray-900">{{ filament()->getBrandName() }}</span>
</span>
