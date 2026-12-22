<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ChampionshipCategoriesController;
use App\Http\Controllers\ChampionshipController;
use App\Http\Controllers\ChampionshipTeamsController;
use App\Http\Controllers\EliminatoriaController;
use App\Http\Controllers\EquipoController;
use App\Http\Controllers\FixtureController;
use App\Http\Controllers\MatchesController;
use App\Http\Controllers\StandingsController;
use App\Http\Controllers\PlayerController;
use App\Http\Controllers\PersonController;
use App\Http\Controllers\TeamLeaderController;
use App\Http\Controllers\TarifasController;
use App\Http\Controllers\PlayingScheduleController;
use App\Http\Controllers\RefereeSanctionController;
use App\Http\Controllers\RolController;
use App\Http\Controllers\VocaliaController;
use App\Http\Controllers\MatchDetailsController;
use App\Http\Controllers\MatchSheetController;
use App\Http\Controllers\TournamentPhasesController;
use App\Http\Controllers\ViewController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

/////////// --- 1. RUTAS PÚBLICAS (Sin token) ---
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

/////////// --- RUTAS PÚBLICAS (Añadir debajo de /login) ---
// Es recomendable que las estadísticas sean públicas para los fans de la liga
Route::get('/view-posiciones', [ViewController::class, 'posiciones']);
Route::get('/view-goleadores', [ViewController::class, 'goleadores']);
Route::get('/view-sanciones', [ViewController::class, 'sanciones']);

