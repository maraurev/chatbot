@extends('layouts.app')
@section('title', $line->exists ? 'Editar línea' : 'Nueva línea')
@section('actions')
    <a href="{{ route('lines.index') }}" class="text-sm text-muted hover:underline">← Volver</a>
@endsection
@section('content')
@php $in = 'w-full border rounded-lg px-3 py-2'; $selUsers = old('users', $lineUsers); @endphp
<form method="POST" action="{{ $line->exists ? route('lines.update', $line) : route('lines.store') }}" class="panel p-6 max-w-3xl space-y-5 text-sm">
    @csrf
    @if ($line->exists) @method('PUT') @endif

    <div class="grid md:grid-cols-2 gap-4">
        <div>
            <label class="label">Nombre de la línea *</label>
            <input name="name" value="{{ old('name', $line->name) }}" required class="{{ $in }}" placeholder="Ej. Ventas 1, Soporte, Reclamos">
        </div>
        <div>
            <label class="label">Número (para mostrar)</label>
            <input name="display_phone" value="{{ old('display_phone', $line->display_phone) }}" class="{{ $in }}" placeholder="+51 984 000 000">
        </div>
    </div>

    <div>
        <label class="label">Perfil de bot *</label>
        <select name="bot_profile_id" required class="{{ $in }}">
            <option value="">Elige un perfil</option>
            @foreach ($profiles as $p)
                <option value="{{ $p->id }}" @selected((int) old('bot_profile_id', $line->bot_profile_id) === $p->id)>{{ $p->name }}</option>
            @endforeach
        </select>
        <p class="hint">Define cómo responde el bot en este número y qué datos del lead pide. <a href="{{ route('profiles.index') }}" class="text-brand underline">Gestionar perfiles</a></p>
    </div>

    <div class="rounded-lg border p-4 space-y-3 bg-raised">
        <div class="font-medium">Conexión con Meta (WhatsApp Cloud API)</div>
        <div>
            <label class="block mb-1">Phone Number ID</label>
            <input name="phone_number_id" value="{{ old('phone_number_id', $line->phone_number_id) }}" class="{{ $in }} font-mono bg-surface">
            <p class="hint">En Meta for Developers → WhatsApp → Configuración de la API. Es lo que identifica a qué línea escribió cada cliente.</p>
        </div>
        <div>
            <label class="block mb-1">Access Token</label>
            <input name="access_token" type="password" autocomplete="new-password" class="{{ $in }} font-mono bg-surface"
                   placeholder="{{ $line->access_token ? '•••••••• (guardado — déjalo vacío para conservarlo)' : 'EAAG...' }}">
            @if ($line->access_token)<label class="flex items-center gap-2 mt-1 text-xs"><input type="checkbox" name="clear_token" value="1"> Borrar token</label>@endif
            <p class="hint">Se guarda cifrado. Usa un token permanente (usuario del sistema) para producción.</p>
        </div>
    </div>

    <div>
        <label class="label">Asesores de esta línea</label>
        <p class="text-xs text-muted mb-2">Verán la bolsa de esta línea y podrán tomar sus leads. Los administradores ven todo igual.</p>
        <div class="grid md:grid-cols-2 gap-2">
            @foreach ($users as $u)
                <label class="flex items-center gap-2 border rounded-lg px-3 py-2 hover:bg-raised cursor-pointer">
                    <input type="checkbox" name="users[]" value="{{ $u->id }}" @checked(in_array($u->id, array_map('intval', $selUsers), true))>
                    {{ $u->name }} <span class="text-xs text-muted">{{ $u->roleLabel() }}</span>
                </label>
            @endforeach
        </div>
    </div>

    <div class="flex flex-wrap gap-6">
        <label class="flex items-center gap-2"><input type="checkbox" name="bot_active" value="1" @checked(old('bot_active', $line->bot_active))> Bot encendido en esta línea</label>
        <label class="flex items-center gap-2"><input type="checkbox" name="active" value="1" @checked(old('active', $line->active))> Línea activa (si la desactivas se ignoran sus mensajes)</label>
    </div>

    <div class="flex gap-2">
        <button class="btn-primary">Guardar</button>
        <a href="{{ route('lines.index') }}" class="btn-quiet">Cancelar</a>
    </div>
</form>
@endsection
