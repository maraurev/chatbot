<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Lead extends Model
{
    protected $fillable = [
        'contact_id', 'whatsapp_line_id', 'bot_profile_id', 'assigned_user_id', 'taken_at',
        'name', 'interest', 'data', 'summary', 'status', 'notes', 'category_id', 'catalog_item_id',
    ];

    protected $casts = ['data' => 'array', 'taken_at' => 'datetime'];

    public const STATUSES = [
        'nuevo' => 'Nuevo',
        'en_proceso' => 'En proceso',
        'requiere_atencion' => 'Requiere atención',
        'ganado' => 'Ganado',
        'perdido' => 'Perdido',
        // Atenciones cerradas que no son una venta (se registran al reactivar el bot)
        'reclamo' => 'Reclamo',
        'observacion' => 'Observación',
    ];

    /** Cómo puede terminar una atención (lo pregunta el panel al reactivar el bot). */
    public const OUTCOMES = [
        'ganado' => 'se concretó',
        'perdido' => 'no se concretó',
        'reclamo' => 'fue un reclamo',
        'observacion' => 'fue una observación',
    ];

    public const STATUS_COLORS = [
        'nuevo' => 'bg-sky-100 text-sky-800 dark:bg-sky-400/15 dark:text-sky-300',
        'en_proceso' => 'bg-violet-100 text-violet-800 dark:bg-violet-400/15 dark:text-violet-300',
        'requiere_atencion' => 'bg-danger-soft text-danger',
        'ganado' => 'bg-brand-soft text-brand',
        'perdido' => 'bg-raised text-muted',
        'reclamo' => 'bg-orange-100 text-orange-800 dark:bg-orange-400/15 dark:text-orange-300',
        'observacion' => 'bg-slate-200 text-slate-700 dark:bg-slate-400/15 dark:text-slate-300',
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
        return self::STATUS_COLORS[$this->status] ?? 'bg-raised text-muted';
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

    /** Categoría del catálogo de lo que pidió (la anota el bot). */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function catalogItem(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class);
    }
}
