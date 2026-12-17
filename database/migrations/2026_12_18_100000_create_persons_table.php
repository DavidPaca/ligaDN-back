<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Una persona = un ser humano, registrado una sola vez por su cédula.
     * Puede ser jugador (players.person_id) y/o dirigente (team_leaders.person_id).
     */
    public function up(): void
    {
        Schema::create('persons', function (Blueprint $table) {
            $table->id('person_id');
            $table->char('document_type', 2)->default('CI'); // CI = cédula ecuatoriana, PA = pasaporte
            $table->string('ci', 20)->nullable()->unique();  // nulo solo en datos migrados sin cédula
            $table->string('names', 120);
            $table->string('last_names', 120)->nullable();
            $table->date('birthdate')->nullable();
            $table->char('gender', 1)->nullable();            // M / F
            $table->string('phone1', 15)->nullable();
            $table->string('phone2', 15)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('photo')->nullable();              // ruta relativa en el disco public
            $table->char('status', 2)->default('V');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('persons');
    }
};
