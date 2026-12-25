@php($message = \App\Services\ErrorPages::Messages[$status])
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $message['title'] }} - Folder Kerja SPI</title>
    <link rel="icon" type="image/png" href="/images/logo-vidatra.png">
    {{-- Tanpa @vite agar galat tetap tampil walau hasil build rusak; Plus Jakarta Sans dipakai bila manifest font terbaca. --}}
    {{ rescue(fn () => \Illuminate\Support\Facades\Vite::fonts(), '', false) }}
    {{-- Nilai dari token resources/css/app.css, ditulis ulang karena halaman ini tidak memuat CSS hasil build. --}}
    <style nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: flex; flex-direction: column; background: #e9effb; color: #14213d; font-family: 'Plus Jakarta Sans', 'Segoe UI', ui-sans-serif, system-ui, sans-serif; }
        a { text-decoration: none; }
        .wrap { width: 100%; max-width: 1200px; margin: 0 auto; padding-left: 32px; padding-right: 32px; }
        header, footer { background: #fff; border-bottom: 1px solid #dce4f3; }
        footer { border-bottom: 0; border-top: 1px solid #dce4f3; }
        header .wrap { min-height: 64px; display: flex; align-items: center; }
        .brand { display: flex; align-items: center; gap: 10px; font-weight: 600; font-size: 15px; color: #14213d; }
        .brand img { width: 36px; height: 36px; object-fit: contain; }
        main { flex: 1; display: flex; flex-direction: column; align-items: center; padding-top: 64px; padding-bottom: 64px; }
        .card { width: 100%; max-width: 440px; background: #fff; border: 1px solid #dce4f3; border-radius: 20px; padding: 32px; display: flex; flex-direction: column; gap: 20px; }
        .icon { width: 48px; height: 48px; border-radius: 12px; background: #dfe8fb; color: #003399; display: flex; align-items: center; justify-content: center; }
        .heading { display: flex; flex-direction: column; gap: 6px; }
        .code { font-size: 13px; color: #51607a; }
        h1 { margin: 0; font-size: 22px; font-weight: 700; }
        p { margin: 0; font-size: 14px; line-height: 1.5; color: #3d4b66; }
        .actions { display: flex; flex-wrap: wrap; gap: 8px; }
        .button { flex: 1; height: 44px; padding: 0 20px; border-radius: 999px; display: flex; align-items: center; justify-content: center; font-size: 14px; font-weight: 600; }
        .primary { background: #003399; color: #fff; }
        .primary:hover { background: #00266f; }
        .secondary { border: 1px solid #b3c0da; color: #14213d; background: #fff; }
        footer .wrap { padding-top: 20px; padding-bottom: 20px; display: flex; flex-wrap: wrap; justify-content: space-between; gap: 8px; font-size: 13px; color: #51607a; }
        @media (max-width: 1023px) { .wrap { padding-left: 24px; padding-right: 24px; } }
        @media (max-width: 767px) { .wrap { padding-left: 16px; padding-right: 16px; } .card { padding: 24px 20px; } }
    </style>
</head>
<body>
    <header><div class="wrap"><a href="/" class="brand"><img src="/images/logo-vidatra.png" alt="Logo Yayasan Vidatra" width="36" height="36">Folder Kerja SPI</a></div></header>
    <main class="wrap">
        <section class="card">
            <span class="icon"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 2 20h20z"/><path d="M12 10v4M12 17h.01"/></svg></span>
            <div class="heading">
                <span class="code">Galat {{ $status }}</span>
                <h1>{{ $message['title'] }}</h1>
                <p>{{ $message['description'] }}</p>
            </div>
            @if ($status === 419)
                <div class="actions">
                    <a href="{{ url()->previous() }}" class="button primary">Muat ulang</a>
                    <a href="/login" class="button secondary">Masuk lagi</a>
                </div>
            @elseif ($status !== 503)
                <div class="actions"><a href="/" class="button primary">Kembali ke beranda</a></div>
            @endif
        </section>
    </main>
    <footer><div class="wrap"><span>© {{ now()->year }} Yayasan Vidatra</span><span>Sistem internal. Akses terbatas dan setiap aktivitas tercatat.</span></div></footer>
</body>
</html>
