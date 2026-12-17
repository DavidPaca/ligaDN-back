<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agrega players.person_id y crea una persona por cada jugador existente.
     *
     * - Misma cédula en varios jugadores => una sola persona para todos.
     * - Jugador sin cédula => persona sin cédula (se completa luego desde la ficha).
     * - birthdate (texto) se convierte a fecha si tiene formato AAAA-MM-DD o DD/MM/AAAA.
     * - Cada jugador vigente recibe una fila abierta en player_team_history.
     * Las columnas viejas de players (ci, name, last_name, birthdate) se conservan
     * para no romper las vistas de goleadores y sanciones; el sistema las mantiene
     * sincronizadas con la persona.
     */
    public function up(): void
    {
        Schema::table('players', function (Blueprint $table) {
            $table->unsignedBigInteger('person_id')->nullable()->after('player_id');
            $table->index('person_id');
            $table->index(['equipo_id', 'shirt_number', 'status'], 'players_equipo_dorsal_status_idx');
        });

        $hoy = Carbon::today()->toDateString();
        $sinCedula = 0;
        $cedulasRepetidas = [];

        DB::table('players')->orderBy('player_id')->chunkById(200, function ($jugadores) use ($hoy, &$sinCedula, &$cedulasRepetidas) {
            foreach ($jugadores as $j) {
                $ci = preg_replace('/\D/', '', (string) $j->ci) ?: null;
                $personId = null;

                if ($ci) {
                    $personId = DB::table('persons')->where('ci', $ci)->value('person_id');
                    if ($personId) {
                        $cedulasRepetidas[] = $ci;
                    }
                } else {
                    $sinCedula++;
                }

                if (!$personId) {
                    $personId = DB::table('persons')->insertGetId([
                        'document_type' => 'CI',
                        'ci' => $ci,
                        'names' => trim((string) $j->name) ?: 'SIN NOMBRE',
                        'last_names' => trim((string) $j->last_name) ?: null,
                        'birthdate' => $this->fecha($j->birthdate),
                        'gender' => in_array($j->genre, ['M', 'F'], true) ? $j->genre : null,
                        'status' => 'V',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                DB::table('players')->where('player_id', $j->player_id)->update(['person_id' => $personId]);

                if ($j->status === 'V' && $j->equipo_id) {
                    DB::table('player_team_history')->insert([
                        'person_id' => $personId,
                        'player_id' => $j->player_id,
                        'equipo_id' => $j->equipo_id,
                        'from_date' => $j->created_at ? substr($j->created_at, 0, 10) : $hoy,
                        'reason' => 'MIGRACION',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }, 'player_id');

        if ($sinCedula || $cedulasRepetidas) {
            Log::warning('Migración jugadores -> personas', [
                'jugadores_sin_cedula' => $sinCedula,
                'cedulas_en_varios_jugadores' => array_values(array_unique($cedulasRepetidas)),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('player_team_history')->where('reason', 'MIGRACION')->delete();
        Schema::table('players', function (Blueprint $table) {
            $table->dropIndex('players_equipo_dorsal_status_idx');
            $table->dropIndex(['person_id']);
            $table->dropColumn('person_id');
        });
        // Las personas creadas se conservan: pueden tener datos agregados después.
    }

    private function fecha($valor): ?string
    {
        $valor = trim((string) $valor);
        if ($valor === '') {
            return null;
        }
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'Y/m/d'] as $formato) {
            try {
                $f = Carbon::createFromFormat($formato, substr($valor, 0, 10));
                if ($f && $f->format($formato) === substr($valor, 0, 10)) {
                    return $f->toDateString();
                }
            } catch (\Throwable) {
                // probar el siguiente formato
            }
        }
        return null;
    }
};
