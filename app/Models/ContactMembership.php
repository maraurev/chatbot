<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un contacto dentro de una pestaña: su calificación, notas y datos de las columnas de esa pestaña.
 * contacts.is_client se mantiene sincronizado (está en la pestaña Clientes) para el bot y la limpieza.
 */
class ContactMembership extends Model
{
    protected $fillable = ['contact_type_id', 'contact_id', 'rating', 'notes', 'data', 'since', 'marked_by'];

    protected $casts = ['data' => 'array', 'since' => 'datetime'];

    protected static function booted(): void
    {
        $sync = fn (self $m) => Contact::whereKey($m->contact_id)->update([
            'is_client' => static::where('contact_id', $m->contact_id)
                ->whereIn('contact_type_id', ContactType::where('is_system', true)->select('id'))->exists(),
        ]);
        static::saved($sync);
        static::deleted($sync);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(ContactType::class, 'contact_type_id');
    }

    public function markedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'marked_by');
    }

    public function ratingLabel(): ?string
    {
        return $this->rating ? (Contact::RATINGS[$this->rating] ?? $this->rating) : null;
    }
}
