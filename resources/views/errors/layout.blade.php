@php($message = \App\Services\ErrorPages::Messages[$status])
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $message['title'] }} - Folder Kerja SPI</title>
    <style nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        body { margin: 0; min-height: 100vh; background: #f9fafb; color: #111827; font-family: ui-sans-serif, system-ui, sans-serif; }
        header { border-bottom: 1px solid #e5e7eb; background: #fff; }
        .wrap { max-width: 56rem; margin: 0 auto; padding: 1rem; }
        .brand { font-size: 1.125rem; font-weight: 600; color: inherit; text-decoration: none; }
        main .wrap { padding-top: 2rem; }
        .code { font-size: .875rem; color: #6b7280; }
        h1 { margin: .25rem 0 0; font-size: 1.5rem; }
        p { max-width: 40rem; color: #374151; line-height: 1.5; }
        .actions { display: flex; gap: .75rem; margin-top: 1.5rem; }
        .button { border-radius: .375rem; padding: .5rem 1rem; font-size: .875rem; font-weight: 500; text-decoration: none; }
        .primary { background: #111827; color: #fff; }
        .secondary { border: 1px solid #d1d5db; color: #111827; background: #fff; }
        footer { color: #6b7280; font-size: .875rem; }
    </style>
</head>
<body>
    <header><div class="wrap"><a href="/" class="brand">Folder Kerja SPI</a></div></header>
    <main>
        <div class="wrap">
            <p class="code">Galat {{ $status }}</p>
            <h1>{{ $message['title'] }}</h1>
            <p>{{ $message['description'] }}</p>
            <div class="actions">
                @if ($status === 419)
                    <a href="{{ url()->previous() }}" class="button primary">Muat ulang</a>
                    <a href="/login" class="button secondary">Masuk lagi</a>
                @elseif ($status !== 503)
                    <a href="/" class="button primary">Kembali ke beranda</a>
                @endif
            </div>
        </div>
    </main>
    <footer><div class="wrap">Yayasan Vidatra</div></footer>
</body>
</html>
