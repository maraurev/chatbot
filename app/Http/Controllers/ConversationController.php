<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\User;
use App\Models\WhatsAppLine;
use App\Services\ChatbotService;
use App\Services\LeadAssignment;
use App\Services\WhatsAppService;
use Illuminate\Http\Request;

class ConversationController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $conversations = Conversation::with(['contact', 'line', 'assignee', 'messages' => fn ($q) => $q->reorder()->latest('id')->limit(1)])
            ->visibleTo($user)
            ->when($request->q, fn ($q, $t) => $q->whereHas('contact', fn ($c) => $c->where('phone', 'like', "%{$t}%")->orWhere('name', 'like', "%{$t}%")))
            ->when($request->linea, fn ($q, $l) => $q->where('whatsapp_line_id', $l))
            ->when($user->isAdmin() && $request->vendedor, fn ($q) => $q->where('assigned_user_id', $request->vendedor))
            ->when($request->filtro === 'mios', fn ($q) => $q->where('assigned_user_id', $user->id))
            ->when($request->filtro === 'bolsa', fn ($q) => $q->whereNull('assigned_user_id'))
            ->when($request->filtro === 'humano', fn ($q) => $q->where('bot_active', false))
            ->orderByDesc('last_message_at')
            ->paginate(25)->withQueryString();

        return view('conversations.index', [
            'conversations' => $conversations,
            'lines' => $user->isAdmin() ? WhatsAppLine::orderBy('name')->get() : WhatsAppLine::whereIn('id', $user->lineIds())->orderBy('name')->get(),
            'sellers' => $user->isAdmin() ? User::where('active', true)->orderBy('name')->get() : collect(),
        ]);
    }

    public function show(Request $request, Conversation $conversation)
    {
        abort_unless($conversation->canBeSeenBy($request->user()), 403);

        $conversation->load('contact', 'line', 'assignee', 'messages.user');

        return view('conversations.show', [
            'conversation' => $conversation,
            'lead' => $conversation->latestLead(),
            'sellers' => $request->user()->isAdmin()
                ? User::where('active', true)
                    ->where(fn ($q) => $q->where('role', 'admin')
                        ->orWhereHas('lines', fn ($l) => $l->where('whatsapp_lines.id', $conversation->whatsapp_line_id)))
                    ->orderBy('name')->get()
                : collect(),
        ]);
    }

    /**
     * Un asesor responde desde el panel. El mensaje SIEMPRE sale por la línea del cliente
     * y queda registrado quién lo escribió. Si estaba en la bolsa, el asesor la toma.
     */
    public function reply(Request $request, Conversation $conversation, ChatbotService $bot, WhatsAppService $wa, LeadAssignment $assignment)
    {
        $user = $request->user();
        abort_unless($conversation->canBeSeenBy($user), 403);

        $data = $request->validate(['body' => ['required', 'string', 'max:4096']]);

        if ($conversation->isInPool() && ! $user->isAdmin() && ! $assignment->takeConversation($conversation, $user)) {
            return back()->with('error', 'Otro asesor acaba de tomar esta conversación.');
        }

        $conversation->load('contact', 'line');
        $contact = $conversation->contact;

        if ($contact->channel === 'whatsapp' && ! $conversation->withinServiceWindow()) {
            return back()->withInput()->with('error', 'Pasaron más de 24 h desde el último mensaje del cliente. WhatsApp solo permite enviar plantillas aprobadas.');
        }

        $message = $bot->storeOutbound($conversation, $data['body'], 'agente', $user->id);

        if ($contact->channel === 'whatsapp') {
            try {
                $waId = $wa->sendText($conversation->line, $contact->phone, $data['body']);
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

    public function toggleBot(Request $request, Conversation $conversation)
    {
        abort_unless($this->canManage($request->user(), $conversation), 403);

        $conversation->update(['bot_active' => ! $conversation->bot_active]);

        return back()->with('ok', $conversation->bot_active ? 'Bot reactivado.' : 'Bot pausado: ahora atiende un humano.');
    }

    public function take(Request $request, Conversation $conversation, LeadAssignment $assignment)
    {
        abort_unless($conversation->canBeSeenBy($request->user()), 403);

        if (! $assignment->takeConversation($conversation, $request->user())) {
            return back()->with('error', 'Otro asesor ya tomó esta conversación.');
        }

        return back()->with('ok', 'Conversación tomada: ahora es tuya.');
    }

    /** Solo admin: reasignar o devolver a la bolsa. */
    public function assign(Request $request, Conversation $conversation, LeadAssignment $assignment)
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate(['user_id' => ['nullable', 'exists:users,id']]);
        $user = ! empty($data['user_id']) ? User::find($data['user_id']) : null;
        $assignment->assign($conversation, $user);

        return back()->with('ok', $user ? "Conversación asignada a {$user->name}." : 'Conversación devuelta a la bolsa.');
    }

    private function canManage(User $user, Conversation $conversation): bool
    {
        return $user->isAdmin() || (int) $conversation->assigned_user_id === (int) $user->id;
    }
}
