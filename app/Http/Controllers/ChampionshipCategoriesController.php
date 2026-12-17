<?php

namespace App\Http\Controllers;

use App\Models\championship;
use App\Models\championship_categories;
use App\Models\tournament_phases;
use App\Http\Controllers\ChampionshipTeamsController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ChampionshipCategoriesController extends Controller
{
    /**
     * Consulta base de una UNIDAD DE COMPETENCIA.
     *
     * Una unidad de competencia es una fila de championship_categories:
     *  - Torneo por categorías -> N unidades, cada una con su category_id
     *  - Torneo único          -> 1 sola unidad con category_id = NULL
     *
     * Se usa leftJoin (y no join) porque la unidad de un torneo único no tiene
     * categoría: con INNER JOIN desaparecería del listado.
     */
    public static function consultaBase()
    {
        return championship_categories::leftJoin('championships', 'championship_categories.championship_id', '=', 'championships.championship_id')
            ->leftJoin('categories', 'championship_categories.category_id', '=', 'categories.category_id')
            ->leftJoin('tournament_phases', 'championship_categories.tournament_phases_id', '=', 'tournament_phases.tournament_phases_id')
            // Select explícito: con 'championship_categories.*' + 'categories.*' colisionaban
            // status, description, created_at y updated_at (ganaba el de categories)
            ->select(
                'championship_categories.championship_category_id',
                'championship_categories.championship_id',
                'championship_categories.category_id',
                'championship_categories.max_teams',
                'championship_categories.two_legs',
                'championship_categories.qualifiers_count',
                'championship_categories.tournament_phases_id',
                'championship_categories.status',
                'championship_categories.created_at',
                'championship_categories.updated_at',
                // Claves que el front ya consume hoy (se mantienen apuntando a la categoría)
                'categories.details as details',
                'categories.gender as gender',
                'categories.description as description',
                // Alias sin ambigüedad
                'categories.details as category_details',
                'categories.gender as category_gender',
                'categories.description as category_description',
                'tournament_phases.details as tournament_phase_details',
                'tournament_phases.description as tournament_phase_description',
                'tournament_phases.has_round_robin as tournament_phase_has_round_robin',
                'tournament_phases.has_elimination as tournament_phase_has_elimination',
                'championships.name as championship_name',
                'championships.type as championship_type'
            )
            ->selectSub(
                DB::table('championship_teams')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('championship_teams.championship_category_id', 'championship_categories.championship_category_id')
                    ->whereIn('championship_teams.status', ChampionshipTeamsController::ESTADOS_ACTIVOS),
                'teams_count'
            )
            ->selectSub(
                DB::table('matches')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('matches.championship_category_id', 'championship_categories.championship_category_id')
                    ->where('matches.status', 'V'),
                'matches_count'
            );
    }

    /**
     * Añade a la fila los campos calculados que el front necesita para pintar
     * la pantalla sin tener que interpretar el NULL de category_id.
     */
    public static function formatearUnidad($fila)
    {
        $esUnico = $fila->championship_type === 'unique';
        $maxTeams = $fila->max_teams;
        $teamsCount = (int) $fila->teams_count;
        $matchesCount = (int) $fila->matches_count;

        $fila->display_name = $esUnico
            ? 'Torneo Único'
            : self::nombreCategoria($fila->category_details, $fila->category_gender);
        $fila->category_gender_label = self::etiquetaGenero($fila->category_gender);
        $fila->teams_count = $teamsCount;
        $fila->matches_count = $matchesCount;
        $fila->two_legs = (bool) $fila->two_legs;
        $fila->qualifiers_count = $fila->qualifiers_count !== null ? (int) $fila->qualifiers_count : null;
        $fila->tournament_phase_has_round_robin = (bool) $fila->tournament_phase_has_round_robin;
        $fila->tournament_phase_has_elimination = (bool) $fila->tournament_phase_has_elimination;
        $fila->slots_available = $maxTeams !== null ? max((int) $maxTeams - $teamsCount, 0) : null;
        $fila->is_full = $maxTeams !== null && $teamsCount >= (int) $maxTeams;
        $fila->can_delete = $matchesCount === 0 && !$esUnico;
        $fila->primary_action = [
            'action' => 'go_competition_unit',
            'label' => 'Entrar',
            'championship_id' => (int) $fila->championship_id,
            'championship_category_id' => (int) $fila->championship_category_id,
        ];

        return $fila;
    }

    /**
     * "Senior" + "M" => "Senior - Masculino"
     */
    public static function nombreCategoria($details, $gender)
    {
        if (!$details) {
            return 'Sin categoría';
        }
        $etiqueta = self::etiquetaGenero($gender);
        return $etiqueta ? $details . ' - ' . $etiqueta : $details;
    }

    /**
     * Mensaje de error para 'qualifiers_count' según el formato de la fase, o null si es válido.
     * Solo "Todos contra todos + Eliminatoria" lo exige: en "Eliminatoria" sola
     * pasan todos los inscritos si no se indica.
     */
    public static function errorClasificados($tournamentPhasesId, $maxTeams, $qualifiersCount)
    {
        $fase = tournament_phases::find($tournamentPhasesId);
        if (!$fase || !$fase->has_elimination) {
            return null;
        }
        if ($fase->has_round_robin && ($qualifiersCount === null || $qualifiersCount === '')) {
            return 'Debe indicar cuántos equipos clasifican a la eliminatoria.';
        }
        if ($qualifiersCount !== null && $maxTeams !== null && (int) $qualifiersCount > (int) $maxTeams) {
            return 'No pueden clasificar ' . (int) $qualifiersCount . ' equipos si el máximo de la competencia es ' . (int) $maxTeams . '.';
        }
        return null;
    }

    public static function faseTieneEliminatoria($tournamentPhasesId): bool
    {
        return (bool) tournament_phases::where('tournament_phases_id', $tournamentPhasesId)->value('has_elimination');
    }

    public static function etiquetaGenero($gender)
    {
        if ($gender === 'M') return 'Masculino';
        if ($gender === 'F') return 'Femenino';
        return null;
    }

    /**
     * Unidades de competencia vigentes de un campeonato (ya formateadas).
     * La usa también ChampionshipController::context().
     */
    public static function unidadesDelCampeonato($championship_id)
    {
        return self::consultaBase()
            ->where('championship_categories.status', 'V')
            ->where('championship_categories.championship_id', $championship_id)
            ->orderBy('championship_categories.championship_category_id')
            ->get()
            ->map(function ($fila) {
                return self::formatearUnidad($fila);
            });
    }

    /**
     * Display a listing of the resource.
     */
    public function index($championship_id)
    {
        $categoriasAll = self::unidadesDelCampeonato($championship_id);

        return response()->json($categoriasAll);
    }

    /**
     * Detalle de UNA unidad de competencia.
     * Alimenta la pantalla interna (breadcrumb + menú lateral contextual),
     * la misma para torneo único y para categoría.
     */
    public function detail($championship_category_id)
    {
        $fila = self::consultaBase()
            ->where('championship_categories.championship_category_id', $championship_category_id)
            ->where('championship_categories.status', 'V')
            ->first();

        if (!$fila) {
            return response()->json([
                'status' => 'error',
                'error' => 'Competencia no encontrada',
                'mensaje' => 'La competencia solicitada no existe o fue eliminada'
            ], 404);
        }

        $unidad = self::formatearUnidad($fila);
        $esUnico = $unidad->championship_type === 'unique';
        $unidad->fixture = self::resumenFixture($unidad->championship_category_id);

        // Breadcrumb: el nivel "Categorías" solo existe en el camino por categorías
        $breadcrumb = [
            ['label' => 'Torneos', 'action' => 'go_championships', 'championship_id' => null],
        ];
        if ($esUnico) {
            // En un torneo único el campeonato ES la competencia: no hay nivel intermedio
            $breadcrumb[] = ['label' => $unidad->championship_name, 'action' => null, 'championship_id' => null];
        } else {
            $breadcrumb[] = [
                'label' => $unidad->championship_name,
                'action' => 'go_championship',
                'championship_id' => (int) $unidad->championship_id
            ];
            $breadcrumb[] = [
                'label' => 'Categorías',
                'action' => 'configure_categories',
                'championship_id' => (int) $unidad->championship_id
            ];
            $breadcrumb[] = ['label' => $unidad->display_name, 'action' => null, 'championship_id' => null];
        }

        $unidad->breadcrumb = $breadcrumb;
        $unidad->menu = self::menuContextual($unidad);
        $unidad->next_step = self::siguientePaso($unidad);
        $unidad->back = $esUnico
            ? ['action' => 'go_championships', 'label' => 'Volver a Torneos', 'championship_id' => null]
            : [
                'action' => 'configure_categories',
                'label' => 'Volver a Categorías',
                'championship_id' => (int) $unidad->championship_id
            ];

        return response()->json(['data' => $unidad], 200);
    }

    /**
     * Menú lateral contextual. Cada opción dice si está habilitada y, si no,
     * por qué: es lo que evita que el usuario se pierda.
     */
    public static function menuContextual($unidad)
    {
        $hayEquipos = $unidad->teams_count >= 2;
        $hayPartidos = $unidad->matches_count > 0;

        return [
            ['key' => 'inicio', 'label' => 'Inicio', 'enabled' => true, 'disabled_reason' => null],
            ['key' => 'equipos', 'label' => 'Equipos', 'enabled' => true, 'disabled_reason' => null],
            [
                'key' => 'fixture',
                'label' => 'Fixture',
                'enabled' => $hayEquipos,
                'disabled_reason' => $hayEquipos ? null : 'Inscriba al menos 2 equipos para generar el fixture.'
            ],
            [
                'key' => 'clasificacion',
                'label' => 'Clasificación',
                'enabled' => $hayPartidos,
                'disabled_reason' => $hayPartidos ? null : 'Aún no hay partidos jugados.'
            ],
            [
                'key' => 'rankings',
                'label' => 'Rankings',
                'enabled' => $hayPartidos,
                'disabled_reason' => $hayPartidos ? null : 'Aún no hay partidos jugados.'
            ],
            ['key' => 'configuracion', 'label' => 'Configuración', 'enabled' => true, 'disabled_reason' => null],
        ];
    }

    public static function siguientePaso($unidad)
    {
        $base = [
            'championship_id' => (int) $unidad->championship_id,
            'championship_category_id' => (int) $unidad->championship_category_id,
        ];

        if ($unidad->teams_count < 2) {
            return array_merge(['action' => 'go_teams', 'label' => 'Inscribir equipos'], $base);
        }

        $fixture = $unidad->fixture;
        if (!$fixture['generated']) {
            return array_merge(['action' => 'go_fixture', 'label' => 'Generar el fixture'], $base);
        }
        if ($fixture['pending_count'] > 0) {
            return array_merge(['action' => 'go_fixture', 'label' => 'Ver la fecha ' . $fixture['current_round']], $base);
        }
        return array_merge(['action' => 'go_standings', 'label' => 'Ver la clasificación'], $base);
    }

    /**
     * Resumen de la fase regular (stage=RE) de una unidad, para el bloque
     * 'fixture' de championship-category-detail (CONTRATO-FIXTURE.md §7.1).
     */
    public static function resumenFixture($championship_category_id): array
    {
        $partidos = DB::table('matches')
            ->where('championship_category_id', $championship_category_id)
            ->where('stage', 'RE')
            ->where('status', 'V')
            ->get(['round_number', 'status_match', 'match_date', 'playing_schedule_id', 'field_number']);

        if ($partidos->isEmpty()) {
            return ['generated' => false];
        }

        $jugados = $partidos->where('status_match', 'JU');
        $pendientes = $partidos->where('status_match', '!=', 'JU');
        $incompletos = $partidos->filter(fn ($m) => !$m->match_date || !$m->playing_schedule_id || !$m->field_number);

        return [
            'generated' => true,
            'rounds_count' => (int) $partidos->max('round_number'),
            'matches_count' => $partidos->count(),
            'played_count' => $jugados->count(),
            'pending_count' => $pendientes->count(),
            'incomplete_count' => $incompletos->count(),
            'current_round' => $pendientes->isNotEmpty() ? (int) $pendientes->min('round_number') : null,
            'next_match_date' => $pendientes->pluck('match_date')->filter()->sort()->first(),
        ];
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request)
    {
        // 1. Validación ANTES del try: si va dentro, el catch(\Exception) atrapa
        //    la ValidationException y devuelve 500 en lugar de 422
        $validator = Validator::make($request->all(), [
            'championship_id'      => 'required|exists:championships,championship_id',
            'category_id'          => 'nullable|exists:categories,category_id',
            'tournament_phases_id' => 'required|exists:tournament_phases,tournament_phases_id',
            'max_teams'            => 'required|integer|min:2',
            'two_legs'             => 'nullable|boolean',
            'qualifiers_count'     => 'nullable|integer|min:2',
        ], [
            'two_legs.boolean'              => 'El campo ida y vuelta debe ser verdadero o falso.',
            'qualifiers_count.integer'      => 'El número de clasificados debe ser un número entero.',
            'qualifiers_count.min'          => 'Deben clasificar al menos 2 equipos a la eliminatoria.',
            'championship_id.required'      => 'Debe indicar el campeonato.',
            'championship_id.exists'        => 'El campeonato indicado no existe.',
            'category_id.exists'            => 'La categoría seleccionada no existe.',
            'tournament_phases_id.required' => 'Debe seleccionar la fase del campeonato.',
            'tournament_phases_id.exists'   => 'La fase seleccionada no existe.',
            'max_teams.required'            => 'Debe indicar el número máximo de equipos.',
            'max_teams.integer'             => 'El número máximo de equipos debe ser un número entero.',
            'max_teams.min'                 => 'El número máximo de equipos debe ser al menos 2.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'error' => 'Datos inválidos',
                'detalles' => $validator->errors()
            ], 422);
        }

        // 2. Guardarraíles de coherencia entre el tipo de campeonato y la unidad
        $campeonato = championship::find($request->input('championship_id'));

        if ($campeonato->status !== 'V') {
            return response()->json([
                'error' => 'Datos inválidos',
                'detalles' => ['championship_id' => ['El campeonato indicado fue eliminado.']]
            ], 422);
        }

        $esUnico = $campeonato->type === 'unique';
        $categoryId = $request->input('category_id');

        if ($esUnico && $categoryId) {
            return response()->json([
                'error' => 'Datos inválidos',
                'detalles' => ['category_id' => ['Un campeonato de tipo único no admite categorías.']]
            ], 422);
        }

        if (!$esUnico && !$categoryId) {
            return response()->json([
                'error' => 'Datos inválidos',
                'detalles' => ['category_id' => ['Debe seleccionar una categoría para este campeonato.']]
            ], 422);
        }

        if ($esUnico) {
            $yaConfigurado = championship_categories::where('championship_id', $campeonato->championship_id)
                ->where('status', 'V')
                ->exists();

            if ($yaConfigurado) {
                return response()->json([
                    'error' => 'Datos inválidos',
                    'detalles' => ['championship_id' => ['Este campeonato de tipo único ya tiene su competencia configurada.']]
                ], 422);
            }
        } else {
            $duplicada = championship_categories::where('championship_id', $campeonato->championship_id)
                ->where('category_id', $categoryId)
                ->where('status', 'V')
                ->exists();

            if ($duplicada) {
                $categoria = DB::table('categories')->where('category_id', $categoryId)->first();
                $nombre = self::nombreCategoria($categoria->details ?? null, $categoria->gender ?? null);

                return response()->json([
                    'error' => 'Datos inválidos',
                    'detalles' => ['category_id' => ['La categoría "' . $nombre . '" ya está asignada a este campeonato.']]
                ], 422);
            }
        }

        $errorClasificados = self::errorClasificados(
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

        // 3. Crear el registro en la DB con manejo de errores
        $data = [
            'championship_id'      => $campeonato->championship_id,
            'category_id'          => $esUnico ? null : $categoryId,
            'tournament_phases_id' => $request->input('tournament_phases_id'),
            'max_teams'            => $request->input('max_teams'),
            'two_legs'             => $request->boolean('two_legs'),
            'qualifiers_count'     => self::faseTieneEliminatoria($request->input('tournament_phases_id'))
                ? $request->input('qualifiers_count')
                : null,
            'status'               => $request->input('status', 'V'),
        ];

        try {
            $nuevaConfiguracion = championship_categories::create($data);

            return response()->json([
                'mensaje' => $esUnico
                    ? 'Torneo único configurado con éxito'
                    : 'Categoría asignada al campeonato con éxito',
                'data' => $nuevaConfiguracion,
                'next_step' => [
                    'action' => 'go_competition_unit',
                    'label' => 'Ir a la competencia',
                    'championship_id' => (int) $campeonato->championship_id,
                    'championship_category_id' => (int) $nuevaConfiguracion->championship_category_id,
                ]
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'No se pudo asignar la categoría al campeonato',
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
    public function show(championship_categories $championship_categories)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(championship_categories $championship_categories)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $championship_category_id)
    {
        $item = championship_categories::find($championship_category_id);

        if (!$item) {
            return response()->json([
                'status' => 'error',
                'error' => 'Registro no encontrado',
                'mensaje' => 'La configuración solicitada no existe'
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'category_id'          => 'nullable|exists:categories,category_id',
            'tournament_phases_id' => 'nullable|exists:tournament_phases,tournament_phases_id',
            'max_teams'            => 'nullable|integer|min:2',
            'two_legs'             => 'nullable|boolean',
            'qualifiers_count'     => 'nullable|integer|min:2',
        ], [
            'two_legs.boolean'            => 'El campo ida y vuelta debe ser verdadero o falso.',
            'qualifiers_count.integer'    => 'El número de clasificados debe ser un número entero.',
            'qualifiers_count.min'        => 'Deben clasificar al menos 2 equipos a la eliminatoria.',
            'category_id.exists'          => 'La categoría seleccionada no existe.',
            'tournament_phases_id.exists' => 'La fase seleccionada no existe.',
            'max_teams.integer'           => 'El número máximo de equipos debe ser un número entero.',
            'max_teams.min'               => 'El número máximo de equipos debe ser al menos 2.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'error' => 'Datos inválidos',
                'detalles' => $validator->errors()
            ], 422);
        }

        $campeonato = championship::find($item->championship_id);
        $esUnico = $campeonato && $campeonato->type === 'unique';
        $teamsCount = DB::table('championship_teams')
            ->where('championship_category_id', $item->championship_category_id)
            ->whereIn('status', ChampionshipTeamsController::ESTADOS_ACTIVOS)
            ->count();
        $matchesCount = DB::table('matches')
            ->where('championship_category_id', $item->championship_category_id)
            ->where('status', 'V')
            ->count();

        // No se puede dejar fuera a equipos ya inscritos
        if ($request->filled('max_teams') && (int) $request->input('max_teams') < $teamsCount) {
            return response()->json([
                'error' => 'Datos inválidos',
                'detalles' => ['max_teams' => ['No puede reducir el máximo a ' . (int) $request->input('max_teams') . ' porque ya hay ' . $teamsCount . ' equipos inscritos.']]
            ], 422);
        }

        // Cambiar la fase con fixture ya generado invalidaría los partidos existentes
        if (
            $request->filled('tournament_phases_id')
            && (int) $request->input('tournament_phases_id') !== (int) $item->tournament_phases_id
            && $matchesCount > 0
        ) {
            return response()->json([
                'error' => 'Datos inválidos',
                'detalles' => ['tournament_phases_id' => ['No puede cambiar la fase porque ya existen ' . $matchesCount . ' partidos programados. Elimine el fixture primero.']]
            ], 422);
        }

        if ($request->filled('category_id') && (int) $request->input('category_id') !== (int) $item->category_id) {
            if ($esUnico) {
                return response()->json([
                    'error' => 'Datos inválidos',
                    'detalles' => ['category_id' => ['Un campeonato de tipo único no admite categorías.']]
                ], 422);
            }

            $duplicada = championship_categories::where('championship_id', $item->championship_id)
                ->where('category_id', $request->input('category_id'))
                ->where('championship_category_id', '!=', $item->championship_category_id)
                ->where('status', 'V')
                ->exists();

            if ($duplicada) {
                return response()->json([
                    'error' => 'Datos inválidos',
                    'detalles' => ['category_id' => ['Esa categoría ya está asignada a este campeonato.']]
                ], 422);
            }
        }

        if (
            $request->has('two_legs')
            && $request->boolean('two_legs') !== (bool) $item->two_legs
            && $matchesCount > 0
        ) {
            return response()->json([
                'error' => 'Datos inválidos',
                'detalles' => ['two_legs' => ['No puede cambiar ida y vuelta porque ya existen ' . $matchesCount . ' partidos programados. Elimine el fixture primero.']]
            ], 422);
        }

        $faseFinal = $request->filled('tournament_phases_id') ? $request->input('tournament_phases_id') : $item->tournament_phases_id;
        $maxFinal = $request->filled('max_teams') ? $request->input('max_teams') : $item->max_teams;
        $clasificadosFinal = $request->has('qualifiers_count') ? $request->input('qualifiers_count') : $item->qualifiers_count;

        $cuadroGenerado = DB::table('matches')
            ->where('championship_category_id', $item->championship_category_id)
            ->where('stage', 'EL')
            ->where('status', 'V')
            ->exists();

        if ($cuadroGenerado && $request->has('qualifiers_count') && (int) $clasificadosFinal !== (int) $item->qualifiers_count) {
            return response()->json([
                'error' => 'Datos inválidos',
                'detalles' => ['qualifiers_count' => ['No puede cambiar los clasificados porque el cuadro de eliminatoria ya fue generado.']]
            ], 422);
        }

        $errorClasificados = self::errorClasificados($faseFinal, $maxFinal, $clasificadosFinal);
        if ($errorClasificados) {
            return response()->json([
                'error' => 'Datos inválidos',
                'detalles' => ['qualifiers_count' => [$errorClasificados]]
            ], 422);
        }

        try {
            // Whitelist: championship_id se ignora, una unidad no se mueve de campeonato
            $data = $request->only(['category_id', 'tournament_phases_id', 'max_teams', 'qualifiers_count']);
            if ($request->has('two_legs')) {
                $data['two_legs'] = $request->boolean('two_legs');
            }
            if (!self::faseTieneEliminatoria($faseFinal)) {
                $data['qualifiers_count'] = null;
            }
            $item->update($data);

            return response()->json([
                'mensaje' => 'Configuración actualizada con éxito',
                'data' => $item
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'No se pudo actualizar la configuración actual',
                'detalles' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($championship_category_id)
    {
        try {
            // 1. Buscar por el ID personalizado
            $item = championship_categories::find($championship_category_id);

            // 2. Verificar si existe
            if (!$item) {
                return response()->json([
                    'status' => 'error',
                    'mensaje' => 'El registro que intenta eliminar no existe'
                ], 404);
            }

            // 3. Guardarraíles: no dejar partidos ni torneos únicos huérfanos
            $matchesCount = DB::table('matches')
                ->where('championship_category_id', $item->championship_category_id)
                ->where('status', 'V')
                ->count();

            if ($matchesCount > 0) {
                return response()->json([
                    'error' => 'No se puede eliminar',
                    'detalles' => ['championship_category_id' => ['Esta competencia tiene ' . $matchesCount . ' partidos registrados. Elimine el fixture antes de desvincularla.']]
                ], 422);
            }

            $campeonato = championship::find($item->championship_id);

            if ($campeonato && $campeonato->type === 'unique') {
                return response()->json([
                    'error' => 'No se puede eliminar',
                    'detalles' => ['championship_category_id' => ['Es la única competencia de un torneo único. Elimine el campeonato completo en su lugar.']]
                ], 422);
            }

            // 4. Borrado Lógico: Cambiamos el status a 'E' (Eliminado)
            $item->update([
                'status' => 'E'
            ]);

            return response()->json([
                'status' => 'success',
                'mensaje' => 'Categoría desvinculada del campeonato correctamente',
                'data' => $item
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'error' => 'No se pudo realizar la eliminación lógica',
                'detalles' => $e->getMessage()
            ], 500);
        }
    }
}
