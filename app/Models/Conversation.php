<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversation extends Model
{
    protected $fillable = ['contact_id', 'bot_active', 'last_message_at', 'last_inbound_at'];

    protected $casts = [
        'bot_active' => 'boolean',
        'last_message_at' => 'datetime',
        'last_inbound_at' => 'datetime',
    ];

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->orderBy('id');
    }

    /** WhatsApp solo permite mensajes libres dentro de las 24 h desde el último mensaje del cliente. */
    public function withinServiceWindow(): bool
    {
        return $this->last_inbound_at && $this->last_inbound_at->gt(now()->subHours(24));
    }
}
