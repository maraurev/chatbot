<?php

namespace App\Models;

use App\Support\Media;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    protected $fillable = [
        'conversation_id', 'direction', 'sender', 'user_id', 'type', 'body',
        'media_path', 'media_mime', 'media_name', 'media_size', 'media_wa_id', 'transcript', 'media_error',
        'wa_message_id', 'status', 'error',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /** Asesor que escribió el mensaje desde el panel. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isMedia(): bool
    {
        return ($this->type ?? 'text') !== 'text';
    }

    public function hasFile(): bool
    {
        return (bool) $this->media_path;
    }

    /** Media entrante que todavía no se descargó ni procesó. */
    public function needsProcessing(): bool
    {
        return $this->direction === 'in' && $this->isMedia() && ! $this->media_path && ! $this->media_error && $this->media_wa_id;
    }

    /** Cómo ve la IA este mensaje (el audio llega transcrito y la imagen descrita). */
    public function forAi(): string
    {
        $caption = trim((string) $this->body);
        $withCaption = fn (string $s) => $caption !== '' ? "{$s} Texto que lo acompaña: {$caption}" : $s;

        if ($this->direction === 'out' && $this->isMedia()) {
            return "[Enviaste el archivo: {$this->media_name}]" . ($caption !== '' ? " {$caption}" : '');
        }

        return match ($this->type ?? 'text') {
            'audio' => $this->transcript
                ? "[Nota de voz del cliente] Transcripción: {$this->transcript}"
                : '[Nota de voz del cliente que no se pudo escuchar. Pídele amablemente que la repita o la escriba.]',
            'image' => $withCaption($this->transcript
                ? "[Imagen del cliente] Descripción: {$this->transcript}"
                : '[Imagen del cliente que no se pudo ver.]'),
            'document' => $withCaption("[El cliente envió el documento: {$this->media_name}]"),
            'video' => $withCaption('[El cliente envió un video. Aún no puedes verlo; si es necesario, pídele que describa lo que muestra.]'),
            'sticker' => '[El cliente envió un sticker]',
            default => (string) $this->body,
        };
    }

    /** Texto corto para listas (última línea de la conversación). */
    public function preview(): string
    {
        if (! $this->isMedia()) {
            return (string) $this->body;
        }
        $label = match ($this->type) {
            'audio' => 'Nota de voz',
            'image' => 'Imagen',
            'video' => 'Video',
            'sticker' => 'Sticker',
            default => $this->media_name ?: 'Documento',
        };

        return Media::icon($this->type) . ' ' . $label . (trim((string) $this->body) !== '' ? ': ' . $this->body : '');
    }

    public function url(): ?string
    {
        return $this->media_path ? route('media.show', $this) : null;
    }
}
