<?php

namespace App\Support;

use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;

/** Convierte modelos en arreglos simples para las pantallas de React. */
class Present
{
    public static function statuses(): array
    {
        return collect(Lead::STATUSES)->map(fn ($label, $key) => [
            'value' => $key, 'label' => $label, 'color' => Lead::STATUS_COLORS[$key] ?? 'bg-raised text-muted',
        ])->values()->all();
    }

    public static function lead(Lead $l): array
    {
        return [
            'id' => $l->id,
            'name' => $l->name,
            'interest' => $l->interest,
            'summary' => $l->summary,
            'phone' => $l->contact?->phone,
            'test' => $l->contact?->channel === 'simulador',
            'line' => $l->line?->name,
            'lineId' => $l->whatsapp_line_id,
            'profile' => $l->profile?->name,
            'assignee' => $l->assignee?->name,
            'assigneeId' => $l->assigned_user_id,
            'status' => $l->status,
            'inPool' => $l->isInPool(),
            'data' => (object) ($l->data ?? []),
            'created' => $l->created_at?->format('d/m/Y H:i'),
            'ago' => $l->created_at?->diffForHumans(),
            'waiting' => $l->created_at?->diffForHumans(null, true),
            'late' => $l->created_at?->lt(now()->subMinutes(30)),
        ];
    }

    public static function message(Message $m): array
    {
        return [
            'id' => $m->id,
            'out' => $m->direction === 'out',
            'sender' => $m->sender,
            'userName' => $m->user?->name,
            'type' => $m->type ?? 'text',
            'body' => $m->body,
            'url' => $m->url(),
            'mediaName' => $m->media_name,
            'mediaSize' => $m->media_size ? Media::humanSize($m->media_size) : null,
            'mediaExt' => $m->media_name ? pathinfo($m->media_name, PATHINFO_EXTENSION) : null,
            'mediaError' => $m->media_error,
            'transcript' => $m->transcript,
            'error' => $m->status === 'error' ? ($m->error ?: 'No enviado') : null,
            'time' => $m->created_at?->format('d/m H:i'),
        ];
    }

    public static function conversationItem(Conversation $c): array
    {
        $last = $c->relationLoaded('messages') ? $c->messages->first() : null;

        return [
            'id' => $c->id,
            'name' => $c->contact->name ?: $c->contact->phone,
            'initial' => mb_strtoupper(mb_substr($c->contact->name ?: '#', 0, 1)),
            'phone' => $c->contact->phone,
            'when' => $c->last_message_at?->diffForHumans(null, true, true),
            'preview' => $last ? ($last->direction === 'out' ? 'Tú: ' : '') . $last->preview() : '',
            'line' => $c->line?->name,
            'assignee' => $c->assignee?->name,
            'inPool' => $c->isInPool(),
            'botActive' => (bool) $c->bot_active,
            'test' => $c->contact->channel === 'simulador',
        ];
    }
}
