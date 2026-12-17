<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Sin 'home_score'/'away_score': el resultado entra por Vocalía como eventos
     * GOL en match_details y el marcador se calcula. 'is_played' existe porque un
     * 0-0 sin eventos es indistinguible de un partido que no se jugó.
     */
    public function up(): void
    {
        Schema::table('matches', function (Blueprint $table) {
            $table->integer('round')->nullable()->after('championship_category_id');
            $table->enum('stage', ['regular', 'playoff'])->default('regular')->after('round');
            $table->string('round_name', 50)->nullable()->after('stage');
            $table->unsignedBigInteger('home_from_match_id')->nullable()->after('visitor_team_id');
            $table->unsignedBigInteger('away_from_match_id')->nullable()->after('home_from_match_id');
            $table->time('match_time')->nullable()->after('match_date');
            $table->boolean('is_played')->default(false)->after('observations');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('matches', function (Blueprint $table) {
            $table->dropColumn(['round', 'stage', 'round_name', 'home_from_match_id', 'away_from_match_id', 'match_time', 'is_played']);
        });
    }
};
