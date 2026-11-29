@extends('layouts.app')
@section('title', 'Conversaciones')
@section('content')
@php $me = auth()->user(); @endphp
<div class="grid lg:grid-cols-[380px_1fr] gap-6">
    <section class="panel overflow-hidden">
        <form class="p-3 border-b border-line grid grid-cols-2 gap-2 text-sm">
            <input name="q" value="{{ request('q') }}" placeholder="Buscar nombre o teléfono" class="col-span-2 px-3 py-2" aria-label="Buscar">
            <select name="filtro" onchange="this.form.requestSubmit()" class="px-2 py-2" aria-label="Mostrar">
                <option value="">Todas</option>
                <option value="mios" @selected(request('filtro') === 'mios')>Mías</option>
                <option value="bolsa" @selected(request('filtro') === 'bolsa')>En la bolsa</option>
                <option value="humano" @selected(request('filtro') === 'humano')>Bot pausado</option>
            </select>
            @if ($lines->count() > 1)
                <select name="linea" onchange="this.form.requestSubmit()" class="px-2 py-2" aria-label="Línea">
                    <option value="">Todas las líneas</option>
                    @foreach ($lines as $line)<option value="{{ $line->id }}" @selected((int) request('linea') === $line->id)>{{ $line->name }}</option>@endforeach
                </select>
            @endif
            @if ($me->isAdmin())
                <select name="vendedor" onchange="this.form.requestSubmit()" class="px-2 py-2 {{ $lines->count() > 1 ? 'col-span-2' : '' }}" aria-label="Asesor">
                    <option value="">Todos los asesores</option>
                    @foreach ($sellers as $s)<option value="{{ $s->id }}" @selected((int) request('vendedor') === $s->id)>{{ $s->name }}</option>@endforeach
                </select>
            @endif
        </form>
        @include('conversations._list', ['items' => $conversations])
        @if ($conversations->hasPages())<div class="p-3 border-t border-line">{{ $conversations->links() }}</div>@endif
    </section>

    <section class="hidden lg:grid panel bg-chat place-items-center min-h-[60vh]">
        <div class="text-center max-w-xs">
            <x-icon name="chats" class="w-10 h-10 mx-auto text-muted"/>
            <p class="mt-3 font-semibold">Elige una conversación</p>
            <p class="text-sm text-muted mt-1">Las nuevas aparecen arriba solas; las de la bolsa llevan la marca ámbar.</p>
        </div>
    </section>
</div>
@endsection
