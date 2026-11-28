<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 1: varias líneas de WhatsApp, perfiles de bot, bolsa de leads y consumo de IA.
 * Convierte la configuración actual en el perfil "Principal" y el número actual en la "Línea 1",
 * sin perder conversaciones ni leads.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---------------------------------------------------------------- perfiles de bot
        Schema::create('bot_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('tone')->nullable();
            $table->text('welcome')->nullable();
            $table->text('instructions')->nullable();
            $table->text('fallback_message')->nullable();
            $table->string('catalog_mode')->default('all');      // all | categories | none
            $table->json('catalog_categories')->nullable();
            $table->string('knowledge_mode')->default('all');    // all | selected | none
            $table->json('knowledge_ids')->nullable();
            $table->timestamps();
        });

        Schema::create('profile_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bot_profile_id')->constrained()->cascadeOnDelete();
            $table->string('key');
            $table->string('label');
            $table->string('type')->default('string');
            $table->string('ai_hint')->nullable();
            $table->boolean('required')->default(false);
            $table->boolean('active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
            $table->unique(['bot_profile_id', 'key']);
        });

        // ---------------------------------------------------------------- líneas de WhatsApp
        Schema::create('whatsapp_lines', function (Blueprint $table) {
            $table->id();
            $table->string('name');                                  // Ventas 1, Soporte, Reclamos...
            $table->string('display_phone')->nullable();             // +51 984 000 000
            $table->string('phone_number_id')->nullable()->unique(); // de Meta
            $table->text('access_token')->nullable();                // cifrado
            $table->foreignId('bot_profile_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('bot_active')->default(true);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('line_user', function (Blueprint $table) {
            $table->foreignId('whatsapp_line_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['whatsapp_line_id', 'user_id']);
        });

        // ---------------------------------------------------------------- relación con lo existente
        Schema::table('conversations', function (Blueprint $table) {
            $table->foreignId('whatsapp_line_id')->nullable()->after('contact_id')->constrained()->nullOnDelete();
            $table->foreignId('assigned_user_id')->nullable()->after('whatsapp_line_id')->constrained('users')->nullOnDelete();
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->foreignId('whatsapp_line_id')->nullable()->after('contact_id')->constrained()->nullOnDelete();
            $table->foreignId('bot_profile_id')->nullable()->after('whatsapp_line_id')->constrained()->nullOnDelete();
            $table->foreignId('assigned_user_id')->nullable()->after('bot_profile_id')->constrained('users')->nullOnDelete();
            $table->timestamp('taken_at')->nullable()->after('assigned_user_id');
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('sender')->constrained()->nullOnDelete(); // quién escribió (asesor)
        });

        // ---------------------------------------------------------------- consumo de IA (para cobrar el servicio)
        Schema::create('ai_usages', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->foreignId('whatsapp_line_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('requests')->default(0);
            $table->unsignedBigInteger('prompt_tokens')->default(0);
            $table->unsignedBigInteger('completion_tokens')->default(0);
            $table->unsignedBigInteger('total_tokens')->default(0);
            $table->timestamps();
            $table->unique(['date', 'whatsapp_line_id']);
        });

        $this->migrateExistingData();

        Schema::dropIfExists('lead_fields');
    }

    private function migrateExistingData(): void
    {
        // Instalación nueva (sin usuarios ni configuración): no hay nada que convertir, lo crea el seeder
        if (! DB::table('users')->exists() && ! DB::table('settings')->exists()) {
            return;
        }

        $setting = fn (string $key) => DB::table('settings')->where('key', $key)->value('value');
        $now = now();

        // Perfil "Principal" con la configuración actual del bot
        $profileId = DB::table('bot_profiles')->insertGetId([
            'name' => 'Principal',
            'description' => 'Creado automáticamente con la configuración que tenías antes de las líneas.',
            'tone' => $setting('bot_tone'),
            'welcome' => $setting('bot_welcome'),
            'instructions' => $setting('bot_instructions'),
            'fallback_message' => $setting('bot_fallback_message'),
            'catalog_mode' => 'all',
            'knowledge_mode' => 'all',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if (Schema::hasTable('lead_fields')) {
            foreach (DB::table('lead_fields')->orderBy('sort')->get() as $f) {
                DB::table('profile_fields')->insert([
                    'bot_profile_id' => $profileId,
                    'key' => $f->key, 'label' => $f->label, 'type' => $f->type, 'ai_hint' => $f->ai_hint,
                    'required' => $f->required, 'active' => $f->active, 'sort' => $f->sort,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        // "Línea 1" con el número que estaba en Configuración → WhatsApp.
        // El token ya está cifrado con el mismo formato que usa el cast "encrypted", se copia tal cual.
        $lineId = DB::table('whatsapp_lines')->insertGetId([
            'name' => 'Línea 1',
            'phone_number_id' => $setting('wa_phone_number_id') ?: null,
            'access_token' => DB::table('settings')->where('key', 'wa_access_token')->value('value') ?: null,
            'bot_profile_id' => $profileId,
            'bot_active' => true,
            'active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        foreach (DB::table('users')->pluck('id') as $userId) {
            DB::table('line_user')->insert(['whatsapp_line_id' => $lineId, 'user_id' => $userId]);
        }

        DB::table('conversations')->update(['whatsapp_line_id' => $lineId]);
        DB::table('leads')->update(['whatsapp_line_id' => $lineId, 'bot_profile_id' => $profileId]);

        // Los leads de prueba del simulador quedan asignados a quien los generó (no ensucian la bolsa)
        foreach (DB::table('contacts')->where('phone', 'like', 'SIM-%')->get() as $c) {
            $userId = (int) substr($c->phone, 4);
            if (DB::table('users')->where('id', $userId)->exists()) {
                DB::table('leads')->where('contact_id', $c->id)->update(['assigned_user_id' => $userId]);
                DB::table('conversations')->where('contact_id', $c->id)->update(['assigned_user_id' => $userId]);
            }
        }

        // El permiso "Campos del lead" pasa a ser "Perfiles de bot"
        foreach (DB::table('users')->whereNotNull('permissions')->get(['id', 'permissions']) as $u) {
            $perms = json_decode($u->permissions, true) ?: [];
            if (in_array('fields', $perms, true)) {
                $perms = array_values(array_unique(array_merge(array_diff($perms, ['fields']), ['profiles'])));
                DB::table('users')->where('id', $u->id)->update(['permissions' => json_encode($perms)]);
            }
        }

        // Ajustes que ahora viven en el perfil o en la línea
        DB::table('settings')->whereIn('key', [
            'bot_tone', 'bot_welcome', 'bot_instructions', 'bot_fallback_message', 'wa_phone_number_id', 'wa_access_token',
        ])->delete();
        Cache::forget('settings.all');
    }

    public function down(): void
    {
        Schema::create('lead_fields', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('label');
            $table->string('type')->default('string');
            $table->string('ai_hint')->nullable();
            $table->boolean('required')->default(false);
            $table->boolean('active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::dropIfExists('ai_usages');
        Schema::table('messages', fn (Blueprint $t) => $t->dropConstrainedForeignId('user_id'));
        Schema::table('leads', function (Blueprint $t) {
            $t->dropConstrainedForeignId('assigned_user_id');
            $t->dropConstrainedForeignId('bot_profile_id');
            $t->dropConstrainedForeignId('whatsapp_line_id');
            $t->dropColumn('taken_at');
        });
        Schema::table('conversations', function (Blueprint $t) {
            $t->dropConstrainedForeignId('assigned_user_id');
            $t->dropConstrainedForeignId('whatsapp_line_id');
        });
        Schema::dropIfExists('line_user');
        Schema::dropIfExists('whatsapp_lines');
        Schema::dropIfExists('profile_fields');
        Schema::dropIfExists('bot_profiles');
    }
};
