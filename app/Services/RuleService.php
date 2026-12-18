<?php

namespace App\Services;

use App\Models\CompetitionRule;
use App\Support\LigaCatalogo;
use Illuminate\Support\Collection;

/**
 * Reglas de la competencia. Prioridad: categoría > torneo > valor por defecto (LigaCatalogo::REGLAS).
 */
class RuleService
{
    public static function vigentes(int $championshipId, ?int $championshipCategoryId = null): Collection
    {
        $guardadas = CompetitionRule::where('championship_id', $championshipId)
            ->where(function ($q) use ($championshipCategoryId) {
                $q->whereNull('championship_category_id');
                if ($championshipCategoryId) {
                    $q->orWhere('championship_category_id', $championshipCategoryId);
                }
            })
            ->get();

        return collect(LigaCatalogo::REGLAS)->map(function ($def, $key) use ($guardadas, $championshipCategoryId) {
            [$label, $tipo, $defecto, $grupo, $min, $max] = $def;
            $delTorneo = $guardadas->first(fn ($r) => $r->key === $key && $r->championship_category_id === null);
            $deCategoria = $championshipCategoryId
                ? $guardadas->first(fn ($r) => $r->key === $key && (int) $r->championship_category_id === $championshipCategoryId)
                : null;

            $crudo = $deCategoria->value ?? $delTorneo->value ?? null;
            return [
                'key' => $key,
                'label' => $label,
                'type' => $tipo,
                'group' => $grupo,
                'min' => $min,
                'max' => $max,
                'default' => $defecto,
                'value' => $crudo === null ? $defecto : self::convertir($crudo, $tipo),
                'origen' => $deCategoria ? 'CATEGORIA' : ($delTorneo ? 'TORNEO' : 'DEFECTO'),
            ];
        })->values();
    }

    public static function valor(string $key, int $championshipId, ?int $championshipCategoryId = null)
    {
        $fila = self::vigentes($championshipId, $championshipCategoryId)->firstWhere('key', $key);
        return $fila ? $fila['value'] : (LigaCatalogo::REGLAS[$key][2] ?? null);
    }

    public static function convertir($valor, string $tipo)
    {
        return match ($tipo) {
            'int' => (int) $valor,
            'decimal' => (float) $valor,
            'bool' => filter_var($valor, FILTER_VALIDATE_BOOLEAN),
            default => $valor,
        };
    }
}
