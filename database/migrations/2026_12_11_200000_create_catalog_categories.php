<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Categorías en árbol (categoría → subcategoría → …).
 * - path: ruta de IDs ("/3/12/40/") para encontrar toda una rama con un solo LIKE
 * - catalog_items.category_id es la categoría real; catalog_items.category guarda la ruta en texto
 *   ("Maquinaria > Excavadoras") para mostrarla y para las plantillas.
 * Las categorías de texto que ya existían pasan a ser categorías del árbol.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
            $t->string('name', 120);
            $t->string('description', 300)->nullable();   // pista corta para el bot
            $t->string('path', 500)->default('/');
            $t->unsignedTinyInteger('depth')->default(0);
            $t->integer('sort')->default(0);
            $t->timestamps();
            $t->index('path');
        });

        Schema::table('catalog_items', function (Blueprint $t) {
            $t->foreignId('category_id')->nullable()->after('category')->constrained('categories')->nullOnDelete();
        });

        // Categorías de texto existentes → árbol ("A > B" se convierte en A y su hija B)
        $cache = [];
        $resolve = function (string $label) use (&$cache) {
            $parentId = null;
            $path = '/';
            $depth = 0;
            foreach (array_filter(array_map('trim', explode('>', $label))) as $name) {
                $key = $parentId . '|' . mb_strtolower($name);
                if (! isset($cache[$key])) {
                    $id = DB::table('categories')->insertGetId(['parent_id' => $parentId, 'name' => $name, 'path' => '/', 'depth' => $depth, 'created_at' => now(), 'updated_at' => now()]);
                    DB::table('categories')->where('id', $id)->update(['path' => $path . $id . '/']);
                    $cache[$key] = [$id, $path . $id . '/'];
                }
                [$parentId, $path] = $cache[$key];
                $depth++;
            }
            return $parentId;
        };

        foreach (DB::table('catalog_items')->whereNotNull('category')->where('category', '!=', '')->get(['id', 'category']) as $item) {
            DB::table('catalog_items')->where('id', $item->id)->update(['category_id' => $resolve($item->category)]);
        }

        // Perfiles que usaban "solo algunas categorías" (por nombre) → por ID
        foreach (DB::table('bot_profiles')->where('catalog_mode', 'categories')->get(['id', 'catalog_categories']) as $p) {
            $names = (array) json_decode($p->catalog_categories ?? '[]', true);
            $ids = collect($names)->map(fn ($n) => is_numeric($n) ? (int) $n : $resolve((string) $n))->filter()->values()->all();
            DB::table('bot_profiles')->where('id', $p->id)->update(['catalog_categories' => json_encode($ids)]);
        }
    }

    public function down(): void
    {
        Schema::table('catalog_items', function (Blueprint $t) {
            $t->dropConstrainedForeignId('category_id');
        });
        Schema::dropIfExists('categories');
    }
};
