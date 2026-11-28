{{-- Contenido multimedia de un mensaje ($m) --}}
@php $url = $m->url(); @endphp
<div class="mb-1">
    @if (! $url)
        <div class="text-xs text-slate-500 italic">
            {{ \App\Support\Media::icon($m->type) }}
            @if ($m->media_error) No se pudo descargar el archivo. @else Archivo pendiente de descarga… @endif
        </div>
    @elseif ($m->type === 'image' || $m->type === 'sticker')
        <a href="{{ $url }}" target="_blank"><img src="{{ $url }}" alt="{{ $m->media_name }}" class="rounded max-h-64 max-w-full"></a>
    @elseif ($m->type === 'audio')
        <audio controls preload="none" src="{{ $url }}" class="max-w-full"></audio>
    @elseif ($m->type === 'video')
        <video controls preload="none" src="{{ $url }}" class="rounded max-h-64 max-w-full"></video>
    @else
        <a href="{{ $url }}" target="_blank" class="flex items-center gap-2 bg-white/70 border rounded px-2 py-1.5 hover:bg-white">
            <span>📄</span>
            <span class="truncate">{{ $m->media_name }}</span>
            <span class="text-[10px] text-slate-500 whitespace-nowrap">{{ \App\Support\Media::humanSize($m->media_size) }}</span>
        </a>
    @endif

    @if ($m->transcript)
        <div class="mt-1 text-xs text-slate-600 italic border-l-2 border-slate-300 pl-2">
            {{ $m->type === 'audio' ? '📝 Transcripción:' : '👁 La IA vio:' }} {{ $m->transcript }}
        </div>
    @elseif ($m->media_error && $url)
        <div class="mt-1 text-[10px] text-amber-700" title="{{ $m->media_error }}">⚠ La IA no pudo procesar este archivo</div>
    @endif
</div>
