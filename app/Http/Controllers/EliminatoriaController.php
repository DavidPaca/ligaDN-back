<?php

namespace App\Http\Controllers;

use App\Models\championship_categories;
use App\Models\matches;
use App\Services\CompetitionService;
use App\Services\MatchSheetService;
use Illuminate\Support\Facades\DB;

class EliminatoriaController extends Controller
{
    public function index($championship_category_id)
    {
        $unidad = CompetitionService::findUnit($championship_category_id);
        if (!$unidad) {
            return CompetitionService::notFound();
        }

        $cuadro = $this->cuadro($unidad);
        if (!$cuadro['rounds']) {
            return response()->json([
                'status' => 'error',
                'error' => 'Eliminatoria no generada',
                'mensaje' => 'Esta competencia todavía no tiene eliminatoria generada',
            ], 404);
        }

        return response()->json(['data' => $cuadro], 200);
    }

    /**
     * Borra (lógicamente) todo el cuadro de eliminatoria. Paso previo para
     * volver a generarlo; no se permite si ya hay resultados.
     */
    public function destroy($championship_category_id)
    {
        $unidad = CompetitionService::findUnit($championship_category_id);
        if (!$unidad) {
            return CompetitionService::notFound();
        }

        $partidos = matches::where('championship_category_id', $unidad->championship_category_id)
            ->where('stage', 'EL')
            ->where('status', 'V')
            ->get();

        if ($partidos->isEmpty()) {
            return CompetitionService::invalid('championship_category_id', 'Esta competencia no tiene eliminatoria generada.');
        }

        $jugados = $partidos->where('status_match', 'JU')->count();
        if ($jugados > 0) {
            return CompetitionService::invalid('championship_category_id', "No se puede eliminar la eliminatoria: {$jugados} partidos ya se jugaron.");
        }

        $conEventos = DB::table('match_details')
            ->whereIn('match_id', $partidos->pluck('match_id'))
            ->where('status', 'V')
            ->exists();
        if ($conEventos) {
            return CompetitionService::invalid('championship_category_id', 'No se puede eliminar la eliminatoria: hay partidos con goles o tarjetas registrados.');
        }

        $motivoHoja = MatchSheetService::motivoNoAnulable($partidos->pluck('match_id'));
        if ($motivoHoja) {
            return CompetitionService::invalid('championship_category_id', "No se puede eliminar la eliminatoria: {$motivoHoja}");
        }

        $total = $partidos->count();
        DB::transaction(function () use ($partidos) {
            MatchSheetService::anularDePartidos($partidos->pluck('match_id'));
            matches::whereIn('match_id', $partidos->pluck('match_id'))->update(['status' => 'E']);
        });

        return response()->json([
            'status' => 'success',
            'mensaje' => "Eliminatoria eliminada: {$total} partidos",
            'data' => ['championship_category_id' => (int) $unidad->championship_category_id, 'deleted_count' => $total],
        ], 200);
    }

    /**
     * Arma el cuadro: con fase regular, desde la tabla final usando qualifiers_count;
     * en "Eliminatoria" sola, con los inscritos en orden de inscripción.
     * Si los clasificados no son potencia de 2, los mejores sembrados pasan directo.
     */
    public function generate($championship_category_id)
    {
        $unidad = CompetitionService::findUnit($championship_category_id);
        if (!$unidad) {
            return CompetitionService::notFound();
        }

        $fase = $unidad->tournamentPhase;
        if (!$fase || !$fase->has_elimination) {
            return CompetitionService::invalid('championship_category_id', 'Esta competencia no tiene eliminatoria en su formato.');
        }

        $yaGenerado = matches::where('championship_category_id', $unidad->championship_category_id)
            ->where('stage', 'EL')
            ->where('status', 'V')
            ->exists();
        if ($yaGenerado) {
            return CompetitionService::invalid('championship_category_id', 'Esta competencia ya tiene una eliminatoria generada. Elimínela antes de generar otra.');
        }

        if ($fase->has_round_robin) {
            $regulares = matches::where('championship_category_id', $unidad->championship_category_id)
                ->where('stage', 'RE')
                ->where('status', 'V')
                ->get();

            if ($regulares->isEmpty()) {
                return CompetitionService::invalid('championship_category_id', 'Genere y juegue el fixture de la fase regular antes de armar la eliminatoria.');
            }

            $faltan = $regulares->where('status_match', '!=', 'JU')->count();
            if ($faltan > 0) {
                $texto = $faltan === 1 ? 'Falta 1 partido' : "Faltan {$faltan} partidos";
                return CompetitionService::invalid('championship_category_id', "{$texto} por jugar en la fase regular para generar la eliminatoria.");
            }

            if ($unidad->qualifiers_count === null) {
                return CompetitionService::invalid('qualifiers_count', 'Defina cuántos equipos clasifican antes de generar la eliminatoria.');
            }

            $tabla = CompetitionService::standings($unidad)['data'];
            $clasificados = (int) $unidad->qualifiers_count;
            if ($clasificados > count($tabla)) {
                return CompetitionService::invalid('qualifiers_count', 'Hay menos equipos inscritos (' . count($tabla) . ") que clasificados definidos ({$clasificados}).");
            }
            $sembrados = array_slice(array_column($tabla, 'equipo_id'), 0, $clasificados);
        } else {
            $inscritos = CompetitionService::enrolledTeams($unidad->championship_category_id)->pluck('equipo_id')->all();
            $clasificados = $unidad->qualifiers_count !== null ? (int) $unidad->qualifiers_count : count($inscritos);
            $sembrados = array_slice($inscritos, 0, $clasificados);
        }

        if (count($sembrados) < 2) {
            return CompetitionService::invalid('teams', 'Se necesitan al menos 2 equipos para armar la eliminatoria.');
        }

        try {
            DB::transaction(fn () => $this->crearCuadro($unidad, $sembrados));
        } catch (\Exception $e) {
            return response()->json(['error' => 'No se pudo generar la eliminatoria', 'detalles' => $e->getMessage()], 500);
        }

        $cuadro = $this->cuadro($unidad);
        $partidos = array_sum(array_map(fn ($ronda) => count($ronda['matches']), $cuadro['rounds']));
        $rondas = count($cuadro['rounds']);

        return response()->json([
            'mensaje' => "Eliminatoria generada: {$partidos} " . ($partidos === 1 ? 'partido' : 'partidos') . " en {$rondas} " . ($rondas === 1 ? 'ronda' : 'rondas'),
            'data' => $cuadro,
        ], 201);
    }

