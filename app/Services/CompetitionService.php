<?php

namespace App\Services;

use App\Http\Controllers\ChampionshipTeamsController;
use App\Models\championship_categories;
use App\Models\championship_teams;
use App\Models\equipo;
use App\Models\matches;
use App\Models\playing_schedule;
use App\Models\standings_adjustment;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CompetitionService
{
    public const TIE_BREAK = 'points,goal_diff,goals_for';
    /** ISO-8601: 1 = lunes … 7 = domingo, igual que CONTRATO-FIXTURE.md §6.2 */
    public const ISO_WEEKDAYS = [1, 2, 3, 4, 5, 6, 7];

    public static function invalid(string $field, string $message)
    {
        return response()->json([
            'error' => 'Datos inválidos',
            'detalles' => [$field => [$message]],
        ], 422);
    }

    public static function notFound()
    {
        return response()->json([
            'status' => 'error',
            'error' => 'Competencia no encontrada',
            'mensaje' => 'La competencia solicitada no existe o fue eliminada',
        ], 404);
    }

    public static function findUnit($championship_category_id): ?championship_categories
    {
        return championship_categories::with('tournamentPhase')
            ->where('championship_category_id', $championship_category_id)
            ->where('status', 'V')
            ->first();
    }

    /**
     * Equipos que siguen dentro de la competencia (A/I), en orden de inscripción.
     * unique(): hay inscripciones duplicadas de antes de validar 1.3, y sin esto
     * el fixture podría enfrentar a un equipo contra sí mismo.
     */
    public static function enrolledTeams($championship_category_id): Collection
    {
        return championship_teams::with('equipo')
            ->where('championship_category_id', $championship_category_id)
            ->whereIn('status', ChampionshipTeamsController::ESTADOS_ACTIVOS)
            ->orderBy('championship_team_id')
            ->get()
            ->filter(fn ($inscripcion) => $inscripcion->equipo !== null)
            ->unique('equipo_id')
            ->values();
    }

    public static function teamMatchesCount($championship_category_id, $equipo_id): int
    {
        return matches::where('championship_category_id', $championship_category_id)
            ->where('status', 'V')
            ->where(function ($q) use ($equipo_id) {
                $q->where('local_team_id', $equipo_id)->orWhere('visitor_team_id', $equipo_id);
            })
            ->count();
    }

    public static function fixtureVigenteCount($championship_category_id): int
    {
        return matches::where('championship_category_id', $championship_category_id)
            ->where('stage', 'RE')
            ->where('status', 'V')
            ->count();
    }

    /**
     * Marcador de cada partido a partir de los eventos GOL de match_details.
     * Un autogol suma para el rival del equipo del jugador que lo hizo.
     */
    public static function scores(Collection $matches): array
    {
        $scores = [];
        foreach ($matches as $match) {
            $scores[$match->match_id] = ['local' => 0, 'visitor' => 0];
        }
        if (!$scores) {
            return $scores;
        }

        $byId = $matches->keyBy('match_id');
        $goles = DB::table('match_details')
            ->whereIn('match_id', array_keys($scores))
            ->where('status', 'V')
            ->where('event_type', 'GOL')
            ->get(['match_id', 'equipo_id', 'is_own_goal']);

        foreach ($goles as $gol) {
            $match = $byId[$gol->match_id];
            $delLocal = (int) $gol->equipo_id === (int) $match->local_team_id;
            $delVisitante = (int) $gol->equipo_id === (int) $match->visitor_team_id;
            if (!$delLocal && !$delVisitante) {
                continue;
            }
            $paraLocal = $delLocal !== (bool) $gol->is_own_goal;
            $scores[$gol->match_id][$paraLocal ? 'local' : 'visitor']++;
        }

        return $scores;
    }

    /**
     * Ganador de un partido jugado: por goles, y si hay empate, por penales
     * (solo eliminatoria). null si no se jugó o quedó empatado sin penales.
     */
    public static function winnerTeamId(matches $match, array $score): ?int
    {
        if ($match->status_match !== 'JU') {
            return null;
        }
        if ($score['local'] !== $score['visitor']) {
            return (int) ($score['local'] > $score['visitor'] ? $match->local_team_id : $match->visitor_team_id);
        }
        if ($match->home_penalties !== null && $match->away_penalties !== null && $match->home_penalties !== $match->away_penalties) {
            return (int) ($match->home_penalties > $match->away_penalties ? $match->local_team_id : $match->visitor_team_id);
        }
        return null;
    }

    public static function isComplete(matches $match): bool
    {
        return $match->match_date && $match->playing_schedule_id && $match->field_number;
    }

    /**
     * Formatea un conjunto de partidos con equipos y horario embebidos, marcador
     * calculado y los campos de negocio (is_complete/can_edit/can_delete), en
     * un solo lote de consultas — nada de N+1 por partido.
     */
    public static function formatMatches(Collection $matches): array
    {
        $scores = self::scores($matches);

        $equipoIds = $matches->pluck('local_team_id')->merge($matches->pluck('visitor_team_id'))->merge($matches->pluck('vocal_team_id'))->filter()->unique();
        $hojas = \App\Models\MatchSheet::whereIn('match_id', $matches->pluck('match_id'))->where('status', 'V')
            ->get(['match_sheet_id', 'match_id', 'sheet_number', 'digitized_at', 'print_count'])
            ->keyBy('match_id');
        $equipos = equipo::whereIn('equipo_id', $equipoIds)
            ->get(['equipo_id', 'nombre_completo', 'nombre_corto', 'abrebiatura', 'imagen'])
            ->keyBy('equipo_id');

        $scheduleIds = $matches->pluck('playing_schedule_id')->filter()->unique();
        $schedules = playing_schedule::whereIn('playing_schedule_id', $scheduleIds)
            ->get(['playing_schedule_id', 'details', 'start_time'])
            ->keyBy('playing_schedule_id');

        $conEventos = DB::table('match_details')
            ->whereIn('match_id', $matches->pluck('match_id'))
            ->where('status', 'V')
            ->distinct()
            ->pluck('match_id')
            ->flip();

        $equipoPayload = fn ($id) => $id && isset($equipos[$id]) ? [
            'equipo_id' => (int) $equipos[$id]->equipo_id,
            'nombre_completo' => $equipos[$id]->nombre_completo,
            'nombre_corto' => $equipos[$id]->nombre_corto,
            'abrebiatura' => $equipos[$id]->abrebiatura,
            'imagen' => $equipos[$id]->imagen,
        ] : null;

        return $matches->map(function ($match) use ($scores, $equipoPayload, $schedules, $conEventos, $hojas) {
            $hoja = $hojas[$match->match_id] ?? null;
            $score = $scores[$match->match_id] ?? ['local' => 0, 'visitor' => 0];
            $jugado = $match->status_match === 'JU';
            $schedule = $match->playing_schedule_id ? ($schedules[$match->playing_schedule_id] ?? null) : null;

            return [
                'match_id' => (int) $match->match_id,
                'championship_category_id' => (int) $match->championship_category_id,
                'round_number' => $match->round_number !== null ? (int) $match->round_number : null,
                'leg' => (int) $match->leg,
                'stage' => $match->stage,
                'round_name' => $match->round_name,
                'status_match' => $match->status_match,
                'status_match_label' => matches::ESTADOS_MATCH[$match->status_match] ?? $match->status_match,
                'match_date' => $match->match_date,
                'field_number' => $match->field_number,
                'observations' => $match->observations,
                'playing_schedule' => $schedule ? [
                    'playing_schedule_id' => (int) $schedule->playing_schedule_id,
                    'details' => $schedule->details,
                    'start_time' => $schedule->start_time,
                ] : null,
                'local_team' => $equipoPayload($match->local_team_id),
                'visitor_team' => $equipoPayload($match->visitor_team_id),
                'vocal_team' => $equipoPayload($match->vocal_team_id),
                'sheet' => $hoja ? [
                    'match_sheet_id' => (int) $hoja->match_sheet_id,
                    'sheet_number' => (int) $hoja->sheet_number,
                    'numero' => $hoja->numero,
                    'digitized' => (bool) $hoja->digitized_at,
                    'print_count' => (int) $hoja->print_count,
                ] : null,
                'home_from_match_id' => $match->home_from_match_id ? (int) $match->home_from_match_id : null,
                'away_from_match_id' => $match->away_from_match_id ? (int) $match->away_from_match_id : null,
                'local_goals' => $jugado ? $score['local'] : null,
                'visitor_goals' => $jugado ? $score['visitor'] : null,
                'home_penalties' => $match->home_penalties,
                'away_penalties' => $match->away_penalties,
                'winner_team_id' => self::winnerTeamId($match, $score),
                'is_complete' => self::isComplete($match),
                'can_edit' => $match->status_match !== 'JU',
                'can_delete' => $match->status_match !== 'JU' && !$conEventos->has($match->match_id),
            ];
        })->all();
    }

    /**
     * Baraja reproducible (Fisher-Yates con mt_rand sembrado): con el mismo
     * $seed, el mismo orden inicial de equipos siempre — es lo que permite que
     * "generar" reproduzca exactamente lo que mostró "vista previa".
     */
    public static function shuffle(array $items, int &$seed): array
    {
        mt_srand($seed);
        $orden = array_values($items);
        for ($i = count($orden) - 1; $i > 0; $i--) {
            $j = mt_rand(0, $i);
            [$orden[$i], $orden[$j]] = [$orden[$j], $orden[$i]];
        }
        return $orden;
    }

    /**
     * Rondas de la fase regular (solo ida): método del círculo (Berger). Cada
     * ronda es ['pairs' => [[local, visitante], ...], 'bye_team' => id|null].
     * La localía se decide por la distancia entre equipos en el círculo, para
     * que quede repartida en vez de que el equipo fijo sea siempre local.
     */
    public static function roundRobin(array $teamIds): array
    {
        $equipos = array_values($teamIds);
        $total = count($equipos);
        $indice = array_flip($equipos);
        $mitad = intdiv($total, 2);

        $orientar = function ($a, $b) use ($indice, $total, $mitad) {
            $distancia = (($indice[$b] - $indice[$a]) % $total + $total) % $total;
            if ($total % 2 === 1 || $distancia !== $mitad) {
                return $distancia <= $mitad ? [$a, $b] : [$b, $a];
            }
            return $indice[$a] < $indice[$b] ? [$a, $b] : [$b, $a];
        };

        $lista = $equipos;
        if ($total % 2 === 1) {
            $lista[] = null;
        }
        $n = count($lista);
        $rondas = [];

        for ($r = 0; $r < $n - 1; $r++) {
            $pares = [];
            $bye = null;
            for ($i = 0; $i < $n / 2; $i++) {
                $a = $lista[$i];
                $b = $lista[$n - 1 - $i];
                if ($a === null || $b === null) {
                    $bye = $a ?? $b;
                    continue;
                }
                $pares[] = $orientar($a, $b);
            }
            $rondas[] = ['pairs' => $pares, 'bye_team' => $bye];

            $ultimo = array_pop($lista);
            array_splice($lista, 1, 0, [$ultimo]);
        }

        return $rondas;
    }

    /**
     * Cuenta cuántos "huecos" hay por fecha (días × horarios × canchas) y si
     * alcanzan para el partido más cargado. null si alcanza; si no, el mensaje
     * 422 listo para devolver (§5.3/§5.4 de CONTRATO-FIXTURE.md).
     */
    public static function errorCapacidad(int $matchesPerRound, array $matchDays, array $scheduleIds, array $fieldNumbers): ?string
    {
        $huecos = count($matchDays) * count($scheduleIds) * count($fieldNumbers);
        if ($huecos >= $matchesPerRound) {
            return null;
        }

        $dias = count($matchDays) === 1 ? '1 día' : count($matchDays) . ' días';
        return "Cada fecha tiene {$matchesPerRound} partidos y solo hay {$huecos} horarios disponibles "
            . "({$dias} × " . count($scheduleIds) . ' horarios × ' . count($fieldNumbers) . ' canchas). '
            . 'Agregue horarios o canchas.';
    }

    /**
     * Arma las filas de 'matches' listas para guardar (o solo para el resumen
     * de la vista previa), con round_number, leg, fecha, horario y cancha ya
     * asignados. Horarios y canchas son opcionales e independientes: lo que no
     * se envía queda null. Si vienen ambos, asume que errorCapacidad() ya dio
     * null (alcanzan los huecos).
     */
    public static function buildFixture(array $rondasIda, bool $twoLegs, array $input): array
    {
        $matchDays = $input['match_days']; // ISO 1..7, en el orden dado: ese es el orden de llenado
        $scheduleIds = array_values($input['playing_schedule_ids'] ?? []);
        $fieldNumbers = array_values($input['field_numbers'] ?? []);
        $conHuecos = $scheduleIds && $fieldNumbers;

        $primerDia = $matchDays[0];
        $inicio = Carbon::parse($input['start_date'])->startOfDay();
        while ($inicio->dayOfWeekIso !== $primerDia) {
            $inicio->addDay();
        }

        $rondas = $rondasIda;
        if ($twoLegs) {
            foreach ($rondasIda as $ronda) {
                $rondas[] = [
                    'pairs' => array_map(fn ($par) => [$par[1], $par[0]], $ronda['pairs']),
                    'bye_team' => $ronda['bye_team'],
                ];
            }
        }
        $idaCount = count($rondasIda);

        $partidos = [];
        $rondasFormateadas = [];

        foreach ($rondas as $r => $ronda) {
            $ancla = $inicio->copy()->addWeeks($r);
            $fechasPorDia = [];
            foreach ($matchDays as $dia) {
                $offset = ($dia - $primerDia + 7) % 7;
                $fechasPorDia[] = $ancla->copy()->addDays($offset);
            }

            $turnos = [];
            if ($conHuecos) {
                foreach ($fechasPorDia as $fecha) {
                    foreach ($scheduleIds as $scheduleId) {
                        foreach ($fieldNumbers as $cancha) {
                            $turnos[] = [$fecha, $scheduleId, $cancha];
                        }
                    }
                }
            } else {
                // Sin horarios y/o sin canchas no hay huecos que contar: los
                // partidos se reparten en bloques entre los días de juego, y solo
                // se asigna (rotando) lo que sí se envió; lo demás queda null.
                $porDia = max(1, (int) ceil(count($ronda['pairs']) / count($fechasPorDia)));
                foreach (array_keys($ronda['pairs']) as $k) {
                    $i = $k % $porDia;
                    $turnos[] = [
                        $fechasPorDia[min(intdiv($k, $porDia), count($fechasPorDia) - 1)],
                        $scheduleIds ? $scheduleIds[$i % count($scheduleIds)] : null,
                        $fieldNumbers ? $fieldNumbers[$i % count($fieldNumbers)] : null,
                    ];
                }
            }

            $leg = $r < $idaCount ? 1 : 2;
            $partidosRonda = [];
            foreach ($ronda['pairs'] as $k => [$local, $visitante]) {
                [$fecha, $scheduleId, $cancha] = $turnos[$k];
                $fila = [
                    'round_number' => $r + 1,
                    'leg' => $leg,
                    'local_team_id' => $local,
                    'visitor_team_id' => $visitante,
                    'match_date' => $fecha->toDateString(),
                    'playing_schedule_id' => $scheduleId,
                    'field_number' => $cancha,
                ];
                $partidos[] = $fila;
                $partidosRonda[] = $fila;
            }

            $rondasFormateadas[] = [
                'round_number' => $r + 1,
                'leg' => $leg,
                'bye_team' => $ronda['bye_team'],
                'matches' => $partidosRonda,
            ];
        }

        $fechasJugadas = array_column($partidos, 'match_date');

        return [
            'matches' => $partidos,
            'rounds' => $rondasFormateadas,
            'summary' => [
                'rounds_count' => count($rondas),
                'matches_per_round' => $rondasIda ? count($rondasIda[0]['pairs']) : 0,
                'matches_count' => count($partidos),
                'start_date' => $fechasJugadas ? min($fechasJugadas) : null,
                'end_date' => $fechasJugadas ? max($fechasJugadas) : null,
            ],
        ];
    }

    /**
     * Tabla de posiciones de la fase regular de una unidad de competencia,
     * con los ajustes de puntos ya incluidos en 'points'.
     */
    public static function standings(championship_categories $unit): array
    {
        $unitId = $unit->championship_category_id;
        $filas = [];

        foreach (self::enrolledTeams($unitId) as $inscripcion) {
            $filas[$inscripcion->equipo_id] = [
                'position' => 0,
                'equipo_id' => (int) $inscripcion->equipo_id,
                'name' => $inscripcion->equipo->nombre_completo,
                'logo_url' => $inscripcion->equipo->imagen_url,
                'played' => 0, 'won' => 0, 'drawn' => 0, 'lost' => 0,
                'goals_for' => 0, 'goals_against' => 0, 'goal_diff' => 0,
                'adjustment' => 0, 'adjustment_reason' => null,
                'points' => 0,
            ];
        }

        $regulares = matches::where('championship_category_id', $unitId)
            ->where('stage', 'RE')
            ->where('status', 'V')
            ->get();
        $jugados = $regulares->where('status_match', 'JU')->values();
        $scores = self::scores($jugados);

        foreach ($jugados as $match) {
            $local = $match->local_team_id;
            $visitante = $match->visitor_team_id;
            if (!isset($filas[$local], $filas[$visitante])) {
                continue;
            }
            $gl = $scores[$match->match_id]['local'];
            $gv = $scores[$match->match_id]['visitor'];

            foreach ([[$local, $gl, $gv], [$visitante, $gv, $gl]] as [$equipoId, $aFavor, $enContra]) {
                $filas[$equipoId]['played']++;
                $filas[$equipoId]['goals_for'] += $aFavor;
                $filas[$equipoId]['goals_against'] += $enContra;
                if ($aFavor > $enContra) {
                    $filas[$equipoId]['won']++;
                } elseif ($aFavor === $enContra) {
                    $filas[$equipoId]['drawn']++;
                } else {
                    $filas[$equipoId]['lost']++;
                }
            }
        }

        $ajustes = standings_adjustment::where('championship_category_id', $unitId)
            ->where('status', 'V')
            ->orderBy('standings_adjustment_id')
            ->get();

        foreach ($ajustes->groupBy('equipo_id') as $equipoId => $delEquipo) {
            if (!isset($filas[$equipoId])) {
                continue;
            }
            $filas[$equipoId]['adjustment'] = (int) $delEquipo->sum('points');
            $filas[$equipoId]['adjustment_reason'] = $delEquipo->pluck('reason')->implode('; ');
        }

        // Puntos por resultado: reglas editables del torneo/categoría (por defecto 3, 1, 0)
        $pv = (int) RuleService::valor('puntos_victoria', (int) $unit->championship_id, (int) $unitId);
        $pe = (int) RuleService::valor('puntos_empate', (int) $unit->championship_id, (int) $unitId);
        $pd = (int) RuleService::valor('puntos_derrota', (int) $unit->championship_id, (int) $unitId);

        foreach ($filas as &$fila) {
            $fila['goal_diff'] = $fila['goals_for'] - $fila['goals_against'];
            $fila['points'] = $fila['won'] * $pv + $fila['drawn'] * $pe + $fila['lost'] * $pd + $fila['adjustment'];
        }
        unset($fila);

        $filas = array_values($filas);
        usort($filas, fn ($a, $b) => [$b['points'], $b['goal_diff'], $b['goals_for'], $a['name']]
            <=> [$a['points'], $a['goal_diff'], $a['goals_for'], $b['name']]);

        foreach ($filas as $i => &$fila) {
            $fila['position'] = $i + 1;
        }
        unset($fila);

        $actualizaciones = array_filter([
            $regulares->max('updated_at'),
            $ajustes->max('updated_at'),
            $jugados->isNotEmpty()
                ? DB::table('match_details')->whereIn('match_id', $jugados->pluck('match_id'))->max('updated_at')
                : null,
        ]);

        return [
            'data' => $filas,
            'meta' => [
                'round' => (int) ($jugados->max('round_number') ?? 0),
                'rounds_total' => (int) ($regulares->max('round_number') ?? 0),
                'tie_break' => self::TIE_BREAK,
                'updated_at' => $actualizaciones
                    ? collect($actualizaciones)->map(fn ($fecha) => Carbon::parse($fecha))->max()->toISOString()
                    : null,
            ],
        ];
    }
}
