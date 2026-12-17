<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * CONTRATO-FIXTURE.md no tiene match_time: la hora sale de
     * playing_schedules.start_time a través de playing_schedule_id.
     */
    public function up(): void
    {
        Schema::table('matches', function (Blueprint $table) {
            $table->dropColumn('match_time');
        });
    }

    public function down(): void
    {
        Schema::table('matches', function (Blueprint $table) {
            $table->time('match_time')->nullable()->after('match_date');
        });
    }
};
