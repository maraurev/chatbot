<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KnowledgeEntry extends Model
{
    protected $fillable = ['title', 'content', 'active', 'sort'];

    protected $casts = ['active' => 'boolean'];
}
