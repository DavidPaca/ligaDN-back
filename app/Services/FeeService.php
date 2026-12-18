<?php

namespace App\Services;

use App\Models\ChargeConcept;
use App\Models\Fee;
use Illuminate\Support\Collection;

/**
 * Montos vigentes de cada concepto de cobro.
 * Orden de prioridad: tarifa de la categoría > tarifa del torneo > monto por defecto del concepto.
 * Quien registre un cobro debe COPIAR el monto en ese momento (no guardar solo la referencia),
 * para que cambiar una tarifa no altere cobros ya hechos.
 */
class FeeService
{
    /**
     * Todos los conceptos vigentes con su monto efectivo y de dónde sale.
     * origen: CONCEPTO | TORNEO | CATEGORIA
     */
    public static function vigentes(int $championshipId, ?int $championshipCategoryId = null): Collection
    {
        $tarifas = Fee::where('championship_id', $championshipId)
            ->where(function ($q) use ($championshipCategoryId) {
                $q->whereNull('championship_category_id');
                if ($championshipCategoryId) {
                    $q->orWhere('championship_category_id', $championshipCategoryId);
                }
            })
            ->get();

        return ChargeConcept::where('status', 'V')->orderBy('sort_order')->get()->map(function (ChargeConcept $c) use ($tarifas, $championshipCategoryId) {
            $delTorneo = $tarifas->first(fn ($t) => (int) $t->charge_concept_id === (int) $c->charge_concept_id && $t->championship_category_id === null);
            $deCategoria = $championshipCategoryId
                ? $tarifas->first(fn ($t) => (int) $t->charge_concept_id === (int) $c->charge_concept_id && (int) $t->championship_category_id === $championshipCategoryId)
                : null;

            $origen = $deCategoria ? 'CATEGORIA' : ($delTorneo ? 'TORNEO' : 'CONCEPTO');
            $monto = $deCategoria->amount ?? $delTorneo->amount ?? $c->default_amount;

            return [
                'charge_concept_id' => $c->charge_concept_id,
                'code' => $c->code,
                'name' => $c->name,
                'group' => $c->group,
                'periodicity' => $c->periodicity,
                'manual_amount' => $c->manual_amount,
                'requires_description' => $c->requires_description,
                'refundable' => $c->refundable,
                'amount' => (float) $monto,
                'origen' => $origen,
                'monto_concepto' => (float) $c->default_amount,
                'monto_torneo' => $delTorneo ? (float) $delTorneo->amount : null,
                'monto_categoria' => $deCategoria ? (float) $deCategoria->amount : null,
            ];
        });
    }

    // Monto de un concepto por su código (p. ej. 'TA', 'ARBITRAJE')
    public static function monto(string $code, int $championshipId, ?int $championshipCategoryId = null): float
    {
        $fila = self::vigentes($championshipId, $championshipCategoryId)->firstWhere('code', $code);
        return $fila ? $fila['amount'] : 0.0;
    }

    // Suma de los conceptos de vocalía (hoy $13 por equipo y partido)
    public static function totalVocalia(int $championshipId, ?int $championshipCategoryId = null): float
    {
        return round(self::vigentes($championshipId, $championshipCategoryId)->where('group', 'VOCALIA')->sum('amount'), 2);
    }
}
