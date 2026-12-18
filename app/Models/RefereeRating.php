<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RefereeRating extends Model
{
    protected $table = 'referee_ratings';
    protected $primaryKey = 'referee_rating_id';
    protected $fillable = ['name', 'sort_order', 'status'];
}
