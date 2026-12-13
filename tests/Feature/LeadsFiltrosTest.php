<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Lead;
use App\Models\User;
use App\Models\WhatsAppLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Leads: elegir varios estados con botones (y cuántos hay de cada uno). */
class LeadsFiltrosTest extends TestCase
{
    use RefreshDatabase;

    public function test_varios_estados_a_la_vez_y_conteo_por_estado(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@admin.com')->first();
        $line = WhatsAppLine::first();
        foreach (['ganado', 'ganado', 'requiere_atencion', 'perdido', 'nuevo'] as $i => $status) {
            $c = Contact::create(['phone' => '5190000000' . $i]);
            Lead::create(['contact_id' => $c->id, 'whatsapp_line_id' => $line->id, 'status' => $status, 'bot_profile_id' => $line->bot_profile_id]);
        }

        $this->actingAs($admin)->get('/leads?perfil=todos&status=requiere_atencion,ganado')
            ->assertInertia(fn (Assert $p) => $p
                ->where('leads.total', 3)
                ->where('statusCounts.ganado', 2)
                ->where('statusCounts.perdido', 1)
                ->where('filters.status', 'requiere_atencion,ganado'));

        // Un estado que no existe se ignora
        $this->actingAs($admin)->get('/leads?perfil=todos&status=inventado')->assertInertia(fn (Assert $p) => $p->where('leads.total', 5));

        $csv = $this->actingAs($admin)->get('/leads/exportar?perfil=todos&status=perdido,nuevo')->streamedContent();
        $this->assertSame(3, substr_count($csv, "\n"), 'Cabecera + 2 filas');
    }
}
