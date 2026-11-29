<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ingresar · {{ \App\Models\Setting::get('company_name', 'Chatbot') }}</title>
    <script>
        (function () {
            var t = 'system';
            try { t = localStorage.getItem('theme') || 'system'; } catch (e) {}
            if (t === 'dark' || (t === 'system' && matchMedia('(prefers-color-scheme: dark)').matches)) document.documentElement.classList.add('dark');
        })();
    </script>
    <link rel="stylesheet" href="{{ asset('css/panel.css') }}?v={{ @filemtime(public_path('css/panel.css')) }}">
</head>
<body>
@php $company = \App\Models\Setting::get('company_name', 'Mi empresa'); @endphp
<div class="min-h-dvh grid lg:grid-cols-[1.1fr_1fr]">

    {{-- Lo que hace el sistema, contado con una conversación real --}}
    <section class="hidden lg:flex flex-col justify-between bg-chat p-12 xl:p-16 border-r border-line" aria-hidden="true">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-control bg-brand text-brand-ink grid place-items-center font-extrabold">{{ mb_strtoupper(mb_substr($company, 0, 2)) }}</div>
            <div class="font-bold text-lg">{{ $company }}</div>
        </div>

        <div class="max-w-md w-full space-y-3 text-[15px]">
            <div class="demo-step flex" style="animation-delay:.15s">
                <div class="bg-chat-in rounded-2xl rounded-tl-sm px-4 py-3 shadow-sm flex items-center gap-3">
                    <span class="w-8 h-8 rounded-full bg-brand text-brand-ink grid place-items-center"><x-icon name="play" class="w-3.5 h-3.5"/></span>
                    <span class="wave text-brand flex items-center h-6" >
                        @foreach ([8, 14, 20, 11, 18, 24, 15, 9, 17, 22, 12, 7, 16, 21, 10, 14, 19, 8] as $h)<span style="height: {{ $h }}px"></span>@endforeach
                    </span>
                    <span class="text-xs text-muted tabular-nums">0:07</span>
                </div>
            </div>
            <div class="demo-step text-xs text-muted italic pl-2" style="animation-delay:.7s">
                “Necesito una excavadora para una obra en San Sebastián, desde el lunes”
            </div>
            <div class="demo-step flex justify-end" style="animation-delay:1.3s">
                <div class="bg-chat-out rounded-2xl rounded-tr-sm px-4 py-3 shadow-sm max-w-[85%]">
                    ¡Claro! La <strong>CAT 320</strong> está disponible desde el lunes a S/ 1,800 por día con operador. ¿Por cuántos días la necesitas?
                </div>
            </div>
            <div class="demo-step pt-3" style="animation-delay:2s">
                <div class="bg-surface border border-line rounded-panel p-4 is-pool">
                    <div class="flex items-center justify-between mb-2">
                        <span class="font-semibold">Juan Quispe</span>
                        <span class="chip-pool">En la bolsa</span>
                    </div>
                    <dl class="grid grid-cols-2 gap-x-4 gap-y-1 text-sm">
                        <dt class="text-muted">Equipo</dt><dd>Excavadora CAT 320</dd>
                        <dt class="text-muted">Obra</dt><dd>San Sebastián</dd>
                        <dt class="text-muted">Inicio</dt><dd>Lunes</dd>
                    </dl>
                </div>
            </div>
        </div>

        <p class="text-sm text-muted max-w-sm">El bot atiende, entiende notas de voz y deja cada cliente listo para que tu equipo cierre la venta.</p>
    </section>

    {{-- Formulario --}}
    <main class="flex items-center justify-center p-6 sm:p-10">
        <form method="POST" action="{{ url('/login') }}" class="w-full max-w-sm space-y-5">
            @csrf
            <div class="lg:hidden flex items-center gap-3 mb-2">
                <div class="w-10 h-10 rounded-control bg-brand text-brand-ink grid place-items-center font-extrabold">{{ mb_strtoupper(mb_substr($company, 0, 2)) }}</div>
                <div class="font-bold text-lg">{{ $company }}</div>
            </div>
            <div>
                <h1 class="text-3xl font-extrabold">Ingresa al panel</h1>
                <p class="text-muted mt-1">Leads, conversaciones y configuración del bot.</p>
            </div>

            @error('email')<div class="alert-error" role="alert">{{ $message }}</div>@enderror

            <div>
                <label class="label" for="email">Correo</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" class="w-full px-3.5 py-2.5">
            </div>
            <div>
                <label class="label" for="password">Contraseña</label>
                <input id="password" type="password" name="password" required autocomplete="current-password" class="w-full px-3.5 py-2.5">
            </div>
            <label class="flex items-center gap-2 text-sm text-muted"><input type="checkbox" name="remember"> Mantener la sesión iniciada</label>
            <button class="btn-primary w-full py-2.5 text-base">Ingresar</button>
        </form>
    </main>
</div>
</body>
</html>
