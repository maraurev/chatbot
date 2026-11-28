<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('usuario')->after('password'); // admin | usuario
            $table->json('permissions')->nullable()->after('role');        // módulos permitidos
            $table->boolean('active')->default(true)->after('permissions');
            $table->timestamp('last_login_at')->nullable()->after('active');
        });

        // Los usuarios que ya existían (el admin inicial) quedan como administradores
        DB::table('users')->update(['role' => 'admin']);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'permissions', 'active', 'last_login_at']);
        });
    }
};
