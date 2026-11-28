<?php

namespace App\Services;

use App\Models\Message;
use App\Models\Setting;
use App\Models\WhatsAppLine;
use Illuminate\Http\Request;
use App\Support\Media;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class WhatsAppService
{
    /** ¿Hay al menos una línea conectada? */
    public function anyLineConnected(): bool
    {
        return WhatsAppLine::where('active', true)->get()->contains(fn (WhatsAppLine $l) => $l->isConnected());
    }

    /** Envía un mensaje de texto desde una línea. Devuelve el ID del mensaje en WhatsApp. */
    public function sendText(WhatsAppLine $line, string $to, string $body): ?string
    {
        if (! $line->isConnected()) {
            throw new RuntimeException("La línea «{$line->name}» no tiene Phone Number ID o Access Token.");
        }

        $version = Setting::get('wa_api_version', 'v21.0');

        $response = Http::withToken($line->access_token)
            ->acceptJson()
            ->timeout(30)
            ->post("https://graph.facebook.com/{$version}/{$line->phone_number_id}/messages", [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $to,
                'type' => 'text',
                'text' => ['preview_url' => false, 'body' => mb_substr($body, 0, 4096)],
            ]);

        if ($response->failed()) {
            throw new RuntimeException('Error WhatsApp (' . $response->status() . '): ' . ($response->json('error.message') ?? $response->body()));
        }

        return $response->json('messages.0.id');
    }

    /**
     * Descarga un archivo que envió el cliente. WhatsApp entrega primero una URL temporal
     * (requiere el mismo token) y luego el archivo.
     *
     * @return array{body:string, mime:string}
     */
    public function downloadMedia(WhatsAppLine $line, string $mediaId): array
    {
        if (! $line->access_token) {
            throw new RuntimeException("La línea «{$line->name}» no tiene Access Token para descargar archivos.");
        }

        $version = Setting::get('wa_api_version', 'v21.0');
        $info = Http::withToken($line->access_token)->acceptJson()->timeout(30)
            ->get("https://graph.facebook.com/{$version}/{$mediaId}");

        if ($info->failed() || ! $info->json('url')) {
            throw new RuntimeException('No se pudo obtener el archivo de WhatsApp (' . $info->status() . '): ' . ($info->json('error.message') ?? $info->body()));
        }

        $file = Http::withToken($line->access_token)->timeout(60)->get($info->json('url'));
        if ($file->failed()) {
            throw new RuntimeException('No se pudo descargar el archivo de WhatsApp (' . $file->status() . ').');
        }

        return [
            'body' => $file->body(),
            'mime' => $info->json('mime_type') ?: ($file->header('Content-Type') ?: 'application/octet-stream'),
        ];
    }

    /** Sube un archivo guardado en el mensaje y lo envía por la línea. Devuelve el ID del mensaje en WhatsApp. */
    public function sendMedia(WhatsAppLine $line, string $to, Message $message): ?string
    {
        if (! $line->isConnected()) {
            throw new RuntimeException("La línea «{$line->name}» no tiene Phone Number ID o Access Token.");
        }
        if (! $message->media_path || ! Storage::disk('local')->exists($message->media_path)) {
            throw new RuntimeException('El archivo a enviar no existe.');
        }

        $version = Setting::get('wa_api_version', 'v21.0');
        $mime = Media::baseMime($message->media_mime);
        $base = "https://graph.facebook.com/{$version}/{$line->phone_number_id}";

        $upload = Http::withToken($line->access_token)->acceptJson()->timeout(120)
            ->attach('file', Storage::disk('local')->get($message->media_path), $message->media_name ?: 'archivo', ['Content-Type' => $mime])
            ->post("{$base}/media", ['messaging_product' => 'whatsapp', 'type' => $mime]);

        if ($upload->failed() || ! $upload->json('id')) {
            throw new RuntimeException('No se pudo subir el archivo a WhatsApp (' . $upload->status() . '): ' . ($upload->json('error.message') ?? $upload->body()));
        }

        $kind = $message->type;
        $media = ['id' => $upload->json('id')];
        $caption = trim((string) $message->body);
        if ($caption !== '' && in_array($kind, ['image', 'video', 'document'], true)) {
            $media['caption'] = mb_substr($caption, 0, 1024);
        }
        if ($kind === 'document') {
            $media['filename'] = $message->media_name ?: 'documento';
        }

        $response = Http::withToken($line->access_token)->acceptJson()->timeout(30)
            ->post("{$base}/messages", [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $to,
                'type' => $kind,
                $kind => $media,
            ]);

        if ($response->failed()) {
            throw new RuntimeException('Error WhatsApp (' . $response->status() . '): ' . ($response->json('error.message') ?? $response->body()));
        }

        return $response->json('messages.0.id');
    }

    /** Verifica la firma X-Hub-Signature-256 si se configuró el App Secret. */
    public function validSignature(Request $request): bool
    {
        $secret = Setting::get('wa_app_secret');
        if (! $secret) {
            return true; // Sin App Secret configurado no se valida (aceptable solo en pruebas locales).
        }

        $header = (string) $request->header('X-Hub-Signature-256');
        $expected = 'sha256=' . hash_hmac('sha256', $request->getContent(), $secret);

        return hash_equals($expected, $header);
    }

    /**
     * Extrae los mensajes entrantes del payload del webhook.
     *
     * @return array<int, array{wa_id:string, from:string, name:?string, text:?string, type:string, phone_number_id:?string, media:?array}>
     */
    public function parseIncoming(array $payload): array
    {
        $result = [];

        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? [];
                $phoneNumberId = $value['metadata']['phone_number_id'] ?? null;
                $names = [];
                foreach ($value['contacts'] ?? [] as $c) {
                    $names[$c['wa_id'] ?? ''] = $c['profile']['name'] ?? null;
                }

                foreach ($value['messages'] ?? [] as $m) {
                    $type = $m['type'] ?? 'unknown';
                    $media = in_array($type, ['image', 'audio', 'video', 'document', 'sticker'], true) ? ($m[$type] ?? []) : null;

                    $text = match ($type) {
                        'text' => $m['text']['body'] ?? null,
                        'button' => $m['button']['text'] ?? null,
                        'interactive' => $m['interactive']['button_reply']['title']
                            ?? $m['interactive']['list_reply']['title'] ?? null,
                        'location' => trim('[Ubicación enviada por el cliente] ' . ($m['location']['name'] ?? '') . ' ' . ($m['location']['address'] ?? '')
                            . ' (' . ($m['location']['latitude'] ?? '?') . ', ' . ($m['location']['longitude'] ?? '?') . ')'),
                        default => $media['caption'] ?? null,
                    };

                    $result[] = [
                        'wa_id' => $m['id'],
                        'from' => $m['from'],
                        'name' => $names[$m['from']] ?? null,
                        'text' => $text,
                        'type' => $type,
                        'phone_number_id' => $phoneNumberId,
                        'media' => $media ? [
                            'id' => $media['id'] ?? null,
                            'mime' => $media['mime_type'] ?? null,
                            'filename' => $media['filename'] ?? null,
                        ] : null,
                    ];
                }
            }
        }

        return $result;
    }
}
