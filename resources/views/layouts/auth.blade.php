<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Rótulo Nutri</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
    <link rel="icon" href="{{ asset('favicon.png') }}" type="image/png" sizes="192x192">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    @fonts
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
</head>
<body class="min-h-screen bg-rn-bg text-rn-ink font-sans antialiased flex items-center justify-center p-6">
    <div class="w-full max-w-md flex flex-col gap-5">
        <div class="text-center">
            <span class="inline-block rounded-2xl bg-rn-sidebar px-4 py-2 text-xl font-semibold tracking-tight text-white shadow-xs">
                <span>Rótulo</span><span class="text-rn-brand-accent">Nutri</span>
            </span>
            <p class="text-xs text-rn-muted mt-2">Sistema interno de rotulagem nutricional · RDC 429/2020 e IN 75/2020</p>
        </div>

        <main class="bg-rn-surface border border-rn-border rounded-2xl p-6 sm:p-8 shadow-xs flex flex-col gap-5">
            @yield('content')
        </main>
    </div>
</body>
</html>
