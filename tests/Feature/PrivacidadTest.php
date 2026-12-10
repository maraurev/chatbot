<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrivacidadTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_politica_es_publica_y_es_de_la_plataforma_no_de_la_empresa(): void
    {
        Setting::setMany(['company_name' => 'PDMaquinaria']);

        $this->get('/privacidad')->assertOk()
            ->assertInertia(fn ($page) => $page->component('Legal/Privacy')
                ->where('platform.legal_name', 'AndeanBot E.I.R.L.')
                ->where('platform.email', 'admin@andeanbot.com')
                ->where('platform.name', 'AndeanBot'));
    }
}
