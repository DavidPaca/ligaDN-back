<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class tournament_phases extends Model
{
    use HasFactory;
    protected $table = 'tournament_phases';
    protected $primaryKey = 'tournament_phases_id';
    protected $fillable = [
        'details',
        'description',
        'has_round_robin',
        'has_elimination',
        'status'
    ];

    protected $casts = [
        'has_round_robin' => 'boolean',
        'has_elimination' => 'boolean',
    ];
}
