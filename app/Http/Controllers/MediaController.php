<?php

namespace App\Http\Controllers;

use App\Models\CatalogFile;
use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Sirve los archivos privados (no están en /public) solo a quien puede ver la conversación. */
class MediaController extends Controller
{
    public function show(Request $request, Message $message)
    {
        $conversation = $message->conversation;
        abort_unless($conversation && $conversation->canBeSeenBy($request->user()), 403);
        abort_unless($message->media_path && Storage::disk('local')->exists($message->media_path), 404);

        return Storage::disk('local')->response($message->media_path, $message->media_name, [
            'Content-Type' => $message->media_mime ?: 'application/octet-stream',
            'Cache-Control' => 'private, max-age=86400',
        ], $request->boolean('descargar') ? 'attachment' : 'inline');
    }

    public function catalogFile(Request $request, CatalogFile $file)
    {
        abort_unless(Storage::disk('local')->exists($file->path), 404);

        return Storage::disk('local')->response($file->path, $file->original_name, [
            'Content-Type' => $file->mime,
        ], $request->boolean('descargar') ? 'attachment' : 'inline');
    }
}
