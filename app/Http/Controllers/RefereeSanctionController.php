<?php

namespace App\Http\Controllers;

use App\Models\referee_sanction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class RefereeSanctionController extends Controller
{
    private function reglas(bool $creando): array
    {
        return [
            'details'       => ($creando ? 'required' : 'sometimes|required') . '|string|max:255',
            'date_sanction' => 'nullable|date',
            'description'   => 'nullable|string|max:500',
            'price'         => 'nullable|numeric|decimal:0,2|min:0|max:99999999.99',
            'word_initials' => 'nullable|string|max:10',
            'status'        => 'nullable|in:V,E',
        ];
    }

    private function mensajes(): array
    {
        return [
            'details.required'     => 'Debe ingresar el nombre de la sanción.',
            'details.max'          => 'El nombre de la sanción no puede superar los 255 caracteres.',
            'date_sanction.date'   => 'La fecha de la sanción no es válida.',
            'description.max'      => 'La descripción no puede superar los 500 caracteres.',
            'price.numeric'        => 'El valor debe ser un número.',
            'price.decimal'        => 'El valor admite hasta 2 decimales.',
            'price.min'            => 'El valor no puede ser negativo.',
            'price.max'            => 'El valor es demasiado grande.',
            'word_initials.max'    => 'Las iniciales no pueden superar los 10 caracteres.',
            'status.in'            => 'El estado debe ser V (vigente) o E (eliminado).',
        ];
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $referee_sanctionAll = referee_sanction::where('status', 'V')
        ->get();   
        return $referee_sanctionAll;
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

        $data = $request->only(['details', 'date_sanction', 'description', 'price', 'word_initials']);
        $data['status'] = $request->input('status') ?: 'V';

        try {
            $nuevoRefereeSanction = referee_sanction::create($data);

            return response()->json([
                'mensaje' => 'Referee Sanction creado con éxito',
                'data' => $nuevoRefereeSanction
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'No se pudo crear el referee sanction',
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
    public function show(referee_sanction $referee_sanction)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(referee_sanction $referee_sanction)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $referee_sanction_id)
    {
        $validator = Validator::make($request->all(), $this->reglas(false), $this->mensajes());
        if ($validator->fails()) {
            return response()->json(['error' => 'Datos inválidos', 'detalles' => $validator->errors()], 422);
        }

        try {
            $referee_sanction = referee_sanction::find($referee_sanction_id); // Buscamos con el parámetro de la URL

            if (!$referee_sanction) {
                return response()->json(['error' => 'Referee Sanction no encontrado'], 404);
            }

            $referee_sanction->update($request->only(['details', 'date_sanction', 'description', 'price', 'word_initials', 'status']));

            return response()->json([
                'mensaje' => 'Referee Sanction actualizado con éxito',
                'data' => $referee_sanction
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'No se pudo actualizar el referee sanction actual',
                'detalles' => $e->getMessage()
            ], 500);
        }   
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($referee_sanction_id)
    {
        try {
            // 1. Buscar el referee sanction por el ID de la URL
            $referee_sanction = referee_sanction::find($referee_sanction_id);
            // 2. Verificar si existe
            if (!$referee_sanction) {
                return response()->json([
                    'status' => 'error',
                    'mensaje' => 'El referee sanction que intenta eliminar no existe'
                ], 404);
            }

            // 3. Borrado Lógico: Cambiamos el estado_campeonato a 'A'
            // También podrías cambiar el 'estado' a 'I' (Inactivo) si gustas
            $referee_sanction->update([
                'status' => 'E',
            ]);

            return response()->json([
                'status' => 'success',
                'mensaje' => 'Referee Sanction eliminado correctamente (lógicamente)',
                'data' => $referee_sanction
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'error' => 'No se pudo eliminar el referee sanction',
                'detalles' => $e->getMessage()
            ], 500);
        }   
    }
}
