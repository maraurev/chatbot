<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Pestaña de contactos (Clientes, Proveedores…), con su propia tabla, columnas y gráficos. */
class ContactType extends Model
{
    protected $fillable = ['name', 'sort', 'charts', 'is_system'];

    protected $casts = ['charts' => 'array', 'is_system' => 'boolean'];

    /** Gráficos que se pueden elegir (además de uno por cada columna de tipo lista). */
    public const CHARTS = [
        'kpis' => 'Resumen (total, concretaron, recurrentes, pedidos por contacto)',
        'attentions' => 'Cómo terminaron sus atenciones',
        'ratings' => 'Calificación',
        'top' => 'Lo más pedido (por categoría del catálogo)',
    ];

    public function memberships(): HasMany
    {
        return $this->hasMany(ContactMembership::class);
    }

    public function fields(): HasMany
    {
        return $this->hasMany(ClientField::class)->orderBy('sort')->orderBy('id');
    }

    public static function ordered()
    {
        return static::orderBy('sort')->orderBy('id')->get();
    }

    /** La pestaña Clientes (la que reconoce el bot). */
    public static function clients(): self
    {
        return static::where('is_system', true)->orderBy('id')->first()
            ?? static::create(['name' => 'Clientes', 'sort' => 1, 'is_system' => true, 'charts' => ['kpis', 'attentions', 'ratings', 'top']]);
    }

    /** Nombre en singular para botones y etiquetas ("Proveedores" → "Proveedor"). */
    public function singular(): string
    {
        $n = $this->name;

        return match (true) {
            (bool) preg_match('/[rnld]es$/u', $n) => mb_substr($n, 0, -2), // Proveedores → Proveedor
            (bool) preg_match('/s$/u', $n) => mb_substr($n, 0, -1),        // Clientes → Cliente
            default => $n,
        };
    }
}
