<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Cuántos leads abiertos se borraron junto con la conversación (para que el bot empiece de cero). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversation_deletions', function (Blueprint $table) {
            $table->unsignedInteger('leads_deleted')->default(0)->after('messages_count');
        });
    }

    public function down(): void
    {
        Schema::table('conversation_deletions', fn (Blueprint $table) => $table->dropColumn('leads_deleted'));
    }
};
