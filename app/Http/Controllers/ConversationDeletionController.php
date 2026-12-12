<?php

namespace App\Http\Controllers;

use App\Console\Commands\PurgeOldData;
use App\Models\Conversation;
use App\Models\ConversationDeletion;
use App\Models\Setting;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Eliminar conversaciones o leads (solo administradores), siempre con un motivo.
 * Conversación y leads van amarrados (ConversationRemover): se eliminan juntos y el bot atiende desde cero si vuelve.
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

    /** Eliminar la conversación y todos sus leads (van amarrados). */
    public function destroy(Request $request, Conversation $conversation, \App\Services\ConversationRemover $remover)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate(...self::reasonRules());

        $personal = $conversation->is_personal;
        $remover->remove($conversation->contact_id, $conversation->whatsapp_line_id, $data['reason'], $request->user());

        return redirect()->route('conversations.index', $personal ? ['filtro' => 'personales'] : [])
            ->with('ok', 'Conversación y leads eliminados. El motivo quedó en el historial de eliminadas.');
    }

    /** Eliminar un lead = eliminar también su conversación (y los demás leads de esa conversación). */
    public function destroyLead(Request $request, \App\Models\Lead $lead, \App\Services\ConversationRemover $remover)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate(...self::reasonRules());

        $remover->remove($lead->contact_id, $lead->whatsapp_line_id, $data['reason'], $request->user());

        return redirect()->route('leads.index')->with('ok', 'Lead y conversación eliminados. El motivo quedó en el historial de eliminadas.');
    }

    public static function reasonRules(): array
    {
        return [
            ['reason' => ['required', 'string', 'min:5', 'max:1000']],
            [
                'reason.required' => 'Escribe por qué lo eliminas.',
                'reason.min' => 'Explica un poco más el motivo (mínimo 5 caracteres).',
            ],
        ];
    }
}
