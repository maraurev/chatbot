<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Lead extends Model
{
    protected $fillable = ['contact_id', 'name', 'interest', 'data', 'summary', 'status', 'notes'];

    protected $casts = ['data' => 'array'];

    public const STATUSES = [
        'nuevo' => 'Nuevo',
        'en_proceso' => 'En proceso',
        'requiere_atencion' => 'Requiere atención',
        'ganado' => 'Ganado',
        'perdido' => 'Perdido',
    ];

    public const STATUS_COLORS = [
        'nuevo' => 'bg-blue-100 text-blue-800',
        'en_proceso' => 'bg-amber-100 text-amber-800',
        'requiere_atencion' => 'bg-red-100 text-red-800',
        'ganado' => 'bg-green-100 text-green-800',
        'perdido' => 'bg-gray-200 text-gray-700',
    ];

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusColor(): string
    {
        return self::STATUS_COLORS[$this->status] ?? 'bg-gray-100 text-gray-700';
    }
}
