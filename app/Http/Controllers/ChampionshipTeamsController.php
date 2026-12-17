<?php

namespace App\Http\Controllers;

use App\Models\championship_categories;
use App\Models\championship_teams;
use App\Models\equipo;
use App\Models\matches;
use App\Services\CompetitionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ChampionshipTeamsController extends Controller
{
    /**
     * Estados posibles de un equipo dentro de un campeonato (por inscripción):
     * A = Activo, I = Inactivo, E = Eliminado (por resultado deportivo),
     * D = Descalificado (por sanción), R = Retirado (abandono voluntario).
     * A/I cuentan como "sigue en el campeonato" (ocupan cupo en max_teams);
     * E/D/R liberan el cupo.
     */
    public const ESTADOS_VALIDOS = ['A', 'I', 'E', 'D', 'R'];
    public const ESTADOS_ACTIVOS = ['A', 'I'];
    public const ESTADOS_SALIDA = ['E', 'D', 'R'];

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        // Traemos los datos con relaciones para saber qué equipo es y en qué categoría está
        $inscripcionesAll = championship_teams::whereIn('status', self::ESTADOS_ACTIVOS)
            ->with(['championship_category.category', 'championship_category.championship', 'equipo'])
            ->get();

        return response()->json($inscripcionesAll);
    }

    /**
     * Inscripciones vigentes de una sola unidad de competencia, con el equipo
     * embebido y 'can_remove' (false si ya tiene partidos en esta unidad).
     */
    public function indexByUnit($championship_category_id)
    {
        $unidad = CompetitionService::findUnit($championship_category_id);
        if (!$unidad) {
            return CompetitionService::notFound();
        }

        $partidosPorEquipo = [];
        matches::where('championship_category_id', $championship_category_id)
            ->where('status', 'V')
            ->get(['local_team_id', 'visitor_team_id'])
            ->each(function ($match) use (&$partidosPorEquipo) {
                foreach ([$match->local_team_id, $match->visitor_team_id] as $equipoId) {
                    if ($equipoId) {
                        $partidosPorEquipo[$equipoId] = ($partidosPorEquipo[$equipoId] ?? 0) + 1;
                    }
                }
            });

        $inscripciones = CompetitionService::enrolledTeams($championship_category_id)
            ->map(function ($inscripcion) use ($partidosPorEquipo) {
                $inscripcion->matches_count = $partidosPorEquipo[$inscripcion->equipo_id] ?? 0;
                $inscripcion->can_remove = $inscripcion->matches_count === 0;
                return $inscripcion;
            });

        return response()->json($inscripciones);
    }

    /**
     * Inscribe un equipo ('equipo_id') o varios ('equipo_ids'), todo o nada.
     * Si el equipo ya tuvo una inscripción de la que salió (E/D/R), se reactiva
     * esa misma fila: un equipo tiene como máximo una inscripción por unidad.
     */
    public function create(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'championship_category_id' => 'required|integer|exists:championship_categories,championship_category_id',
            'equipo_id'                => 'required_without:equipo_ids|nullable|integer',
            'equipo_ids'               => 'required_without:equipo_id|nullable|array',
            'equipo_ids.*'             => 'integer|distinct',
            'status'                   => 'nullable|in:' . implode(',', self::ESTADOS_ACTIVOS),
        ], [
            'championship_category_id.required' => 'Debe indicar la competencia.',
            'championship_category_id.exists'   => 'La competencia indicada no existe.',
            'equipo_id.required_without'        => 'Debe seleccionar al menos un equipo.',
            'equipo_ids.required_without'       => 'Debe seleccionar al menos un equipo.',
            'equipo_ids.*.distinct'             => 'Un mismo equipo aparece dos veces en la selección.',
            'status.in'                         => 'Un equipo solo puede inscribirse como Activo (A) o Inactivo (I).',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'error' => 'Datos inválidos',
                'detalles' => $validator->errors()
            ], 422);
        }

        $esLote = $request->has('equipo_ids');
        $ids = $esLote
            ? array_map('intval', $request->input('equipo_ids'))
            : [(int) $request->input('equipo_id')];
        $estado = $request->input('status') ?: 'A';
        $unidadId = (int) $request->input('championship_category_id');

        try {
            return DB::transaction(function () use ($ids, $estado, $unidadId, $esLote) {
                // Bloquea la unidad: dos inscripciones simultáneas no pueden ver el mismo cupo libre
                $unidad = championship_categories::where('championship_category_id', $unidadId)->lockForUpdate()->first();

                if ($unidad->status !== 'V') {
                    return CompetitionService::invalid('championship_category_id', 'La competencia indicada fue eliminada.');
                }

                if (CompetitionService::fixtureVigenteCount($unidadId) > 0) {
                    return CompetitionService::invalid('championship_category_id', 'No puede inscribir equipos: la categoría ya tiene fixture. Elimínelo primero.');
                }

                $equipos = equipo::whereIn('equipo_id', $ids)->get()->keyBy('equipo_id');
                foreach ($ids as $id) {
                    if (!isset($equipos[$id])) {
                        return CompetitionService::invalid('equipo_id', "El equipo con id {$id} no existe.");
                    }
                    if ($equipos[$id]->estado !== 'V') {
                        return CompetitionService::invalid('equipo_id', "El equipo \"{$equipos[$id]->nombre_completo}\" no está activo.");
                    }
                }

                $previas = championship_teams::where('championship_category_id', $unidadId)
                    ->whereIn('equipo_id', $ids)
                    ->orderByDesc('championship_team_id')
                    ->get()
                    ->groupBy('equipo_id');

                foreach ($ids as $id) {
                    $yaInscrito = ($previas[$id] ?? collect())->contains(fn ($fila) => in_array($fila->status, self::ESTADOS_ACTIVOS, true));
                    if ($yaInscrito) {
                        return CompetitionService::invalid('equipo_id', "El equipo \"{$equipos[$id]->nombre_completo}\" ya está inscrito en esta competencia.");
                    }
                }

                $inscritos = championship_teams::where('championship_category_id', $unidadId)
                    ->whereIn('status', self::ESTADOS_ACTIVOS)
                    ->count();

                if ($unidad->max_teams !== null) {
                    $libres = max((int) $unidad->max_teams - $inscritos, 0);
                    if (count($ids) > $libres) {
                        $mensaje = match (true) {
                            $libres === 0 => "El cupo está completo: el máximo es {$unidad->max_teams} equipos.",
                            $libres === 1 => 'Solo queda 1 cupo libre y se intentaron inscribir ' . count($ids) . ' equipos.',
                            default => "Solo quedan {$libres} cupos libres y se intentaron inscribir " . count($ids) . ' equipos.',
                        };
                        return CompetitionService::invalid('equipo_id', $mensaje);
                    }
                }

                $inscripciones = [];
                $reactivados = [];
                foreach ($ids as $id) {
                    $previa = ($previas[$id] ?? collect())->first();
                    if ($previa) {
                        $previa->update(['status' => $estado]);
                        $inscripciones[] = $previa;
                        $reactivados[] = $id;
                    } else {
                        $inscripciones[] = championship_teams::create([
                            'championship_category_id' => $unidadId,
                            'equipo_id' => $id,
                            'status' => $estado,
                        ]);
                    }
                }

                $totalInscritos = $inscritos + count($ids);

                if (!$esLote) {
                    return response()->json([
                        'mensaje' => $reactivados ? 'Equipo reinscrito en la competencia' : 'Equipo inscrito en el campeonato con éxito',
                        'data' => $inscripciones[0],
                    ], 201);
                }

                $cantidad = count($ids);
                return response()->json([
                    'mensaje' => $cantidad === 1 ? '1 equipo inscrito con éxito' : "{$cantidad} equipos inscritos con éxito",
                    'data' => [
                        'enrolled' => $ids,
                        'reactivated' => $reactivados,
                        'teams_count' => $totalInscritos,
                        'max_teams' => $unidad->max_teams !== null ? (int) $unidad->max_teams : null,
                        'slots_available' => $unidad->max_teams !== null ? max((int) $unidad->max_teams - $totalInscritos, 0) : null,
                        'is_full' => $unidad->max_teams !== null && $totalInscritos >= (int) $unidad->max_teams,
                    ],
                ], 201);
            });
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'No se pudo inscribir al equipo',
                'detalles' => $e->getMessage()
            ], 500);
        }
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
    public function show(championship_teams $championship_teams)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(championship_teams $championship_teams)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $championship_team_id)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'nullable|in:' . implode(',', self::ESTADOS_VALIDOS),
        ]);

        if ($validator->fails()) {
            return response()->json([
                'error' => 'Datos inválidos',
                'detalles' => $validator->errors()
            ], 422);
        }

        try {
            $inscripcion = championship_teams::find($championship_team_id);
            if (!$inscripcion) {
                return response()->json(['error' => 'Inscripción no encontrada'], 404);
            }

            // Pasar a un estado de salida por aquí también es un retiro: misma regla que destroy()
            if (in_array($request->input('status'), self::ESTADOS_SALIDA, true)) {
                $bloqueo = $this->bloqueoPorPartidos($inscripcion);
                if ($bloqueo) {
                    return $bloqueo;
                }
            }

            $inscripcion->update($request->only(['status']));
            return response()->json([
                'mensaje' => 'Inscripción actualizada con éxito',
                'data' => $inscripcion
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'No se pudo actualizar la inscripción',
                'detalles' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     *
     * "Eliminar" una inscripción es un cambio de estado, no un borrado físico.
     * Por defecto se interpreta como Retiro voluntario ('R'); el llamador puede
     * enviar 'status' = 'D' (Descalificado) o 'E' (Eliminado por resultado)
     * para registrar el motivo real de la salida.
     */
    public function destroy(Request $request, $championship_team_id)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'nullable|in:' . implode(',', self::ESTADOS_SALIDA),
        ]);

        if ($validator->fails()) {
            return response()->json([
                'error' => 'Datos inválidos',
                'detalles' => $validator->errors()
            ], 422);
        }

        try {
            $inscripcion = championship_teams::find($championship_team_id);

            if (!$inscripcion) {
                return response()->json([
                    'status' => 'error',
                    'mensaje' => 'La inscripción que intenta eliminar no existe'
                ], 404);
            }

            $bloqueo = $this->bloqueoPorPartidos($inscripcion);
            if ($bloqueo) {
                return $bloqueo;
            }

            $nuevoEstado = $request->filled('status') ? $request->input('status') : 'R';

            $inscripcion->update([
                'status' => $nuevoEstado
            ]);
            return response()->json([
                'status' => 'success',
                'mensaje' => 'Equipo retirado del campeonato (' . $nuevoEstado . ')',
                'data' => $inscripcion
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'error' => 'No se pudo retirar al equipo del campeonato',
                'detalles' => $e->getMessage()
            ], 500);
        }
    }

    private function bloqueoPorPartidos(championship_teams $inscripcion)
    {
        $partidos = CompetitionService::teamMatchesCount($inscripcion->championship_category_id, $inscripcion->equipo_id);
        if ($partidos === 0) {
            return null;
        }

        $nombre = equipo::where('equipo_id', $inscripcion->equipo_id)->value('nombre_completo') ?? 'El equipo';
        $texto = $partidos === 1 ? '1 partido programado' : "{$partidos} partidos programados";

        return CompetitionService::invalid('equipo_id', "{$nombre} tiene {$texto}. Elimine el fixture antes de retirarlo.");
    }
}
