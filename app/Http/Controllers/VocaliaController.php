<?php

namespace App\Http\Controllers;

use App\Models\vocalia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class VocaliaController extends Controller
{
    private function reglas(bool $creando): array
    {
        return [
            'details'      => ($creando ? 'required' : 'sometimes|required') . '|string|max:255',
            'description'  => 'nullable|string|max:500',
            'price'        => 'nullable|numeric|decimal:0,2|min:0|max:99999999.99',
            'date_vacalia' => 'nullable|date',
            'status'       => 'nullable|in:V,E',
        ];
    }

    private function mensajes(): array
    {
        return [
            'details.required'  => 'Debe ingresar el nombre de la vocalía.',
            'details.max'       => 'El nombre de la vocalía no puede superar los 255 caracteres.',
            'description.max'   => 'La descripción no puede superar los 500 caracteres.',
            'price.numeric'     => 'El valor debe ser un número.',
            'price.decimal'     => 'El valor admite hasta 2 decimales.',
            'price.min'         => 'El valor no puede ser negativo.',
            'price.max'         => 'El valor es demasiado grande.',
            'date_vacalia.date' => 'La fecha de la vocalía no es válida.',
            'status.in'         => 'El estado debe ser V (vigente) o E (eliminado).',
        ];
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $vocaliaAll = vocalia::where('status', 'V')
            ->get();
        return $vocaliaAll;
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request)
    {
        $validator = Validator::make($request->all(), $this->reglas(true), $this->mensajes());
        if ($validator->fails()) {
            return response()->json(['error' => 'Datos inválidos', 'detalles' => $validator->errors()], 422);
        }

        // 1. Recolectar datos con un valor por defecto para el estado
        $data = $request->only(['details', 'description', 'price']);
        $data['status'] = $request->input('status') ?: 'V';
        // La columna se llama 'date_vacalia'; si no se envía, se usa la fecha de hoy
        $data['date_vacalia'] = $request->input('date_vacalia') ?: now()->format('Y-m-d');
        // 2. Crear el registro en la DB
        try {
            $nuevoVocalia = vocalia::create($data);

            return response()->json([
                'mensaje' => 'Vocalia creado con éxito',
                'data' => $nuevoVocalia
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'No se pudo crear la vocalia',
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
    public function show(vocalia $vocalia)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(vocalia $vocalia)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $vocalia_id)
    {
        $validator = Validator::make($request->all(), $this->reglas(false), $this->mensajes());
        if ($validator->fails()) {
            return response()->json(['error' => 'Datos inválidos', 'detalles' => $validator->errors()], 422);
        }

        try {
            $vocalia = vocalia::find($vocalia_id); // Buscamos con el parámetro de la URL

            if (!$vocalia) {
                return response()->json(['error' => 'Vocalia no encontrado'], 404);
            }

            $vocalia->update($request->only(['details', 'description', 'price', 'date_vacalia', 'status']));

            return response()->json([
                'mensaje' => 'Vocalia actualizado con éxito',
                'data' => $vocalia
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'No se pudo actualizar la vocalia actual',
                'detalles' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($vocalia_id)
    {
        try {
            // 1. Buscar el vocalia por el ID de la URL
            $vocalia = vocalia::find($vocalia_id);
            // 2. Verificar si existe
            if (!$vocalia) {
                return response()->json([
                    'status' => 'error',
                    'mensaje' => 'La vocalia que intenta eliminar no existe'
                ], 404);
            }

            // 3. Borrado Lógico: Cambiamos el estado_campeonato a 'A'
            // También podrías cambiar el 'estado' a 'I' (Inactivo) si gustas
            $vocalia->update([
                'status' => 'E',
            ]);

            return response()->json([
                'status' => 'success',
                'mensaje' => 'Vocalia eliminado correctamente (lógicamente)',
                'data' => $vocalia
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'error' => 'No se pudo eliminar la vocalia',
                'detalles' => $e->getMessage()
            ], 500);
        }
    }
}
