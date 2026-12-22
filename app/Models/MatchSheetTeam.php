<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MatchSheetTeam extends Model
{
    protected $table = 'match_sheet_teams';
    protected $primaryKey = 'match_sheet_team_id';
    protected $fillable = [
        'match_sheet_id', 'equipo_id', 'role', 'roster', 'total_amount',
        'has_ball', 'has_armband', 'paid', 'payment_method',
    ];
    protected $casts = [
        'roster' => 'array',
        'total_amount' => 'decimal:2',
        'has_ball' => 'boolean',
        'has_armband' => 'boolean',
        'paid' => 'boolean',
    ];

    public function sheet()
    {
        return $this->belongsTo(MatchSheet::class, 'match_sheet_id', 'match_sheet_id');
    }

    public function equipo()
    {
        return $this->belongsTo(equipo::class, 'equipo_id', 'equipo_id');
    }
}
