<?php

namespace App\Http\Controllers;

use App\Models\equipo;
use App\Models\match_details;
use App\Models\matches;
use App\Models\player;
use App\Models\referee_sanction;
use App\Services\CompetitionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class MatchDetailsController extends Controller
{
    private const CAMPOS = ['player_id', 'equipo_id', 'referee_sanction_id', 'event_type', 'minute', 'is_own_goal', 'period'];

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return match_details::where('status', 'V')
            ->with(['player', 'equipo'])
            ->get();
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request)
    {
        $validator = Validator::make($request->all(), array_merge(
            ['match_id' => 'required|integer'],
            $this->reglas(true)
        ), $this->mensajes());

        if ($validator->fails()) {
            return response()->json(['error' => 'Datos inválidos', 'detalles' => $validator->errors()], 422);
        }

        $match = matches::where('match_id', $request->input('match_id'))->where('status', 'V')->first();
        $datos = $request->only(self::CAMPOS);

        $error = $this->validarEvento($match, $datos);
        if ($error) {
            return $error;
        }

        try {
            $detalle = match_details::create($this->normalizar($datos) + [
                'match_id' => $match->match_id,
                'status' => 'V',
            ]);
            return response()->json(['mensaje' => 'Evento registrado (Gol/Tarjeta)', 'data' => $detalle], 201);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Error al registrar evento', 'detalles' => $e->getMessage()], 500);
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
    public function show(match_details $match_details)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(match_details $match_details)
    {
        //
    }

    /**
     * Corrige un evento. No se puede mover a otro partido: se elimina y se registra de nuevo.
     */
    public function update(Request $request, $match_detail_id)
    {
        $validator = Validator::make($request->all(), $this->reglas(false), $this->mensajes());

        if ($validator->fails()) {
            return response()->json(['error' => 'Datos inválidos', 'detalles' => $validator->errors()], 422);
        }

        $detalle = match_details::where('match_detail_id', $match_detail_id)->where('status', 'V')->first();
        if (!$detalle) return response()->json(['error' => 'No encontrado'], 404);

        if ($request->has('match_id') && (int) $request->input('match_id') !== (int) $detalle->match_id) {
            return CompetitionService::invalid('match_id', 'Un evento no se puede mover a otro partido: elimínelo y regístrelo en el partido correcto.');
        }

        $match = matches::where('match_id', $detalle->match_id)->where('status', 'V')->first();
        $datos = array_merge(
            $detalle->only(self::CAMPOS),
            $request->only(self::CAMPOS)
        );

        $error = $this->validarEvento($match, $datos);
        if ($error) {
            return $error;
        }

        try {
            $detalle->update($this->normalizar($datos));
            return response()->json(['mensaje' => 'Evento corregido', 'data' => $detalle], 200);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Error al actualizar', 'detalles' => $e->getMessage()], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($match_detail_id)
    {
        try {
            $detalle = match_details::where('match_detail_id', $match_detail_id)->where('status', 'V')->first();
            if (!$detalle) return response()->json(['error' => 'No encontrado'], 404);

            $cerrado = matches::where('match_id', $detalle->match_id)->where('status_match', 'JU')->exists();
            if ($cerrado) {
                return CompetitionService::invalid('match_id', 'El partido ya está cerrado: reábralo para registrar o corregir eventos.');
            }

            $detalle->update(['status' => 'E']);
            return response()->json(['mensaje' => 'Evento eliminado'], 200);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Error al eliminar'], 500);
        }
    }

    private function reglas(bool $creando): array
    {
        $obligatorio = $creando ? 'required' : 'sometimes|required';

        return [
            'player_id'           => "{$obligatorio}|integer",
            'equipo_id'           => "{$obligatorio}|integer",
            'event_type'          => "{$obligatorio}|in:GOL,SANCTION,CAMBIO",
            'referee_sanction_id' => 'nullable|integer',
            'minute'              => 'nullable|integer|min:0|max:150',
            'period'              => 'nullable|integer|min:1|max:4',
            'is_own_goal'         => 'nullable|boolean',
        ];
    }

    private function mensajes(): array
    {
        return [
            'match_id.required'   => 'Debe indicar el partido.',
            'player_id.required'  => 'Debe indicar el jugador.',
            'equipo_id.required'  => 'Debe indicar el equipo del jugador.',
            'event_type.required' => 'Debe indicar el tipo de evento.',
            'event_type.in'       => 'El tipo de evento debe ser GOL, SANCTION o CAMBIO.',
            'minute.integer'      => 'El minuto debe ser un número entero.',
            'minute.min'          => 'El minuto no puede ser negativo.',
            'minute.max'          => 'El minuto no puede ser mayor a 150.',
            'period.min'          => 'El periodo debe estar entre 1 y 4.',
            'period.max'          => 'El periodo debe estar entre 1 y 4.',
            'is_own_goal.boolean' => 'El campo autogol debe ser verdadero o falso.',
        ];
    }

    /**
     * Reglas de negocio de un evento sobre los datos finales (en update, los actuales
     * combinados con los enviados). Devuelve la respuesta 422 o null si es válido.
     */
    private function validarEvento(?matches $match, array $datos)
    {
        if (!$match) {
            return CompetitionService::invalid('match_id', 'El partido no existe o fue eliminado.');
        }
        if ($match->status_match === 'JU') {
            return CompetitionService::invalid('match_id', 'El partido ya está cerrado: reábralo para registrar o corregir eventos.');
        }
        if (!$match->local_team_id || !$match->visitor_team_id) {
            return CompetitionService::invalid('match_id', 'El partido todavía no tiene definidos sus dos equipos.');
        }

        $equipoId = (int) $datos['equipo_id'];
        if (!in_array($equipoId, [(int) $match->local_team_id, (int) $match->visitor_team_id], true)) {
            return CompetitionService::invalid('equipo_id', 'Ese equipo no juega este partido.');
        }

        $jugador = player::where('player_id', $datos['player_id'])->where('status', 'V')->first();
        if (!$jugador) {
            return CompetitionService::invalid('player_id', 'El jugador no existe o fue eliminado.');
        }
        if ((int) $jugador->equipo_id !== $equipoId) {
            $nombreEquipo = equipo::where('equipo_id', $equipoId)->value('nombre_completo') ?? 'ese equipo';
            return CompetitionService::invalid('player_id', "{$jugador->name} {$jugador->last_name} no pertenece a {$nombreEquipo}.");
        }

        if ($datos['event_type'] === 'SANCTION') {
            if (empty($datos['referee_sanction_id'])) {
                return CompetitionService::invalid('referee_sanction_id', 'Debe indicar la sanción aplicada.');
            }
            $sancionVigente = referee_sanction::where('referee_sanction_id', $datos['referee_sanction_id'])->where('status', 'V')->exists();
            if (!$sancionVigente) {
                return CompetitionService::invalid('referee_sanction_id', 'La sanción indicada no existe o fue eliminada.');
            }
        }

        return null;
    }

    /**
     * La sanción solo aplica a SANCTION y el autogol solo a GOL.
     */
    private function normalizar(array $datos): array
    {
        $datos['referee_sanction_id'] = $datos['event_type'] === 'SANCTION' ? (int) $datos['referee_sanction_id'] : null;
        $datos['is_own_goal'] = $datos['event_type'] === 'GOL' && filter_var($datos['is_own_goal'] ?? false, FILTER_VALIDATE_BOOLEAN);
        return $datos;
    }
}
