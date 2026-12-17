<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('standings_adjustments', function (Blueprint $table) {
            $table->id('standings_adjustment_id');
            $table->unsignedBigInteger('championship_category_id');
            $table->unsignedBigInteger('equipo_id');
            $table->integer('points');
            $table->string('reason');
            $table->unsignedBigInteger('applied_by')->nullable();
            $table->char('status', 2)->default('V');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('standings_adjustments');
    }
};
