<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Estado del usuario: V = vigente, E = eliminado (inactivo). Un usuario E no puede iniciar sesión.
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->char('status', 2)->default('V')->after('rol');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('status');
        });
    }
};
