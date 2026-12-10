<?php

namespace App\Models;

use App\Support\Media;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Archivo que el bot puede enviar: ficha técnica, itinerario, brochure, lista de precios... */
class CatalogFile extends Model
{
    protected $fillable = ['catalog_item_id', 'title', 'path', 'mime', 'original_name', 'size', 'active', 'sort'];

    protected $casts = ['active' => 'boolean'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class, 'catalog_item_id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class)->orderBy('name');
    }

    public function kind(): string
    {
        return Media::kind($this->mime);
    }

    public function toPromptLine(): string
    {
        $about = $this->item ? " — de: {$this->item->name}" : ' — información general de la empresa';
        $type = strtoupper(pathinfo($this->original_name, PATHINFO_EXTENSION) ?: $this->kind());

        return "- [Archivo {$this->id}] {$this->title}{$about} ({$type})";
    }
}
