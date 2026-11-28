<?php

namespace Database\Seeders;

use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsAppLine;
use App\Services\BusinessPresets;
use App\Services\TemplateManager;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(TemplateManager $templates): void
    {
        $admin = User::updateOrCreate(
            ['email' => env('ADMIN_EMAIL', 'admin@admin.com')],
            ['name' => 'Administrador', 'password' => Hash::make(env('ADMIN_PASSWORD', 'admin123')), 'role' => 'admin', 'active' => true]
        );

        Setting::setMany([
            'company_name' => 'Mi Empresa',
            'company_city' => 'Cusco, Perú',
            'company_business' => 'Alquiler de maquinaria pesada y equipos para construcción',
            'bot_enabled' => '1',
            'ai_base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai',
            'ai_model' => 'gemini-2.5-flash',
            'wa_api_version' => 'v21.0',
            'wa_verify_token' => 'mi_token_secreto_123',
        ]);

        // Perfil inicial desde una plantilla base (con datos de ejemplo) y una línea sin conectar
        if (! WhatsAppLine::exists()) {
            $profile = $templates->createProfile(BusinessPresets::data('alquiler_maquinaria'), 'Ventas', 'add');
            $line = WhatsAppLine::create(['name' => 'Línea 1', 'bot_profile_id' => $profile->id]);
            $line->users()->attach($admin->id);
        }
    }
}
