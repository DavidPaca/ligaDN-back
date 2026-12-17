<?php

namespace App\Http\Controllers;

use App\Models\equipo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class EquipoController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $equipoAll = equipo::where('estado', 'V')
            // ->orderBy('nombre_completo')
            ->get();
        // return response()->json($equipoAll);
        return $equipoAll;
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request)
    {
        // 1. Validar los datos recibidos
        $validator = \Validator::make($request->all(), [
            'nombre_completo' => 'required|string|max:255',
            'nombre_corto'    => 'nullable|string|max:255',
            'abrebiatura'     => 'nullable|string|max:255',
            'descripcion'     => 'nullable|string|max:500',
            'imagen'          => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            // 'genre'           => 'nullable|in:M,F',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'error' => 'Datos inválidos',
                'detalles' => $validator->errors()
            ], 422);
        }

        // 2. Recolectar solo los campos permitidos, con un valor por defecto para el estado
        $data = $request->only(['nombre_completo', 'nombre_corto', 'abrebiatura', 'descripcion', 'genre']);
        $data['estado'] = $request->filled('estado') ? $request->input('estado') : 'V';

        // 3. Subir la imagen (si viene) y guardar solo la ruta relativa en la BD
        if ($request->hasFile('imagen')) {
            $nombreGenerado = Str::random(20) . '.' . $request->file('imagen')->extension();
            $data['imagen'] = Storage::disk('public')->putFileAs('equipos', $request->file('imagen'), $nombreGenerado);
        }

        // 4. Crear el registro en la DB
        try {
            $nuevoEquipo = equipo::create($data);

            return response()->json([
                'mensaje' => 'Equipo creado con éxito',
                'data' => $nuevoEquipo
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'No se pudo crear el equipo',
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
    public function show(equipo $equipo)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(equipo $equipo)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $equipo_id)
    {
        // 1. Validar genre e imagen si se envían
        $validator = \Validator::make($request->all(), [
            'genre'  => 'nullable|in:M,F',
            'imagen' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        if ($validator->fails()) {
            return response()->json(['error' => 'Datos inválidos', 'detalles' => $validator->errors()], 422);
        }

        try {
            $equipo = equipo::find($equipo_id);

            if (!$equipo) {
                return response()->json(['error' => 'Equipo no encontrado'], 404);
            }

            $data = $request->except('imagen');

            // Si llega una imagen nueva, reemplaza la anterior en disco
            if ($request->hasFile('imagen')) {
                if ($equipo->imagen) {
                    Storage::disk('public')->delete($equipo->imagen);
                }
                $nombreGenerado = Str::random(20) . '.' . $request->file('imagen')->extension();
                $data['imagen'] = Storage::disk('public')->putFileAs('equipos', $request->file('imagen'), $nombreGenerado);
            }

            $equipo->update($data);

            return response()->json([
                'mensaje' => 'Equipo actualizado con éxito',
                'data' => $equipo
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'No se pudo actualizar el equipo actual',
                'detalles' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($equipo_id)
    {
        try {
            // 1. Buscar el equipo por el ID de la URL
            $equipo = equipo::find($equipo_id);
            // 2. Verificar si existe
            if (!$equipo) {
                return response()->json([
                    'status' => 'error',
                    'mensaje' => 'El equipo que intenta eliminar no existe'
                ], 404);
            }

            // 3. Borrado Lógico: cambiamos 'estado' a 'E' (Eliminado) para que
            // deje de aparecer en index(), que filtra por estado = 'V'.
            // El estado de participación por campeonato vive en championship_teams.status
            // (un equipo puede estar Activo en un torneo y Retirado en otro).
            $equipo->update([
                'estado' => 'E',
            ]);

            return response()->json([
                'status' => 'success',
                'mensaje' => 'Equipo eliminado correctamente (lógicamente)',
                'data' => $equipo
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'error' => 'No se pudo eliminar el equipo',
                'detalles' => $e->getMessage()
            ], 500);
        }
    }
}
