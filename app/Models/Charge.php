<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Cobro a un equipo. El monto se copia al crearlo (no depende de la tarifa vigente).
 * status: PE pendiente | PA pagado | AN anulado
 * origin_type: PARTIDO (vocalía) | SANCION | MULTA | INSCRIPCION | GARANTIA | MANUAL
 */
class Charge extends Model
{
    public const PENDIENTE = 'PE';
    public const PAGADO = 'PA';
    public const ANULADO = 'AN';

    protected $table = 'charges';
    protected $primaryKey = 'charge_id';
    protected $fillable = [
        'championship_id', 'championship_category_id', 'equipo_id', 'charge_concept_id',
        'concept_code', 'description', 'quantity', 'unit_amount', 'amount',
        'origin_type', 'origin_id', 'match_id', 'match_sheet_id',
        'status', 'paid_at', 'payment_method', 'created_by',
    ];
    protected $casts = [
        'quantity' => 'decimal:2',
        'unit_amount' => 'decimal:2',
        'amount' => 'decimal:2',
        'paid_at' => 'datetime',
    ];

    public function concept()
    {
        return $this->belongsTo(ChargeConcept::class, 'charge_concept_id', 'charge_concept_id');
    }

    public function equipo()
    {
        return $this->belongsTo(equipo::class, 'equipo_id', 'equipo_id');
    }
}
