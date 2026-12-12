<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessIncomingMessage;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Setting;
use App\Models\WhatsAppLine;
use App\Services\ChatbotService;
use App\Services\WhatsAppService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WhatsAppWebhookController extends Controller
{
    /** Meta llama a este GET una sola vez para verificar el webhook. */
    public function verify(Request $request)
    {
        // PHP convierte "hub.mode" en "hub_mode"
        if ($request->query('hub_mode') === 'subscribe'
            && hash_equals((string) Setting::get('wa_verify_token'), (string) $request->query('hub_verify_token'))) {
            return response($request->query('hub_challenge'), 200);
        }

        return response('Token de verificación inválido', 403);
    }

    /** Mensajes entrantes. Responder 200 rápido y procesar en la cola. */
    public function receive(Request $request, WhatsAppService $wa, ChatbotService $bot)
    {
        if (! $wa->validSignature($request)) {
            Log::warning('Webhook WhatsApp con firma inválida');
            return response('Firma inválida', 401);
        }

        foreach ($wa->parseIncoming($request->all()) as $in) {
            // Meta puede reenviar el mismo mensaje: evitar duplicados
            if (Message::where('wa_message_id', $in['wa_id'])->exists()) {
                continue;
            }

            // ¿A qué línea (número) escribió el cliente?
            $line = WhatsAppLine::where('phone_number_id', $in['phone_number_id'])->where('active', true)->first();
            if (! $line) {
                Log::warning('Mensaje para un número no registrado como línea activa: ' . ($in['phone_number_id'] ?? 'sin id'));
                continue;
            }

            // Números personales en modo "ignorar": no se guarda nada
            if (Contact::where('phone', $in['from'])->first()?->personalModeFor($line->id) === 'ignorar') {
                continue;
            }

            $conversation = $bot->conversationFor($in['from'], $in['name'], $line);
            $media = $in['media'] ? $in['media'] + ['type' => $in['type']] : null;
            $text = $in['text'] ?? ($media ? '' : '[El cliente envió un mensaje de tipo «' . $in['type'] . '» que no se puede leer. Pídele amablemente que escriba su consulta.]');
            $message = $bot->storeInbound($conversation, $text, $in['wa_id'], $media);

            // Pequeña espera para agrupar mensajes seguidos del cliente
            ProcessIncomingMessage::dispatch($conversation->id, $message->id)
                ->delay(now()->addSeconds(config('andeanbot.group_seconds')));
        }

        return response()->json(['ok' => true]);
    }
}
