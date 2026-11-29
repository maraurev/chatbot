<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrivacidadTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_politica_de_privacidad_es_publica_y_usa_los_datos_de_la_empresa(): void
    {
        Setting::setMany(['company_name' => 'PDMaquinaria', 'company_email' => 'ventas@pdmaquinaria.pe']);

        $this->get('/privacidad')->assertOk()
            ->assertSee('Política de privacidad')
            ->assertSee('PDMaquinaria')
            ->assertSee('ventas@pdmaquinaria.pe')
            ->assertSee('Eliminar mis datos');
    }
}
