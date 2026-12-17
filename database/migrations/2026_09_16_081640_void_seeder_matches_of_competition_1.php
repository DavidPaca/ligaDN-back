<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Partidos de prueba del seeder en la competencia 1: sin fecha de fixture y con
     * equipos que ya no existen. Bloqueaban la generación del fixture real.
     */
    private const PARTIDOS = [1, 2];

    public function up(): void
    {
        $ids = $this->partidosDelSeeder('V');

        DB::table('match_details')->whereIn('match_id', $ids)->where('status', 'V')->update(['status' => 'E', 'updated_at' => now()]);
        DB::table('matches')->whereIn('match_id', $ids)->update(['status' => 'E', 'updated_at' => now()]);
    }

    public function down(): void
    {
        $ids = $this->partidosDelSeeder('E');

        DB::table('matches')->whereIn('match_id', $ids)->update(['status' => 'V', 'updated_at' => now()]);
        DB::table('match_details')->whereIn('match_id', $ids)->where('status', 'E')->update(['status' => 'V', 'updated_at' => now()]);
    }

    /**
     * Solo toca esos ids si siguen siendo los partidos del seeder: si alguien los
     * reutilizó (con fecha de fixture o ya jugados), no hace nada.
     */
    private function partidosDelSeeder(string $status): array
    {
        return DB::table('matches')
            ->whereIn('match_id', self::PARTIDOS)
            ->where('championship_category_id', 1)
            ->whereNull('round')
            ->where('is_played', false)
            ->where('status', $status)
            ->pluck('match_id')
            ->all();
    }
};
