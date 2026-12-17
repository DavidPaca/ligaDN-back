<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Deja una sola inscripción vigente (la más antigua) por equipo y unidad de
     * competencia; las copias pasan a 'E'. Vienen de antes de validar duplicados.
     */
    public function up(): void
    {
        $vigentes = DB::table('championship_teams')
            ->whereIn('status', ['A', 'I'])
            ->orderBy('championship_team_id')
            ->get(['championship_team_id', 'championship_category_id', 'equipo_id']);

        $duplicadas = $vigentes
            ->groupBy(fn ($fila) => $fila->championship_category_id . '-' . $fila->equipo_id)
            ->flatMap(fn ($grupo) => $grupo->slice(1)->pluck('championship_team_id'))
            ->values();

        if ($duplicadas->isNotEmpty()) {
            DB::table('championship_teams')
                ->whereIn('championship_team_id', $duplicadas)
                ->update(['status' => 'E', 'updated_at' => now()]);
        }
    }

    /**
     * Reactiva las copias. Desde que existe la validación de duplicados, una unidad
     * solo puede tener varias filas del mismo equipo por esta limpieza.
     */
    public function down(): void
    {
        $filas = DB::table('championship_teams')
            ->orderBy('championship_team_id')
            ->get(['championship_team_id', 'championship_category_id', 'equipo_id', 'status']);

        $copias = $filas
            ->groupBy(fn ($fila) => $fila->championship_category_id . '-' . $fila->equipo_id)
            ->filter(fn ($grupo) => $grupo->count() > 1)
            ->flatMap(fn ($grupo) => $grupo->slice(1)->where('status', 'E')->pluck('championship_team_id'))
            ->values();

        if ($copias->isNotEmpty()) {
            DB::table('championship_teams')
                ->whereIn('championship_team_id', $copias)
                ->update(['status' => 'A', 'updated_at' => now()]);
        }
    }
};
