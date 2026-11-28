@extends('layouts.app')
@section('title', 'Lead #' . $lead->id)
@section('actions')
    <a href="{{ route('leads.index', ['perfil' => $lead->bot_profile_id ?? 'todos']) }}" class="text-sm text-slate-600 hover:underline">← Volver</a>
@endsection
@section('content')
@php $me = auth()->user(); @endphp

{{-- Asignación --}}
<div class="bg-white rounded-xl shadow-sm p-4 mb-6 text-sm flex flex-wrap items-center gap-4">
    <div><span class="text-slate-500">Línea:</span> <strong>{{ $lead->line?->label() ?? '—' }}</strong></div>
    <div><span class="text-slate-500">Perfil:</span> {{ $lead->profile?->name ?? '—' }}</div>
    <div>
        <span class="text-slate-500">Asesor:</span>
        @if ($lead->assignee)
            <strong>{{ $lead->assignee->name }}</strong>
            @if ($lead->taken_at)<span class="text-xs text-slate-400">desde {{ $lead->taken_at->format('d/m H:i') }}</span>@endif
        @else
            <span class="text-blue-700 font-medium">📥 En la bolsa (sin asesor)</span>
        @endif
    </div>
    <div class="ml-auto flex items-center gap-2">
        @if ($lead->isInPool())
            <form method="POST" action="{{ route('leads.take', $lead) }}">
                @csrf
                <button class="bg-blue-600 hover:bg-blue-700 text-white rounded-lg px-4 py-2">📥 Tomar este lead</button>
            </form>
        @endif
        @if ($me->isAdmin())
            <form method="POST" action="{{ route('leads.assign', $lead) }}" class="flex gap-2">
                @csrf
                <select name="user_id" class="border rounded-lg px-2 py-2">
                    <option value="">📥 Devolver a la bolsa</option>
                    @foreach ($sellers as $s)
                        <option value="{{ $s->id }}" @selected((int) $lead->assigned_user_id === $s->id)>{{ $s->name }}</option>
                    @endforeach
                </select>
                <button class="border rounded-lg px-3 py-2 hover:bg-slate-50">Asignar</button>
            </form>
        @endif
    </div>
</div>

<div class="grid lg:grid-cols-5 gap-6">
    <form method="POST" action="{{ route('leads.update', $lead) }}" class="lg:col-span-2 bg-white rounded-xl shadow-sm p-5 space-y-4 text-sm h-fit">
        @csrf @method('PUT')
        @unless ($canManage)
            <div class="rounded-lg bg-blue-50 text-blue-800 px-3 py-2 text-xs">Toma este lead para poder editarlo.</div>
        @endunless
        <fieldset @disabled(! $canManage) class="space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <div class="text-xs text-slate-500">Teléfono</div>
                    <div class="font-medium">{{ $lead->contact?->phone }}</div>
                </div>
                @if ($lead->contact?->channel === 'whatsapp')
                    <a target="_blank" href="https://wa.me/{{ preg_replace('/\D/', '', $lead->contact->phone) }}" class="text-xs bg-emerald-600 text-white rounded-lg px-3 py-1.5">Abrir en WhatsApp</a>
                @endif
            </div>
            <div>
                <label class="block text-xs text-slate-500 mb-1">Estado</label>
                <select name="status" class="w-full border rounded-lg px-3 py-2">
                    @foreach (\App\Models\Lead::STATUSES as $k => $label)
                        <option value="{{ $k }}" @selected($lead->status === $k)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs text-slate-500 mb-1">Nombre</label>
                <input name="name" value="{{ old('name', $lead->name) }}" class="w-full border rounded-lg px-3 py-2">
            </div>
            <div>
                <label class="block text-xs text-slate-500 mb-1">Interés / motivo</label>
                <input name="interest" value="{{ old('interest', $lead->interest) }}" class="w-full border rounded-lg px-3 py-2">
            </div>
            @foreach ($fields as $f)
                <div>
                    <label class="block text-xs text-slate-500 mb-1">{{ $f->label }} @unless($f->active)<span class="text-slate-400">(campo inactivo)</span>@endunless</label>
                    <input name="data[{{ $f->key }}]" value="{{ $lead->data[$f->key] ?? '' }}"
                           type="{{ $f->type === 'date' ? 'date' : ($f->type === 'number' ? 'number' : 'text') }}" class="w-full border rounded-lg px-3 py-2">
                </div>
            @endforeach
            @foreach (collect($lead->data)->except($fields->pluck('key')) as $k => $v)
                <div>
                    <label class="block text-xs text-slate-500 mb-1">{{ $k }}</label>
                    <input name="data[{{ $k }}]" value="{{ $v }}" class="w-full border rounded-lg px-3 py-2">
                </div>
            @endforeach
            <div>
                <label class="block text-xs text-slate-500 mb-1">Resumen (generado por la IA)</label>
                <textarea name="summary" rows="3" class="w-full border rounded-lg px-3 py-2">{{ $lead->summary }}</textarea>
            </div>
            <div>
                <label class="block text-xs text-slate-500 mb-1">Notas internas</label>
                <textarea name="notes" rows="4" class="w-full border rounded-lg px-3 py-2">{{ $lead->notes }}</textarea>
            </div>
            <button class="w-full bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white rounded-lg px-4 py-2">Guardar</button>
        </fieldset>
        <div class="text-xs text-slate-400">Creado {{ $lead->created_at->format('d/m/Y H:i') }} · Actualizado {{ $lead->updated_at->diffForHumans() }}</div>
    </form>

    <div class="lg:col-span-3 space-y-4">
        <div class="bg-white rounded-xl shadow-sm p-5">
            <div class="flex items-center justify-between mb-3">
                <h2 class="font-semibold">Conversación</h2>
                @if ($conversation && $me->canAccess('conversations'))
                    <a href="{{ route('conversations.show', $conversation) }}" class="text-sm text-emerald-700 hover:underline">Responder →</a>
                @endif
            </div>
            @include('conversations._messages', ['messages' => $conversation?->messages ?? collect()])
        </div>
        @if ($me->isAdmin())
            <form method="POST" action="{{ route('leads.destroy', $lead) }}" onsubmit="return confirm('¿Eliminar este lead?')" class="text-right">
                @csrf @method('DELETE')
                <button class="text-sm text-red-600 hover:underline">Eliminar lead</button>
            </form>
        @endif
    </div>
</div>
@endsection
