<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeadField extends Model
{
    protected $fillable = ['key', 'label', 'type', 'ai_hint', 'required', 'active', 'sort'];

    protected $casts = ['required' => 'boolean', 'active' => 'boolean'];

    public const TYPES = ['string' => 'Texto', 'number' => 'Número', 'date' => 'Fecha'];
}
