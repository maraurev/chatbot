<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pestañas de contactos (Clientes, Proveedores, Transportistas…), cada una con su propia tabla:
 * - contact_types: la pestaña (Clientes es la del sistema: se puede renombrar, no eliminar).
 * - contact_memberships: un contacto dentro de una pestaña, con su calificación, notas y datos propios.
 *   Un contacto puede estar en varias pestañas a la vez.
 * - client_fields.contact_type_id: cada pestaña tiene sus columnas.
 * Los clientes que ya existían pasan a la pestaña Clientes con sus datos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->unsignedInteger('sort')->default(0);
            $table->json('charts')->nullable();          // gráficos elegidos para la pestaña
            $table->boolean('is_system')->default(false); // Clientes: la que reconoce el bot
            $table->timestamps();
        });

        Schema::create('contact_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_type_id')->constrained('contact_types')->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained('contacts')->cascadeOnDelete();
            $table->string('rating', 20)->nullable();
            $table->text('notes')->nullable();
            $table->json('data')->nullable();             // {clave: {v, src}} de las columnas de esta pestaña
            $table->timestamp('since')->nullable();
            $table->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['contact_type_id', 'contact_id']);
        });

        Schema::table('client_fields', function (Blueprint $table) {
            $table->foreignId('contact_type_id')->nullable()->constrained('contact_types')->cascadeOnDelete();
        });

        // Pestaña Clientes + traspaso de lo que ya había
        $clients = DB::table('contact_types')->insertGetId([
            'name' => 'Clientes', 'sort' => 1, 'is_system' => true,
            'charts' => json_encode(['kpis', 'attentions', 'ratings', 'top']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('client_fields')->update(['contact_type_id' => $clients]);
        foreach (DB::table('contacts')->where('is_client', true)->get() as $c) {
            DB::table('contact_memberships')->insert([
                'contact_type_id' => $clients, 'contact_id' => $c->id,
                'rating' => $c->client_rating, 'notes' => $c->client_notes, 'data' => $c->client_data,
                'since' => $c->client_since ?? now(), 'marked_by' => $c->client_marked_by,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // La clave de una columna ya no es única en todo el sistema, sino dentro de su pestaña
        Schema::table('client_fields', function (Blueprint $table) {
            $table->dropUnique(['key']);
            $table->unique(['contact_type_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::table('client_fields', function (Blueprint $table) {
            $table->dropUnique(['contact_type_id', 'key']);
            $table->dropConstrainedForeignId('contact_type_id');
            $table->unique('key');
        });
        Schema::dropIfExists('contact_memberships');
        Schema::dropIfExists('contact_types');
    }
};
