<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class championship_teams extends Model
{
    use HasFactory;
    protected $primaryKey = 'championship_team_id';
    protected $fillable = ['championship_category_id', 'equipo_id', 'status'];

    public function championship_category()
    {
        return $this->belongsTo(championship_categories::class, 'championship_category_id', 'championship_category_id');
    }

    public function equipo()
    {
        return $this->belongsTo(equipo::class, 'equipo_id', 'equipo_id');
    }
}
