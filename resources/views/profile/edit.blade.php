@extends('layouts.app')
@section('title', 'Mi perfil')
@section('content')
<div class="grid lg:grid-cols-2 gap-6 max-w-5xl">
    <form method="POST" action="{{ route('profile.update') }}" class="panel p-6 space-y-4 text-sm h-fit"
          x-data="{ email: {{ Js::from(old('email', $user->email)) }}, original: {{ Js::from($user->email) }} }">
        @csrf @method('PUT')
        <div class="flex items-center gap-3 mb-2">
            <span class="w-12 h-12 rounded-full bg-brand text-white flex items-center justify-center text-lg font-semibold">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
            <div>
                <div class="font-semibold">Datos de acceso</div>
                <div class="text-xs text-muted">{{ $user->roleLabel() }}</div>
            </div>
        </div>
        <div>
            <label class="label">Nombre</label>
            <input name="name" value="{{ old('name', $user->name) }}" required class="w-full border rounded-lg px-3 py-2">
        </div>
        <div>
            <label class="label">Correo (con este ingresas)</label>
            <input name="email" type="email" x-model="email" required class="w-full border rounded-lg px-3 py-2">
        </div>
        <div x-show="email !== original" x-cloak>
            <label class="label">Contraseña actual</label>
            <input name="current_password" type="password" autocomplete="current-password" class="w-full border rounded-lg px-3 py-2">
            <p class="hint">Por seguridad, para cambiar el correo confirma tu contraseña.</p>
        </div>
        <button class="btn-primary">Guardar cambios</button>
    </form>

    <form method="POST" action="{{ route('profile.password') }}" class="panel p-6 space-y-4 text-sm h-fit">
        @csrf @method('PUT')
        <div class="font-semibold mb-2">Cambiar contraseña</div>
        <div><label class="block mb-1">Contraseña actual</label><input type="password" name="current_password" required autocomplete="current-password" class="w-full border rounded-lg px-3 py-2"></div>
        <div><label class="block mb-1">Nueva contraseña</label><input type="password" name="password" required minlength="8" autocomplete="new-password" class="w-full border rounded-lg px-3 py-2"></div>
        <div><label class="block mb-1">Repetir nueva contraseña</label><input type="password" name="password_confirmation" required autocomplete="new-password" class="w-full border rounded-lg px-3 py-2"></div>
        <button class="btn-dark">Actualizar contraseña</button>
    </form>
</div>
@endsection
