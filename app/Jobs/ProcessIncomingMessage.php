<?php

namespace App\Jobs;

use App\Models\Conversation;
use App\Services\ChatbotService;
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
    public int $timeout = 120;

    public function __construct(
        public int $conversationId,
        public int $triggerMessageId,
    ) {}

    public function handle(ChatbotService $bot, WhatsAppService $wa): void
    {
        $conversation = Conversation::with('contact', 'line')->find($this->conversationId);
        if (! $conversation || ! $conversation->line) {
            return;
        }

        $lastInboundId = (int) $conversation->messages()->where('direction', 'in')->max('id');
        if ($lastInboundId !== $this->triggerMessageId) {
            return; // llegó un mensaje más nuevo: ese job responderá
        }

        $reply = $bot->reply($conversation);
        if (! $reply) {
            return; // bot apagado (global, en la línea o en esta conversación)
        }

        try {
            $waId = $wa->sendText($conversation->line, $conversation->contact->phone, $reply->body);
            $reply->update(['wa_message_id' => $waId, 'status' => 'enviado']);
        } catch (\Throwable $e) {
            Log::error('Envío WhatsApp: ' . $e->getMessage());
            $reply->update(['status' => 'error', 'error' => mb_substr($e->getMessage(), 0, 1000)]);
        }
    }
}
