<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Desactiva las fases repetidas (mismo 'details' que una de id menor) que no
     * usa ninguna competencia. Si una copia está en uso, se deja vigente.
     */
    public function up(): void
    {
        $this->copiasSinUso()->each(fn ($id) => DB::table('tournament_phases')
            ->where('tournament_phases_id', $id)
            ->update(['status' => 'E', 'updated_at' => now()]));
    }

    public function down(): void
    {
        $this->copiasSinUso()->each(fn ($id) => DB::table('tournament_phases')
            ->where('tournament_phases_id', $id)
            ->update(['status' => 'V', 'updated_at' => now()]));
    }

    private function copiasSinUso()
    {
        $enUso = DB::table('championship_categories')->distinct()->pluck('tournament_phases_id')->filter()->map(fn ($id) => (int) $id)->all();

        return DB::table('tournament_phases')
            ->orderBy('tournament_phases_id')
            ->get(['tournament_phases_id', 'details'])
            ->groupBy(fn ($fase) => mb_strtolower(trim($fase->details)))
            ->flatMap(fn ($grupo) => $grupo->slice(1)->pluck('tournament_phases_id'))
            ->map(fn ($id) => (int) $id)
            ->reject(fn ($id) => in_array($id, $enUso, true))
            ->values();
    }
};
