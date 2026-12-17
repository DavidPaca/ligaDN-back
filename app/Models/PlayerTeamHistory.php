<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlayerTeamHistory extends Model
{
    protected $table = 'player_team_history';
    protected $primaryKey = 'history_id';
    protected $fillable = ['person_id', 'player_id', 'equipo_id', 'from_date', 'to_date', 'reason', 'notes', 'created_by'];
    protected $casts = ['from_date' => 'date:Y-m-d', 'to_date' => 'date:Y-m-d'];

    public function equipo()
    {
        return $this->belongsTo(equipo::class, 'equipo_id', 'equipo_id');
    }
}
