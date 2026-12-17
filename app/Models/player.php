<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class player extends Model
{
    use HasFactory;
    protected $primaryKey = 'player_id';
    protected $fillable = ['person_id', 'equipo_id', 'ci', 'name', 'last_name', 'birthdate', 'shirt_number', 'player_position', 'genre', 'is_captain', 'status', 'created_at', 'updated_at'];

    public function person()
    {
        return $this->belongsTo(Person::class, 'person_id', 'person_id');
    }

    public function equipo()
    {
        return $this->belongsTo(equipo::class, 'equipo_id', 'equipo_id');
    }
}
