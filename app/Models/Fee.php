<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Fee extends Model
{
    protected $table = 'fees';
    protected $primaryKey = 'fee_id';
    protected $fillable = ['charge_concept_id', 'championship_id', 'championship_category_id', 'amount', 'updated_by'];
    protected $casts = ['amount' => 'decimal:2'];
}
