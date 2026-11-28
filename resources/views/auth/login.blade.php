<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ingresar · {{ \App\Models\Setting::get('company_name', 'Chatbot') }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-900 flex items-center justify-center p-4">
    <form method="POST" action="{{ url('/login') }}" class="w-full max-w-sm bg-white rounded-2xl shadow-xl p-8 space-y-5">
        @csrf
        <div class="text-center">
            <div class="text-4xl mb-2">💬</div>
            <h1 class="text-xl font-semibold">{{ \App\Models\Setting::get('company_name', 'Panel del chatbot') }}</h1>
            <p class="text-sm text-slate-500">Panel de leads y configuración</p>
        </div>
        @error('email')<div class="text-sm text-red-700 bg-red-50 rounded-lg px-3 py-2">{{ $message }}</div>@enderror
        <div>
            <label class="block text-sm font-medium mb-1">Correo</label>
            <input type="email" name="email" value="{{ old('email') }}" required autofocus class="w-full rounded-lg border-slate-300 border px-3 py-2 focus:outline-none focus:ring-2 focus:ring-emerald-500">
        </div>
        <div>
            <label class="block text-sm font-medium mb-1">Contraseña</label>
            <input type="password" name="password" required class="w-full rounded-lg border-slate-300 border px-3 py-2 focus:outline-none focus:ring-2 focus:ring-emerald-500">
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="remember"> Recordarme</label>
        <button class="w-full bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg py-2 font-medium">Ingresar</button>
    </form>
</body>
</html>
