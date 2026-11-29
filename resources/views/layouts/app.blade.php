<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Panel') · {{ \App\Models\Setting::get('company_name', 'Chatbot') }}</title>
    <script>
        // Tema antes de pintar, para que no parpadee
        (function () {
            var t = 'system';
            try { t = localStorage.getItem('theme') || 'system'; } catch (e) {}
            if (t === 'dark' || (t === 'system' && matchMedia('(prefers-color-scheme: dark)').matches)) document.documentElement.classList.add('dark');
        })();
    </script>
    <link rel="preload" href="{{ asset('fonts/schibsted-grotesk.woff') }}" as="font" type="font/woff" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/panel.css') }}?v={{ @filemtime(public_path('css/panel.css')) }}">
    <script defer src="{{ asset('js/live.js') }}?v={{ @filemtime(public_path('js/live.js')) }}"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.9/dist/cdn.min.js"></script>
</head>
<body x-data="{ menu: false }" @live-load.document="menu = false" @keydown.escape.window="menu = false">
@php
    $user = auth()->user();
    $nav = collect([
        ['dashboard', 'Inicio', 'home', null],
        ['leads.index', 'Leads', 'leads', 'leads'],
        ['conversations.index', 'Conversaciones', 'chats', 'conversations'],
        ['simulator.index', 'Simulador', 'flask', 'simulator'],
        ['catalog.index', 'Catálogo', 'box', 'catalog'],
        ['knowledge.index', 'Información', 'book', 'knowledge'],
        ['profiles.index', 'Perfiles de bot', 'bot', 'profiles'],
        ['lines.index', 'Líneas WhatsApp', 'phone', 'lines'],
        ['settings.index', 'Configuración', 'gear', 'settings'],
        ['users.index', 'Usuarios', 'users', 'users'],
    ])->filter(fn ($i) => $i[3] === null || $user->canAccess($i[3]));

    // Lo que espera en la bolsa + lo que requiere atención
    $waiting = $user->canAccess('leads')
        ? \App\Models\Lead::visibleTo($user)->where(fn ($q) => $q->where('status', 'requiere_atencion')
            ->orWhere(fn ($p) => $p->whereNull('assigned_user_id')->whereIn('status', ['nuevo', 'en_proceso'])))->count()
        : 0;
    $isActive = fn ($route) => request()->routeIs(str_replace('.index', '', $route) . '*');
    $company = \App\Models\Setting::get('company_name', 'Mi empresa');
@endphp

{{-- Fondo del menú en móvil --}}
<div x-show="menu" x-cloak x-transition.opacity @click="menu = false" class="fixed inset-0 z-30 bg-ink/40 lg:hidden"></div>

