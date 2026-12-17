<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, HasRoles;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'ci',
        'name',
        'last_name',
        'birthdate',
        'country',
        'city',
        'cellphone',
        'rol',
        'img',
        'email',
        'password',
        'status',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];

    /**
     * Datos de sesión que recibe el frontend: usuario, roles y permisos.
     * El frontend filtra menú, rutas y botones con 'permisos'; la seguridad real
     * la aplican los middleware 'permission:' en routes/api.php.
     */
    public function authPayload(): array
    {
        return [
            'id' => $this->id,
            'nombre' => trim($this->name . ' ' . ($this->last_name ?? '')),
            'email' => $this->email,
            'roles' => $this->getRoleNames()->values(),
            'permisos' => $this->getAllPermissions()->pluck('name')->values(),
        ];
    }
}