    private function crearCuadro(championship_categories $unidad, array $sembrados): void
    {
        $total = count($sembrados);
        $tamano = 1;
        while ($tamano < $total) {
            $tamano *= 2;
        }

        // Cada casilla es un equipo ya definido, el ganador de un partido, o un pase directo (null)
        $casillas = array_map(
            fn ($semilla) => $semilla <= $total ? ['team' => $sembrados[$semilla - 1], 'match' => null] : null,
            self::ordenDeSiembra($tamano)
        );

        $ronda = 1;
        while (count($casillas) > 1) {
            $nombre = self::nombreRonda(count($casillas));
            $siguientes = [];

            for ($i = 0; $i < count($casillas); $i += 2) {
                [$a, $b] = [$casillas[$i], $casillas[$i + 1]];

                if ($a === null || $b === null) {
                    $siguientes[] = $a ?? $b;
                    continue;
                }

                $partido = matches::create([
                    'championship_category_id' => $unidad->championship_category_id,
                    'round_number' => $ronda,
                    'leg' => 1,
                    'stage' => 'EL',
                    'status_match' => 'PR',
                    'round_name' => $nombre,
                    'local_team_id' => $a['team'],
                    'visitor_team_id' => $b['team'],
                    'home_from_match_id' => $a['match'],
                    'away_from_match_id' => $b['match'],
                    'status' => 'V',
                ]);
                $siguientes[] = ['team' => null, 'match' => $partido->match_id];
            }

            $casillas = $siguientes;
            $ronda++;
        }
    }

    /**
     * Posición de cada semilla en el cuadro: 1 contra el último, y 1 y 2 solo se cruzan en la final.
     */
    private static function ordenDeSiembra(int $tamano): array
    {
        $orden = [1];
        while (count($orden) < $tamano) {
            $n = count($orden) * 2;
            $siguiente = [];
            foreach ($orden as $semilla) {
                $siguiente[] = $semilla;
                $siguiente[] = $n + 1 - $semilla;
            }
            $orden = $siguiente;
        }
        return $orden;
    }

    private static function nombreRonda(int $equiposEnRonda): string
    {
        return match ($equiposEnRonda) {
            2 => 'Final',
            4 => 'Semifinales',
            8 => 'Cuartos de final',
            16 => 'Octavos de final',
            default => "Ronda de {$equiposEnRonda}",
        };
    }

    private function cuadro(championship_categories $unidad): array
    {
        $partidos = matches::where('championship_category_id', $unidad->championship_category_id)
            ->where('stage', 'EL')
            ->where('status', 'V')
            ->orderBy('round_number')
            ->orderBy('match_id')
            ->get();

        $rondas = collect(CompetitionService::formatMatches($partidos))
            ->groupBy('round_number')
            ->map(fn ($partidosRonda) => [
                'round_number' => $partidosRonda[0]['round_number'],
                'name' => $partidosRonda[0]['round_name'],
                'matches' => $partidosRonda->values()->all(),
            ])
            ->values()
            ->all();

        return ['rounds' => $rondas];
    }
}
