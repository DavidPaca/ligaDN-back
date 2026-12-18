<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChargeConcept extends Model
{
    protected $table = 'charge_concepts';
    protected $primaryKey = 'charge_concept_id';
    protected $fillable = ['code', 'name', 'group', 'periodicity', 'default_amount', 'manual_amount', 'requires_description', 'refundable', 'sort_order', 'status'];
    protected $casts = [
        'default_amount' => 'decimal:2',
        'manual_amount' => 'boolean',
        'requires_description' => 'boolean',
        'refundable' => 'boolean',
    ];
}
