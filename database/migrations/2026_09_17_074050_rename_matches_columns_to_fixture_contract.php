<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adopta los nombres de CONTRATO-FIXTURE.md: round->round_number, stage
     * regular/playoff->RE/EL, is_played(bool)->status_match(PR/AP/SU/JU), +leg.
     * Usa ALTER TABLE crudo porque el proyecto no tiene doctrine/dbal instalado
     * (Schema::renameColumn/Blueprint::change lo requieren en Laravel 10).
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE matches CHANGE round round_number INT UNSIGNED NULL');

        // Ensanchar antes de traducir los valores, y angostar después al char(2) final
        DB::statement("ALTER TABLE matches MODIFY stage VARCHAR(10) NOT NULL DEFAULT 'regular'");
        DB::table('matches')->where('stage', 'regular')->update(['stage' => 'RE']);
        DB::table('matches')->where('stage', 'playoff')->update(['stage' => 'EL']);
        DB::statement("ALTER TABLE matches MODIFY stage CHAR(2) NOT NULL DEFAULT 'RE'");

        Schema::table('matches', function (Blueprint $table) {
            $table->unsignedTinyInteger('leg')->default(1)->after('round_number');
            $table->char('status_match', 2)->default('PR')->after('stage');
        });

        DB::table('matches')->where('is_played', true)->update(['status_match' => 'JU']);

        Schema::table('matches', function (Blueprint $table) {
            $table->dropColumn('is_played');
            $table->index(['championship_category_id', 'stage', 'round_number'], 'matches_category_stage_round_idx');
        });
    }

    public function down(): void
    {
        Schema::table('matches', function (Blueprint $table) {
            $table->dropIndex('matches_category_stage_round_idx');
            $table->boolean('is_played')->default(false)->after('status_match');
        });

        DB::table('matches')->where('status_match', 'JU')->update(['is_played' => true]);

        Schema::table('matches', function (Blueprint $table) {
            $table->dropColumn(['leg', 'status_match']);
        });

        DB::statement("ALTER TABLE matches MODIFY stage VARCHAR(10) NOT NULL DEFAULT 'RE'");
        DB::table('matches')->where('stage', 'RE')->update(['stage' => 'regular']);
        DB::table('matches')->where('stage', 'EL')->update(['stage' => 'playoff']);
        DB::statement("ALTER TABLE matches MODIFY stage ENUM('regular','playoff') NOT NULL DEFAULT 'regular'");

        DB::statement('ALTER TABLE matches CHANGE round_number round INT UNSIGNED NULL');
    }
};
