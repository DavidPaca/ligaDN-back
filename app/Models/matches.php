<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class matches extends Model
{
    use HasFactory;
    protected $primaryKey = 'match_id';

    /**
     * 'status' (V/E) es borrado lógico. 'status_match' (PR/AP/SU/JU) es el estado
     * deportivo del partido: lo pone Fixture (PR/AP/SU) o Vocalía al cerrar el
     * acta (JU, vía match-close). Son catálogos distintos, no confundir.
     */
    public const ESTADOS_MATCH = ['PR' => 'Programado', 'AP' => 'Aplazado', 'SU' => 'Suspendido', 'JU' => 'Jugado'];
    public const ESTADOS_MATCH_REPROGRAMABLES = ['PR', 'AP', 'SU'];

    protected $fillable = [
        'championship_category_id',
        'round_number',
        'leg',
        'stage',
        'status_match',
        'round_name',
        'local_team_id',
        'visitor_team_id',
        'home_from_match_id',
        'away_from_match_id',
        'playing_schedule_id',
        'vocalia_id',
        'vocal_team_id',
        'referee_id',
        'match_date',
        'field_number',
        'observations',
        'home_penalties',
        'away_penalties',
        'status',
    ];

    protected $casts = [
        'home_penalties' => 'integer',
        'away_penalties' => 'integer',
    ];

    public function localTeam()
    {
        return $this->belongsTo(equipo::class, 'local_team_id', 'equipo_id');
    }

    public function visitorTeam()
    {
        return $this->belongsTo(equipo::class, 'visitor_team_id', 'equipo_id');
    }

    public function championshipCategory()
    {
        return $this->belongsTo(championship_categories::class, 'championship_category_id', 'championship_category_id');
    }

    public function vocalTeam()
    {
        return $this->belongsTo(equipo::class, 'vocal_team_id', 'equipo_id');
    }

    public function sheet()
    {
        return $this->hasOne(MatchSheet::class, 'match_id', 'match_id')->where('status', 'V');
    }

    public function playingSchedule()
    {
        return $this->belongsTo(playing_schedule::class, 'playing_schedule_id', 'playing_schedule_id');
    }
}
