<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Ahorro de tokens y etiquetas del catálogo:
 * - tags + pivotes para ítems y archivos (filtro rápido en el panel y búsqueda del bot)
 * - catalog_items.search_text: texto normalizado (sin tildes, minúsculas) para buscar rápido
 * - conversations.summary: resumen de los mensajes antiguos, para no mandar todo el historial a la IA
 * - conversations.ai_tokens / ai_requests: consumo por conversación
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tags', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('color', 20)->default('slate');
            $t->timestamps();
        });

        Schema::create('catalog_item_tag', function (Blueprint $t) {
            $t->foreignId('catalog_item_id')->constrained()->cascadeOnDelete();
            $t->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $t->primary(['catalog_item_id', 'tag_id']);
        });

        Schema::create('catalog_file_tag', function (Blueprint $t) {
            $t->foreignId('catalog_file_id')->constrained()->cascadeOnDelete();
            $t->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $t->primary(['catalog_file_id', 'tag_id']);
        });

        Schema::table('catalog_items', function (Blueprint $t) {
            $t->text('search_text')->nullable();
        });

        Schema::table('conversations', function (Blueprint $t) {
            $t->text('summary')->nullable();
            $t->unsignedBigInteger('summary_until_id')->nullable();
            $t->unsignedInteger('ai_requests')->default(0);
            $t->unsignedBigInteger('ai_tokens')->default(0);
        });

        // Texto de búsqueda para los ítems que ya existen
        foreach (DB::table('catalog_items')->get() as $item) {
            $specs = json_decode($item->specs ?? '[]', true) ?: [];
            $text = implode(' ', [$item->name, $item->category, $item->description, implode(' ', array_keys($specs)), implode(' ', $specs)]);
            DB::table('catalog_items')->where('id', $item->id)->update(['search_text' => Str::lower(Str::ascii($text))]);
        }
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $t) {
            $t->dropColumn(['summary', 'summary_until_id', 'ai_requests', 'ai_tokens']);
        });
        Schema::table('catalog_items', function (Blueprint $t) {
            $t->dropColumn('search_text');
        });
        Schema::dropIfExists('catalog_file_tag');
        Schema::dropIfExists('catalog_item_tag');
        Schema::dropIfExists('tags');
    }
};
