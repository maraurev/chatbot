<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversation extends Model
{
    protected $fillable = ['contact_id', 'whatsapp_line_id', 'assigned_user_id', 'bot_active', 'last_message_at', 'last_inbound_at', 'summary', 'summary_until_id', 'is_personal', 'context_from_id', 'context_lead_id', 'previous_context', 'bot_profile_id'];

    protected $casts = [
        'bot_active' => 'boolean',
        'is_personal' => 'boolean',
        'last_message_at' => 'datetime',
        'last_inbound_at' => 'datetime',
    ];

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(WhatsAppLine::class, 'whatsapp_line_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->orderBy('id');
    }

    /** Lead más reciente de este cliente en esta línea. */
    public function latestLead(): ?Lead
    {
        return Lead::where('contact_id', $this->contact_id)
            ->where('whatsapp_line_id', $this->whatsapp_line_id)
            ->latest('id')->first();
    }

    /** WhatsApp solo permite mensajes libres dentro de las 24 h desde el último mensaje del cliente. */
    public function withinServiceWindow(): bool
    {
        return $this->last_inbound_at && $this->last_inbound_at->gt(now()->subHours(24));
    }

    public function isInPool(): bool
    {
        return $this->assigned_user_id === null;
    }

    /** Admin: todo. Vendedor: lo suyo + la bolsa de sus líneas (nunca las personales). */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isAdmin()) {
            return $query;
        }

        return $query->where('is_personal', false)->where(function ($q) use ($user) {
            $q->where('assigned_user_id', $user->id)
                ->orWhere(fn ($p) => $p->whereNull('assigned_user_id')->whereIn('whatsapp_line_id', $user->lineIds()));
        });
    }

    /** Conversaciones de clientes/prospectos: sin las de familiares y conocidos. */
    public function scopeBusiness(Builder $query): Builder
    {
        return $query->where('is_personal', false);
    }

    public function canBeSeenBy(User $user): bool
    {
        if ($this->is_personal && ! $user->isAdmin()) {
            return false;
        }

        return $user->isAdmin()
            || (int) $this->assigned_user_id === (int) $user->id
            || ($this->assigned_user_id === null && in_array((int) $this->whatsapp_line_id, $user->lineIds(), true));
    }

    /** Perfil elegido para esta conversación (al reactivar o por ser cliente que vuelve). */
    public function profile(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(BotProfile::class, 'bot_profile_id');
    }

    /** Con qué perfil atiende el bot aquí: el elegido para la conversación o, si no, el de la línea. */
    public function effectiveProfile(): ?BotProfile
    {
        return $this->profile ?? $this->line?->effectiveProfile();
    }
}
