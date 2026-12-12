<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reactivar el bot = cerrar el capítulo anterior:
 * - conversations.context_from_id: el bot solo lee mensajes posteriores a este (ahorra tokens y no se confunde).
 * - conversations.previous_context: nota corta de cómo terminó la atención anterior.
 * - conversations.bot_profile_id: perfil elegido para esta conversación (si no, el de la línea).
 * - whatsapp_lines.returning_profile_id: perfil para clientes que vuelven / al reactivar (ej. postventa).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->unsignedBigInteger('context_from_id')->nullable();
            $table->text('previous_context')->nullable();
            $table->foreignId('bot_profile_id')->nullable()->constrained('bot_profiles')->nullOnDelete();
        });
        Schema::table('whatsapp_lines', function (Blueprint $table) {
            $table->foreignId('returning_profile_id')->nullable()->constrained('bot_profiles')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bot_profile_id');
            $table->dropColumn(['context_from_id', 'previous_context']);
        });
        Schema::table('whatsapp_lines', fn (Blueprint $table) => $table->dropConstrainedForeignId('returning_profile_id'));
    }
};
