<?php

namespace App\Http\Controllers;

use App\Services\PersonService;

class PersonController extends Controller
{
    /**
     * Busca una persona por cédula. Lo usan las fichas de jugador y dirigente:
     * si la persona existe, el formulario se autocompleta y se avisa si ya
     * juega en otro equipo o dirige alguno.
     */
    public function byCi($ci)
    {
        $persona = PersonService::buscarPorCi($ci);
        if (!$persona) {
            return response()->json(['encontrado' => false, 'data' => null]);
        }

        $persona->load([
            'activePlayer.equipo:equipo_id,nombre_completo',
            'leaderships' => fn ($q) => $q->where('status', 'V')->with('equipo:equipo_id,nombre_completo'),
            'teamHistory.equipo:equipo_id,nombre_completo',
        ]);

        return response()->json([
            'encontrado' => true,
            'data' => [
                'person_id' => $persona->person_id,
                'document_type' => $persona->document_type,
                'ci' => $persona->ci,
                'name' => $persona->names,
                'last_name' => $persona->last_names,
                'birthdate' => $persona->birthdate?->format('Y-m-d'),
                'age' => $persona->age,
                'genre' => $persona->gender,
                'phone1' => $persona->phone1,
                'phone2' => $persona->phone2,
                'email' => $persona->email,
                'address' => $persona->address,
                'photo_url' => $persona->photo_url,
                'jugador_activo' => $persona->activePlayer ? [
                    'player_id' => $persona->activePlayer->player_id,
                    'equipo_id' => $persona->activePlayer->equipo_id,
                    'equipo' => $persona->activePlayer->equipo?->nombre_completo,
                    'shirt_number' => $persona->activePlayer->shirt_number,
                ] : null,
                'dirige' => $persona->leaderships->map(fn ($l) => [
                    'team_leader_id' => $l->team_leader_id,
                    'equipo_id' => $l->equipo_id,
                    'equipo' => $l->equipo?->nombre_completo,
                ])->values(),
                'historial' => $persona->teamHistory->map(fn ($h) => [
                    'equipo' => $h->equipo?->nombre_completo,
                    'desde' => $h->from_date?->format('Y-m-d'),
                    'hasta' => $h->to_date?->format('Y-m-d'),
                    'motivo' => $h->reason,
                ])->values(),
                // Fase 4: aquí se agregan las multas y sanciones pendientes de la persona y de su ex equipo
            ],
        ]);
    }
}