{{-- Menú lateral --}}
<aside class="fixed inset-y-0 left-0 z-40 w-72 lg:w-64 flex flex-col bg-surface border-r border-line transition-transform duration-200 -translate-x-full lg:translate-x-0"
       :class="menu && '!translate-x-0'" aria-label="Menú principal">
    <div class="px-5 pt-5 pb-4 flex items-center gap-3">
        <div class="w-9 h-9 rounded-control bg-brand text-brand-ink grid place-items-center font-extrabold text-sm shrink-0">
            {{ mb_strtoupper(mb_substr($company, 0, 2)) }}
        </div>
        <div class="min-w-0 flex-1">
            <div class="font-bold leading-tight truncate">{{ $company }}</div>
            <div class="text-xs text-muted">Atención por WhatsApp</div>
        </div>
        <button type="button" class="lg:hidden text-muted hover:text-ink" @click="menu = false" aria-label="Cerrar menú"><x-icon name="x"/></button>
    </div>

    <nav id="nav" data-swap data-live="20000" class="flex-1 overflow-y-auto scroll-thin px-3 pb-3 space-y-0.5">
        @foreach ($nav as [$route, $label, $icon, $module])
            @php $on = $isActive($route); @endphp
            <a href="{{ route($route) }}" @if ($on) aria-current="page" @endif
               class="group flex items-center gap-3 px-3 py-2 rounded-control text-sm transition-colors {{ $on ? 'bg-brand-soft text-brand font-semibold' : 'text-muted hover:text-ink hover:bg-raised' }}">
                <x-icon :name="$icon" class="w-[18px] h-[18px] shrink-0"/>
                <span class="flex-1">{{ $label }}</span>
                @if ($route === 'leads.index' && $waiting)
                    <span class="chip-pool tabular-nums" title="Leads esperando en la bolsa o que requieren atención">{{ $waiting }}</span>
                @endif
            </a>
        @endforeach
    </nav>

    <div class="border-t border-line p-3 space-y-1">
        <a href="{{ route('profile.edit') }}" class="flex items-center gap-3 px-2 py-2 rounded-control hover:bg-raised">
            <span class="w-8 h-8 rounded-full bg-raised border border-line grid place-items-center text-sm font-bold shrink-0">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
            <span class="min-w-0 flex-1">
                <span class="block text-sm font-medium truncate">{{ $user->name }}</span>
                <span class="block text-xs text-muted truncate">{{ $user->roleLabel() }}</span>
            </span>
        </a>
        <div class="flex items-center gap-1 px-1" x-data="{ t: window.Live ? Live.currentTheme() : 'system' }">
            @foreach (['light' => ['sun', 'Claro'], 'dark' => ['moon', 'Oscuro'], 'system' => ['monitor', 'Automático']] as $mode => [$ico, $txt])
                <button type="button" @click="t = '{{ $mode }}'; Live.setTheme(t)" title="Tema: {{ $txt }}" aria-label="Tema {{ $txt }}"
                        class="flex-1 grid place-items-center py-1.5 rounded-control text-muted hover:text-ink" :class="t === '{{ $mode }}' && 'bg-raised text-ink'">
                    <x-icon :name="$ico" class="w-4 h-4"/>
                </button>
            @endforeach
            <form method="POST" action="{{ route('logout') }}" data-no-live class="flex-1">
                @csrf
                <button class="w-full grid place-items-center py-1.5 rounded-control text-muted hover:text-danger" title="Cerrar sesión" aria-label="Cerrar sesión"><x-icon name="logout" class="w-4 h-4"/></button>
            </form>
        </div>
    </div>
</aside>

<div class="lg:pl-64 min-h-dvh pb-20 lg:pb-0">
    <div id="page">
        <div id="flash" hidden data-ok="{{ session('ok') }}" data-error="{{ session('error') }}"></div>

        <header class="sticky top-0 z-20 bg-canvas/85 backdrop-blur border-b border-line">
            <div class="max-w-[1400px] mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center gap-3">
                <button type="button" class="lg:hidden -ml-1 p-1.5 rounded-control text-muted hover:text-ink hover:bg-raised" @click="menu = true" aria-label="Abrir menú"><x-icon name="menu"/></button>
                <h1 class="text-lg sm:text-xl font-bold truncate flex-1">@yield('title')</h1>
                <div class="flex items-center gap-2">@yield('actions')</div>
            </div>
        </header>

        <main class="max-w-[1400px] mx-auto px-4 sm:px-6 lg:px-8 py-5 sm:py-7">
            @if ($errors->any())
                <div class="alert-error mb-5" data-errors role="alert">
                    <div class="font-semibold mb-1">Revisa estos datos:</div>
                    <ul class="list-disc pl-5 space-y-0.5">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
                </div>
            @endif
            @yield('content')
        </main>
    </div>
</div>

{{-- Barra inferior en móvil --}}
<nav id="bottom-nav" data-swap class="lg:hidden fixed bottom-0 inset-x-0 z-20 bg-surface/95 backdrop-blur border-t border-line pb-[env(safe-area-inset-bottom)]" aria-label="Accesos rápidos">
    <div class="grid grid-cols-4">
        @foreach ($nav->whereIn(0, ['dashboard', 'leads.index', 'conversations.index'])->values() as [$route, $label, $icon])
            @php $on = $isActive($route); @endphp
            <a href="{{ route($route) }}" class="relative flex flex-col items-center gap-0.5 py-2 text-[11px] {{ $on ? 'text-brand font-semibold' : 'text-muted' }}">
                <x-icon :name="$icon" class="w-5 h-5"/>
                {{ $route === 'conversations.index' ? 'Chats' : $label }}
                @if ($route === 'leads.index' && $waiting)
                    <span class="absolute top-1 left-1/2 ml-2 chip-pool !px-1.5 !py-0 text-[10px]">{{ $waiting }}</span>
                @endif
            </a>
        @endforeach
        <button type="button" @click="menu = true" class="flex flex-col items-center gap-0.5 py-2 text-[11px] text-muted">
            <x-icon name="more" class="w-5 h-5"/> Más
        </button>
    </div>
</nav>
</body>
</html>
