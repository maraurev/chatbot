<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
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
        'fields' => 'Campos del lead',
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

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /** El administrador accede a todo; el módulo "users" es solo para administradores. */
    public function canAccess(string $module): bool
    {
        if ($this->isAdmin()) {
            return true;
        }
        if ($module === 'users') {
            return false;
        }

        return in_array($module, (array) $this->permissions, true);
    }

    public function roleLabel(): string
    {
        return self::ROLES[$this->role] ?? $this->role;
    }
}
