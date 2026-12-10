<?php

namespace App\Http\Controllers;

use App\Models\CatalogFile;
use App\Models\CatalogItem;
use App\Models\Tag;
use App\Support\Media;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Archivos que el bot puede enviar: de un ítem del catálogo o generales de la empresa. */
class CatalogFileController extends Controller
{
    public function store(Request $request, ?CatalogItem $item = null)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'file' => ['required', 'file', 'mimes:' . Media::EXTENSIONS, 'max:' . Media::MAX_KB],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:40'],
        ], [
            'file.mimes' => 'Formato no permitido. Usa PDF, Word, Excel, PowerPoint, JPG, PNG, MP3, OGG, M4A o MP4.',
            'file.max' => 'El archivo no puede pasar de ' . Media::maxMb() . ' MB.',
            'file.uploaded' => 'El archivo no se pudo subir. Si pesa más de 2 MB, revisa upload_max_filesize y post_max_size en php.ini (32M).',
        ]);

        $upload = $request->file('file');
        $mime = Media::baseMime($upload->getMimeType() ?: $upload->getClientMimeType());
        if (Media::kind($mime) === 'image' && $upload->getSize() > Media::MAX_IMAGE_BYTES) {
            return back()->withErrors(['file' => 'WhatsApp no acepta imágenes de más de 5 MB.']);
        }

        $ext = strtolower($upload->getClientOriginalExtension()) ?: Media::extension($mime);
        $path = $upload->storeAs('catalog', Str::uuid() . ".{$ext}", 'local');

        $file = CatalogFile::create([
            'catalog_item_id' => $item?->id,
            'title' => $data['title'],
            'path' => $path,
            'mime' => $mime,
            'original_name' => $upload->getClientOriginalName(),
            'size' => $upload->getSize(),
        ]);
        $file->tags()->sync(Tag::idsFor($data['tags'] ?? []));

        return back()->with('ok', 'Archivo agregado. El bot ya puede enviarlo.' . (($note = Media::sendNote($mime, $upload->getSize())) ? ' ' . $note : ''));
    }

    public function storeGeneral(Request $request)
    {
        return $this->store($request, null);
    }

    public function update(Request $request, CatalogFile $file)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:40'],
        ]);
        $file->update(['title' => $data['title'], 'active' => $request->boolean('active')]);
        if ($request->has('tags')) {
            $file->tags()->sync(Tag::idsFor($data['tags'] ?? []));
        }

        return back()->with('ok', 'Archivo actualizado.');
    }

    public function destroy(CatalogFile $file)
    {
        Storage::disk('local')->delete($file->path);
        $file->delete();

        return back()->with('ok', 'Archivo eliminado. (Los mensajes ya enviados conservan su copia.)');
    }
}
