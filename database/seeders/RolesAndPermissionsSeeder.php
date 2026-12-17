<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Roles y permisos de la Liga Deportiva Barrial Divino Niño.
 *
 * Todos los usuarios autenticados pueden VER todo el sistema (las rutas GET solo piden token).
 * Los permisos "*.editar" controlan quién crea, modifica o elimina en cada módulo.
 * Un usuario puede tener varios roles; por ejemplo, el vicepresidente que también
 * dirige la Comisión de Programación recibe VICEPRESIDENTE y PROGRAMACION.
 *
 * Se puede ejecutar varias veces: no duplica nada.
 *   php artisan db:seed --class=RolesAndPermissionsSeeder
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public const PERMISOS = [
        'equipos.editar'    => 'Equipos y dirigentes',
        'jugadores.editar'  => 'Jugadores (ficha de calificación)',
        'torneos.editar'    => 'Torneos, categorías del torneo e inscripción de equipos',
        'fixture.editar'    => 'Fixture, horarios, eliminatorias y ajustes de posiciones',
        'resultados.editar' => 'Hoja de vocalía: goles, tarjetas, cambios, cierre del partido',
        'tarifas.editar'    => 'Valores de vocalía, sanciones y multas',
        'catalogos.editar'  => 'Catálogos generales (categorías)',
        'usuarios.editar'   => 'Usuarios y roles',
    ];

    public const ROLES = [
        'SUPERADMIN'     => ['*'],
        'CALIFICACION'   => ['jugadores.editar'],
        'PENALIZACION'   => ['resultados.editar'],
        'PROGRAMACION'   => ['torneos.editar', 'fixture.editar'],
        'TESORERA'       => ['equipos.editar', 'tarifas.editar'],
        'PRESIDENTE'     => [],
        'VICEPRESIDENTE' => [],
    ];

    // Valores que hoy tiene la columna users.rol (texto libre) => rol nuevo.
    private const ROL_ANTERIOR = [
        'administrador' => 'SUPERADMIN',
        'admin'         => 'SUPERADMIN',
        'superadmin'    => 'SUPERADMIN',
        'presidente'    => 'PRESIDENTE',
        'vicepresidente'=> 'VICEPRESIDENTE',
        'tesorera'      => 'TESORERA',
        'tesorero'      => 'TESORERA',
    ];

    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (array_keys(self::PERMISOS) as $nombre) {
            Permission::firstOrCreate(['name' => $nombre, 'guard_name' => 'web']);
        }

        foreach (self::ROLES as $rol => $permisos) {
            $role = Role::firstOrCreate(['name' => $rol, 'guard_name' => 'web']);
            $role->syncPermissions($permisos === ['*'] ? array_keys(self::PERMISOS) : $permisos);
        }

        // Pasa a los usuarios existentes el rol que tenían en texto, solo si aún no tienen ninguno.
        User::all()->each(function (User $user) {
            if ($user->roles()->exists()) {
                return;
            }
            $nuevo = self::ROL_ANTERIOR[mb_strtolower(trim((string) $user->rol))] ?? null;
            if ($nuevo) {
                $user->assignRole($nuevo);
            } else {
                $this->command?->warn("Usuario {$user->email} sin rol reconocido ('{$user->rol}'): asígnelo en Usuarios y roles.");
            }
        });

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
