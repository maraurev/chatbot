<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Lead extends Model
{
    protected $fillable = [
        'contact_id', 'whatsapp_line_id', 'bot_profile_id', 'assigned_user_id', 'taken_at',
        'name', 'interest', 'data', 'summary', 'status', 'notes',
    ];

    protected $casts = ['data' => 'array', 'taken_at' => 'datetime'];

    public const STATUSES = [
        'nuevo' => 'Nuevo',
        'en_proceso' => 'En proceso',
        'requiere_atencion' => 'Requiere atención',
        'ganado' => 'Ganado',
        'perdido' => 'Perdido',
    ];

    public const STATUS_COLORS = [
        'nuevo' => 'bg-blue-100 text-blue-800',
        'en_proceso' => 'bg-amber-100 text-amber-800',
        'requiere_atencion' => 'bg-red-100 text-red-800',
        'ganado' => 'bg-green-100 text-green-800',
        'perdido' => 'bg-gray-200 text-gray-700',
    ];

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(WhatsAppLine::class, 'whatsapp_line_id');
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(BotProfile::class, 'bot_profile_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    /** Conversación de este cliente en la línea del lead. */
    public function conversation(): ?Conversation
    {
        return Conversation::where('contact_id', $this->contact_id)
            ->where('whatsapp_line_id', $this->whatsapp_line_id)
            ->first();
    }

    public function isInPool(): bool
    {
        return $this->assigned_user_id === null;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusColor(): string
    {
        return self::STATUS_COLORS[$this->status] ?? 'bg-gray-100 text-gray-700';
    }

    /** Admin: todo. Vendedor: lo suyo + la bolsa de sus líneas. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isAdmin()) {
            return $query;
        }

        return $query->where(function ($q) use ($user) {
            $q->where('assigned_user_id', $user->id)
                ->orWhere(fn ($p) => $p->whereNull('assigned_user_id')->whereIn('whatsapp_line_id', $user->lineIds()));
        });
    }

    public function canBeSeenBy(User $user): bool
    {
        return $user->isAdmin()
            || (int) $this->assigned_user_id === (int) $user->id
            || ($this->assigned_user_id === null && in_array((int) $this->whatsapp_line_id, $user->lineIds(), true));
    }
}
