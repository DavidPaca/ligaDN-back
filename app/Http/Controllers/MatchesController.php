<?php

namespace App\Http\Controllers;

use App\Models\equipo;
use App\Models\matches;
use App\Models\playing_schedule;
use App\Services\CompetitionService;
use App\Services\MatchSheetService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class MatchesController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return matches::where('status', 'V')
            ->with(['localTeam', 'visitorTeam', 'championshipCategory.category'])
            ->get();
    }

    /**
     * Agrega un partido a mano ("Agregar fecha"). Sin generación automática,
     * o para completar una fecha del fixture.
     */
    public function create(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'championship_category_id' => 'required|integer|exists:championship_categories,championship_category_id',
            'round_number'             => 'required|integer|min:1',
            'local_team_id'            => 'required|integer',
            'visitor_team_id'          => 'required|integer|different:local_team_id',
            'leg'                      => 'nullable|integer|in:1,2',
            'match_date'               => 'nullable|date',
            'playing_schedule_id'      => 'nullable|integer',
            'field_number'             => 'nullable|string|max:255',
            'observations'             => 'nullable|string|max:500',
        ], [
            'championship_category_id.required' => 'Debe indicar la competencia.',
            'championship_category_id.exists'   => 'La competencia indicada no existe.',
            'round_number.required'   => 'Debe indicar el número de fecha.',
            'round_number.min'        => 'La fecha debe ser 1 o mayor.',
            'local_team_id.required'   => 'Debe seleccionar el equipo local.',
            'visitor_team_id.required' => 'Debe seleccionar el equipo visitante.',
            'visitor_team_id.different' => 'Un equipo no puede jugar contra sí mismo.',
            'observations.max'        => 'Las observaciones no pueden superar los 500 caracteres.',
        ]);

        if ($validator->fails()) {
            $campo = array_key_first($validator->errors()->toArray());
            return CompetitionService::invalid($campo, $validator->errors()->first());
        }

        $unidad = CompetitionService::findUnit($request->input('championship_category_id'));
        if (!$unidad) {
            return CompetitionService::notFound();
        }

        $inscritos = CompetitionService::enrolledTeams($unidad->championship_category_id)->keyBy('equipo_id');
        $roundNumber = (int) $request->input('round_number');

        foreach (['local_team_id', 'visitor_team_id'] as $campo) {
            $equipoId = (int) $request->input($campo);
            if (!isset($inscritos[$equipoId])) {
                $nombre = equipo::where('equipo_id', $equipoId)->value('nombre_completo') ?? "El equipo con id {$equipoId}";
                return CompetitionService::invalid($campo, "{$nombre} no está inscrito en esta categoría.");
            }
        }

        $localId = (int) $request->input('local_team_id');
        $visitorId = (int) $request->input('visitor_team_id');
        $leg = (int) ($request->input('leg') ?: 1);

        foreach (['local_team_id' => $localId, 'visitor_team_id' => $visitorId] as $campo => $equipoId) {
            $ocupado = matches::where('championship_category_id', $unidad->championship_category_id)
                ->where('status', 'V')
                ->where('round_number', $roundNumber)
                ->where(fn ($q) => $q->where('local_team_id', $equipoId)->orWhere('visitor_team_id', $equipoId))
                ->exists();
            if ($ocupado) {
                $nombre = $inscritos[$equipoId]->equipo->nombre_completo;
                return CompetitionService::invalid($campo, "{$nombre} ya tiene un partido en la fecha {$roundNumber}.");
            }
        }

        $cruceExistente = matches::where('championship_category_id', $unidad->championship_category_id)
            ->where('status', 'V')
            ->where('leg', $leg)
            ->where(fn ($q) => $q
                ->where(fn ($p) => $p->where('local_team_id', $localId)->where('visitor_team_id', $visitorId))
                ->orWhere(fn ($p) => $p->where('local_team_id', $visitorId)->where('visitor_team_id', $localId)))
            ->first();
        if ($cruceExistente) {
            $nombreLocal = $inscritos[$localId]->equipo->nombre_completo;
            $nombreVisit = $inscritos[$visitorId]->equipo->nombre_completo;
            $vuelta = $leg === 1 ? 'ida' : 'vuelta';
            return CompetitionService::invalid('visitor_team_id', "{$nombreLocal} y {$nombreVisit} ya se enfrentan en la fecha {$cruceExistente->round_number} de la {$vuelta}.");
        }

        $errorChoque = $this->validarChoqueCancha(null, $request->input('match_date'), $request->input('playing_schedule_id'), $request->input('field_number'));
        if ($errorChoque) {
            return $errorChoque;
        }

        try {
            $partido = matches::create([
                'championship_category_id' => $unidad->championship_category_id,
                'round_number' => $roundNumber,
                'leg' => $leg,
                'stage' => 'RE',
                'status_match' => 'PR',
                'local_team_id' => $localId,
                'visitor_team_id' => $visitorId,
                'match_date' => $request->input('match_date'),
                'playing_schedule_id' => $request->input('playing_schedule_id'),
                'field_number' => $request->input('field_number'),
                'observations' => $request->input('observations'),
                'status' => 'V',
            ]);
        } catch (\Exception $e) {
            return response()->json(['error' => 'No se pudo agregar el partido', 'detalles' => $e->getMessage()], 500);
        }

        return response()->json([
            'mensaje' => "Partido agregado a la fecha {$roundNumber}",
            'data' => CompetitionService::formatMatches(collect([$partido->fresh()]))[0],
        ], 201);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(matches $matches)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(matches $matches)
    {
        //
    }

    /**
     * Reprograma un partido: fecha, horario, cancha, observaciones y el estado
     * PR/AP/SU. No toca equipos, fecha de jornada, vuelta ni marcador — eso es
     * Vocalía (match-close) o se rehace el partido (delete + create).
     */
    public function update(Request $request, $match_id)
    {
        $validator = Validator::make($request->all(), [
            'match_date'          => 'nullable|date',
            'playing_schedule_id' => 'nullable|integer',
            'field_number'        => 'nullable|string|max:255',
            'observations'        => 'nullable|string|max:500',
            'status_match'        => 'nullable|in:PR,AP,SU,JU',
        ], [
            'match_date.date'   => 'La fecha del partido no es válida.',
            'observations.max'  => 'Las observaciones no pueden superar los 500 caracteres.',
            'status_match.in'   => 'El estado debe ser PR, AP o SU.',
        ]);

        if ($validator->fails()) {
            $campo = array_key_first($validator->errors()->toArray());
            return CompetitionService::invalid($campo, $validator->errors()->first());
        }

        $match = matches::where('match_id', $match_id)->where('status', 'V')->first();
        if (!$match) {
            return response()->json(['error' => 'Partido no encontrado'], 404);
        }

        if ($request->input('status_match') === 'JU') {
            return CompetitionService::invalid('status_match', 'El resultado se registra desde Vocalía.');
        }

        $soloObservaciones = array_diff(array_keys($request->all()), ['observations']) === [];
        if ($match->status_match === 'JU' && !$soloObservaciones && $request->all()) {
            return CompetitionService::invalid('match_id', 'El partido ya se jugó: solo se pueden editar las observaciones.');
        }

        $fecha = $request->has('match_date') ? $request->input('match_date') : $match->match_date;
        $scheduleId = $request->has('playing_schedule_id') ? $request->input('playing_schedule_id') : $match->playing_schedule_id;
        $cancha = $request->has('field_number') ? $request->input('field_number') : $match->field_number;

        if ($request->has('playing_schedule_id') && $scheduleId !== null) {
            $vigente = playing_schedule::where('playing_schedule_id', $scheduleId)->where('status', 'V')->exists();
            if (!$vigente) {
                return CompetitionService::invalid('playing_schedule_id', 'El horario seleccionado no existe o fue eliminado.');
            }
        }

        if ($request->has('match_date') || $request->has('playing_schedule_id') || $request->has('field_number')) {
            $errorChoque = $this->validarChoqueCancha($match->match_id, $fecha, $scheduleId, $cancha);
            if ($errorChoque) {
                return $errorChoque;
            }
            $errorEquipos = $this->validarEquiposMismoDia($match, $fecha);
            if ($errorEquipos) {
                return $errorEquipos;
            }
        }

        $data = $request->only(['match_date', 'playing_schedule_id', 'field_number', 'observations']);
        if ($request->filled('status_match')) {
            $data['status_match'] = $request->input('status_match');
        }

        try {
            $match->update($data);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Error al actualizar', 'detalles' => $e->getMessage()], 500);
        }

        return response()->json([
            'mensaje' => 'Partido reprogramado',
            'data' => CompetitionService::formatMatches(collect([$match->fresh()]))[0],
        ], 200);
    }

    /**
     * Cierra un partido: lo marca Jugado. Lo hace Vocalía al terminar el acta,
     * nunca Fixture (match-update rechaza status_match=JU). En eliminatoria,
     * empatado exige penales, y el ganador pasa solo al cruce siguiente.
     */
    public function close(Request $request, $match_id)
    {
        $validator = Validator::make($request->all(), [
            'home_penalties' => 'nullable|integer|min:0|max:99',
            'away_penalties' => 'nullable|integer|min:0|max:99',
        ], [
            'home_penalties.integer' => 'Los penales deben ser un número entero.',
            'away_penalties.integer' => 'Los penales deben ser un número entero.',
            'home_penalties.min'     => 'Los penales no pueden ser negativos.',
            'away_penalties.min'     => 'Los penales no pueden ser negativos.',
        ]);
        if ($validator->fails()) {
            $campo = array_key_first($validator->errors()->toArray());
            return CompetitionService::invalid($campo, $validator->errors()->first());
        }

        $match = matches::where('match_id', $match_id)->where('status', 'V')->first();
        if (!$match) {
            return response()->json(['error' => 'Partido no encontrado'], 404);
        }
        if ($match->status_match === 'JU') {
            return CompetitionService::invalid('match_id', 'El partido ya está jugado.');
        }
        if (!$match->local_team_id || !$match->visitor_team_id) {
            return CompetitionService::invalid('match_id', 'No se puede marcar como jugado un partido que todavía no tiene definidos sus dos equipos.');
        }

        $data = ['status_match' => 'JU'];
        $ganador = null;

        if ($match->stage === 'EL') {
            $marcador = CompetitionService::scores(collect([$match]))[$match->match_id];
            $penalesLocal = $request->input('home_penalties');
            $penalesVisita = $request->input('away_penalties');
            $resultado = "{$marcador['local']}-{$marcador['visitor']}";

            if ($marcador['local'] !== $marcador['visitor']) {
                if ($penalesLocal !== null || $penalesVisita !== null) {
                    return CompetitionService::invalid('home_penalties', "Solo hay penales si el partido terminó empatado, y terminó {$resultado}.");
                }
                $ganador = $marcador['local'] > $marcador['visitor'] ? $match->local_team_id : $match->visitor_team_id;
            } else {
                if ($penalesLocal === null || $penalesVisita === null) {
                    return CompetitionService::invalid('home_penalties', "El partido terminó empatado ({$resultado}): indique el resultado de los penales para definir el cruce.");
                }
                if ((int) $penalesLocal === (int) $penalesVisita) {
                    return CompetitionService::invalid('home_penalties', "Los penales no pueden terminar empatados ({$penalesLocal}-{$penalesVisita}).");
                }
                $data['home_penalties'] = $penalesLocal;
                $data['away_penalties'] = $penalesVisita;
                $ganador = (int) $penalesLocal > (int) $penalesVisita ? $match->local_team_id : $match->visitor_team_id;
            }
        }

        $siguientes = $match->stage === 'EL'
            ? matches::where('status', 'V')->where(fn ($q) => $q->where('home_from_match_id', $match->match_id)->orWhere('away_from_match_id', $match->match_id))->get()
            : collect();

        try {
            DB::transaction(function () use ($match, $data, $siguientes, $ganador) {
                $match->update($data);
                foreach ($siguientes as $siguiente) {
                    $campo = (int) $siguiente->home_from_match_id === (int) $match->match_id ? 'local_team_id' : 'visitor_team_id';
                    $siguiente->update([$campo => $ganador]);
                }
            });
        } catch (\Exception $e) {
            return response()->json(['error' => 'No se pudo cerrar el partido', 'detalles' => $e->getMessage()], 500);
        }

        return response()->json([
            'mensaje' => 'Partido cerrado',
            'data' => CompetitionService::formatMatches(collect([$match->fresh()]))[0],
        ], 200);
    }

    /**
     * Reabre un partido jugado (por corrección de acta). Bloqueado si el
     * cruce siguiente de la eliminatoria ya se jugó con ese ganador.
     */
    public function reopen($match_id)
    {
        $match = matches::where('match_id', $match_id)->where('status', 'V')->first();
        if (!$match) {
            return response()->json(['error' => 'Partido no encontrado'], 404);
        }
        if ($match->status_match !== 'JU') {
            return CompetitionService::invalid('match_id', 'El partido no está jugado.');
        }

        $siguientes = $match->stage === 'EL'
            ? matches::where('status', 'V')->where(fn ($q) => $q->where('home_from_match_id', $match->match_id)->orWhere('away_from_match_id', $match->match_id))->get()
            : collect();

        if ($siguientes->contains('status_match', 'JU')) {
            return CompetitionService::invalid('match_id', 'No se puede reabrir este partido: el cruce siguiente ya se jugó.');
        }

        try {
            DB::transaction(function () use ($match, $siguientes) {
                $match->update(['status_match' => 'PR', 'home_penalties' => null, 'away_penalties' => null]);
                foreach ($siguientes as $siguiente) {
                    $campo = (int) $siguiente->home_from_match_id === (int) $match->match_id ? 'local_team_id' : 'visitor_team_id';
                    $siguiente->update([$campo => null]);
                }
            });
        } catch (\Exception $e) {
            return response()->json(['error' => 'No se pudo reabrir el partido', 'detalles' => $e->getMessage()], 500);
        }

        return response()->json([
            'mensaje' => 'Partido reabierto',
            'data' => CompetitionService::formatMatches(collect([$match->fresh()]))[0],
        ], 200);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($match_id)
    {
        $match = matches::where('match_id', $match_id)->where('status', 'V')->first();
        if (!$match) {
            return response()->json(['error' => 'No encontrado'], 404);
        }

        if ($match->status_match === 'JU') {
            return CompetitionService::invalid('match_id', 'No se puede eliminar un partido jugado.');
        }

        $conEventos = DB::table('match_details')->where('match_id', $match->match_id)->where('status', 'V')->exists();
        if ($conEventos) {
            return CompetitionService::invalid('match_id', 'El partido tiene goles o tarjetas registrados. Elimínelos desde Vocalía primero.');
        }

        $motivoHoja = MatchSheetService::motivoNoAnulable(collect([$match->match_id]));
        if ($motivoHoja) {
            return CompetitionService::invalid('match_id', "No se puede eliminar el partido: {$motivoHoja}");
        }

        try {
            DB::transaction(function () use ($match) {
                MatchSheetService::anularDePartidos(collect([$match->match_id]));
                $match->update(['status' => 'E']);
            });
        } catch (\Exception $e) {
            return response()->json(['error' => 'Error al eliminar'], 500);
        }

        return response()->json([
            'status' => 'success',
            'mensaje' => 'Partido eliminado',
            'data' => ['match_id' => (int) $match->match_id, 'status' => 'E'],
        ], 200);
    }

    /**
     * Choque de cancha: la misma fecha + horario + cancha ocupados por otro
     * partido vigente, en cualquier categoría (las canchas son de toda la liga).
     */
    private function validarChoqueCancha(?int $excludeMatchId, ?string $fecha, $scheduleId, ?string $cancha)
    {
        if (!$fecha || !$scheduleId || !$cancha) {
            return null;
        }

        $query = matches::where('status', 'V')
            ->where('match_date', $fecha)
            ->where('playing_schedule_id', $scheduleId)
            ->where('field_number', $cancha);
        if ($excludeMatchId) {
            $query->where('match_id', '!=', $excludeMatchId);
        }

        if ($query->exists()) {
            $hora = playing_schedule::where('playing_schedule_id', $scheduleId)->value('details');
            $fechaLegible = \Carbon\Carbon::parse($fecha)->translatedFormat('d M');
            return CompetitionService::invalid('field_number', "{$cancha} ya está ocupada el {$fechaLegible} a las {$hora}.");
        }
        return null;
    }

    /**
     * Un equipo del partido no puede jugar otro partido vigente el mismo día
     * real, en cualquier categoría.
     */
    private function validarEquiposMismoDia(matches $match, ?string $fecha)
    {
        if (!$fecha) {
            return null;
        }

        foreach (['local_team_id' => $match->local_team_id, 'visitor_team_id' => $match->visitor_team_id] as $equipoId) {
            if (!$equipoId) {
                continue;
            }
            $choca = matches::where('status', 'V')
                ->where('match_id', '!=', $match->match_id)
                ->where('match_date', $fecha)
                ->where(fn ($q) => $q->where('local_team_id', $equipoId)->orWhere('visitor_team_id', $equipoId))
                ->exists();
            if ($choca) {
                $nombre = equipo::where('equipo_id', $equipoId)->value('nombre_completo');
                $fechaLegible = \Carbon\Carbon::parse($fecha)->translatedFormat('d M');
                return CompetitionService::invalid('match_date', "{$nombre} ya juega el {$fechaLegible}.");
            }
        }
        return null;
    }
}
