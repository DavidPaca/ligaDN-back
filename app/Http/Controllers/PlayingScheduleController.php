<?php

namespace App\Http\Controllers;

use App\Models\playing_schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PlayingScheduleController extends Controller
{
    private function reglas(bool $creando): array
    {
        return [
            'details'     => ($creando ? 'required' : 'sometimes|required') . '|string|max:255',
            'start_time'  => 'nullable|date_format:H:i',
            'description' => 'nullable|string|max:500',
            'status'      => 'nullable|in:V,E',
        ];
    }

    private function mensajes(): array
    {
        return [
            'details.required'      => 'Debe ingresar el horario.',
            'details.max'           => 'El horario no puede superar los 255 caracteres.',
            'start_time.date_format' => 'La hora debe tener el formato HH:MM.',
            'description.max'       => 'La descripción no puede superar los 500 caracteres.',
            'status.in'             => 'El estado debe ser V (vigente) o E (eliminado).',
        ];
    }

    /**
     * Display a listing of the resource.
     *
     * Ordenado por start_time: es el orden que usa Fixture para llenar cada
     * fecha (horario x cancha), y el que ve el selector de la pantalla.
     */
    public function index()
    {
        return playing_schedule::where('status', 'V')
            ->orderByRaw('start_time IS NULL, start_time')
            ->get();
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create( Request $request)
    {
        $validator = Validator::make($request->all(), $this->reglas(true), $this->mensajes());
        if ($validator->fails()) {
            return response()->json(['error' => 'Datos inválidos', 'detalles' => $validator->errors()], 422);
        }

        // Explícito y no ->only(): un campo omitido debe salir "start_time": null
        // en la respuesta, no desaparecer de golpe.
        $data = [
            'details' => $request->input('details'),
            'start_time' => $request->input('start_time'),
            'description' => $request->input('description'),
            'status' => $request->input('status') ?: 'V',
        ];

        try {
            $nuevoPlayingSchedule = playing_schedule::create($data)->fresh();

            return response()->json([
                'mensaje' => 'Playing Schedule creado con éxito',
                'data' => $nuevoPlayingSchedule
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'No se pudo crear el playing schedule',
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
    public function show(playing_schedule $playing_schedule)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(playing_schedule $playing_schedule)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $playing_schedule_id)
    {
        $validator = Validator::make($request->all(), $this->reglas(false), $this->mensajes());
        if ($validator->fails()) {
            return response()->json(['error' => 'Datos inválidos', 'detalles' => $validator->errors()], 422);
        }

        try {
            $playing_schedule = playing_schedule::find($playing_schedule_id); // Buscamos con el parámetro de la URL

            if (!$playing_schedule) {
                return response()->json(['error' => 'Playing Schedule no encontrado'], 404);
            }

            $playing_schedule->update($request->only(['details', 'start_time', 'description', 'status']));

            return response()->json([
                'mensaje' => 'Playing Schedule actualizado con éxito',
                'data' => $playing_schedule
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'No se pudo actualizar el playing schedule actual',
                'detalles' => $e->getMessage()
            ], 500);
        }   
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy( $playing_schedule_id)
    {
        try {
            // 1. Buscar el playing schedule por el ID de la URL
            $playing_schedule = playing_schedule::find($playing_schedule_id);
            // 2. Verificar si existe
            if (!$playing_schedule) {
                return response()->json([
                    'status' => 'error',
                    'mensaje' => 'El playing schedule que intenta eliminar no existe'
                ], 404);
            }

            // 3. Borrado Lógico: Cambiamos el estado_campeonato a 'A'
            // También podrías cambiar el 'estado' a 'I' (Inactivo) si gustas
            $playing_schedule->update([
                'status' => 'E',
            ]);

            return response()->json([
                'status' => 'success',
                'mensaje' => 'Playing Schedule eliminado correctamente (lógicamente)',
                'data' => $playing_schedule
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'error' => 'No se pudo eliminar el playing schedule',
                'detalles' => $e->getMessage()
            ], 500);
        }   
    }
}
