<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dirigente (responsable) de un equipo. Una persona puede dirigir varios equipos
     * (por ejemplo Ciclón masculino y Ciclón femenino), pero solo juega en uno.
     */
    public function up(): void
    {
        Schema::create('team_leaders', function (Blueprint $table) {
            $table->id('team_leader_id');
            $table->unsignedBigInteger('person_id');
            $table->unsignedBigInteger('equipo_id');
            $table->date('from_date');
            $table->date('to_date')->nullable();
            $table->char('status', 2)->default('V');
            $table->timestamps();
            $table->index(['equipo_id', 'status']);
            $table->index('person_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('team_leaders');
    }
};
