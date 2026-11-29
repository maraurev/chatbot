@extends('layouts.app')
@section('title', $lead->name ?: 'Lead #' . $lead->id)
@section('actions')
    <a href="{{ route('leads.index', ['perfil' => $lead->bot_profile_id ?? 'todos']) }}" class="btn-quiet btn-sm"><x-icon name="back" class="w-4 h-4"/><span class="hidden sm:inline">Leads</span></a>
@endsection
@section('content')
@php $me = auth()->user(); @endphp

<section id="lead-head" data-live="8000" class="panel panel-pad mb-6 {{ $lead->isInPool() ? 'is-pool' : '' }}">
    <div class="flex flex-wrap items-start gap-4">
        <div class="flex-1 min-w-[220px]">
            <div class="flex flex-wrap items-center gap-2">
                <span class="chip {{ $lead->statusColor() }}">{{ $lead->statusLabel() }}</span>
                @if ($lead->isInPool())
                    <span class="chip-pool">En la bolsa</span>
                @else
                    <span class="chip-quiet">{{ $lead->assignee?->name }}</span>
                @endif
                <span class="chip-quiet">{{ $lead->line?->name ?? 'Sin línea' }}</span>
                @if ($lead->profile)<span class="chip-quiet">{{ $lead->profile->name }}</span>@endif
            </div>
            <div class="mt-3 text-sm text-muted flex flex-wrap gap-x-4 gap-y-1">
                <span>{{ $lead->contact?->phone }}</span>
                <span>Creado {{ $lead->created_at->format('d/m/Y H:i') }}</span>
                @if ($lead->taken_at)<span>Tomado {{ $lead->taken_at->diffForHumans() }}</span>@endif
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if ($lead->contact?->channel === 'whatsapp')
                <a target="_blank" rel="noopener" href="https://wa.me/{{ preg_replace('/\D/', '', $lead->contact->phone) }}" class="btn-quiet btn-sm">Abrir en WhatsApp</a>
            @endif
            @if ($lead->isInPool())
                <form method="POST" action="{{ route('leads.take', $lead) }}">@csrf<button class="btn-pool">Tomar este lead</button></form>
            @endif
            @if ($me->isAdmin())
                <form method="POST" action="{{ route('leads.assign', $lead) }}" class="flex gap-2">
                    @csrf
                    <select name="user_id" class="px-3 py-1.5 text-sm" aria-label="Asignar a">
                        <option value="">Devolver a la bolsa</option>
                        @foreach ($sellers as $s)<option value="{{ $s->id }}" @selected((int) $lead->assigned_user_id === $s->id)>{{ $s->name }}</option>@endforeach
                    </select>
                    <button class="btn-quiet btn-sm">Asignar</button>
                </form>
            @endif
        </div>
    </div>
    @if ($lead->summary)
        <p class="mt-4 text-[15px] leading-relaxed max-w-3xl">{{ $lead->summary }}</p>
    @endif
</section>

<div class="grid lg:grid-cols-5 gap-6">
    <form method="POST" action="{{ route('leads.update', $lead) }}" class="lg:col-span-2 panel panel-pad space-y-4 h-fit">
        @csrf @method('PUT')
        <h2 class="font-bold">Datos del cliente</h2>
        @unless ($canManage)
            <p class="alert-warn !py-2 text-sm">Toma este lead para poder editarlo.</p>
        @endunless
        <fieldset @disabled(! $canManage) class="space-y-4 disabled:opacity-60">
            <div>
                <label class="label" for="status">Estado</label>
                <select id="status" name="status" class="w-full px-3 py-2">
                    @foreach (\App\Models\Lead::STATUSES as $k => $label)<option value="{{ $k }}" @selected($lead->status === $k)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="grid sm:grid-cols-2 gap-4">
                <div><label class="label" for="name">Nombre</label><input id="name" name="name" value="{{ old('name', $lead->name) }}" class="w-full px-3 py-2"></div>
                <div><label class="label" for="interest">Interés o motivo</label><input id="interest" name="interest" value="{{ old('interest', $lead->interest) }}" class="w-full px-3 py-2"></div>
            </div>
            @if ($fields->isNotEmpty() || collect($lead->data)->isNotEmpty())
                <div class="grid sm:grid-cols-2 gap-4">
                    @foreach ($fields as $f)
                        <div>
                            <label class="label" for="f-{{ $f->key }}">{{ $f->label }} @unless($f->active)<span class="text-muted font-normal">(inactivo)</span>@endunless</label>
                            <input id="f-{{ $f->key }}" name="data[{{ $f->key }}]" value="{{ $lead->data[$f->key] ?? '' }}"
                                   type="{{ $f->type === 'date' ? 'date' : ($f->type === 'number' ? 'number' : 'text') }}" class="w-full px-3 py-2">
                        </div>
                    @endforeach
                    @foreach (collect($lead->data)->except($fields->pluck('key')) as $k => $v)
                        <div><label class="label">{{ $k }}</label><input name="data[{{ $k }}]" value="{{ $v }}" class="w-full px-3 py-2"></div>
                    @endforeach
                </div>
            @endif
            <div><label class="label" for="summary">Resumen</label><textarea id="summary" name="summary" rows="3" class="w-full px-3 py-2">{{ $lead->summary }}</textarea><p class="hint">Lo escribe la IA; puedes corregirlo.</p></div>
            <div><label class="label" for="notes">Notas internas</label><textarea id="notes" name="notes" rows="4" class="w-full px-3 py-2">{{ $lead->notes }}</textarea><p class="hint">Solo las ve tu equipo.</p></div>
            <div class="flex items-center gap-3">
                <button class="btn-primary">Guardar cambios</button>
                <span class="text-xs text-muted">Actualizado {{ $lead->updated_at->diffForHumans() }}</span>
            </div>
        </fieldset>
    </form>

    <div class="lg:col-span-3 space-y-3">
        <div class="panel overflow-hidden">
            <div class="px-4 sm:px-5 py-3 flex items-center border-b border-line">
                <h2 class="font-bold flex-1">Conversación</h2>
                @if ($conversation && $me->canAccess('conversations'))
                    <a href="{{ route('conversations.show', $conversation) }}" class="btn-primary btn-sm">Responder</a>
                @endif
            </div>
            @include('conversations._messages', ['messages' => $conversation?->messages ?? collect(), 'liveId' => 'lead-chat', 'height' => 'h-[55vh]'])
        </div>
        @if ($me->isAdmin())
            <form method="POST" action="{{ route('leads.destroy', $lead) }}" onsubmit="return confirm('¿Eliminar este lead? No se puede deshacer.')" class="text-right">
                @csrf @method('DELETE')
                <button class="btn-danger-link">Eliminar lead</button>
            </form>
        @endif
    </div>
</div>
@endsection
