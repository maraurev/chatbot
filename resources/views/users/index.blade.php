@extends('layouts.app')
@section('title', 'Usuarios')
@section('actions')
    <a href="{{ route('users.create') }}" class="btn-primary btn-sm">+ Nuevo usuario</a>
@endsection
@section('content')
<p class="text-sm text-muted mb-4">Los <strong>administradores</strong> acceden a todo, incluido este módulo. A los <strong>usuarios</strong> les eliges a qué módulos pueden entrar. Todos pueden ver el Inicio y editar su propio perfil.</p>
<div class="panel overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="table-head">
            <tr><th>Usuario</th><th>Rol</th><th>Líneas</th><th>Módulos</th><th>Estado</th><th>Último ingreso</th><th></th></tr>
        </thead>
        <tbody class="divide-y">
        @foreach ($users as $u)
            <tr class="hover:bg-raised {{ $u->active ? '' : 'opacity-60' }}">
                <td class="px-4 py-3">
                    <div class="font-medium">{{ $u->name }} @if ($u->is(auth()->user()))<span class="text-xs text-muted">(tú)</span>@endif</div>
                    <div class="text-xs text-muted">{{ $u->email }}</div>
                </td>
                <td class="px-4 py-3">
                    <span class="text-xs rounded-full px-2 py-0.5 {{ $u->isAdmin() ? 'bg-violet-100 text-violet-800 dark:bg-violet-400/15 dark:text-violet-300' : 'bg-raised text-ink' }}">{{ $u->roleLabel() }}</span>
                </td>
                <td class="px-4 py-3 text-xs text-muted">{{ $u->lines->pluck('name')->implode(', ') ?: '—' }}</td>
                <td class="px-4 py-3 text-xs text-muted">
                    @if ($u->isAdmin())
                        Todos
                    @else
                        {{ collect($u->permissions)->map(fn ($m) => \App\Models\User::MODULES[$m] ?? $m)->implode(', ') ?: 'Solo Inicio' }}
                    @endif
                </td>
                <td class="px-4 py-3">{!! $u->active ? '<span class="text-brand">Activo</span>' : '<span class="text-muted">Desactivado</span>' !!}</td>
                <td class="px-4 py-3 text-xs text-muted">{{ $u->last_login_at?->diffForHumans() ?? 'Nunca' }}</td>
                <td class="px-4 py-3 text-right whitespace-nowrap">
                    <a href="{{ route('users.edit', $u) }}" class="link">Editar</a>
                    @unless ($u->is(auth()->user()))
                        <form method="POST" action="{{ route('users.destroy', $u) }}" class="inline" onsubmit="return confirm('¿Eliminar a {{ addslashes($u->name) }}?')">
                            @csrf @method('DELETE')<button class="btn-danger-link ml-3">Eliminar</button>
                        </form>
                    @endunless
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endsection
