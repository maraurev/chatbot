<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CatalogItem extends Model
{
    protected $fillable = [
        'name', 'category', 'description', 'price', 'currency', 'price_unit',
        'specs', 'availability', 'active', 'sort',
    ];

    protected $casts = [
        'specs' => 'array',
        'active' => 'boolean',
        'price' => 'decimal:2',
    ];

    public function files(): HasMany
    {
        return $this->hasMany(CatalogFile::class)->orderBy('sort')->orderBy('id');
    }

    /** Texto compacto que se entrega a la IA. */
    public function toPromptLine(): string
    {
        $line = "- [ID {$this->id}] {$this->name}";
        if ($this->category) {
            $line .= " ({$this->category})";
        }
        if ($this->price !== null) {
            $line .= " | Precio: {$this->currency} " . number_format((float) $this->price, 2);
            if ($this->price_unit) {
                $line .= " {$this->price_unit}";
            }
        } else {
            $line .= ' | Precio: a consultar';
        }
        if ($this->availability) {
            $line .= " | Disponibilidad: {$this->availability}";
        }
        if ($this->description) {
            $line .= "\n  {$this->description}";
        }
        foreach ((array) $this->specs as $k => $v) {
            if ($v !== null && $v !== '') {
                $line .= "\n  · {$k}: {$v}";
            }
        }
        return $line;
    }
}