/////////// --- 2. RUTAS PROTEGIDAS (Requieren Token Sanctum) ---
Route::middleware('auth:sanctum')->group(function () {

    /////////////////////////////////////////////////// USUARIOS ///////////////////////////////////////////////////
    // Usuario autenticado con sus roles y permisos (el frontend lo usa al recargar la página)
    Route::get('/user', [AuthController::class, 'me']);

    // Gestión de usuarios y roles (solo SUPERADMIN)
    Route::get('/users', [UserController::class, 'index'])->middleware('permission:usuarios.editar');
    Route::get('/users-roles', [UserController::class, 'roles'])->middleware('permission:usuarios.editar');
    Route::post('/users-create', [UserController::class, 'create'])->middleware('permission:usuarios.editar');
    Route::post('/users-update/{user_id}', [UserController::class, 'update'])->middleware('permission:usuarios.editar');
    Route::post('/users-delete/{user_id}', [UserController::class, 'destroy'])->middleware('permission:usuarios.editar');

    /////////////////////////////////////////////////// LOGOUT ///////////////////////////////////////////////////
    Route::post('/logout', [AuthController::class, 'logout']);

    /////////////////////////////////////////////////// EQUIPOS ///////////////////////////////////////////////////
    Route::get('/equipo', [EquipoController::class, 'index']);
    Route::post('/equipo-create', [EquipoController::class, 'create'])->middleware('permission:equipos.editar');
    Route::post('/equipo-update/{equipo_id}', [EquipoController::class, 'update'])->middleware('permission:equipos.editar');
    Route::post('/equipo-delete/{equipo_id}', [EquipoController::class, 'destroy'])->middleware('permission:equipos.editar');

    /////////////////////////////////////////////////// ROL ///////////////////////////////////////////////////
    Route::get('/rol', [RolController::class, 'index']);
    Route::post('/rol-create', [RolController::class, 'create'])->middleware('permission:usuarios.editar');
    Route::post('/rol-update/{rol_id}', [RolController::class, 'update'])->middleware('permission:usuarios.editar');
    Route::post('/rol-delete/{rol_id}', [RolController::class, 'destroy'])->middleware('permission:usuarios.editar');

    /////////////////////////////////////////////////// VOCALIA ///////////////////////////////////////////////////
    Route::get('/vocalia', [VocaliaController::class, 'index']);
    Route::post('/vocalia-create', [VocaliaController::class, 'create'])->middleware('permission:tarifas.editar');
    Route::post('/vocalia-update/{vocalia_id}', [VocaliaController::class, 'update'])->middleware('permission:tarifas.editar');
    Route::post('/vocalia-delete/{vocalia_id}', [VocaliaController::class, 'destroy'])->middleware('permission:tarifas.editar');

    /////////////////////////////////////////////////// CATEGORIAS ///////////////////////////////////////////////////
    Route::get('/category', [CategoryController::class, 'index']);
    Route::post('/category-create', [CategoryController::class, 'create'])->middleware('permission:catalogos.editar');
    Route::post('/category-update/{category_id}', [CategoryController::class, 'update'])->middleware('permission:catalogos.editar');
    Route::post('/category-delete/{category_id}', [CategoryController::class, 'destroy'])->middleware('permission:catalogos.editar');

    /////////////////////////////////////////////////// TOURNAMENT PHASES ///////////////////////////////////////////////////
    Route::get('/tournament-phase', [TournamentPhasesController::class, 'index']);

    /////////////////////////////////////////////////// PLAYING SCHEDULES ///////////////////////////////////////////////////
    Route::get('/playing-schedule', [PlayingScheduleController::class, 'index']);
    Route::post('/playing-schedule-create', [PlayingScheduleController::class, 'create'])->middleware('permission:fixture.editar');
    Route::post('/playing-schedule-update/{playing_schedule_id}', [PlayingScheduleController::class, 'update'])->middleware('permission:fixture.editar');
    Route::post('/playing-schedule-delete/{playing_schedule_id}', [PlayingScheduleController::class, 'destroy'])->middleware('permission:fixture.editar');

    /////////////////////////////////////////////////// REFEREE SANCTIONS ///////////////////////////////////////////////////
    Route::get('/referee-sanction', [RefereeSanctionController::class, 'index']);
    Route::post('/referee-sanction-create', [RefereeSanctionController::class, 'create'])->middleware('permission:tarifas.editar');
    Route::post('/referee-sanction-update/{referee_sanction_id}', [RefereeSanctionController::class, 'update'])->middleware('permission:tarifas.editar');
    Route::post('/referee-sanction-delete/{referee_sanction_id}', [RefereeSanctionController::class, 'destroy'])->middleware('permission:tarifas.editar');

    /////////////////////////////////////////////////// *** CHAMPIONSHIPS *** ///////////////////////////////////////////////////
    Route::get('/championship', [ChampionshipController::class, 'index']);
    Route::get('/championship-active', [ChampionshipController::class, 'indexChampionshipAC']);
    Route::get('/championship-unique/{championship_id}', [ChampionshipController::class, 'indexChampionshipUnique']);
    // Cabecera de contexto: breadcrumb, unidades de competencia y siguiente paso
    Route::get('/championship-context/{championship_id}', [ChampionshipController::class, 'context']);
    Route::post('/championship-create', [ChampionshipController::class, 'create'])->middleware('permission:torneos.editar');
    Route::post('/championship-update/{championship_id}', [ChampionshipController::class, 'update'])->middleware('permission:torneos.editar');
    Route::post('/championship-delete/{championship_id}', [ChampionshipController::class, 'destroy'])->middleware('permission:torneos.editar');

    /////////////////////////////////////////////////// CHAMPIONSHIP CATEGORIES ///////////////////////////////////////////////////
    // Route::get('/championship-category/{championship_id}/{category_id}', [ChampionshipCategoriesController::class, 'index']); 
    Route::get('/championship-category/{championship_id}', [ChampionshipCategoriesController::class, 'index']);
    // Detalle de UNA unidad de competencia: alimenta la pantalla interna
    // (breadcrumb + menú lateral contextual), igual para único y por categorías
    Route::get('/championship-category-detail/{championship_category_id}', [ChampionshipCategoriesController::class, 'detail']);
    Route::post('/championship-category-create', [ChampionshipCategoriesController::class, 'create'])->middleware('permission:torneos.editar');
    Route::post('/championship-category-update/{championship_category_id}', [ChampionshipCategoriesController::class, 'update'])->middleware('permission:torneos.editar');
    Route::post('/championship-category-delete/{championship_category_id}', [ChampionshipCategoriesController::class, 'destroy'])->middleware('permission:torneos.editar');

    /////////////////////////////////////////////////// CHAMPIONSHIP TEAMS ///////////////////////////////////////////////////
    Route::get('/championship-team', [ChampionshipTeamsController::class, 'index']);
    Route::get('/championship-team/{championship_category_id}', [ChampionshipTeamsController::class, 'indexByUnit']);
    Route::post('/championship-team-create', [ChampionshipTeamsController::class, 'create'])->middleware('permission:torneos.editar');
    Route::post('/championship-team-update/{championship_team_id}', [ChampionshipTeamsController::class, 'update'])->middleware('permission:torneos.editar');
    Route::post('/championship-team-delete/{championship_team_id}', [ChampionshipTeamsController::class, 'destroy'])->middleware('permission:torneos.editar');

    /////////////////////////////////////////////////// FIXTURE (fase regular) — CONTRATO-FIXTURE.md ///////////////////////////////////////////////////
    Route::get('/match-category/{championship_category_id}', [FixtureController::class, 'byCategory']);
    Route::post('/match-fixture-preview/{championship_category_id}', [FixtureController::class, 'preview'])->middleware('permission:fixture.editar');
    Route::post('/match-fixture-generate/{championship_category_id}', [FixtureController::class, 'generate'])->middleware('permission:fixture.editar');
    Route::post('/match-fixture-delete/{championship_category_id}', [FixtureController::class, 'fixtureDelete'])->middleware('permission:fixture.editar');
    Route::post('/match-fixture-vuelta-preview/{championship_category_id}', [FixtureController::class, 'vueltaPreview'])->middleware('permission:fixture.editar');
    Route::post('/match-fixture-vuelta-generate/{championship_category_id}', [FixtureController::class, 'vueltaGenerate'])->middleware('permission:fixture.editar');

    /////////////////////////////////////////////////// ELIMINATORIA ///////////////////////////////////////////////////
    // CONTRATO-FIXTURE-LIGUILLA.md (el borrado no está en el contrato: sin él, "Elimínela antes de generar otra" no tendría salida)
    Route::get('/match-eliminatoria/{championship_category_id}', [EliminatoriaController::class, 'index']);
    Route::post('/match-fixture-eliminatoria-generate/{championship_category_id}', [EliminatoriaController::class, 'generate'])->middleware('permission:fixture.editar');
    Route::post('/match-eliminatoria-delete/{championship_category_id}', [EliminatoriaController::class, 'destroy'])->middleware('permission:fixture.editar');

    /////////////////////////////////////////////////// CLASIFICACIÓN ///////////////////////////////////////////////////
    Route::get('/championship-category-standings/{championship_category_id}', [StandingsController::class, 'index']);
    Route::post('/championship-category-standings-adjustment/{championship_category_id}', [StandingsController::class, 'storeAdjustment'])->middleware('permission:fixture.editar');
    Route::get('/championship-category-standings-adjustments/{championship_category_id}', [StandingsController::class, 'adjustments']);

    /////////////////////////////////////////////////// PLAYERS ///////////////////////////////////////////////////
    Route::get('/player', [PlayerController::class, 'index']);
    Route::get('/player-team/{equipo_id}', [PlayerController::class, 'indexTeam']);
    Route::post('/player-create', [PlayerController::class, 'create'])->middleware('permission:jugadores.editar');
    Route::post('/player-update/{player_id}', [PlayerController::class, 'update'])->middleware('permission:jugadores.editar');
    Route::post('/player-delete/{player_id}', [PlayerController::class, 'destroy'])->middleware('permission:jugadores.editar');

    // Traspaso de equipo: cierra el equipo anterior en el historial y abre el nuevo
    Route::post('/player-transfer/{player_id}', [PlayerController::class, 'transfer'])->middleware('permission:jugadores.editar');

    /////////////////////////////////////////////////// PERSONAS ///////////////////////////////////////////////////
    // Busca por cédula para autocompletar fichas de jugador y dirigente
    Route::get('/person-by-ci/{ci}', [PersonController::class, 'byCi']);

    /////////////////////////////////////////////////// DIRIGENTES ///////////////////////////////////////////////////
    Route::get('/team-leader', [TeamLeaderController::class, 'index']);
    Route::get('/team-leader/{equipo_id}', [TeamLeaderController::class, 'byTeam']);
    Route::post('/team-leader-create', [TeamLeaderController::class, 'create'])->middleware('permission:equipos.editar');
    Route::post('/team-leader-update/{team_leader_id}', [TeamLeaderController::class, 'update'])->middleware('permission:equipos.editar');
    Route::post('/team-leader-delete/{team_leader_id}', [TeamLeaderController::class, 'destroy'])->middleware('permission:equipos.editar');

    /////////////////////////////////////////////////// TARIFAS Y REGLAS (Fase 2) ///////////////////////////////////////////////////
    // Catálogo de conceptos de cobro (vocalía, inscripción, garantía, multas, sanciones)
    Route::get('/charge-concepts', [TarifasController::class, 'concepts']);
    Route::post('/charge-concept-create', [TarifasController::class, 'conceptCreate'])->middleware('permission:catalogos.editar');
    Route::post('/charge-concept-update/{charge_concept_id}', [TarifasController::class, 'conceptUpdate'])->middleware('permission:catalogos.editar');
    Route::post('/charge-concept-delete/{charge_concept_id}', [TarifasController::class, 'conceptDelete'])->middleware('permission:catalogos.editar');
    // Tarifas del torneo (?championship_category_id= para una categoría)
    Route::get('/championship-fees/{championship_id}', [TarifasController::class, 'fees']);
    Route::post('/championship-fees/{championship_id}', [TarifasController::class, 'feesSave'])->middleware('permission:tarifas.editar');
    // Reglas de la competencia (puntos, suspensiones, valla menos vencida)
    Route::get('/competition-rules/{championship_id}', [TarifasController::class, 'rules']);
    Route::post('/competition-rules/{championship_id}', [TarifasController::class, 'rulesSave'])->middleware('permission:torneos.editar');
    // Calificación del árbitro (Muy buena, Buena, Regular, Mala)
    Route::get('/referee-ratings', [TarifasController::class, 'refereeRatings']);

    /////////////////////////////////////////////////// MATCHES ///////////////////////////////////////////////////
    Route::get('/match', [MatchesController::class, 'index']);
    Route::post('/match-create', [MatchesController::class, 'create'])->middleware('permission:fixture.editar');
    Route::post('/match-update/{match_id}', [MatchesController::class, 'update'])->middleware('permission:fixture.editar');
    Route::post('/match-delete/{match_id}', [MatchesController::class, 'destroy'])->middleware('permission:fixture.editar');
    // Cierre de acta (Vocalía): marca el partido jugado y lo reabre. No lo toca Fixture.
    Route::post('/match-close/{match_id}', [MatchesController::class, 'close'])->middleware('permission:resultados.editar');
    Route::post('/match-reopen/{match_id}', [MatchesController::class, 'reopen'])->middleware('permission:resultados.editar');

    /////////////////////////////////////////////////// MATCH DETAILS (Goles/Tarjetas) ///////////////////////////////////////////////////
    Route::get('/match-detail', [MatchDetailsController::class, 'index']);
    Route::post('/match-detail-create', [MatchDetailsController::class, 'create'])->middleware('permission:resultados.editar');
    Route::post('/match-detail-update/{match_detail_id}', [MatchDetailsController::class, 'update'])->middleware('permission:resultados.editar');
    Route::post('/match-detail-delete/{match_detail_id}', [MatchDetailsController::class, 'destroy'])->middleware('permission:resultados.editar');

    // Hoja de vocalía (Fase 3). Ver/imprimir: todos. Generar (crea el cobro de vocalía): fixture.editar
    Route::post('/match-vocal-team/{match_id}', [MatchSheetController::class, 'setVocalTeam'])->middleware('permission:fixture.editar');
    Route::post('/match-sheet-generate/{match_id}', [MatchSheetController::class, 'generate'])->middleware('permission:fixture.editar');
    Route::post('/match-sheets-generate', [MatchSheetController::class, 'generateMany'])->middleware('permission:fixture.editar');
    Route::get('/match-sheet/{match_id}', [MatchSheetController::class, 'show']);
    Route::get('/match-sheet-pdf/{match_id}', [MatchSheetController::class, 'pdf']);
    Route::get('/match-sheets-pdf', [MatchSheetController::class, 'pdfMany']);
});
