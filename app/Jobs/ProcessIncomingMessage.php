<?php

namespace App\Jobs;

use App\Models\Conversation;
use App\Services\ChatbotService;
use App\Services\MediaProcessor;
use App\Services\WhatsAppService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Procesa un mensaje entrante de WhatsApp en segundo plano.
 * Si el cliente envía varios mensajes seguidos, solo responde el job del último
 * (así el bot contesta todo junto en vez de responder cada mensaje por separado).
 */
class ProcessIncomingMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 240;

    public function __construct(
        public int $conversationId,
        public int $triggerMessageId,
    ) {}

    public function handle(ChatbotService $bot, WhatsAppService $wa, MediaProcessor $media): void
    {
        $conversation = Conversation::with('contact', 'line')->find($this->conversationId);
        if (! $conversation || ! $conversation->line) {
            return;
        }

        $lastInboundId = (int) $conversation->messages()->where('direction', 'in')->max('id');
        if ($lastInboundId !== $this->triggerMessageId) {
            return; // llegó un mensaje más nuevo: ese job responderá
        }

        // Descargar y entender (transcribir / describir) los archivos que envió el cliente
        // (en conversaciones personales solo se descarga, sin gastar IA en transcribir)
        foreach ($conversation->messages()->where('direction', 'in')->whereNotNull('media_wa_id')->whereNull('media_path')->whereNull('media_error')->get() as $incoming) {
            $media->processIncoming($incoming, $conversation->line, ! $conversation->is_personal);
        }
        if ($conversation->is_personal) {
            return;
        }

        // Ficha del cliente: completa sola correo, RUC/DNI o teléfono si los escribió (sin IA)
        if ($conversation->contact?->memberships()->exists()) {
            try {
                app(\App\Services\ClientProfile::class)->autofillContact($conversation->contact);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $reply = $bot->reply($conversation);
        if (! $reply) {
            return; // bot apagado (global, en la línea o en esta conversación)
        }

        // Texto y luego archivos, en orden
        foreach ($bot->outgoingBatch($reply) as $out) {
            try {
                $waId = $out->isMedia()
                    ? $wa->sendMedia($conversation->line, $conversation->contact->phone, $out)
                    : $wa->sendText($conversation->line, $conversation->contact->phone, $out->body);
                $out->update(['wa_message_id' => $waId, 'status' => 'enviado']);
            } catch (\Throwable $e) {
                Log::error('Envío WhatsApp: ' . $e->getMessage());
                $out->update(['status' => 'error', 'error' => mb_substr($e->getMessage(), 0, 1000)]);
            }
        }
    }
}
