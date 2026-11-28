<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Panel') · {{ \App\Models\Setting::get('company_name', 'Chatbot') }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>[x-cloak]{display:none!important}</style>
</head>
<body class="bg-slate-100 text-slate-800 antialiased">
@php
    $user = auth()->user();
    $nav = collect([
        ['dashboard', 'Inicio', '🏠', null],
        ['leads.index', 'Leads', '🎯', 'leads'],
        ['conversations.index', 'Conversaciones', '💬', 'conversations'],
        ['simulator.index', 'Simulador', '🧪', 'simulator'],
        ['catalog.index', 'Catálogo', '📦', 'catalog'],
        ['knowledge.index', 'Información', '📚', 'knowledge'],
        ['profiles.index', 'Perfiles de bot', '🤖', 'profiles'],
        ['lines.index', 'Líneas WhatsApp', '📱', 'lines'],
        ['settings.index', 'Configuración', '⚙️', 'settings'],
        ['users.index', 'Usuarios', '👥', 'users'],
    ])->filter(fn ($i) => $i[3] === null || $user->canAccess($i[3]));
    // Badge de Leads: lo que espera en la bolsa + lo que requiere atención
    $atencion = $user->canAccess('leads')
        ? \App\Models\Lead::visibleTo($user)->where(fn ($q) => $q->where('status', 'requiere_atencion')
            ->orWhere(fn ($p) => $p->whereNull('assigned_user_id')->whereIn('status', ['nuevo', 'en_proceso'])))->count()
        : 0;
@endphp
<div x-data="{ open: false }" class="min-h-screen md:flex">
    <aside :class="open ? 'block' : 'hidden'" class="md:block md:w-60 bg-slate-900 text-slate-200 md:min-h-screen shrink-0">
        <div class="px-5 py-5 border-b border-slate-800">
            <div class="text-xs uppercase tracking-wider text-slate-400">Chatbot WhatsApp</div>
            <div class="font-semibold text-white truncate">{{ \App\Models\Setting::get('company_name', 'Mi Empresa') }}</div>
        </div>
        <nav class="p-3 space-y-1">
                        @foreach ($nav as [$route, $label, $icon, $module])
                @php $active = request()->routeIs(str_replace('.index', '', $route) . '*'); @endphp
                <a href="{{ route($route) }}" class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm {{ $active ? 'bg-emerald-600 text-white' : 'hover:bg-slate-800' }}">
                    <span>{{ $icon }}</span><span class="flex-1">{{ $label }}</span>
                    @if ($route === 'leads.index' && $atencion)
                        <span class="text-xs bg-red-500 text-white rounded-full px-2">{{ $atencion }}</span>
                    @endif
                </a>
            @endforeach
        </nav>
                <div class="p-3 border-t border-slate-800">
            <a href="{{ route('profile.edit') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg hover:bg-slate-800 {{ request()->routeIs('profile.*') ? 'bg-slate-800' : '' }}">
                <span class="w-8 h-8 rounded-full bg-emerald-600 text-white flex items-center justify-center text-sm font-semibold shrink-0">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
                <span class="min-w-0">
                    <span class="block text-sm text-white truncate">{{ $user->name }}</span>
                    <span class="block text-xs text-slate-400 truncate">{{ $user->roleLabel() }} · Mi perfil</span>
                </span>
            </a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="w-full text-left px-3 py-2 rounded-lg text-sm hover:bg-slate-800">🚪 Cerrar sesión</button>
            </form>
        </div>
    </aside>

    <div class="flex-1 min-w-0">
        <header class="bg-white border-b px-4 md:px-8 py-4 flex items-center gap-3">
            <button @click="open = !open" class="md:hidden text-xl">☰</button>
            <h1 class="text-lg font-semibold flex-1">@yield('title')</h1>
            @yield('actions')
        </header>

        <main class="p-4 md:p-8">
            @if (session('ok'))
                <div class="mb-4 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 text-sm">{{ session('ok') }}</div>
            @endif
            @if (session('error'))
                <div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-800 px-4 py-3 text-sm">{{ session('error') }}</div>
            @endif
            @if ($errors->any())
                <div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-800 px-4 py-3 text-sm">
                    <ul class="list-disc pl-5">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
                </div>
            @endif
            @yield('content')
        </main>
    </div>
</div>
</body>
</html>
