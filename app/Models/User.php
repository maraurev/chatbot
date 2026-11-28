<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    /** Módulos del panel a los que se puede dar acceso. "Inicio" y "Mi perfil" son para todos. */
    public const MODULES = [
        'leads' => 'Leads',
        'conversations' => 'Conversaciones',
        'simulator' => 'Simulador',
        'catalog' => 'Catálogo',
        'knowledge' => 'Información',
        'profiles' => 'Perfiles de bot (instrucciones, campos del lead, plantillas)',
        'settings' => 'Configuración (empresa, bot, IA, WhatsApp)',
    ];

    public const ROLES = [
        'admin' => 'Administrador',
        'usuario' => 'Usuario',
    ];

    protected $fillable = ['name', 'email', 'password', 'role', 'permissions', 'active', 'last_login_at'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'permissions' => 'array',
            'active' => 'boolean',
        ];
    }

    private ?array $lineIdsCache = null;

    /** Líneas de WhatsApp que atiende este usuario. */
    public function lines(): BelongsToMany
    {
        return $this->belongsToMany(WhatsAppLine::class, 'line_user', 'user_id', 'whatsapp_line_id');
    }

    /** @return int[] */
    public function lineIds(): array
    {
        return $this->lineIdsCache ??= $this->lines()->pluck('whatsapp_lines.id')->map(fn ($id) => (int) $id)->all();
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /** El administrador accede a todo; "users" y "lines" son solo para administradores. */
    public function canAccess(string $module): bool
    {
        if ($this->isAdmin()) {
            return true;
        }
        if (in_array($module, ['users', 'lines'], true)) {
            return false;
        }

        return in_array($module, (array) $this->permissions, true);
    }

    public function roleLabel(): string
    {
        return self::ROLES[$this->role] ?? $this->role;
    }
}
