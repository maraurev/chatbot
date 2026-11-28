<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Dato que el bot debe capturar en los leads de un perfil. */
class ProfileField extends Model
{
    protected $fillable = ['bot_profile_id', 'key', 'label', 'type', 'ai_hint', 'required', 'active', 'sort'];

    protected $casts = ['required' => 'boolean', 'active' => 'boolean'];

    public const TYPES = ['string' => 'Texto', 'number' => 'Número', 'date' => 'Fecha'];

    /** Claves que usa el bot internamente y no pueden ser campos. */
    public const RESERVED = ['nombre', 'interes', 'resumen'];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(BotProfile::class, 'bot_profile_id');
    }
}
