<?php

namespace App\Http\Controllers;

use App\Models\championship;
use App\Models\championship_categories;
use App\Models\matches;
use App\Models\playing_schedule;
use App\Services\CompetitionService;
use App\Services\MatchSheetService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class FixtureController extends Controller
{
    /**
     * Partidos vigentes de una categoría, lista plana (el agrupado por fecha
     * lo hace el frontend). ?stage=RE|EL (default RE), ?equipo_id filtra "solo
     * mi equipo".
     */
    public function byCategory(Request $request, $championship_category_id)
    {
        $unidad = CompetitionService::findUnit($championship_category_id);
        if (!$unidad) {
            return CompetitionService::notFound();
        }

        $stage = $request->input('stage', 'RE');
        if (!in_array($stage, ['RE', 'EL'], true)) {
            return CompetitionService::invalid('stage', "El stage debe ser 'RE' o 'EL'.");
        }

        $query = matches::where('championship_category_id', $championship_category_id)
            ->where('stage', $stage)
            ->where('status', 'V');

        if ($request->filled('equipo_id')) {
            $equipoId = (int) $request->input('equipo_id');
            $query->where(fn ($q) => $q->where('local_team_id', $equipoId)->orWhere('visitor_team_id', $equipoId));
        }

        $partidos = $query->get()
            ->sortBy(fn ($m) => [
                $m->round_number ?? PHP_INT_MAX,
                $m->match_date ?? '9999-12-31',
                $m->playing_schedule_id ?? PHP_INT_MAX,
                $m->field_number ?? '',
            ])
            ->values();

        return response()->json(CompetitionService::formatMatches($partidos));
    }

    public function preview(Request $request, $championship_category_id)
    {
        $preparado = $this->preparar($request, $championship_category_id);
        if (!is_array($preparado)) {
            return $preparado;
        }

        return $this->respuestaPreview($preparado);
    }

    /**
     * Cuerpo común de las dos vistas previas (fixture completo y solo vuelta):
     * mismo formato para que el frontend las dibuje con el mismo panel.
     */
    private function respuestaPreview(array $preparado)
    {
        return response()->json(['data' => array_merge([
            'teams_count' => $preparado['equipos']->count(),
            'two_legs' => $preparado['twoLegs'],
        ], $preparado['plan']['summary'], [
            'seed' => $preparado['seed'],
            'warnings' => $preparado['warnings'],
            'rounds' => array_map(fn ($ronda) => [
                'round_number' => $ronda['round_number'],
                'leg' => $ronda['leg'],
                'bye_team' => $ronda['bye_team'],
                'matches' => array_map(fn ($m) => [
                    'match_date' => $m['match_date'],
                    'playing_schedule_id' => $m['playing_schedule_id'],
                    'schedule_details' => $preparado['schedulesById'][$m['playing_schedule_id']] ?? null,
                    'field_number' => $m['field_number'],
                    'local_team' => $preparado['equiposById'][$m['local_team_id']] ?? null,
                    'visitor_team' => $preparado['equiposById'][$m['visitor_team_id']] ?? null,
                ], $ronda['matches']),
            ], $preparado['plan']['rounds']),
        ])], 200);
    }

    public function generate(Request $request, $championship_category_id)
    {
        $preparado = $this->preparar($request, $championship_category_id);
        if (!is_array($preparado)) {
            return $preparado;
        }
        $unidad = $preparado['unidad'];

        if (CompetitionService::fixtureVigenteCount($championship_category_id) > 0) {
            $existentes = CompetitionService::fixtureVigenteCount($championship_category_id);
            return CompetitionService::invalid(
                'championship_category_id',
                "Esta categoría ya tiene un fixture de {$existentes} partidos. Elimínelo antes de generar uno nuevo."
            );
        }

        try {
            DB::transaction(function () use ($unidad, $preparado) {
                // El formato elegido al generar (solo ida / ida y vuelta) pasa a
                // ser el de la unidad: es lo que leen el resto de las pantallas.
                if ((bool) $unidad->two_legs !== $preparado['twoLegs']) {
                    $unidad->update(['two_legs' => $preparado['twoLegs']]);
                }
                foreach ($preparado['plan']['matches'] as $partido) {
                    matches::create($partido + [
                        'championship_category_id' => $unidad->championship_category_id,
                        'stage' => 'RE',
                        'status_match' => 'PR',
                        'status' => 'V',
                    ]);
                }
            });
        } catch (\Exception $e) {
            return response()->json(['error' => 'No se pudo generar el fixture', 'detalles' => $e->getMessage()], 500);
        }

        $resumen = $preparado['plan']['summary'];
        return response()->json([
            'mensaje' => "Fixture generado con éxito: {$resumen['matches_count']} partidos en {$resumen['rounds_count']} fechas",
            'data' => array_merge(['championship_category_id' => (int) $unidad->championship_category_id], $resumen),
            'next_step' => [
                'action' => 'go_fixture',
                'label' => 'Ver el fixture',
                'championship_id' => (int) $unidad->championship_id,
                'championship_category_id' => (int) $unidad->championship_category_id,
            ],
        ], 201);
    }

    /**
     * Borra (lógicamente) todos los partidos de fase regular de la categoría.
     * Paso previo obligatorio para volver a generar — no hay "regenerar" en
     * una sola llamada, para que el usuario confirme la destrucción aparte.
     *
     * Con ?leg=2 (o leg en el cuerpo) borra solo la 2ª fase (vuelta), para
     * volver a generarla con otras fechas sin tocar la ida.
     */
    public function fixtureDelete(Request $request, $championship_category_id)
    {
        $unidad = CompetitionService::findUnit($championship_category_id);
        if (!$unidad) {
            return CompetitionService::notFound();
        }

        $soloVuelta = (int) $request->input('leg') === 2;

        $partidos = matches::where('championship_category_id', $championship_category_id)
            ->where('stage', 'RE')
            ->where('status', 'V')
            ->when($soloVuelta, fn ($q) => $q->where('leg', 2))
            ->get();

        if ($partidos->isEmpty()) {
            return CompetitionService::invalid('championship_category_id', $soloVuelta
                ? 'Esta categoría no tiene 2ª fase (vuelta).'
                : 'Esta categoría no tiene fixture.');
        }

        $jugados = $partidos->where('status_match', 'JU')->count();
        if ($jugados > 0) {
            return CompetitionService::invalid('championship_category_id', "No se puede eliminar el fixture: {$jugados} partidos ya se jugaron.");
        }

        $conEventos = DB::table('match_details')
            ->whereIn('match_id', $partidos->pluck('match_id'))
            ->where('status', 'V')
            ->exists();
        if ($conEventos) {
            return CompetitionService::invalid('championship_category_id', 'No se puede eliminar el fixture: hay partidos con goles o tarjetas registrados.');
        }

        $motivoHoja = MatchSheetService::motivoNoAnulable($partidos->pluck('match_id'));
        if ($motivoHoja) {
            return CompetitionService::invalid('championship_category_id', "No se puede eliminar el fixture: {$motivoHoja}");
        }

        $total = $partidos->count();
        DB::transaction(function () use ($partidos, $soloVuelta, $unidad) {
            MatchSheetService::anularDePartidos($partidos->pluck('match_id'));
            matches::whereIn('match_id', $partidos->pluck('match_id'))->update(['status' => 'E']);
            // Sin vuelta, la unidad vuelve a ser "solo ida"
            if ($soloVuelta && $unidad->two_legs) {
                $unidad->update(['two_legs' => false]);
            }
        });

        return response()->json([
            'status' => 'success',
            'mensaje' => $soloVuelta ? "2ª fase (vuelta) eliminada: {$total} partidos" : "Fixture eliminado: {$total} partidos",
            'data' => ['championship_category_id' => (int) $championship_category_id, 'deleted_count' => $total],
        ], 200);
    }

    /////////// 2ª FASE (VUELTA) ///////////
    //
    // Para cuando la ida ya está generada (y quizás jugándose) y la liga decide
    // jugar la vuelta: mismos cruces de cada fecha de la ida, con la localía
    // invertida, numerados a continuación (si la ida tuvo 7 fechas, la vuelta
    // es 8..14). Mismo esquema de dos pasos que el fixture completo.

    public function vueltaPreview(Request $request, $championship_category_id)
    {
        $preparado = $this->prepararVuelta($request, $championship_category_id);
        if (!is_array($preparado)) {
            return $preparado;
        }
        return $this->respuestaPreview($preparado);
    }

    public function vueltaGenerate(Request $request, $championship_category_id)
    {
        $preparado = $this->prepararVuelta($request, $championship_category_id);
        if (!is_array($preparado)) {
            return $preparado;
        }
        $unidad = $preparado['unidad'];

        try {
            DB::transaction(function () use ($unidad, $preparado) {
                $unidad->update(['two_legs' => true]);
                foreach ($preparado['plan']['matches'] as $partido) {
                    matches::create($partido + [
                        'championship_category_id' => $unidad->championship_category_id,
                        'stage' => 'RE',
                        'status_match' => 'PR',
                        'status' => 'V',
                    ]);
                }
            });
        } catch (\Exception $e) {
            return response()->json(['error' => 'No se pudo generar la vuelta', 'detalles' => $e->getMessage()], 500);
        }

        $resumen = $preparado['plan']['summary'];
        return response()->json([
            'mensaje' => "2ª fase (vuelta) generada: {$resumen['matches_count']} partidos en {$resumen['rounds_count']} fechas",
            'data' => array_merge(['championship_category_id' => (int) $unidad->championship_category_id], $resumen),
        ], 201);
    }

    private function prepararVuelta(Request $request, $championship_category_id)
    {
        $unidad = CompetitionService::findUnit($championship_category_id);
        if (!$unidad) {
            return CompetitionService::notFound();
        }

        $validator = Validator::make($request->all(), [
            'start_date'   => 'required|date',
            'match_days'   => 'required|array|min:1',
            'match_days.*' => 'integer|between:1,7',
        ], [
            'start_date.required'  => 'La fecha de inicio no es válida.',
            'start_date.date'      => 'La fecha de inicio no es válida.',
            'match_days.required'  => 'Seleccione al menos un día de juego.',
            'match_days.min'       => 'Seleccione al menos un día de juego.',
            'match_days.*.between' => 'Seleccione al menos un día de juego.',
        ]);
        if ($validator->fails()) {
            $campo = array_key_first($validator->errors()->toArray());
            return CompetitionService::invalid($campo, $validator->errors()->first());
        }

        $base = matches::where('championship_category_id', $championship_category_id)
            ->where('stage', 'RE')
            ->where('status', 'V');

        if ((clone $base)->where('leg', 2)->exists()) {
            return CompetitionService::invalid('championship_category_id', 'La 2ª fase (vuelta) ya está generada. Elimínela antes de generarla de nuevo.');
        }

        $ida = (clone $base)->where('leg', 1)->orderBy('round_number')->orderBy('match_id')->get();
        if ($ida->isEmpty()) {
            return CompetitionService::invalid('championship_category_id', 'Primero genere la 1ª fase (ida).');
        }

        $ultimaIda = $ida->pluck('match_date')->filter()->max();
        if ($ultimaIda && $request->input('start_date') <= $ultimaIda) {
            $fecha = \Carbon\Carbon::parse($ultimaIda)->format('d/m/Y');
            return CompetitionService::invalid('start_date', "La vuelta tiene que empezar después de la última fecha de la ida ({$fecha}).");
        }

        $equipos = CompetitionService::enrolledTeams($unidad->championship_category_id);
        $inscritos = $equipos->pluck('equipo_id')->map(fn ($id) => (int) $id)->all();

        // Cada fecha de la ida, con la localía invertida
        $rondasVuelta = $ida->groupBy('round_number')->values()->map(function ($partidos) use ($inscritos) {
            $juegan = $partidos->flatMap(fn ($m) => [(int) $m->local_team_id, (int) $m->visitor_team_id])->all();
            $descansa = array_values(array_diff($inscritos, $juegan));
            return [
                'pairs' => $partidos->map(fn ($m) => [(int) $m->visitor_team_id, (int) $m->local_team_id])->all(),
                'bye_team' => count($descansa) === 1 ? $descansa[0] : null,
            ];
        })->all();

        $matchDays = array_values(array_unique($request->input('match_days')));
        $plan = CompetitionService::buildFixture($rondasVuelta, false, [
            'start_date' => $request->input('start_date'),
            'match_days' => $matchDays,
        ]);

        // Numeración a continuación de la ida, y todas como leg 2
        $offset = (int) $ida->max('round_number');
        $plan['matches'] = array_map(
            fn ($m) => array_merge($m, ['round_number' => $m['round_number'] + $offset, 'leg' => 2]),
            $plan['matches']
        );
        $plan['rounds'] = array_map(fn ($r) => array_merge($r, [
            'round_number' => $r['round_number'] + $offset,
            'leg' => 2,
            'matches' => array_map(fn ($m) => array_merge($m, ['round_number' => $m['round_number'] + $offset, 'leg' => 2]), $r['matches']),
        ]), $plan['rounds']);

        $warnings = [];
        $campeonato = championship::find($unidad->championship_id);
        if ($campeonato && $campeonato->end_date && $plan['summary']['end_date'] > $campeonato->end_date) {
            $fin = \Carbon\Carbon::parse($plan['summary']['end_date'])->translatedFormat('d M Y');
            $cierre = \Carbon\Carbon::parse($campeonato->end_date)->translatedFormat('d M Y');
            $warnings[] = "La última fecha ({$fin}) cae después del cierre del campeonato ({$cierre}).";
        }

        return [
            'unidad' => $unidad,
            'equipos' => $equipos,
            'equiposById' => $equipos->keyBy('equipo_id')->map(fn ($i) => ['equipo_id' => (int) $i->equipo_id, 'nombre_corto' => $i->equipo->nombre_corto])->all(),
            'schedulesById' => [],
            'seed' => null,
            'twoLegs' => true,
            'plan' => $plan,
            'warnings' => $warnings,
        ];
    }

    /**
     * Valida la unidad, el cuerpo de armado y la capacidad, y arma el plan
     * (rondas + resumen). Devuelve un array con todo lo necesario para
     * preview/generate, o la respuesta de error lista para devolver.
     */
    private function preparar(Request $request, $championship_category_id)
    {
        $unidad = CompetitionService::findUnit($championship_category_id);
        if (!$unidad) {
            return CompetitionService::notFound();
        }
        if (!$unidad->tournamentPhase || !$unidad->tournamentPhase->has_round_robin) {
            return CompetitionService::invalid('championship_category_id', 'El formato de esta competencia no tiene fase regular: use la generación de eliminatoria.');
        }

        $validator = Validator::make($request->all(), [
            'start_date'              => 'required|date',
            'match_days'              => 'required|array|min:1',
            'match_days.*'            => 'integer|between:1,7',
            // Horarios y canchas son opcionales: en la liga se sortean después, en
            // reunión de dirigentes, y se cargan partido a partido con match-update.
            'playing_schedule_ids'    => 'nullable|array|min:1',
            'playing_schedule_ids.*'  => 'integer',
            'field_numbers'           => 'nullable|array|min:1',
            'field_numbers.*'         => 'string|max:255',
            'seed'                    => 'nullable|integer',
            // Si no se envía, se respeta lo configurado en la unidad.
            'two_legs'                => 'nullable|boolean',
        ], [
            'start_date.required'              => 'La fecha de inicio no es válida.',
            'start_date.date'                  => 'La fecha de inicio no es válida.',
            'match_days.required'              => 'Seleccione al menos un día de juego.',
            'match_days.min'                   => 'Seleccione al menos un día de juego.',
            'match_days.*.between'             => 'Seleccione al menos un día de juego.',
            'playing_schedule_ids.min'         => 'Seleccione al menos un horario.',
            'field_numbers.min'                => 'Indique al menos una cancha.',
            'two_legs.boolean'                 => 'El campo ida y vuelta debe ser verdadero o falso.',
        ]);

        if ($validator->fails()) {
            $campo = array_key_first($validator->errors()->toArray());
            return CompetitionService::invalid($campo, $validator->errors()->first());
        }

        $scheduleIds = array_values(array_unique($request->input('playing_schedule_ids') ?? []));
        if ($scheduleIds) {
            $vigentes = playing_schedule::whereIn('playing_schedule_id', $scheduleIds)->where('status', 'V')->pluck('playing_schedule_id');
            if ($vigentes->count() !== count($scheduleIds)) {
                return CompetitionService::invalid('playing_schedule_ids', 'El horario seleccionado no existe o fue eliminado.');
            }
        }

        $equipos = CompetitionService::enrolledTeams($unidad->championship_category_id);
        if ($equipos->count() < 2) {
            return CompetitionService::invalid('championship_category_id', 'Inscriba al menos 2 equipos para generar el fixture.');
        }

        $matchDays = array_values(array_unique($request->input('match_days')));
        $fieldNumbers = array_values(array_unique($request->input('field_numbers') ?? []));

        $seed = $request->input('seed') ?? random_int(1, 999999999);
        $ordenSembrado = CompetitionService::shuffle($equipos->pluck('equipo_id')->all(), $seed);

        $rondasIda = CompetitionService::roundRobin($ordenSembrado);
        $matchesPerRound = $rondasIda ? count($rondasIda[0]['pairs']) : 0;

        // La capacidad solo se valida si se van a repartir horarios Y canchas;
        // si falta cualquiera de los dos no hay huecos que contar.
        if ($scheduleIds && $fieldNumbers) {
            $errorCapacidad = CompetitionService::errorCapacidad($matchesPerRound, $matchDays, $scheduleIds, $fieldNumbers);
            if ($errorCapacidad) {
                return CompetitionService::invalid('field_numbers', $errorCapacidad);
            }
        }

        $twoLegs = $request->has('two_legs') ? $request->boolean('two_legs') : (bool) $unidad->two_legs;

        $plan = CompetitionService::buildFixture($rondasIda, $twoLegs, [
            'start_date' => $request->input('start_date'),
            'match_days' => $matchDays,
            'playing_schedule_ids' => $scheduleIds,
            'field_numbers' => $fieldNumbers,
        ]);

        $warnings = [];
        $campeonato = championship::find($unidad->championship_id);
        if ($campeonato && $campeonato->end_date && $plan['summary']['end_date'] > $campeonato->end_date) {
            $fin = \Carbon\Carbon::parse($plan['summary']['end_date'])->translatedFormat('d M Y');
            $cierre = \Carbon\Carbon::parse($campeonato->end_date)->translatedFormat('d M Y');
            $warnings[] = "La última fecha ({$fin}) cae después del cierre del campeonato ({$cierre}).";
        }

        $equiposById = $equipos->keyBy('equipo_id')->map(fn ($i) => ['equipo_id' => (int) $i->equipo_id, 'nombre_corto' => $i->equipo->nombre_corto])->all();
        $schedulesById = playing_schedule::whereIn('playing_schedule_id', $scheduleIds)->pluck('details', 'playing_schedule_id')->all();

        return [
            'unidad' => $unidad,
            'equipos' => $equipos,
            'equiposById' => $equiposById,
            'schedulesById' => $schedulesById,
            'seed' => $seed,
            'twoLegs' => $twoLegs,
            'plan' => $plan,
            'warnings' => $warnings,
        ];
    }
}
