<?php

namespace App\Http\Controllers;

use App\Models\championship;
use App\Models\championship_categories;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ChampionshipController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $data = self::consultaBase()
            ->where('championships.status', 'V')
            ->get()
            ->map(function ($fila) {
                return self::formatearCampeonato($fila);
            });

        return response()->json($data, 200);
    }

    public function indexChampionshipAC()
    {
        $data = self::consultaBase()
            ->where('championships.status', 'V')
            ->where('championships.status_championship', 'AC')
            ->get()
            ->map(function ($fila) {
                return self::formatearCampeonato($fila);
            });

        return response()->json($data, 200);
    }

    public function indexChampionshipUnique($championship_id)
    {
        $data = self::consultaBase()
            ->where('championships.status', 'V')
            ->where('championships.status_championship', 'AC')
            ->where('championships.championship_id', $championship_id)
            ->get()
            ->map(function ($fila) {
                return self::formatearCampeonato($fila);
            });

        return response()->json($data, 200);
    }

    /**
     * Consulta base con los contadores que necesita la datatable de Torneos
     * para pintar una columna de Acciones uniforme en ambos tipos.
     */
    public static function consultaBase()
    {
        return championship::select('championships.*')
            ->selectSub(
                DB::table('championship_categories')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('championship_categories.championship_id', 'championships.championship_id')
                    ->where('championship_categories.status', 'V'),
                'total_categorias'
            )
            ->selectSub(
                DB::table('championship_categories')
                    ->selectRaw('MIN(championship_category_id)')
                    ->whereColumn('championship_categories.championship_id', 'championships.championship_id')
                    ->where('championship_categories.status', 'V'),
                'primera_unidad_id'
            );
    }

    /**
     * Añade el tipo legible y la acción principal de la fila.
     *
     * primary_action es lo que resuelve la navegación: la columna Acciones
     * deja de depender del tipo de torneo, el front solo lee action + ids.
     */
    public static function formatearCampeonato($fila)
    {
        $esUnico = $fila->type === 'unique';
        $totalCategorias = (int) $fila->total_categorias;
        $primeraUnidad = $fila->primera_unidad_id !== null ? (int) $fila->primera_unidad_id : null;

        $fila->type_label = $esUnico ? 'Único' : 'Por Categorías';
        $fila->total_categorias = $esUnico ? 0 : $totalCategorias;
        $fila->championship_category_id = $esUnico ? $primeraUnidad : null;
        $fila->is_configured = $esUnico ? ($primeraUnidad !== null) : ($totalCategorias > 0);

        if ($esUnico && $primeraUnidad !== null) {
            $fila->primary_action = [
                'action' => 'go_competition_unit',
                'label' => 'Ir a la competencia',
                'championship_id' => (int) $fila->championship_id,
                'championship_category_id' => $primeraUnidad,
            ];
        } elseif ($esUnico) {
            // Torneo único creado antes de este contrato: quedó sin su unidad
            $fila->primary_action = [
                'action' => 'configure_unique',
                'label' => 'Configurar torneo',
                'championship_id' => (int) $fila->championship_id,
                'championship_category_id' => null,
            ];
        } else {
            $fila->primary_action = [
                'action' => 'configure_categories',
                'label' => 'Configurar Categorías y Fases',
                'championship_id' => (int) $fila->championship_id,
                'championship_category_id' => null,
            ];
        }

        unset($fila->primera_unidad_id);

        return $fila;
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request)
    {
        // 1. Validación ANTES del try: si va dentro, el catch(\Exception) atrapa
        //    la ValidationException y devuelve 500 en lugar de 422
        $validator = Validator::make($request->all(), [
            'name'                 => 'required|string|max:255',
            'type'                 => 'required|in:unique,categories',
            'start_date'           => 'nullable|date',
            'end_date'             => 'nullable|date|after_or_equal:start_date',
            'description'          => 'nullable|string|max:500',
            // Solo el torneo único define fase y cupo al crearse: por categorías
            // eso se configura después, una vez por cada categoría
            'tournament_phases_id' => 'required_if:type,unique|nullable|exists:tournament_phases,tournament_phases_id',
            'max_teams'            => 'required_if:type,unique|nullable|integer|min:2',
            'two_legs'             => 'nullable|boolean',
            'qualifiers_count'     => 'nullable|integer|min:2',
        ], [
            'two_legs.boolean'              => 'El campo ida y vuelta debe ser verdadero o falso.',
            'qualifiers_count.integer'      => 'El número de clasificados debe ser un número entero.',
            'qualifiers_count.min'          => 'Deben clasificar al menos 2 equipos a la eliminatoria.',
            'name.required'                 => 'Debe ingresar el nombre del campeonato.',
            'type.required'                 => 'Debe seleccionar el tipo de torneo.',
            'type.in'                       => 'El tipo de torneo debe ser único o por categorías.',
            'end_date.after_or_equal'       => 'La fecha de finalización no puede ser anterior a la fecha de inicio.',
            'tournament_phases_id.required_if' => 'Debe seleccionar la fase del torneo.',
            'tournament_phases_id.exists'   => 'La fase seleccionada no existe.',
            'max_teams.required_if'         => 'Debe indicar el número máximo de equipos.',
            'max_teams.integer'             => 'El número máximo de equipos debe ser un número entero.',
            'max_teams.min'                 => 'El número máximo de equipos debe ser al menos 2.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'error' => 'Datos inválidos',
                'detalles' => $validator->errors()
            ], 422);
        }

        $data = $request->only(['name', 'type', 'start_date', 'end_date', 'image', 'description']);
        // Inyectamos el ID del usuario autenticado (vía Token)
        // Esto es mucho más seguro que recibirlo desde el front
        $data['user_id'] = auth()->id();
        $data['status'] = $request->input('status', 'V');
        $data['status_championship'] = $request->input('status_championship', 'AC');

        $esUnico = $data['type'] === 'unique';

        if ($esUnico) {
            $errorClasificados = ChampionshipCategoriesController::errorClasificados(
                $request->input('tournament_phases_id'),
                $request->input('max_teams'),
                $request->input('qualifiers_count')
            );
            if ($errorClasificados) {
                return response()->json([
                    'error' => 'Datos inválidos',
                    'detalles' => ['qualifiers_count' => [$errorClasificados]]
                ], 422);
            }
        }

        try {
            // Transacción: el campeonato único y su unidad de competencia deben
            // nacer juntos. Sin esto se repite el caso del campeonato huérfano
            // que quedó sin unidad y por eso no podía tener partidos.
            $resultado = DB::transaction(function () use ($request, $data, $esUnico) {
                $campeonato = championship::create($data);
                $unidad = null;

                if ($esUnico) {
                    $unidad = championship_categories::create([
                        'championship_id'      => $campeonato->championship_id,
                        'category_id'          => null, // Un torneo único no tiene categoría
                        'tournament_phases_id' => $request->input('tournament_phases_id'),
                        'max_teams'            => $request->input('max_teams'),
                        'two_legs'             => $request->boolean('two_legs'),
                        'qualifiers_count'     => ChampionshipCategoriesController::faseTieneEliminatoria($request->input('tournament_phases_id'))
                            ? $request->input('qualifiers_count')
                            : null,
                        'status'               => 'V',
                    ]);
                }

                return ['campeonato' => $campeonato, 'unidad' => $unidad];
            });

            $campeonato = $resultado['campeonato'];
            $unidad = $resultado['unidad'];

            return response()->json([
                'mensaje' => 'Campeonato creado con éxito',
                'data' => $campeonato,
                'competition_unit' => $unidad ? [
                    'championship_category_id' => (int) $unidad->championship_category_id,
                    'category_id' => null,
                    'tournament_phases_id' => (int) $unidad->tournament_phases_id,
                    'max_teams' => (int) $unidad->max_teams,
                    'two_legs' => (bool) $unidad->two_legs,
                    'qualifiers_count' => $unidad->qualifiers_count !== null ? (int) $unidad->qualifiers_count : null,
                    'display_name' => 'Torneo Único',
                ] : null,
                'next_step' => $unidad ? [
                    'action' => 'go_competition_unit',
                    'label' => 'Ir a la competencia',
                    'championship_id' => (int) $campeonato->championship_id,
                    'championship_category_id' => (int) $unidad->championship_category_id,
                ] : [
                    'action' => 'configure_categories',
                    'label' => 'Agregar categorías',
                    'championship_id' => (int) $campeonato->championship_id,
                    'championship_category_id' => null,
                ]
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'No se pudo crear el campeonato',
                'detalles' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Cabecera de contexto de un campeonato: alimenta el breadcrumb, el menú
     * lateral de nivel campeonato y el listado de sus unidades de competencia.
     */
    public function context($championship_id)
    {
        $campeonato = championship::where('championship_id', $championship_id)
            ->where('status', 'V')
            ->first();

        if (!$campeonato) {
            return response()->json([
                'status' => 'error',
                'error' => 'Campeonato no encontrado',
                'mensaje' => 'El campeonato solicitado no existe o fue eliminado'
            ], 404);
        }

        $unidades = ChampionshipCategoriesController::unidadesDelCampeonato($championship_id);
        $esUnico = $campeonato->type === 'unique';

        $campeonato->type_label = $esUnico ? 'Único' : 'Por Categorías';
        $campeonato->breadcrumb = [
            ['label' => 'Torneos', 'action' => 'go_championships', 'championship_id' => null],
            ['label' => $campeonato->name, 'action' => null, 'championship_id' => null],
        ];
        $campeonato->competition_units = $unidades;
        $campeonato->totals = [
            'categorias' => $esUnico ? 0 : $unidades->count(),
            'equipos' => (int) $unidades->sum('teams_count'),
            'partidos' => (int) $unidades->sum('matches_count'),
        ];
        $campeonato->next_step = self::siguientePasoCampeonato($campeonato, $unidades, $esUnico);

        return response()->json(['data' => $campeonato], 200);
    }

    public static function siguientePasoCampeonato($campeonato, $unidades, $esUnico)
    {
        $base = ['championship_id' => (int) $campeonato->championship_id];

        if ($esUnico) {
            $unidad = $unidades->first();

            if (!$unidad) {
                // Campeonato único sin unidad: hay que configurar fase y cupo
                return array_merge([
                    'action' => 'configure_unique',
                    'label' => 'Configurar torneo',
                    'championship_category_id' => null,
                ], $base);
            }

            return array_merge([
                'action' => 'go_competition_unit',
                'label' => 'Ir a la competencia',
                'championship_category_id' => (int) $unidad->championship_category_id,
            ], $base);
        }

        return array_merge([
            'action' => 'configure_categories',
            'label' => $unidades->isEmpty() ? 'Agregar categorías' : 'Gestionar categorías',
            'championship_category_id' => null,
        ], $base);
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
    public function show(championship $championship)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(championship $championship)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $championship_id)
    {
        $championship = championship::find($championship_id);
        if (!$championship) return response()->json(['message' => 'No encontrado'], 404);

        $validator = Validator::make($request->all(), [
            'name'       => 'sometimes|required|string|max:255',
            'start_date' => 'nullable|date',
            'end_date'   => 'nullable|date|after_or_equal:start_date',
            'description' => 'nullable|string|max:500',
        ], [
            'name.required'           => 'Debe ingresar el nombre del campeonato.',
            'end_date.after_or_equal' => 'La fecha de finalización no puede ser anterior a la fecha de inicio.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'error' => 'Datos inválidos',
                'detalles' => $validator->errors()
            ], 422);
        }

        // El tipo no se puede cambiar: ya condiciona las unidades de competencia creadas
        $data = $request->except(['type', 'championship_id', 'user_id']);
        $championship->update($data);

        return response()->json(['message' => 'Actualizado correctamente', 'mensaje' => 'Actualizado correctamente', 'data' => $championship], 200);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($championship_id)
    {
        $championship = championship::find($championship_id);
        if (!$championship) return response()->json(['message' => 'No encontrado'], 404);

        $championship->status = 'E'; // No borramos de la DB, solo cambiamos status
        $championship->save();

        // Las unidades de competencia siguen al campeonato en el borrado lógico
        championship_categories::where('championship_id', $championship_id)
            ->where('status', 'V')
            ->update(['status' => 'E']);

        return response()->json(['message' => 'Campeonato eliminado (Lógico)', 'mensaje' => 'Campeonato eliminado (Lógico)'], 200);
    }
}
