<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    {{-- Dibaca klien Vite dev dan Inertia untuk tag <style> yang mereka sisipkan (CSP tanpa 'unsafe-inline'). --}}
    <meta property="csp-nonce" nonce="{{ Vite::cspNonce() }}">
    <link rel="icon" type="image/png" href="/images/logo-vidatra.png">
    @fonts
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.jsx'])
    @inertiaHead
</head>
<body class="antialiased">
    @inertia
</body>
</html>