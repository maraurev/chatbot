<?php

namespace App\Support;

use App\Models\Contact;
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

    /** Motivo de "no enviado" en palabras simples (los errores de Meta llegan en inglés). */
    public static function sendError(?string $raw): string
    {
        $raw = (string) $raw;
        $known = [
            '/session has expired|error validating access token|\(#190\)|invalid oauth|access token|authentication error|\(401\)/i' => 'El token de acceso de la línea venció o no es válido. Genera uno nuevo en Meta y pégalo en Líneas WhatsApp.',
            '/not in allowed list|131030/i' => 'Con el número de prueba de Meta solo se puede escribir a los números agregados como destinatarios.',
            '/re-?engagement|more than 24 hours|131047/i' => 'Pasaron más de 24 horas desde el último mensaje del cliente: WhatsApp solo permite enviar plantillas aprobadas.',
            '/payment|billing|131042/i' => 'Meta rechazó el envío por un problema de pago en la cuenta de WhatsApp Business.',
        ];
        foreach ($known as $pattern => $text) {
            if (preg_match($pattern, $raw)) {
                return $text;
            }
        }

        return $raw !== '' ? $raw : 'No se pudo enviar.';
    }

    /** Colores de la calificación de clientes (solo para el equipo). */
    public const RATING_TONES = ['bueno' => 'brand', 'regular' => 'pool', 'malo' => 'danger'];

    public static function ratings(): array
    {
        return collect(Contact::RATINGS)->map(fn ($label, $value) => [
            'value' => $value, 'label' => $label, 'tone' => self::RATING_TONES[$value],
        ])->values()->all();
    }

    /** Lo que el equipo ve del contacto en conversaciones y leads (con sus pestañas). */
    public static function client(Contact $c): array
    {
        $m = $c->clientMembership();

        return [
            'id' => $c->id,
            'name' => $c->name,
            'phone' => $c->phone,
            'isClient' => (bool) $m,
            'rating' => $m?->rating,
            'ratingLabel' => $m?->ratingLabel(),
            'ratingTone' => self::RATING_TONES[$m?->rating] ?? 'quiet',
            'notes' => $m?->notes,
            'since' => $m?->since?->format('d/m/Y'),
            'personalMode' => $c->personal_mode,
            'personalNote' => $c->personal_note,
            'memberships' => self::memberships($c),
        ];
    }

    /** Etiquetas de las pestañas donde está: [{typeId, label, rating, tone, notes}]. */
    public static function memberships(?Contact $c): array
    {
        if (! $c) {
            return [];
        }
        $c->loadMissing('memberships.type');

        return $c->memberships->sortBy(fn ($m) => [$m->type?->sort, $m->contact_type_id])->map(fn ($m) => [
            'id' => $m->id,
            'typeId' => $m->contact_type_id,
            'type' => $m->type?->name,
            'label' => $m->type?->singular(),
            'rating' => $m->rating,
            'ratingLabel' => $m->ratingLabel(),
            'tone' => self::RATING_TONES[$m->rating] ?? 'brand',
            'notes' => $m->notes,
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
            'tags' => self::memberships($l->contact),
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
            'error' => $m->status === 'error' ? self::sendError($m->error) : null,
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
            'personal' => (bool) $c->is_personal,
            'personalNote' => $c->is_personal ? $c->contact->personal_note : null,
            'tags' => self::memberships($c->contact),
        ];
    }
}
