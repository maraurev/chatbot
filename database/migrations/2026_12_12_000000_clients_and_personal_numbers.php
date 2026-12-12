<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Clientes recurrentes y números personales, ambos sobre el contacto que ya existe (sin tablas duplicadas).
 * - Cliente: lo marca una persona tras atenderlo; calificación y notas solo para el equipo.
 * - Personal: familiares o conocidos que el bot no atiende (silenciar) o que se descartan (ignorar).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->boolean('is_client')->default(false)->index();
            $table->string('client_rating', 20)->nullable();   // bueno | regular | malo
            $table->text('client_notes')->nullable();
            $table->timestamp('client_since')->nullable();
            $table->foreignId('client_marked_by')->nullable()->constrained('users')->nullOnDelete();

            $table->string('personal_mode', 20)->nullable()->index(); // silenciar | ignorar
            $table->string('personal_note')->nullable();               // "Mamá", "Primo Luis"
            $table->json('personal_lines')->nullable();                // null = todas las líneas
        });

        // Copia por conversación (depende de la línea): filtra rápido la bandeja "Personales"
        Schema::table('conversations', function (Blueprint $table) {
            $table->boolean('is_personal')->default(false)->index();
        });
    }

    public function down(): void
    {
        Schema::table('conversations', fn (Blueprint $table) => $table->dropColumn('is_personal'));
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('client_marked_by');
            $table->dropColumn(['is_client', 'client_rating', 'client_notes', 'client_since', 'personal_mode', 'personal_note', 'personal_lines']);
        });
    }
};
