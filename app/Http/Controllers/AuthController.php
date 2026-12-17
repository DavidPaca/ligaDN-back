<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'password' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user = User::where('email', $request->email)->first();

        // Un solo mensaje para correo inexistente, clave incorrecta o usuario inactivo:
        // así no se revela qué correos están registrados.
        if (!$user || !$user->password || !Hash::check($request->password, $user->password) || ($user->status ?? 'V') !== 'V') {
            return response()->json([
                'status' => 'error',
                'message' => 'Credenciales incorrectas. Revisa tu email o contraseña.'
            ], 401);
        }

        $token = $user->createToken('token-liga')->plainTextToken;

        return response()->json([
            'status' => 'success',
            'message' => '¡Bienvenido al sistema!',
            'data' => [
                'token' => $token,
                'user' => $user->authPayload(),
            ]
        ], 200);
    }

    // Devuelve el usuario de la sesión con roles y permisos actualizados.
    public function me(Request $request)
    {
        return response()->json(['data' => $request->user()->authPayload()]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Sesión cerrada correctamente'
        ]);
    }
}
