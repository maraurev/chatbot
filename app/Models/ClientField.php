<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Columna de la ficha del cliente (la define el administrador en Clientes › Columnas). */
class ClientField extends Model
{
    protected $fillable = ['contact_type_id', 'label', 'key', 'type', 'options', 'visible_to_bot', 'sort'];

    protected $casts = ['options' => 'array', 'visible_to_bot' => 'boolean'];

    public const TYPES = [
        'text' => 'Texto',
        'number' => 'Número',
        'date' => 'Fecha',
        'email' => 'Correo',
        'phone' => 'Teléfono',
        'document' => 'RUC / DNI',
        'select' => 'Lista de opciones',
    ];

    /** Tipos que se reconocen solos en los mensajes (sin IA). */
    public const PATTERN_TYPES = ['email', 'document', 'phone'];

    /** Columnas de una pestaña (por defecto, Clientes). */
    public static function ordered(?int $typeId = null)
    {
        return static::where('contact_type_id', $typeId ?? ContactType::clients()->id)->orderBy('sort')->orderBy('id')->get();
    }

    public function type(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(ContactType::class, 'contact_type_id');
    }
}
