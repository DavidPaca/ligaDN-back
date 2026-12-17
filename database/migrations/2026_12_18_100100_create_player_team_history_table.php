<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // En qué equipos jugó cada persona y entre qué fechas. Sirve para ver deudas del ex equipo.
    public function up(): void
    {
        Schema::create('player_team_history', function (Blueprint $table) {
            $table->id('history_id');
            $table->unsignedBigInteger('person_id');
            $table->unsignedBigInteger('player_id')->nullable();
            $table->unsignedBigInteger('equipo_id');
            $table->date('from_date');
            $table->date('to_date')->nullable();           // nulo = sigue en ese equipo
            $table->string('reason', 30)->nullable();      // ALTA, TRASPASO, DESERCION, BAJA, MIGRACION
            $table->string('notes', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->index(['person_id', 'to_date']);
            $table->index('equipo_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('player_team_history');
    }
};
