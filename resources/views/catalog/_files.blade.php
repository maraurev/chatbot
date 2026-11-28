{{-- Archivos que el bot puede enviar. Parámetros: $files, $action (URL para subir), $title, $hint --}}
<div class="bg-white rounded-xl shadow-sm p-6 text-sm space-y-4">
    <div>
        <div class="font-semibold">{{ $title }}</div>
        <p class="text-xs text-slate-500">{{ $hint }}</p>
    </div>

    @if ($files->isNotEmpty())
        <div class="divide-y border rounded-lg">
            @foreach ($files as $f)
                <div class="flex flex-wrap items-center gap-3 px-3 py-2 {{ $f->active ? '' : 'opacity-50' }}">
                    <span class="text-lg">{{ \App\Support\Media::icon($f->kind()) }}</span>
                    <form method="POST" action="{{ route('catalog.files.update', $f) }}" class="flex flex-wrap items-center gap-2 flex-1 min-w-[220px]">
                        @csrf @method('PUT')
                        <input name="title" value="{{ $f->title }}" class="border rounded px-2 py-1 flex-1 min-w-[150px]">
                        <label class="flex items-center gap-1 text-xs"><input type="checkbox" name="active" value="1" @checked($f->active)> Activo</label>
                        <button class="text-xs text-emerald-700 hover:underline">Guardar</button>
                    </form>
                    <a href="{{ route('catalog.files.show', $f) }}" target="_blank" class="text-xs text-slate-600 hover:underline">{{ $f->original_name }} · {{ \App\Support\Media::humanSize($f->size) }}</a>
                    <form method="POST" action="{{ route('catalog.files.destroy', $f) }}" onsubmit="return confirm('¿Eliminar este archivo?')">
                        @csrf @method('DELETE')
                        <button class="text-xs text-red-600 hover:underline">Eliminar</button>
                    </form>
                </div>
            @endforeach
        </div>
    @endif

    <form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="grid md:grid-cols-5 gap-2 items-end">
        @csrf
        <div class="md:col-span-2">
            <label class="block text-xs font-medium mb-1">Título (así lo verá el bot)</label>
            <input name="title" required maxlength="150" placeholder="Ej. Ficha técnica, Itinerario día por día" class="w-full border rounded-lg px-3 py-2">
        </div>
        <div class="md:col-span-2">
            <label class="block text-xs font-medium mb-1">Archivo (PDF, Word, Excel, JPG, PNG, MP3, MP4 · máx. 16 MB, imágenes 5 MB)</label>
            <input type="file" name="file" required accept=".{{ str_replace(',', ',.', \App\Support\Media::EXTENSIONS) }}" class="w-full text-xs">
        </div>
        <button class="bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg px-4 py-2">+ Subir</button>
    </form>
</div>
