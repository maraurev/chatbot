<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Contact extends Model
{
    protected $fillable = [
        'phone', 'name', 'channel',
        'is_client', 'client_rating', 'client_notes', 'client_since', 'client_marked_by',
        'personal_mode', 'personal_note', 'personal_lines', 'client_data',
    ];

    protected $casts = [
        'is_client' => 'boolean',
        'client_since' => 'datetime',
        'personal_lines' => 'array',
        'client_data' => 'array',
    ];

    /** Calificación que pone el equipo. La IA nunca la ve. */
    public const RATINGS = [
        'bueno' => 'Bueno',
        'regular' => 'Regular',
        'malo' => 'No recomendable',
    ];

    public const PERSONAL_MODES = [
        'silenciar' => 'Silenciar el bot',
        'ignorar' => 'Ignorar por completo',
    ];

    /** Un cliente puede escribir a varias líneas: una conversación por línea. */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    /** Pestañas en las que está (Clientes, Proveedores…). */
    public function memberships(): HasMany
    {
        return $this->hasMany(ContactMembership::class);
    }

    /** Su ficha en la pestaña Clientes (la que reconoce el bot), si es cliente. */
    public function clientMembership(): ?ContactMembership
    {
        $id = ContactType::clients()->id;

        return $this->relationLoaded('memberships')
            ? $this->memberships->firstWhere('contact_type_id', $id)
            : $this->memberships()->where('contact_type_id', $id)->first();
    }

    public function markedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_marked_by');
    }

    public function scopeClients(Builder $q): Builder
    {
        return $q->where('is_client', true);
    }

    public function scopePersonal(Builder $q): Builder
    {
        return $q->whereNotNull('personal_mode');
    }

    /** Modo personal que aplica a esta línea (silenciar | ignorar) o null si el bot lo atiende normal. */
    public function personalModeFor(?int $lineId): ?string
    {
        if (! $this->personal_mode) {
            return null;
        }
        $lines = $this->personal_lines;

        return ! $lines || ($lineId && in_array($lineId, array_map('intval', $lines), true)) ? $this->personal_mode : null;
    }

    /**
     * Correo y RUC/DNI que dio en sus leads (cada perfil puede llamar distinto a sus campos).
     * Toma el dato más reciente. Usa la relación leads si ya está cargada.
     */
    public function leadDetails(): array
    {
        $found = ['email' => null, 'document' => null];
        $leads = $this->relationLoaded('leads') ? $this->leads->sortByDesc('id') : $this->leads()->latest('id')->get(['id', 'data']);
        foreach ($leads as $lead) {
            foreach ((array) $lead->data as $key => $value) {
                $value = is_scalar($value) ? trim((string) $value) : '';
                if ($value === '') {
                    continue;
                }
                $key = mb_strtolower($key);
                if (! $found['email'] && (str_contains($value, '@') && preg_match('/correo|e-?mail|mail/', $key))) {
                    $found['email'] = $value;
                } elseif (! $found['document'] && preg_match('/(^|_)ruc($|_)|dni|documento|(^|_)doc($|_)|carnet/', $key)) {
                    $found['document'] = $value;
                }
            }
            if ($found['email'] && $found['document']) {
                break;
            }
        }

        return $found;
    }

    /** Marca (o desmarca) sus conversaciones como personales según las líneas elegidas. */
    public function syncPersonalConversations(): void
    {
        foreach ($this->conversations()->get() as $c) {
            $personal = $this->personalModeFor($c->whatsapp_line_id) !== null;
            if ($c->is_personal !== $personal) {
                $c->update(['is_personal' => $personal] + ($personal ? ['assigned_user_id' => null] : []));
            }
        }
    }

    public function isPersonal(): bool
    {
        return $this->personal_mode !== null;
    }

    /** Calificación como cliente (pestaña Clientes). */
    public function ratingLabel(): ?string
    {
        return $this->clientMembership()?->ratingLabel();
    }

    /** WhatsApp envía los números sin "+" ni espacios: guardamos igual para que coincidan. */
    public static function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);

        // Celular peruano escrito sin código de país (9 dígitos que empiezan con 9)
        return strlen($digits) === 9 && $digits[0] === '9' ? '51' . $digits : $digits;
    }
}
