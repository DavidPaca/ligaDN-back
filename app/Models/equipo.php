<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class equipo extends Model
{
    use HasFactory;

    // Nombre de la tabla (opcional si es el plural del modelo)
    protected $table = 'equipos';
    protected $primaryKey = 'equipo_id';

    // ESTO ES LO QUE FALTA:
    protected $fillable = [
        'nombre_completo',
        'nombre_corto',
        'abrebiatura',
        'descripcion',
        'imagen',
        'genre',
        'estado',
    ];

    protected $appends = ['imagen_url'];

    public function getImagenUrlAttribute()
    {
        return $this->imagen ? Storage::disk('public')->url($this->imagen) : null;
    }
}
