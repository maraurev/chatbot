<?php

namespace App\Tenancy;

use Illuminate\Database\Eloquent\Model;

/** Una empresa cliente de AndeanBot. Vive en la base central. */
class Tenant extends Model
{
    protected $connection = 'central';

    protected $fillable = ['slug', 'name', 'database', 'status', 'contact_email', 'notes'];

    public const STATUSES = ['active' => 'Activa', 'suspended' => 'Suspendida'];

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function domain(): string
    {
        return $this->slug . '.' . config('tenancy.central_domain');
    }

    public function url(string $path = '/'): string
    {
        $scheme = request()?->getScheme() ?? (str_starts_with((string) config('app.url'), 'https') ? 'https' : 'http');
        $port = request() && ! in_array(request()->getPort(), [80, 443], true) ? ':' . request()->getPort() : '';

        return "{$scheme}://{$this->domain()}{$port}" . $path;
    }
}
