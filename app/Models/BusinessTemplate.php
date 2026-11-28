<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BusinessTemplate extends Model
{
    protected $fillable = ['name', 'description', 'data', 'created_by'];

    protected $casts = ['data' => 'array'];

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function fieldLabels(): string
    {
        return collect($this->data['fields'] ?? [])->pluck('label')->implode(', ');
    }

    public function itemsCount(): int
    {
        return count($this->data['items'] ?? []);
    }

    public function knowledgeCount(): int
    {
        return count($this->data['knowledge'] ?? []);
    }

    public function hasCatalog(): bool
    {
        return $this->itemsCount() > 0 || $this->knowledgeCount() > 0;
    }
}
