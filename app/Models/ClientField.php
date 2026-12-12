<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Columna de la ficha del cliente (la define el administrador en Clientes › Columnas). */
class ClientField extends Model
{
    protected $fillable = ['label', 'key', 'type', 'options', 'visible_to_bot', 'sort'];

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

    public static function ordered()
    {
        return static::orderBy('sort')->orderBy('id')->get();
    }
}
