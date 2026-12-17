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
        Schema::table('championship_categories', function (Blueprint $table) {
            $table->boolean('two_legs')->default(false)->after('max_teams');
            $table->integer('qualifiers_count')->nullable()->after('two_legs');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('championship_categories', function (Blueprint $table) {
            $table->dropColumn(['two_legs', 'qualifiers_count']);
        });
    }
};
