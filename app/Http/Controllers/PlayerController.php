<?php

namespace App\Http\Controllers;

use App\Models\equipo;
use App\Models\player;
use App\Models\PlayerTeamHistory;
use App\Services\PersonService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Jugadores. Cada jugador apunta a una persona (persons), identificada por su cédula.
 * Reglas:
 *  - Una persona tiene como máximo un jugador vigente (juega en un solo equipo).
 *  - El dorsal no se repite entre los jugadores vigentes de un mismo equipo.
 *  - Cambiar de equipo es un traspaso (/player-transfer), que deja historial.
 * Las columnas ci, name, last_name y birthdate de players se mantienen sincronizadas
 * con la persona para que las vistas de goleadores y sanciones sigan funcionando.
 */
class PlayerController extends Controller
{
    public function index()
    {
        return $this->listar(player::query());
    }

    public function indexTeam($equipo_id)
    {
        return $this->listar(player::where('equipo_id', $equipo_id));
    }

    private function listar($query)
    {
        return $query->where('status', 'V')
            ->with(['person', 'equipo:equipo_id,nombre_completo,nombre_corto'])
            ->orderBy('equipo_id')
            ->orderBy('shirt_number')
            ->get()
            ->map(fn (player $p) => $this->formato($p));
    }

    // Mantiene los campos que ya usa el frontend y agrega los de la persona
    private function formato(player $p): array
    {
        $persona = $p->person;
        return array_merge($p->toArray(), [
            'photo_url' => $persona?->photo_url,
            'age' => $persona?->age,
            'phone1' => $persona?->phone1,
            'phone2' => $persona?->phone2,
            'email' => $persona?->email,
            'address' => $persona?->address,
            'document_type' => $persona?->document_type,
            'equipo_nombre' => $p->equipo?->nombre_completo,
        ]);
    }

    public function create(Request $request)
    {
        $persona = PersonService::buscarPorCi($request->input('ci'));

        $validator = Validator::make($request->all(), array_merge(
            PersonService::rules($persona?->person_id, true),
            [
                'equipo_id' => ['required', 'integer', 'exists:equipos,equipo_id'],
                'shirt_number' => ['required', 'integer', 'min:0', 'max:99'],
                'player_position' => ['nullable', 'string', 'max:50'],
                'is_captain' => ['nullable', 'boolean'],
            ]
        ), array_merge(PersonService::messages(), [
            'equipo_id.required' => 'Seleccione el equipo.',
            'equipo_id.exists' => 'El equipo no existe.',
            'shirt_number.required' => 'El número de camiseta es obligatorio.',
            'shirt_number.max' => 'El número de camiseta va de 0 a 99.',
        ]));
        $validator->after(function ($v) use ($request) {
            if ($msg = PersonService::cedulaInvalida($request)) {
                $v->errors()->add('ci', $msg);
            }
        });
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // ¿La persona ya juega en algún equipo?
        if ($persona && ($actual = $persona->activePlayer()->with('equipo')->first())) {
            $mismoEquipo = (int) $actual->equipo_id === (int) $request->equipo_id;
            return response()->json([
                'status' => 'error',
                'code' => $mismoEquipo ? 'YA_INSCRITO' : 'JUEGA_EN_OTRO_EQUIPO',
                'mensaje' => $mismoEquipo
                    ? 'Este jugador ya está registrado en este equipo.'
                    : "Esta persona ya juega en {$actual->equipo?->nombre_completo}. Para cambiarla de equipo use el traspaso.",
                'data' => ['player_id' => $actual->player_id, 'equipo_id' => $actual->equipo_id, 'equipo' => $actual->equipo?->nombre_completo],
            ], 409);
        }

        if ($error = $this->dorsalOcupado($request->equipo_id, $request->shirt_number)) {
            return response()->json(['errors' => ['shirt_number' => [$error]]], 422);
        }

        $jugador = DB::transaction(function () use ($request, $persona) {
            $persona = PersonService::guardar($request, $persona);

            $jugador = player::create(array_merge($this->camposSincronizados($persona), [
                'person_id' => $persona->person_id,
                'equipo_id' => $request->equipo_id,
                'shirt_number' => $request->shirt_number,
                'player_position' => $request->player_position,
                'is_captain' => $request->boolean('is_captain'),
                'status' => 'V',
            ]));

            PlayerTeamHistory::create([
                'person_id' => $persona->person_id,
                'player_id' => $jugador->player_id,
                'equipo_id' => $jugador->equipo_id,
                'from_date' => Carbon::today(),
                'reason' => 'ALTA',
                'created_by' => $request->user()?->id,
            ]);

            return $jugador;
        });

        return response()->json([
            'mensaje' => 'Jugador creado',
            'data' => $this->formato($jugador->load(['person', 'equipo'])),
        ], 201);
    }

