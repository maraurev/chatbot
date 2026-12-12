<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Registro de una conversación eliminada (el motivo lo escribe el administrador). */
class ConversationDeletion extends Model
{
    protected $fillable = [
        'contact_name', 'phone', 'line_name', 'assignee_name', 'messages_count', 'leads_deleted', 'was_client', 'was_personal',
        'first_message_at', 'last_message_at', 'reason', 'deleted_by', 'deleted_by_name',
    ];

    protected $casts = [
        'was_client' => 'boolean',
        'was_personal' => 'boolean',
        'first_message_at' => 'datetime',
        'last_message_at' => 'datetime',
    ];
}
