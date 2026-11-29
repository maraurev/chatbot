{{-- Contenido multimedia de un mensaje ($m) --}}
@php $url = $m->url(); @endphp
<div class="mb-1">
    @if (! $url)
        <div class="text-xs text-muted italic">
            {{ $m->media_error ? 'No se pudo descargar el archivo.' : 'Descargando archivo…' }}
        </div>
    @elseif ($m->type === 'image' || $m->type === 'sticker')
        <a href="{{ $url }}" target="_blank" rel="noopener"><img src="{{ $url }}" alt="{{ $m->media_name }}" loading="lazy" class="rounded-lg max-h-64 max-w-full"></a>
    @elseif ($m->type === 'audio')
        <audio controls preload="none" src="{{ $url }}" class="max-w-full h-10"></audio>
    @elseif ($m->type === 'video')
        <video controls preload="none" src="{{ $url }}" class="rounded-lg max-h-64 max-w-full"></video>
    @else
        <a href="{{ $url }}" target="_blank" rel="noopener" class="flex items-center gap-3 rounded-lg bg-surface/70 border border-line px-3 py-2 hover:bg-surface">
            <span class="w-9 h-9 rounded-control bg-brand-soft text-brand grid place-items-center text-[10px] font-bold uppercase shrink-0">{{ pathinfo($m->media_name, PATHINFO_EXTENSION) ?: 'doc' }}</span>
            <span class="min-w-0">
                <span class="block truncate text-sm font-medium">{{ $m->media_name }}</span>
                <span class="block text-[11px] text-muted">{{ \App\Support\Media::humanSize($m->media_size) }}</span>
            </span>
        </a>
    @endif

    @if ($m->transcript)
        <div class="mt-1.5 text-[13px] text-muted italic border-l-2 border-line pl-2">
            {{ $m->type === 'audio' ? 'Transcripción:' : 'La IA vio:' }} {{ $m->transcript }}
        </div>
    @elseif ($m->media_error && $url)
        <div class="mt-1 text-[11px] text-pool" title="{{ $m->media_error }}">La IA no pudo procesar este archivo.</div>
    @endif
</div>