    public function update(Request $request, $player_id)
    {
        $jugador = player::with('person')->where('player_id', $player_id)->where('status', 'V')->first();
        if (!$jugador) {
            return response()->json(['error' => 'Jugador no encontrado'], 404);
        }

        $reglas = PersonService::rules($jugador->person_id);
        // En la edición, los datos personales que no lleguen se conservan
        foreach (['ci', 'name', 'last_name'] as $campo) {
            $reglas[$campo][0] = 'sometimes';
        }
        $validator = Validator::make($request->all(), array_merge($reglas, [
            'equipo_id' => ['sometimes', 'integer'],
            'shirt_number' => ['sometimes', 'integer', 'min:0', 'max:99'],
            'player_position' => ['nullable', 'string', 'max:50'],
            'is_captain' => ['nullable', 'boolean'],
        ]), PersonService::messages());
        $validator->after(function ($v) use ($request) {
            if ($request->filled('ci') && ($msg = PersonService::cedulaInvalida($request))) {
                $v->errors()->add('ci', $msg);
            }
        });
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        if ($request->filled('equipo_id') && (int) $request->equipo_id !== (int) $jugador->equipo_id) {
            return response()->json(['errors' => ['equipo_id' => ['Para cambiar de equipo use el traspaso.']]], 422);
        }
        if ($request->has('shirt_number') && ($error = $this->dorsalOcupado($jugador->equipo_id, $request->shirt_number, $jugador->player_id))) {
            return response()->json(['errors' => ['shirt_number' => [$error]]], 422);
        }

        DB::transaction(function () use ($request, $jugador) {
            $persona = $jugador->person
                ? PersonService::guardar($request, $jugador->person)
                : PersonService::guardar($request);

            $jugador->update(array_merge($this->camposSincronizados($persona), array_filter([
                'person_id' => $persona->person_id,
                'shirt_number' => $request->has('shirt_number') ? $request->shirt_number : null,
                'player_position' => $request->has('player_position') ? $request->player_position : null,
            ], fn ($v) => $v !== null), $request->has('is_captain') ? ['is_captain' => $request->boolean('is_captain')] : []));
        });

        return response()->json(['mensaje' => 'Actualizado', 'data' => $this->formato($jugador->fresh(['person', 'equipo']))], 200);
    }

    /**
     * Cambia al jugador de equipo y deja el historial: el equipo anterior queda
     * cerrado con la fecha de hoy. Motivo: TRASPASO (normal) o DESERCION.
     */
    public function transfer(Request $request, $player_id)
    {
        $jugador = player::with('person')->where('player_id', $player_id)->where('status', 'V')->first();
        if (!$jugador) {
            return response()->json(['error' => 'Jugador no encontrado'], 404);
        }

        $validator = Validator::make($request->all(), [
            'equipo_id' => ['required', 'integer', 'exists:equipos,equipo_id'],
            'shirt_number' => ['required', 'integer', 'min:0', 'max:99'],
            'reason' => ['nullable', 'in:TRASPASO,DESERCION'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [
            'equipo_id.required' => 'Seleccione el equipo nuevo.',
            'shirt_number.required' => 'El número de camiseta es obligatorio.',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        if ((int) $request->equipo_id === (int) $jugador->equipo_id) {
            return response()->json(['errors' => ['equipo_id' => ['El jugador ya está en ese equipo.']]], 422);
        }
        if ($error = $this->dorsalOcupado($request->equipo_id, $request->shirt_number)) {
            return response()->json(['errors' => ['shirt_number' => [$error]]], 422);
        }

        DB::transaction(function () use ($request, $jugador) {
            $hoy = Carbon::today();
            PlayerTeamHistory::where('person_id', $jugador->person_id)->whereNull('to_date')
                ->update(['to_date' => $hoy, 'notes' => $request->notes]);

            $jugador->update(['equipo_id' => $request->equipo_id, 'shirt_number' => $request->shirt_number]);

            PlayerTeamHistory::create([
                'person_id' => $jugador->person_id,
                'player_id' => $jugador->player_id,
                'equipo_id' => $request->equipo_id,
                'from_date' => $hoy,
                'reason' => $request->input('reason', 'TRASPASO'),
                'notes' => $request->notes,
                'created_by' => $request->user()?->id,
            ]);
        });

        return response()->json(['mensaje' => 'Traspaso registrado', 'data' => $this->formato($jugador->fresh(['person', 'equipo']))]);
    }

    public function destroy(Request $request, $player_id)
    {
        $jugador = player::where('player_id', $player_id)->where('status', 'V')->first();
        if (!$jugador) {
            return response()->json(['error' => 'Jugador no encontrado'], 404);
        }

        DB::transaction(function () use ($jugador) {
            $jugador->update(['status' => 'E']);
            PlayerTeamHistory::where('player_id', $jugador->player_id)->whereNull('to_date')
                ->update(['to_date' => Carbon::today(), 'notes' => 'Baja del jugador']);
        });

        return response()->json(['mensaje' => 'Eliminado lógicamente'], 200);
    }

    private function dorsalOcupado($equipoId, $dorsal, $ignorarPlayerId = null): ?string
    {
        $ocupado = player::where('equipo_id', $equipoId)
            ->where('shirt_number', $dorsal)
            ->where('status', 'V')
            ->when($ignorarPlayerId, fn ($q) => $q->where('player_id', '!=', $ignorarPlayerId))
            ->first();

        return $ocupado ? "El número {$dorsal} ya lo usa {$ocupado->last_name} {$ocupado->name} en este equipo." : null;
    }

    private function camposSincronizados($persona): array
    {
        return [
            'ci' => $persona->ci,
            'name' => $persona->names,
            'last_name' => $persona->last_names,
            'birthdate' => $persona->birthdate?->format('Y-m-d'),
            'genre' => $persona->gender,
        ];
    }
}
