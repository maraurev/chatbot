<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ficha del cliente: columnas que define el administrador (RUC, correo, dirección, rubro…).
 * Los valores van en contacts.client_data: {clave: {v: valor, src: lead|chat|ia|manual}}.
 * Lo que escribe una persona (manual) nunca se sobrescribe con lo detectado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_fields', function (Blueprint $table) {
            $table->id();
            $table->string('label', 80);
            $table->string('key', 60)->unique();
            $table->string('type', 20)->default('text'); // text, number, date, email, phone, document, select
            $table->json('options')->nullable();          // para "select"
            $table->boolean('visible_to_bot')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::table('contacts', fn (Blueprint $table) => $table->json('client_data')->nullable());

        // Permiso por perfil: el bot ve la ficha completa del cliente (datos, pedidos y calificación)
        Schema::table('bot_profiles', fn (Blueprint $table) => $table->boolean('use_client_profile')->default(false));

        // Columnas de inicio (se pueden renombrar o borrar)
        DB::table('client_fields')->insert([
            ['label' => 'RUC / DNI', 'key' => 'ruc_dni', 'type' => 'document', 'visible_to_bot' => true, 'sort' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['label' => 'Correo', 'key' => 'correo', 'type' => 'email', 'visible_to_bot' => true, 'sort' => 2, 'created_at' => now(), 'updated_at' => now()],
        ]);

        // Completar la ficha de los clientes que ya existen (de sus pedidos y mensajes, sin IA)
        try {
            $profile = app(\App\Services\ClientProfile::class);
            \App\Models\Contact::where('is_client', true)->get()->each(fn ($c) => $profile->autofill($c));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function down(): void
    {
        Schema::table('bot_profiles', fn (Blueprint $table) => $table->dropColumn('use_client_profile'));
        Schema::table('contacts', fn (Blueprint $table) => $table->dropColumn('client_data'));
        Schema::dropIfExists('client_fields');
    }
};
