<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Las líneas eliminadas quedan archivadas para no perder el historial de consumo de IA (cobro). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_lines', function (Blueprint $t) {
            $t->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_lines', function (Blueprint $t) {
            $t->dropSoftDeletes();
        });
    }
};
