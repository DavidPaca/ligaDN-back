<?php

namespace App\Http\Controllers;

use App\Models\TeamLeader;
use App\Services\PersonService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Dirigentes (responsables) de los equipos. Los registra la Tesorería.
 * Una persona puede dirigir varios equipos y además jugar en uno de ellos.
 */
class TeamLeaderController extends Controller
{
    public function index()
    {
        return response()->json(['data' => $this->consulta()->get()->map(fn ($l) => $this->formato($l))]);
    }

    public function byTeam($equipo_id)
    {
        return response()->json(['data' => $this->consulta()->where('equipo_id', $equipo_id)->get()->map(fn ($l) => $this->formato($l))]);
    }

    public function create(Request $request)
    {
        $persona = PersonService::buscarPorCi($request->input('ci'));

        $validator = Validator::make(
            $request->all(),
            array_merge(PersonService::rules($persona?->person_id), [
                'equipo_id' => ['required', 'integer', 'exists:equipos,equipo_id'],
                'phone1' => ['required', 'string', 'max:15'],
            ]),
            array_merge(PersonService::messages(), [
                'equipo_id.required' => 'Seleccione el equipo.',
                'phone1.required' => 'El teléfono es obligatorio para el dirigente.',
            ])
        );
        $validator->after(function ($v) use ($request) {
            if ($msg = PersonService::cedulaInvalida($request)) {
                $v->errors()->add('ci', $msg);
            }
        });
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        if ($persona && TeamLeader::where('person_id', $persona->person_id)->where('equipo_id', $request->equipo_id)->where('status', 'V')->exists()) {
            return response()->json(['errors' => ['ci' => ['Esta persona ya es dirigente de este equipo.']]], 422);
        }

        $dirigente = DB::transaction(function () use ($request, $persona) {
            $persona = PersonService::guardar($request, $persona);
            return TeamLeader::create([
                'person_id' => $persona->person_id,
                'equipo_id' => $request->equipo_id,
                'from_date' => Carbon::today(),
                'status' => 'V',
            ]);
        });

        return response()->json(['mensaje' => 'Dirigente registrado', 'data' => $this->formato($dirigente->load(['person', 'equipo']))], 201);
    }

    // Actualiza los datos de contacto del dirigente (su persona)
    public function update(Request $request, $team_leader_id)
    {
        $dirigente = TeamLeader::with('person')->where('team_leader_id', $team_leader_id)->where('status', 'V')->first();
        if (!$dirigente) {
            return response()->json(['error' => 'Dirigente no encontrado'], 404);
        }

        $reglas = PersonService::rules($dirigente->person_id);
        foreach (['ci', 'name', 'last_name'] as $campo) {
            $reglas[$campo][0] = 'sometimes';
        }
        $validator = Validator::make($request->all(), $reglas, PersonService::messages());
        $validator->after(function ($v) use ($request) {
            if ($request->filled('ci') && ($msg = PersonService::cedulaInvalida($request))) {
                $v->errors()->add('ci', $msg);
            }
        });
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        PersonService::guardar($request, $dirigente->person);

        return response()->json(['mensaje' => 'Dirigente actualizado', 'data' => $this->formato($dirigente->fresh(['person', 'equipo']))]);
    }

    // Deja de ser dirigente del equipo desde hoy (se conserva el registro)
    public function destroy($team_leader_id)
    {
        $dirigente = TeamLeader::where('team_leader_id', $team_leader_id)->where('status', 'V')->first();
        if (!$dirigente) {
            return response()->json(['error' => 'Dirigente no encontrado'], 404);
        }
        $dirigente->update(['status' => 'E', 'to_date' => Carbon::today()]);

        return response()->json(['mensaje' => 'Dirigente retirado del equipo']);
    }

    private function consulta()
    {
        return TeamLeader::with(['person.activePlayer.equipo:equipo_id,nombre_completo', 'equipo:equipo_id,nombre_completo'])
            ->where('status', 'V')
            ->orderBy('equipo_id');
    }

    private function formato(TeamLeader $l): array
    {
        $p = $l->person;
        return [
            'team_leader_id' => $l->team_leader_id,
            'equipo_id' => $l->equipo_id,
            'equipo' => $l->equipo?->nombre_completo,
            'from_date' => $l->from_date?->format('Y-m-d'),
            'person_id' => $p?->person_id,
            'ci' => $p?->ci,
            'name' => $p?->names,
            'last_name' => $p?->last_names,
            'phone1' => $p?->phone1,
            'phone2' => $p?->phone2,
            'email' => $p?->email,
            'address' => $p?->address,
            'photo_url' => $p?->photo_url,
            // Si además juega, en qué equipo
            'juega_en' => $p?->activePlayer?->equipo?->nombre_completo,
        ];
    }
}
