<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Definición por penales de un cruce de eliminatoria empatado. A diferencia
     * de los goles, no son eventos de jugador: se guardan en el partido.
     */
    public function up(): void
    {
        Schema::table('matches', function (Blueprint $table) {
            $table->unsignedSmallInteger('home_penalties')->nullable()->after('is_played');
            $table->unsignedSmallInteger('away_penalties')->nullable()->after('home_penalties');
        });
    }

    public function down(): void
    {
        Schema::table('matches', function (Blueprint $table) {
            $table->dropColumn(['home_penalties', 'away_penalties']);
        });
    }
};
