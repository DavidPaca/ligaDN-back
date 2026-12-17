<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('tournament_phases', function (Blueprint $table) {
            $table->boolean('has_round_robin')->default(false)->after('description');
            $table->boolean('has_elimination')->default(false)->after('has_round_robin');
        });

        // Backfill desde el texto existente, que hasta ahora era la única fuente del formato
        DB::table('tournament_phases')
            ->where('details', 'like', '%Todos contra todos%')
            ->update(['has_round_robin' => true]);

        DB::table('tournament_phases')
            ->where('details', 'like', '%Eliminatoria%')
            ->update(['has_elimination' => true]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tournament_phases', function (Blueprint $table) {
            $table->dropColumn(['has_round_robin', 'has_elimination']);
        });
    }
};
