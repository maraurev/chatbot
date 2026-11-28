<?php

namespace Database\Seeders;

use App\Models\Setting;
use App\Models\User;
use App\Services\BusinessPresets;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => env('ADMIN_EMAIL', 'admin@admin.com')],
            ['name' => 'Administrador', 'password' => Hash::make(env('ADMIN_PASSWORD', 'admin123')), 'role' => 'admin', 'active' => true]        );

        Setting::setMany([
            'company_name' => 'Mi Empresa',
            'company_city' => 'Cusco, Perú',
            'bot_enabled' => '1',
            'bot_fallback_message' => 'Disculpa, tuve un problema técnico. Un asesor te responderá en breve.',
            'ai_base_url' => 'https://api.openai.com/v1',
            'ai_model' => 'gpt-4o-mini',
            'ai_temperature' => '0.4',
            'wa_api_version' => 'v21.0',
            'wa_verify_token' => 'mi_token_secreto_123',
        ]);

        // Plantilla inicial con datos de ejemplo (se puede cambiar desde el panel)
        BusinessPresets::apply('alquiler_maquinaria', true);
    }
}
