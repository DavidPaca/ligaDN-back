<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class championship_categories extends Model
{
    use HasFactory;
    protected $primaryKey = 'championship_category_id';
    protected $fillable = ['championship_id', 'category_id', 'max_teams', 'two_legs', 'qualifiers_count', 'tournament_phases_id', 'status', 'created_at', 'updated_at'];

    protected $casts = [
        'two_legs' => 'boolean',
    ];

    public function category()
    {
        return $this->belongsTo(category::class, 'category_id', 'category_id');
    }

    public function championship()
    {
        return $this->belongsTo(championship::class, 'championship_id', 'championship_id');
    }

    public function tournamentPhase()
    {
        return $this->belongsTo(tournament_phases::class, 'tournament_phases_id', 'tournament_phases_id');
    }
}
