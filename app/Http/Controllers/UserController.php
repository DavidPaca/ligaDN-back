<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

/**
 * Gestión de usuarios del sistema y sus roles (solo SUPERADMIN).
 * Un usuario puede tener varios roles; sus permisos se suman.
 */
class UserController extends Controller
{
    public function index()
    {
        $users = User::with('roles')->orderBy('name')->get()->map(fn (User $u) => [
            'id' => $u->id,
            'ci' => $u->ci,
            'name' => $u->name,
            'last_name' => $u->last_name,
            'email' => $u->email,
            'cellphone' => $u->cellphone,
            'status' => $u->status,
            'roles' => $u->getRoleNames()->values(),
        ]);

        return response()->json(['data' => $users]);
    }

    public function roles()
    {
        $roles = Role::with('permissions')->orderBy('name')->get()->map(fn (Role $r) => [
            'name' => $r->name,
            'permisos' => $r->permissions->pluck('name')->values(),
        ]);

        return response()->json(['data' => $roles]);
    }

    public function create(Request $request)
    {
        $validator = Validator::make($request->all(), $this->rules(), $this->messages());
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user = DB::transaction(function () use ($request) {
            $user = User::create([
                'ci' => $request->ci,
                'name' => $request->name,
                'last_name' => $request->last_name,
                'cellphone' => $request->cellphone,
                'email' => $request->email,
                'password' => $request->password, // el cast 'hashed' del modelo la cifra
                'rol' => implode(',', $request->roles),
                'status' => 'V',
            ]);
            $user->syncRoles($request->roles);
            return $user;
        });

        return response()->json(['message' => 'Usuario creado correctamente', 'data' => $user->authPayload()], 201);
    }

    public function update(Request $request, $user_id)
    {
        $user = User::find($user_id);
        if (!$user) {
            return response()->json(['error' => 'Usuario no encontrado'], 404);
        }

        $validator = Validator::make($request->all(), $this->rules($user->id), $this->messages());
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // Nadie puede quitarse a sí mismo el rol SUPERADMIN (evita quedarse sin administrador).
        if ($request->user()->id === $user->id && $user->hasRole('SUPERADMIN') && !in_array('SUPERADMIN', $request->roles, true)) {
            return response()->json(['errors' => ['roles' => ['No puede quitarse a sí mismo el rol SUPERADMIN.']]], 422);
        }

        DB::transaction(function () use ($request, $user) {
            $data = $request->only(['ci', 'name', 'last_name', 'cellphone', 'email']);
            $data['rol'] = implode(',', $request->roles);
            if ($request->filled('password')) {
                $data['password'] = $request->password;
            }
            $user->update($data);
            $user->syncRoles($request->roles);
        });

        return response()->json(['message' => 'Usuario actualizado correctamente', 'data' => $user->fresh()->authPayload()]);
    }

    // Borrado lógico: el usuario queda inactivo y se cierran todas sus sesiones.
    public function destroy(Request $request, $user_id)
    {
        $user = User::find($user_id);
        if (!$user) {
            return response()->json(['error' => 'Usuario no encontrado'], 404);
        }
        if ($request->user()->id === $user->id) {
            return response()->json(['errors' => ['user_id' => ['No puede desactivar su propio usuario.']]], 422);
        }

        $user->update(['status' => 'E']);
        $user->tokens()->delete();

        return response()->json(['message' => 'Usuario desactivado correctamente']);
    }

    private function rules(?int $userId = null): array
    {
        return [
            'ci' => ['nullable', 'string', 'max:13'],
            'name' => ['required', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'cellphone' => ['nullable', 'string', 'max:15'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($userId)],
            'password' => [$userId ? 'nullable' : 'required', 'string', 'min:8'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', Rule::exists('roles', 'name')],
        ];
    }

    private function messages(): array
    {
        return [
            'name.required' => 'El nombre es obligatorio.',
            'email.required' => 'El correo es obligatorio.',
            'email.email' => 'El correo no es válido.',
            'email.unique' => 'Ya existe un usuario con ese correo.',
            'password.required' => 'La contraseña es obligatoria.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'roles.required' => 'Seleccione al menos un rol.',
            'roles.*.exists' => 'Uno de los roles seleccionados no existe.',
        ];
    }
}
