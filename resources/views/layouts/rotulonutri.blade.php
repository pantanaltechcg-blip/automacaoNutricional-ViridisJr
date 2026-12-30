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
<body data-page="@yield('page')" class="min-h-screen bg-rn-bg text-rn-ink font-sans antialiased">
<div class="min-h-screen flex flex-col lg:flex-row">
    <aside aria-label="Navegação principal" class="w-full lg:w-60 shrink-0 bg-rn-sidebar text-white flex flex-col px-4 py-6">
        <a href="{{ route('recipes.index') }}" class="px-3 mb-8 text-xl font-semibold tracking-tight inline-block">
            <span>Rótulo</span><span class="text-rn-brand-accent">Nutri</span>
        </a>

        <nav class="flex flex-col gap-1.5 text-sm font-medium">
            <a href="{{ route('recipes.index') }}"
               class="px-3.5 py-2.5 rounded-lg transition-colors {{ request()->routeIs('recipes.*', 'ingredients.*', 'calculations.*') ? 'bg-rn-sidebar-active text-white' : 'text-white/80 hover:bg-white/10' }}">
                Receitas
            </a>

            <a href="{{ route('labels.index') }}"
               class="px-3.5 py-2.5 rounded-lg transition-colors {{ request()->routeIs('labels.*') ? 'bg-rn-sidebar-active text-white' : 'text-white/80 hover:bg-white/10' }}">
                Rótulos
            </a>

            @if (auth()->user()?->isAdmin())
                <a href="{{ route('admin.dashboard') }}"
                   class="px-3.5 py-2.5 rounded-lg transition-colors {{ request()->routeIs('admin.*') ? 'bg-rn-sidebar-active text-white' : 'text-white/80 hover:bg-white/10' }}">
                    Administração
                </a>
            @endif
        </nav>

        <div class="mt-auto pt-6 border-t border-white/10 flex flex-col gap-3">
            <a href="{{ route('recipes.create') }}"
               class="block w-full text-center rounded-xl bg-white/15 hover:bg-white/25 text-white text-xs font-semibold px-3 py-2.5 transition-colors">
                + Nova receita
            </a>

            @auth
                @php
                    $currentUser = auth()->user();
                    $userInitials = collect(preg_split('/\s+/u', trim((string) $currentUser->name)) ?: [])
                        ->filter()
                        ->pipe(fn ($nameParts) => $nameParts->count() > 1 ? collect([$nameParts->first(), $nameParts->last()]) : $nameParts)
                        ->map(fn (string $namePart): string => mb_strtoupper(mb_substr($namePart, 0, 1)))
                        ->implode('');
                @endphp
                <div class="rounded-xl bg-white/5 ring-1 ring-white/10 p-3 flex flex-col gap-3">
                    <div class="flex items-center gap-3 min-w-0">
                        <span aria-hidden="true"
                              class="flex size-9 shrink-0 items-center justify-center rounded-full bg-rn-brand-accent/20 ring-1 ring-rn-brand-accent/40 text-xs font-semibold tracking-wide text-rn-brand-accent">
                            {{ $userInitials !== '' ? $userInitials : '?' }}
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-[13px] font-semibold leading-tight text-white truncate" title="{{ $currentUser->name }}">{{ $currentUser->name }}</p>
                            <p class="mt-0.5 text-[11px] leading-tight text-white/60 truncate" title="{{ $currentUser->email }}">{{ $currentUser->email }}</p>
                        </div>
                    </div>

                    <div class="flex items-center justify-between gap-2 border-t border-white/10 pt-2.5">
                        <span class="inline-flex items-center rounded-full bg-white/10 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wider text-white/80">
                            {{ $currentUser->isAdmin() ? 'Administrador' : 'Membro' }}
                        </span>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit"
                                    class="inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-xs font-medium text-white/70 hover:bg-white/10 hover:text-white transition-colors cursor-pointer">
                                <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" class="size-3.5">
                                    <path d="M12.5 6V4.5a1.5 1.5 0 0 0-1.5-1.5H5A1.5 1.5 0 0 0 3.5 4.5v11A1.5 1.5 0 0 0 5 17h6a1.5 1.5 0 0 0 1.5-1.5V14"/>
                                    <path d="M8.5 10h8m0 0-2.5-2.5M16.5 10 14 12.5"/>
                                </svg>
                                Sair
                            </button>
                        </form>
                    </div>
                </div>
            @endauth
        </div>
    </aside>

    <main class="flex-1 min-w-0 px-6 py-7 lg:px-10 lg:py-8">
        <div class="max-w-5xl mx-auto">
            <header class="flex flex-col gap-4 md:flex-row md:items-start md:justify-between mb-6">
                <div>
                    @hasSection('breadcrumb')
                        <p class="text-xs font-medium text-rn-muted mb-1">@yield('breadcrumb')</p>
                    @endif
                    <h1 class="text-2xl lg:text-[28px] font-semibold text-rn-ink tracking-tight">@yield('heading')</h1>
                    <p class="text-sm text-rn-muted mt-0.5">@yield('subheading', 'Base de dados: Tabela TACO')</p>
                </div>

                @hasSection('stepper')
                    <div class="shrink-0">
                        @yield('stepper')
                    </div>
                @endif
            </header>

            @yield('content')
        </div>
    </main>
</div>
</body>
</html>
