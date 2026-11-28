<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Services\ChatbotService;
use App\Services\WhatsAppService;
use Illuminate\Http\Request;

class ConversationController extends Controller
{
    public function index(Request $request)
    {
        $conversations = Conversation::with(['contact', 'messages' => fn ($q) => $q->reorder()->latest('id')->limit(1)])
            ->when($request->q, fn ($q, $t) => $q->whereHas('contact', fn ($c) => $c->where('phone', 'like', "%{$t}%")->orWhere('name', 'like', "%{$t}%")))
            ->when($request->filtro === 'humano', fn ($q) => $q->where('bot_active', false))
            ->orderByDesc('last_message_at')
            ->paginate(25)->withQueryString();

        return view('conversations.index', compact('conversations'));
    }

    public function show(Conversation $conversation)
    {
        $conversation->load('contact', 'messages');
        $lead = $conversation->contact->leads()->latest('id')->first();

        return view('conversations.show', compact('conversation', 'lead'));
    }

    /** Un asesor responde manualmente desde el panel. */
    public function reply(Request $request, Conversation $conversation, ChatbotService $bot, WhatsAppService $wa)
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:4096']]);
        $contact = $conversation->contact;

        $message = $bot->storeOutbound($conversation, $data['body'], 'agente');

        if ($contact->channel === 'whatsapp') {
            if (! $conversation->withinServiceWindow()) {
                $message->update(['status' => 'error', 'error' => 'Fuera de la ventana de 24 h: WhatsApp solo permite plantillas aprobadas.']);
                return back()->with('error', 'Pasaron más de 24 h desde el último mensaje del cliente. WhatsApp solo permite enviar plantillas aprobadas.');
            }
            try {
                $waId = $wa->sendText($contact->phone, $data['body']);
                $message->update(['wa_message_id' => $waId, 'status' => 'enviado']);
            } catch (\Throwable $e) {
                $message->update(['status' => 'error', 'error' => $e->getMessage()]);
                return back()->with('error', $e->getMessage());
            }
        }

        // Si un humano responde, el bot se pausa en esta conversación
        $conversation->update(['bot_active' => false]);

        return back()->with('ok', 'Mensaje enviado. El bot quedó pausado en esta conversación.');
    }

    public function toggleBot(Conversation $conversation)
    {
        $conversation->update(['bot_active' => ! $conversation->bot_active]);

        return back()->with('ok', $conversation->bot_active ? 'Bot reactivado.' : 'Bot pausado: ahora atiende un humano.');
    }
}
