<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Historial de conversaciones eliminadas: quién, cuándo y por qué.
 * Guarda una copia de los datos básicos (no los mensajes), porque la conversación ya no existe.
 * Se borra solo según Configuración › Limpieza.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversation_deletions', function (Blueprint $table) {
            $table->id();
            $table->string('contact_name')->nullable();
            $table->string('phone', 40);
            $table->string('line_name')->nullable();
            $table->string('assignee_name')->nullable();
            $table->unsignedInteger('messages_count')->default(0);
            $table->boolean('was_client')->default(false);
            $table->boolean('was_personal')->default(false);
            $table->timestamp('first_message_at')->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->text('reason');
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('deleted_by_name');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversation_deletions');
    }
};
