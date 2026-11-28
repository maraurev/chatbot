<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    protected $fillable = ['conversation_id', 'direction', 'sender', 'user_id', 'body', 'wa_message_id', 'status', 'error'];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /** Asesor que escribió el mensaje desde el panel. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
