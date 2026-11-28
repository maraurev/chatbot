@extends('layouts.app')
@section('title', 'Usuarios')
@section('actions')
    <a href="{{ route('users.create') }}" class="text-sm bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg px-3 py-2">+ Nuevo usuario</a>
@endsection
@section('content')
<p class="text-sm text-slate-600 mb-4">Los <strong>administradores</strong> acceden a todo, incluido este módulo. A los <strong>usuarios</strong> les eliges a qué módulos pueden entrar. Todos pueden ver el Inicio y editar su propio perfil.</p>
<div class="bg-white rounded-xl shadow-sm overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
            <tr><th class="px-4 py-3">Usuario</th><th class="px-4 py-3">Rol</th><th class="px-4 py-3">Líneas</th><th class="px-4 py-3">Módulos</th><th class="px-4 py-3">Estado</th><th class="px-4 py-3">Último ingreso</th><th></th></tr>
        </thead>
        <tbody class="divide-y">
        @foreach ($users as $u)
            <tr class="hover:bg-slate-50 {{ $u->active ? '' : 'opacity-60' }}">
                <td class="px-4 py-3">
                    <div class="font-medium">{{ $u->name }} @if ($u->is(auth()->user()))<span class="text-xs text-slate-400">(tú)</span>@endif</div>
                    <div class="text-xs text-slate-500">{{ $u->email }}</div>
                </td>
                <td class="px-4 py-3">
                    <span class="text-xs rounded-full px-2 py-0.5 {{ $u->isAdmin() ? 'bg-purple-100 text-purple-800' : 'bg-slate-100 text-slate-700' }}">{{ $u->roleLabel() }}</span>
                </td>
                <td class="px-4 py-3 text-xs text-slate-600">{{ $u->lines->pluck('name')->implode(', ') ?: '—' }}</td>
                <td class="px-4 py-3 text-xs text-slate-600">
                    @if ($u->isAdmin())
                        Todos
                    @else
                        {{ collect($u->permissions)->map(fn ($m) => \App\Models\User::MODULES[$m] ?? $m)->implode(', ') ?: 'Solo Inicio' }}
                    @endif
                </td>
                <td class="px-4 py-3">{!! $u->active ? '<span class="text-emerald-700">Activo</span>' : '<span class="text-slate-500">Desactivado</span>' !!}</td>
                <td class="px-4 py-3 text-xs text-slate-500">{{ $u->last_login_at?->diffForHumans() ?? 'Nunca' }}</td>
                <td class="px-4 py-3 text-right whitespace-nowrap">
                    <a href="{{ route('users.edit', $u) }}" class="text-emerald-700 hover:underline">Editar</a>
                    @unless ($u->is(auth()->user()))
                        <form method="POST" action="{{ route('users.destroy', $u) }}" class="inline" onsubmit="return confirm('¿Eliminar a {{ addslashes($u->name) }}?')">
                            @csrf @method('DELETE')<button class="text-red-600 hover:underline ml-3">Eliminar</button>
                        </form>
                    @endunless
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endsection
