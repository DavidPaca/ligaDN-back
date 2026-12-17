<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class match_details extends Model
{
    use HasFactory;
    protected $primaryKey = 'match_detail_id';

    protected $fillable = [
        'match_id',
        'player_id',
        'equipo_id',
        'referee_sanction_id',
        'event_type',
        'minute',
        'is_own_goal',
        'period',
        'status',
    ];

    protected $casts = [
        'is_own_goal' => 'boolean',
    ];

    public function player()
    {
        return $this->belongsTo(player::class, 'player_id', 'player_id');
    }

    public function equipo()
    {
        return $this->belongsTo(equipo::class, 'equipo_id', 'equipo_id');
    }
}
