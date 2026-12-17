<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('playing_schedules', function (Blueprint $table) {
            $table->time('start_time')->nullable()->after('details');
        });
    }

    public function down(): void
    {
        Schema::table('playing_schedules', function (Blueprint $table) {
            $table->dropColumn('start_time');
        });
    }
};
