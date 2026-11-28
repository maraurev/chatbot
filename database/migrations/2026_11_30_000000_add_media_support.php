<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 2: multimedia.
 * - Los mensajes pueden ser texto, imagen, audio (nota de voz), video, documento o sticker.
 * - Las notas de voz e imágenes que envía el cliente se transcriben / describen con la IA.
 * - Archivos para que el bot los envíe (fichas técnicas, itinerarios, brochure...).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->string('type')->default('text')->after('user_id');   // text | image | audio | video | document | sticker
            $table->string('media_path')->nullable()->after('body');     // en storage/app/private
            $table->string('media_mime')->nullable()->after('media_path');
            $table->string('media_name')->nullable()->after('media_mime');
            $table->unsignedBigInteger('media_size')->nullable()->after('media_name');
            $table->string('media_wa_id')->nullable()->after('media_size'); // ID del archivo en WhatsApp (entrante)
            $table->text('transcript')->nullable()->after('media_wa_id');  // transcripción del audio / descripción de la imagen
            $table->text('media_error')->nullable()->after('transcript');
        });

        Schema::create('catalog_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('catalog_item_id')->nullable()->constrained()->cascadeOnDelete(); // null = archivo general de la empresa
            $table->string('title');
            $table->string('path');
            $table->string('mime');
            $table->string('original_name');
            $table->unsignedBigInteger('size')->default(0);
            $table->boolean('active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_files');
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn(['type', 'media_path', 'media_mime', 'media_name', 'media_size', 'media_wa_id', 'transcript', 'media_error']);
        });
    }
};
