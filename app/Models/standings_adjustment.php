<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class standings_adjustment extends Model
{
    use HasFactory;
    protected $table = 'standings_adjustments';
    protected $primaryKey = 'standings_adjustment_id';
    protected $fillable = [
        'championship_category_id',
        'equipo_id',
        'points',
        'reason',
        'applied_by',
        'status',
    ];

    public function equipo()
    {
        return $this->belongsTo(equipo::class, 'equipo_id', 'equipo_id');
    }

    public function appliedBy()
    {
        return $this->belongsTo(User::class, 'applied_by', 'id');
    }
}
