<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Un número de WhatsApp Business de la empresa. */
class WhatsAppLine extends Model
{
    use SoftDeletes;

    protected $table = 'whatsapp_lines';

    protected $fillable = ['name', 'display_phone', 'phone_number_id', 'access_token', 'bot_profile_id', 'returning_profile_id', 'bot_active', 'active'];

    protected $hidden = ['access_token'];

    protected $casts = [
        'access_token' => 'encrypted',
        'bot_active' => 'boolean',
        'active' => 'boolean',
    ];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(BotProfile::class, 'bot_profile_id');
    }

    /** Perfil para clientes que vuelven y al reactivar el bot (ej. postventa). Si no hay, el normal. */
    public function returningProfile(): BelongsTo
    {
        return $this->belongsTo(BotProfile::class, 'returning_profile_id');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'line_user', 'whatsapp_line_id', 'user_id');
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'whatsapp_line_id');
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class, 'whatsapp_line_id');
    }

    public function isConnected(): bool
    {
        return $this->phone_number_id && $this->access_token;
    }

    public function effectiveProfile(): ?BotProfile
    {
        return $this->profile ?? BotProfile::fallback();
    }

    public function label(): string
    {
        return $this->display_phone ? "{$this->name} · {$this->display_phone}" : $this->name;
    }
}
