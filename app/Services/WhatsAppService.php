<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\WhatsAppLine;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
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
     * @return array<int, array{wa_id:string, from:string, name:?string, text:?string, type:string, phone_number_id:?string}>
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
                    $text = match ($type) {
                        'text' => $m['text']['body'] ?? null,
                        'button' => $m['button']['text'] ?? null,
                        'interactive' => $m['interactive']['button_reply']['title']
                            ?? $m['interactive']['list_reply']['title'] ?? null,
                        default => null,
                    };

                    $result[] = [
                        'wa_id' => $m['id'],
                        'from' => $m['from'],
                        'name' => $names[$m['from']] ?? null,
                        'text' => $text,
                        'type' => $type,
                        'phone_number_id' => $phoneNumberId,
                    ];
                }
            }
        }

        return $result;
    }
}
