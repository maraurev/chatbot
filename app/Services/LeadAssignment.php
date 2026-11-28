<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Lead;
use App\Models\User;

/**
 * Bolsa compartida: los leads nuevos de una línea no tienen dueño hasta que un asesor los "toma".
 * La toma es atómica: si dos asesores presionan "Tomar" a la vez, solo uno se lo queda.
 */
class LeadAssignment
{
    /** El asesor toma el cliente (conversación + leads abiertos de esa línea). */
    public function takeConversation(Conversation $conversation, User $user): bool
    {
        $taken = Conversation::whereKey($conversation->id)
            ->whereNull('assigned_user_id')
            ->update(['assigned_user_id' => $user->id]);

        if ($taken) {
            $this->leadsOf($conversation)->whereNull('assigned_user_id')
                ->update(['assigned_user_id' => $user->id, 'taken_at' => now()]);
        }

        return (bool) $taken;
    }

    public function takeLead(Lead $lead, User $user): bool
    {
        $conversation = $lead->conversation();
        if ($conversation) {
            return $this->takeConversation($conversation, $user);
        }

        return (bool) Lead::whereKey($lead->id)->whereNull('assigned_user_id')
            ->update(['assigned_user_id' => $user->id, 'taken_at' => now()]);
    }

    /** Solo admin: asigna a otro asesor (o devuelve a la bolsa con null). */
    public function assign(Conversation $conversation, ?User $user): void
    {
        $conversation->update(['assigned_user_id' => $user?->id]);
        $this->leadsOf($conversation)
            ->whereIn('status', ['nuevo', 'en_proceso', 'requiere_atencion'])
            ->update(['assigned_user_id' => $user?->id, 'taken_at' => $user ? now() : null]);
    }

    public function assignLead(Lead $lead, ?User $user): void
    {
        $conversation = $lead->conversation();
        if ($conversation) {
            $this->assign($conversation, $user);
        }
        $lead->update(['assigned_user_id' => $user?->id, 'taken_at' => $user ? now() : null]);
    }

    private function leadsOf(Conversation $conversation)
    {
        return Lead::where('contact_id', $conversation->contact_id)
            ->where('whatsapp_line_id', $conversation->whatsapp_line_id);
    }
}
