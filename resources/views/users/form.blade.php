@extends('layouts.app')
@section('title', $user->exists ? 'Editar usuario' : 'Nuevo usuario')
@section('actions')
    <a href="{{ route('users.index') }}" class="text-sm text-muted hover:underline">← Volver</a>
@endsection
@section('content')
@php $perms = old('permissions', $user->permissions ?? []); @endphp
<form method="POST" action="{{ $user->exists ? route('users.update', $user) : route('users.store') }}"
      class="panel p-6 max-w-3xl space-y-5 text-sm"
      x-data="{ role: '{{ old('role', $user->role) }}' }">
    @csrf
    @if ($user->exists) @method('PUT') @endif

    <div class="grid md:grid-cols-2 gap-4">
        <div>
            <label class="label">Nombre *</label>
            <input name="name" value="{{ old('name', $user->name) }}" required class="w-full border rounded-lg px-3 py-2">
        </div>
        <div>
            <label class="label">Correo (para ingresar) *</label>
            <input name="email" type="email" value="{{ old('email', $user->email) }}" required class="w-full border rounded-lg px-3 py-2">
        </div>
        <div>
            <label class="label">Contraseña {{ $user->exists ? '' : '*' }}</label>
            <input name="password" type="password" autocomplete="new-password" {{ $user->exists ? '' : 'required' }} minlength="8"
                   class="w-full border rounded-lg px-3 py-2" placeholder="{{ $user->exists ? 'Déjalo vacío para no cambiarla' : 'Mínimo 8 caracteres' }}">
        </div>
        <div>
            <label class="label">Repetir contraseña</label>
            <input name="password_confirmation" type="password" autocomplete="new-password" class="w-full border rounded-lg px-3 py-2">
        </div>
    </div>

    <div>
        <label class="block font-medium mb-2">Rol</label>
        <div class="grid md:grid-cols-2 gap-3">
            <label class="border rounded-lg p-3 cursor-pointer flex gap-3" :class="role === 'usuario' ? 'border-brand bg-brand-soft' : ''">
                <input type="radio" name="role" value="usuario" x-model="role">
                <span><span class="font-medium block">Usuario</span><span class="text-xs text-muted">Solo entra a los módulos que marques abajo.</span></span>
            </label>
            <label class="border rounded-lg p-3 cursor-pointer flex gap-3" :class="role === 'admin' ? 'border-brand bg-brand-soft' : ''">
                <input type="radio" name="role" value="admin" x-model="role">
                <span><span class="font-medium block">Administrador</span><span class="text-xs text-muted">Acceso total, incluida la gestión de usuarios.</span></span>
            </label>
        </div>
    </div>

    <div x-show="role === 'usuario'" x-cloak>
        <div class="flex items-center justify-between mb-2">
            <label class="font-medium">Módulos permitidos</label>
            <span class="text-xs space-x-2">
                <button type="button" class="link" @click="$root.querySelectorAll('.perm').forEach(c => c.checked = true)">Marcar todos</button>
                <button type="button" class="text-muted hover:underline" @click="$root.querySelectorAll('.perm').forEach(c => c.checked = false)">Ninguno</button>
            </span>
        </div>
        <div class="grid md:grid-cols-2 gap-2">
            @foreach (\App\Models\User::MODULES as $key => $label)
                <label class="flex items-center gap-2 border rounded-lg px-3 py-2 hover:bg-raised cursor-pointer">
                    <input type="checkbox" class="perm" name="permissions[]" value="{{ $key }}" @checked(in_array($key, $perms, true))>
                    {{ $label }}
                </label>
            @endforeach
        </div>
        <p class="text-xs text-muted mt-2">Ejemplo de vendedor: Leads y Conversaciones. "Configuración" da acceso a las API keys: dalo solo a personas de confianza.</p>
    </div>

    @php $selLines = old('lines', $userLines); @endphp
    <div>
        <label class="font-medium block mb-1">Líneas de WhatsApp que atiende</label>
        <p class="text-xs text-muted mb-2">Verá la bolsa de leads de estas líneas y podrá tomarlos. Los administradores ven todas las líneas igual.</p>
        @if ($lines->isEmpty())
            <p class="text-xs text-muted">Aún no hay líneas. Créalas en <a href="{{ route('lines.index') }}" class="text-brand underline">Líneas WhatsApp</a>.</p>
        @else
            <div class="grid md:grid-cols-2 gap-2">
                @foreach ($lines as $line)
                    <label class="flex items-center gap-2 border rounded-lg px-3 py-2 hover:bg-raised cursor-pointer">
                        <input type="checkbox" name="lines[]" value="{{ $line->id }}" @checked(in_array($line->id, array_map('intval', $selLines), true))>
                        {{ $line->name }} @if ($line->display_phone)<span class="text-xs text-muted">{{ $line->display_phone }}</span>@endif
                    </label>
                @endforeach
            </div>
        @endif
    </div>

    <label class="flex items-center gap-2"><input type="checkbox" name="active" value="1" @checked(old('active', $user->active ?? true))> Usuario activo (si lo desactivas no podrá ingresar)</label>

    <div class="flex gap-2">
        <button class="btn-primary">Guardar</button>
        <a href="{{ route('users.index') }}" class="btn-quiet">Cancelar</a>
    </div>
</form>
@endsection
