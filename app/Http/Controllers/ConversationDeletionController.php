<?php

namespace App\Http\Controllers;

use App\Console\Commands\PurgeOldData;
use App\Models\Conversation;
use App\Models\ConversationDeletion;
use App\Models\Message;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

/**
 * Eliminar conversaciones (solo administradores), siempre con un motivo.
 * Se borran los mensajes y sus archivos. Por defecto también sus leads ABIERTOS en esa línea, para que el bot
 * lo atienda desde cero si vuelve a escribir; los leads ya cerrados (ganados/perdidos) se conservan siempre.
 * Queda un registro en el historial, que se limpia solo (Configuración › Limpieza).
 */
class ConversationDeletionController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403);

        $items = ConversationDeletion::query()
            ->when($request->q, fn ($q, $t) => $q->where(fn ($w) => $w->where('contact_name', 'like', "%{$t}%")->orWhere('phone', 'like', "%{$t}%")->orWhere('reason', 'like', "%{$t}%")))
            ->latest('id')->paginate(25)->withQueryString();

        $items->getCollection()->transform(fn (ConversationDeletion $d) => [
            'id' => $d->id,
            'contact' => $d->contact_name,
            'phone' => $d->phone,
            'line' => $d->line_name,
            'assignee' => $d->assignee_name,
            'messages' => $d->messages_count,
            'leadsDeleted' => $d->leads_deleted,
            'wasClient' => $d->was_client,
            'wasPersonal' => $d->was_personal,
            'period' => $d->first_message_at ? $d->first_message_at->format('d/m/Y') . ($d->last_message_at && ! $d->last_message_at->isSameDay($d->first_message_at) ? ' – ' . $d->last_message_at->format('d/m/Y') : '') : null,
            'reason' => $d->reason,
            'by' => $d->deleted_by_name,
            'when' => $d->created_at->format('d/m/Y H:i'),
            'ago' => $d->created_at->diffForHumans(),
        ]);

        return Inertia::render('Conversations/Deleted', [
            'items' => $items,
            'filters' => $request->only('q'),
            'retentionDays' => (int) Setting::get('retention_deletions_days', PurgeOldData::DEFAULT_DELETIONS_DAYS),
        ]);
    }

    public function destroy(Request $request, Conversation $conversation)
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'reset_leads' => ['sometimes', 'boolean'],
        ], [
            'reason.required' => 'Escribe por qué eliminas esta conversación.',
            'reason.min' => 'Explica un poco más el motivo (mínimo 5 caracteres).',
        ]);

        $conversation->load('contact', 'line', 'assignee');
        $personal = $conversation->is_personal;
        $paths = $conversation->messages()->whereNotNull('media_path')->pluck('media_path')->all();

        $openLeads = \App\Models\Lead::where('contact_id', $conversation->contact_id)
            ->where('whatsapp_line_id', $conversation->whatsapp_line_id)
            ->whereIn('status', \App\Services\ChatbotService::OPEN_STATUSES);
        $resetLeads = $request->boolean('reset_leads', true);

        DB::transaction(function () use ($conversation, $data, $request, $openLeads, $resetLeads) {
            $leadsDeleted = $resetLeads ? (clone $openLeads)->delete() : 0;
            ConversationDeletion::create([
                'contact_name' => $conversation->contact?->name,
                'phone' => $conversation->contact?->phone ?? '—',
                'line_name' => $conversation->line?->name,
                'assignee_name' => $conversation->assignee?->name,
                'messages_count' => $conversation->messages()->count(),
                'leads_deleted' => $leadsDeleted,
                'was_client' => (bool) $conversation->contact?->is_client,
                'was_personal' => (bool) $conversation->is_personal,
                'first_message_at' => $conversation->messages()->min('created_at'),
                'last_message_at' => $conversation->last_message_at,
                'reason' => trim($data['reason']),
                'deleted_by' => $request->user()->id,
                'deleted_by_name' => $request->user()->name,
            ]);
            Message::where('conversation_id', $conversation->id)->delete();
            $conversation->delete();
        });

        // Archivos fuera de la transacción: si algo falla arriba, no se pierden
        if ($paths) {
            Storage::disk('local')->delete($paths);
        }
        Storage::disk('local')->deleteDirectory("media/{$conversation->id}");

        return redirect()->route('conversations.index', $personal ? ['filtro' => 'personales'] : [])
            ->with('ok', 'Conversación eliminada. El motivo quedó en el historial de eliminadas.' . ($resetLeads ? ' Si vuelve a escribir, el bot lo atenderá desde cero.' : ''));
    }
}
