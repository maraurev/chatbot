<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\ConversationDeletion;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Conversación y leads van amarrados: son la atención de un contacto en una línea.
 * Eliminar uno elimina el otro (mensajes, archivos y TODOS sus leads), y queda el motivo en el historial.
 * Si el contacto era cliente, también sale de la lista de clientes.
 */
class ConversationRemover
{
    /** Lo que se borraría (para avisar antes). */
    public function preview(int $contactId, ?int $lineId): array
    {
        $conversation = $this->conversation($contactId, $lineId);
        $leads = $this->leads($contactId, $lineId)->get(['status']);

        return [
            'messages' => $conversation ? $conversation->messages()->count() : 0,
            'leads' => $leads->count(),
            'won' => $leads->where('status', 'ganado')->count(),
            'hasConversation' => (bool) $conversation,
            'isClient' => (bool) Contact::whereKey($contactId)->value('is_client'),
            // Pestañas de las que saldrá (Clientes, Proveedores…)
            'lists' => \App\Models\ContactMembership::where('contact_id', $contactId)->with('type')->get()->map(fn ($m) => $m->type?->name)->filter()->values()->all(),
        ];
    }

    public function remove(int $contactId, ?int $lineId, string $reason, User $by): ConversationDeletion
    {
        $conversation = $this->conversation($contactId, $lineId)?->load('contact', 'line', 'assignee');
        $contact = $conversation?->contact ?? Contact::find($contactId);
        $leads = $this->leads($contactId, $lineId);
        $paths = $conversation ? $conversation->messages()->whereNotNull('media_path')->pluck('media_path')->all() : [];
        $lineName = $conversation?->line?->name ?? \App\Models\WhatsAppLine::withTrashed()->find($lineId)?->name;

        $record = DB::transaction(function () use ($conversation, $contact, $leads, $reason, $by, $lineName) {
            $lastLead = (clone $leads)->with('assignee')->latest('id')->first();
            $record = ConversationDeletion::create([
                'contact_name' => $contact?->name ?? $lastLead?->name,
                'phone' => $contact?->phone ?? '—',
                'line_name' => $lineName,
                'assignee_name' => $conversation?->assignee?->name ?? $lastLead?->assignee?->name,
                'messages_count' => $conversation ? $conversation->messages()->count() : 0,
                'leads_deleted' => (clone $leads)->count(),
                'was_client' => (bool) $contact?->is_client,
                'was_personal' => (bool) $conversation?->is_personal,
                'first_message_at' => $conversation?->messages()->min('created_at'),
                'last_message_at' => $conversation?->last_message_at,
                'reason' => trim($reason),
                'deleted_by' => $by->id,
                'deleted_by_name' => $by->name,
            ]);
            $leads->delete();
            // Sale de todas sus pestañas (Clientes, Proveedores…), con su calificación, notas y datos
            $contact?->memberships()->get()->each->delete();
            if ($conversation) {
                Message::where('conversation_id', $conversation->id)->delete();
                $conversation->delete();
            }

            return $record;
        });

        // Archivos al final: si algo falla arriba, no se pierden
        if ($paths) {
            Storage::disk('local')->delete($paths);
        }
        if ($conversation) {
            Storage::disk('local')->deleteDirectory("media/{$conversation->id}");
        }

        return $record;
    }

    private function conversation(int $contactId, ?int $lineId): ?Conversation
    {
        return Conversation::where('contact_id', $contactId)->where('whatsapp_line_id', $lineId)->first();
    }

    private function leads(int $contactId, ?int $lineId)
    {
        return Lead::where('contact_id', $contactId)->where('whatsapp_line_id', $lineId);
    }
}
