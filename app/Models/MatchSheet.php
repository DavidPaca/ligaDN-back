<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MatchSheet extends Model
{
    protected $table = 'match_sheets';
    protected $primaryKey = 'match_sheet_id';
    protected $fillable = [
        'match_id', 'sheet_number', 'championship_id', 'championship_category_id',
        'referee_name', 'referee_rating_id', 'vocal_observations', 'referee_observations',
        'penalty_notes', 'digitized_at', 'digitized_by', 'print_count', 'last_printed_at',
        'created_by', 'status',
    ];
    protected $casts = [
        'digitized_at' => 'datetime',
        'last_printed_at' => 'datetime',
    ];

    public function match()
    {
        return $this->belongsTo(matches::class, 'match_id', 'match_id');
    }

    public function teams()
    {
        return $this->hasMany(MatchSheetTeam::class, 'match_sheet_id', 'match_sheet_id');
    }

    public function charges()
    {
        return $this->hasMany(Charge::class, 'match_sheet_id', 'match_sheet_id');
    }

    // Número impreso: 0153
    public function getNumeroAttribute(): string
    {
        return str_pad((string) $this->sheet_number, 4, '0', STR_PAD_LEFT);
    }
}
