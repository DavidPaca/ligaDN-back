<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Desactiva las filas repetidas (mismo contenido que una de id menor) de los
     * catálogos que nada referencia. Vienen de correr el seeder dos veces.
     */
    public function up(): void
    {
        foreach ($this->copiasSinUso() as $tabla => $ids) {
            [, $pk] = $this->catalogos()[$tabla];
            DB::table($tabla)->whereIn($pk, $ids)->where('status', 'V')->update(['status' => 'E', 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        foreach ($this->copiasSinUso() as $tabla => $ids) {
            [, $pk] = $this->catalogos()[$tabla];
            DB::table($tabla)->whereIn($pk, $ids)->where('status', 'E')->update(['status' => 'V', 'updated_at' => now()]);
        }
    }

    /**
     * tabla => [columnas que definen el contenido, clave primaria, referencias [tabla, columna]]
     * Los roles no tienen referencias por id: users.rol guarda el nombre.
     */
    private function catalogos(): array
    {
        return [
            'rols'              => [['name', 'description'], 'rol_id', []],
            'vocalias'          => [['details', 'description', 'price', 'date_vacalia'], 'vocalia_id', [['matches', 'vocalia_id']]],
            'playing_schedules' => [['details', 'description'], 'playing_schedule_id', [['matches', 'playing_schedule_id']]],
            'referee_sanctions' => [['details', 'date_sanction', 'description', 'price', 'word_initials'], 'referee_sanction_id', [['match_details', 'referee_sanction_id']]],
        ];
    }

    private function copiasSinUso(): array
    {
        $resultado = [];

        foreach ($this->catalogos() as $tabla => [$columnas, $pk, $referencias]) {
            $enUso = collect($referencias)
                ->flatMap(fn ($ref) => DB::table($ref[0])->whereNotNull($ref[1])->distinct()->pluck($ref[1]))
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->all();

            $resultado[$tabla] = DB::table($tabla)
                ->orderBy($pk)
                ->get(array_merge([$pk], $columnas))
                ->groupBy(fn ($fila) => json_encode(array_map(fn ($c) => $fila->$c, $columnas)))
                ->flatMap(fn ($grupo) => $grupo->slice(1)->pluck($pk))
                ->map(fn ($id) => (int) $id)
                ->reject(fn ($id) => in_array($id, $enUso, true))
                ->values()
                ->all();
        }

        return $resultado;
    }
};
