<?php

namespace App\Services;

use App\Models\AiUsage;
use App\Models\CatalogFile;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\WhatsAppLine;
use App\Support\Media;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Archivos de las conversaciones:
 * - Entrantes: descarga desde WhatsApp, guarda y hace que la IA transcriba (audio) o describa (imagen).
 * - Salientes: prepara mensajes con archivos del catálogo (bot) o subidos desde el panel (asesor).
 * Los archivos se guardan en storage/app/private/media/{conversación}/ (no son públicos).
 */
class MediaProcessor
{
    public function __construct(
        private WhatsAppService $wa,
        private AiClient $ai,
    ) {}

    /** Descarga (si hace falta) y entiende un archivo que envió el cliente. Nunca lanza excepción. */
    public function processIncoming(Message $message, ?WhatsAppLine $line, bool $understand = true): void
    {
        try {
            if (! $message->media_path && $message->media_wa_id && $line) {
                $file = $this->wa->downloadMedia($line, $message->media_wa_id);
                $this->storeBytes($message, $file['body'], $message->media_mime ?: $file['mime'], $message->media_name);
            }
            if ($understand) {
                $this->understand($message, $line?->id);
            }
        } catch (\Throwable $e) {
            Log::error('Multimedia: ' . $e->getMessage());
            $message->update(['media_error' => mb_substr($e->getMessage(), 0, 1000)]);
        }
    }

    /** Transcribe notas de voz y describe imágenes con la IA (una sola vez por archivo). */
    public function understand(Message $message, ?int $lineId): void
    {
        if (! in_array($message->type, ['audio', 'image'], true) || $message->transcript || ! $message->media_path || ! $this->ai->isConfigured()) {
            return;
        }

        try {
            $text = $this->ai->understandMedia($message->type, Storage::disk('local')->get($message->media_path), (string) $message->media_mime);
            if ($this->ai->lastUsage) {
                AiUsage::record($lineId, $this->ai->lastUsage);
            }
            $message->update(['transcript' => $text !== '' ? mb_substr($text, 0, 5000) : null]);
        } catch (\Throwable $e) {
            Log::error('IA multimedia: ' . $e->getMessage());
            $message->update(['media_error' => mb_substr($e->getMessage(), 0, 1000)]);
        }
    }

    public function storeBytes(Message $message, string $bytes, string $mime, ?string $name = null): void
    {
        $ext = Media::extension($mime);
        $path = "media/{$message->conversation_id}/" . Str::uuid() . ".{$ext}";
        Storage::disk('local')->put($path, $bytes);

        $message->update([
            'media_path' => $path,
            'media_mime' => Media::baseMime($mime),
            'media_size' => strlen($bytes),
            'media_name' => $name ?: ($message->type === 'audio' ? 'nota-de-voz' : $message->type) . ".{$ext}",
        ]);
    }

    /** Mensaje del bot con un archivo del catálogo (se copia para que el historial no dependa del catálogo). */
    public function outboundFromCatalog(Conversation $conversation, CatalogFile $file): Message
    {
        $ext = pathinfo($file->original_name, PATHINFO_EXTENSION) ?: Media::extension($file->mime);
        $path = "media/{$conversation->id}/" . Str::uuid() . ".{$ext}";
        Storage::disk('local')->copy($file->path, $path);

        $conversation->update(['last_message_at' => now()]);

        return $conversation->messages()->create([
            'direction' => 'out',
            'sender' => 'bot',
            'type' => Media::kindFor($file->mime, $file->size),
            'body' => '',
            'media_path' => $path,
            'media_mime' => $file->mime,
            'media_name' => $file->original_name,
            'media_size' => $file->size,
        ]);
    }

    /** Archivo que sube un asesor desde el panel (o el cliente de prueba en el simulador). */
    public function fromUpload(Conversation $conversation, UploadedFile $upload, string $direction, string $sender, ?string $caption, ?int $userId = null): Message
    {
        $mime = Media::baseMime($upload->getMimeType() ?: $upload->getClientMimeType());
        $ext = strtolower($upload->getClientOriginalExtension()) ?: Media::extension($mime);
        $path = $upload->storeAs("media/{$conversation->id}", Str::uuid() . ".{$ext}", 'local');

        $conversation->update(['last_message_at' => now()] + ($direction === 'in' ? ['last_inbound_at' => now()] : []));

        return $conversation->messages()->create([
            'direction' => $direction,
            'sender' => $sender,
            'user_id' => $userId,
            'type' => $direction === 'out' ? Media::kindFor($mime, $upload->getSize()) : Media::kind($mime),
            'body' => (string) $caption,
            'media_path' => $path,
            'media_mime' => $mime,
            'media_name' => $upload->getClientOriginalName(),
            'media_size' => $upload->getSize(),
        ]);
    }
}
