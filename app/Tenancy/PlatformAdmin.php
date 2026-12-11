<?php

namespace App\Tenancy;

use Illuminate\Foundation\Auth\User as Authenticatable;

/** Administrador de la plataforma AndeanBot (no de una empresa). */
class PlatformAdmin extends Authenticatable
{
    protected $connection = 'central';

    protected $fillable = ['name', 'email', 'password', 'last_login_at'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'last_login_at' => 'datetime'];
    }
}
