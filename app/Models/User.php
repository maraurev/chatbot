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

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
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

    // ------------------------------------------------------------------ doble factor y sesiones

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret;
    }

    /** Valida un código de la app (una sola vez) o un código de recuperación (se consume). */
    public function verifyTwoFactor(string $code): bool
    {
        if (! $this->hasTwoFactor()) {
            return false;
        }
        $step = \App\Support\Totp::verify($this->two_factor_secret, $code, $this->two_factor_last_step);
        if ($step !== null) {
            $this->forceFill(['two_factor_last_step' => $step])->save();

            return true;
        }

        $hash = hash('sha256', strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code)));
        $codes = (array) $this->two_factor_recovery_codes;
        if (($i = array_search($hash, $codes, true)) !== false) {
            unset($codes[$i]);
            $this->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

            return true;
        }

        return false;
    }

    /** Genera códigos de recuperación nuevos; devuelve los visibles (se guardan solo cifrados con hash). */
    public function newRecoveryCodes(int $n = 8): array
    {
        $plain = collect(range(1, $n))->map(fn () => strtoupper(\Illuminate\Support\Str::random(5) . '-' . \Illuminate\Support\Str::random(5)))->all();
        $this->forceFill(['two_factor_recovery_codes' => array_map(fn ($c) => hash('sha256', str_replace('-', '', $c)), $plain)])->save();

        return $plain;
    }

    public function disableTwoFactor(): void
    {
        $this->forceFill([
            'two_factor_secret' => null, 'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null, 'two_factor_last_step' => null,
        ])->save();
    }

    /** Cierra todas las sesiones abiertas del usuario (en todos sus dispositivos). */
    public function logoutEverywhere(): void
    {
        $this->forceFill(['session_epoch' => $this->session_epoch + 1, 'remember_token' => \Illuminate\Support\Str::random(60)])->save();
        if (config('session.driver') === 'database') {
            \Illuminate\Support\Facades\DB::table(config('session.table', 'sessions'))->where('user_id', $this->id)->delete();
        }
    }
}
