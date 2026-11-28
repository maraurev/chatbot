<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Configuración clave/valor (empresa, bot, IA, WhatsApp)
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->boolean('encrypted')->default(false);
            $table->timestamps();
        });

        // Catálogo genérico: máquinas, paquetes turísticos, productos, servicios...
        Schema::create('catalog_items', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('category')->nullable();
            $table->text('description')->nullable();
            $table->decimal('price', 12, 2)->nullable();
            $table->string('currency', 10)->default('PEN');
            $table->string('price_unit')->nullable();   // por día, por persona, por hora...
            $table->json('specs')->nullable();     // características libres clave => valor
            $table->string('availability')->nullable(); // disponible, a consultar, agotado...
            $table->boolean('active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        // Información adicional que el bot debe conocer (FAQ, políticas, formas de pago...)
        Schema::create('knowledge_entries', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('content');
            $table->boolean('active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        // Campos que el bot debe capturar en cada lead (configurables por rubro)
        Schema::create('lead_fields', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();          // ej. fecha_viaje
            $table->string('label');                  // ej. Fecha de viaje
            $table->string('type')->default('string');// string | number | date
            $table->string('ai_hint')->nullable();    // instrucción para la IA
            $table->boolean('required')->default(false);
            $table->boolean('active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->string('phone')->unique();
            $table->string('name')->nullable();
            $table->string('channel')->default('whatsapp'); // whatsapp | simulador
            $table->timestamps();
        });

        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->boolean('bot_active')->default(true);   // false = la atiende un humano
            $table->timestamp('last_message_at')->nullable();
            $table->timestamp('last_inbound_at')->nullable(); // para la ventana de 24 h
            $table->timestamps();
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->string('direction');      // in | out
            $table->string('sender');         // cliente | bot | agente
            $table->text('body');
            $table->string('wa_message_id')->nullable()->unique();
            $table->string('status')->nullable(); // enviado, error...
            $table->text('error')->nullable();
            $table->timestamps();
        });

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->string('name')->nullable();
            $table->string('interest')->nullable();
            $table->json('data')->nullable();          // valores de los campos configurables
            $table->text('summary')->nullable();       // resumen que genera la IA
            $table->string('status')->default('nuevo');
            $table->text('notes')->nullable();         // notas internas del equipo
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['leads', 'messages', 'conversations', 'contacts', 'lead_fields', 'knowledge_entries', 'catalog_items', 'settings'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
