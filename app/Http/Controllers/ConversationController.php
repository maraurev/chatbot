<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\User;
use App\Models\WhatsAppLine;
use App\Services\ChatbotService;
use App\Services\LeadAssignment;
use App\Services\MediaProcessor;
use App\Services\WhatsAppService;
use App\Support\Media;
use App\Support\Present;
use Illuminate\Http\Request;
use Inertia\Inertia;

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
            ->when($request->filtro === 'clientes', fn ($q) => $q->whereHas('contact', fn ($c) => $c->where('is_client', true)))
            // Las personales (familiares, conocidos) van en su propia bandeja
            ->where('is_personal', $user->isAdmin() && $request->filtro === 'personales')
            ->orderByDesc('last_message_at')
            ->paginate(25)->withQueryString();

        $conversations->getCollection()->transform(fn ($c) => Present::conversationItem($c));

        return Inertia::render('Conversations/Index', [
            'conversations' => $conversations,
            'lines' => ($user->isAdmin() ? WhatsAppLine::query() : WhatsAppLine::whereIn('id', $user->lineIds()))->orderBy('name')->get(['id', 'name']),
            'sellers' => $user->isAdmin() ? User::where('active', true)->orderBy('name')->get(['id', 'name']) : [],
            'filters' => $request->only(['q', 'linea', 'vendedor', 'filtro']),
            'personalCount' => $user->isAdmin() ? Conversation::where('is_personal', true)->count() : 0,
        ]);
    }

    public function show(Request $request, Conversation $conversation)
    {
        abort_unless($conversation->canBeSeenBy($request->user()), 403);

        $conversation->load('contact', 'line', 'assignee', 'messages.user');

        $list = Conversation::with(['contact', 'line', 'assignee', 'messages' => fn ($q) => $q->reorder()->latest('id')->limit(1)])
            ->visibleTo($request->user())->where('is_personal', $conversation->is_personal)
            ->orderByDesc('last_message_at')->limit(40)->get();

        $user = $request->user();
        $lead = $conversation->latestLead();
        $c = $conversation;

        return Inertia::render('Conversations/Show', [
            'conversation' => Present::conversationItem($c) + [
                'lineLabel' => $c->line?->label() ?? 'Sin línea',
                'lineName' => $c->line?->name,
                'assigneeId' => $c->assigned_user_id,
                'windowClosed' => $c->contact->channel === 'whatsapp' && ! $c->withinServiceWindow(),
                'canManage' => $this->canManage($user, $c),
                'profileName' => $c->effectiveProfile()?->name,
            ],
            'messages' => $c->messages->map(fn ($m) => Present::message($m)),
            'contact' => Present::client($c->contact) + ['requests' => $c->contact->leads()->count()],
            // Para eliminar (solo admin): qué se borra junto con la conversación
            'removal' => $request->user()->isAdmin() ? app(\App\Services\ConversationRemover::class)->preview($c->contact_id, $c->whatsapp_line_id) : null,
            // Para reactivar el bot: perfiles y el pedido abierto (si hay)
            'reactivation' => $c->bot_active || $c->is_personal ? null : [
                'profiles' => \App\Models\BotProfile::orderBy('name')->get(['id', 'name']),
                'defaultProfileId' => $c->line?->returning_profile_id ?? $c->bot_profile_id ?? $c->line?->bot_profile_id,
                'openLead' => ($open = app(\App\Services\ChatbotService::class)->openLead($c)) ? ['interest' => $open->interest, 'status' => $open->status, 'statusLabel' => $open->statusLabel()] : null,
                // Lead de esta atención aunque ya esté cerrado (ej. lo marcaron ganado en Leads)
                'lead' => ($chapter = $open ?? app(\App\Services\ChatbotService::class)->chapterLead($c)) ? ['interest' => $chapter->interest, 'status' => $chapter->status] : null,
            ],
            'ratings' => Present::ratings(),
            'list' => $list->map(fn ($x) => Present::conversationItem($x)),
            'lead' => $lead ? [
                'id' => $lead->id, 'status' => $lead->status, 'name' => $lead->name, 'interest' => $lead->interest,
                'summary' => $lead->summary, 'data' => (object) ($lead->data ?? []),
            ] : null,
            'sellers' => $user->isAdmin()
                ? User::where('active', true)
                    ->where(fn ($q) => $q->where('role', 'admin')
                        ->orWhereHas('lines', fn ($l) => $l->where('whatsapp_lines.id', $c->whatsapp_line_id)))
                    ->orderBy('name')->get(['id', 'name'])
                : [],
            'accept' => '.' . str_replace(',', ',.', Media::EXTENSIONS),
            'maxMb' => (int) (Media::MAX_KB / 1024),
        ]);
    }

    /**
     * Un asesor responde desde el panel. El mensaje SIEMPRE sale por la línea del cliente
     * y queda registrado quién lo escribió. Si estaba en la bolsa, el asesor la toma.
     */
    public function reply(Request $request, Conversation $conversation, ChatbotService $bot, WhatsAppService $wa, LeadAssignment $assignment, MediaProcessor $media)
    {
        $user = $request->user();
        abort_unless($conversation->canBeSeenBy($user), 403);

        $data = $request->validate([
            'body' => ['nullable', 'required_without_all:file,voice', 'string', 'max:4096'],
            'file' => ['nullable', 'file', 'mimes:' . Media::EXTENSIONS, 'max:' . Media::MAX_KB],
            // Nota de voz grabada en el navegador (WebM, Ogg o MP4 según el equipo)
            'voice' => ['nullable', 'file', 'max:16384', 'mimetypes:audio/webm,video/webm,audio/ogg,audio/opus,audio/mp4,video/mp4,audio/x-m4a,audio/aac,audio/mpeg,audio/wav,audio/x-wav,application/octet-stream'],
        ], [
            'body.required_without_all' => 'Escribe un mensaje, adjunta un archivo o graba una nota de voz.',
            'voice.max' => 'La nota de voz es demasiado larga (máximo 16 MB).',
            'voice.mimetypes' => 'No se reconoció el audio grabado.',
            'file.mimes' => 'Formato no permitido. Usa PDF, Word, Excel, PowerPoint, JPG, PNG, MP3, OGG, M4A o MP4.',
            'file.max' => 'El archivo no puede pasar de ' . (Media::MAX_KB / 1024) . ' MB.',
        ]);

        $upload = $request->file('file');
        if ($request->hasFile('voice')) {
            try {
                $upload = app(\App\Services\VoiceNote::class)->prepare($request->file('voice'));
            } catch (\RuntimeException $e) {
                return back()->with('error', $e->getMessage());
            }
        }
        if ($upload && Media::kind($upload->getMimeType()) === 'image' && $upload->getSize() > Media::MAX_IMAGE_BYTES) {
            return back()->with('error', 'WhatsApp no acepta imágenes de más de 5 MB.');
        }

        if ($conversation->isInPool() && ! $user->isAdmin() && ! $assignment->takeConversation($conversation, $user)) {
            return back()->with('error', 'Otro asesor acaba de tomar esta conversación.');
        }

        $conversation->load('contact', 'line');
        $contact = $conversation->contact;

        if ($contact->channel === 'whatsapp' && ! $conversation->withinServiceWindow()) {
            return back()->with('error', 'Pasaron más de 24 h desde el último mensaje del cliente. WhatsApp solo permite enviar plantillas aprobadas.');
        }

        $body = trim((string) ($data['body'] ?? ''));
        $outgoing = [];
        if ($upload) {
            $fileMessage = $media->fromUpload($conversation, $upload, 'out', 'agente', null, $user->id);
            // Imagen, video y documento llevan el texto como pie de foto; el audio no admite texto
            if ($body !== '' && in_array($fileMessage->type, ['image', 'video', 'document'], true)) {
                $fileMessage->update(['body' => $body]);
                $body = '';
            }
            $outgoing[] = $fileMessage;
        }
        if ($body !== '') {
            $outgoing[] = $bot->storeOutbound($conversation, $body, 'agente', $user->id);
        }

        if ($contact->channel === 'whatsapp') {
            foreach ($outgoing as $message) {
                try {
                    $waId = $message->isMedia()
                        ? $wa->sendMedia($conversation->line, $contact->phone, $message)
                        : $wa->sendText($conversation->line, $contact->phone, $message->body);
                    $message->update(['wa_message_id' => $waId, 'status' => 'enviado']);
                } catch (\Throwable $e) {
                    $message->update(['status' => 'error', 'error' => $e->getMessage()]);
                    return back()->with('error', $e->getMessage());
                }
            }
        }

        // Si un humano responde, el bot se pausa en esta conversación
        $conversation->update(['bot_active' => false]);

        return back()->with('ok', 'Mensaje enviado. El bot quedó pausado en esta conversación.');
    }

    public function toggleBot(Request $request, Conversation $conversation)
    {
        abort_unless($this->canManage($request->user(), $conversation), 403);

        if ($conversation->bot_active) {
            $conversation->update(['bot_active' => false]);

            return back()->with('ok', 'Bot pausado: ahora atiende un humano.');
        }

        // Reactivar: cerrar el capítulo anterior y elegir con qué perfil sigue
        $data = $request->validate([
            'profile_id' => ['nullable', 'integer', 'exists:bot_profiles,id'],
            'outcome' => ['required', 'in:ganado,perdido,reclamo,observacion,abierto'],
        ], [
            'outcome.required' => 'Indica cómo terminó la atención.',
        ]);
        app(\App\Services\ChatbotService::class)->reactivate(
            $conversation,
            ! empty($data['profile_id']) ? \App\Models\BotProfile::find($data['profile_id']) : null,
            $data['outcome'] ?? null,
        );

        return back()->with('ok', 'Bot reactivado: atenderá los mensajes nuevos sin repetir lo anterior.');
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
