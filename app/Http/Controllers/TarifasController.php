<?php

namespace App\Http\Controllers;

use App\Models\championship;
use App\Models\championship_categories;
use App\Models\ChargeConcept;
use App\Models\CompetitionRule;
use App\Models\Fee;
use App\Models\RefereeRating;
use App\Services\FeeService;
use App\Services\RuleService;
use App\Support\LigaCatalogo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Fase 2: conceptos de cobro (catálogo), tarifas por torneo y categoría,
 * reglas de la competencia y calificación del árbitro.
 */
class TarifasController extends Controller
{
    /////////////////////////////// CONCEPTOS DE COBRO ///////////////////////////////

    public function concepts()
    {
        return response()->json(['data' => ChargeConcept::where('status', 'V')->orderBy('sort_order')->get()]);
    }

    public function conceptCreate(Request $request)
    {
        $validator = Validator::make($request->all(), $this->reglasConcepto(), $this->mensajesConcepto());
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $concepto = ChargeConcept::create(array_merge($this->datosConcepto($request), [
            'code' => $this->codigoUnico($request->name),
            'sort_order' => (int) ChargeConcept::max('sort_order') + 10,
            'status' => 'V',
        ]));

        return response()->json(['mensaje' => 'Concepto creado', 'data' => $concepto], 201);
    }

    public function conceptUpdate(Request $request, $charge_concept_id)
    {
        $concepto = ChargeConcept::where('charge_concept_id', $charge_concept_id)->where('status', 'V')->first();
        if (!$concepto) {
            return response()->json(['error' => 'Concepto no encontrado'], 404);
        }
        $validator = Validator::make($request->all(), $this->reglasConcepto(), $this->mensajesConcepto());
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // El código no cambia: el sistema lo usa para calcular (TA, TR, ARBITRAJE…)
        $concepto->update($this->datosConcepto($request));

        return response()->json(['mensaje' => 'Concepto actualizado', 'data' => $concepto]);
    }

    public function conceptDelete($charge_concept_id)
    {
        $concepto = ChargeConcept::where('charge_concept_id', $charge_concept_id)->where('status', 'V')->first();
        if (!$concepto) {
            return response()->json(['error' => 'Concepto no encontrado'], 404);
        }
        // Los conceptos de la liga los usa el sistema para calcular: no se pueden eliminar
        $base = array_column(LigaCatalogo::CONCEPTOS, 0);
        if (in_array($concepto->code, $base, true)) {
            return response()->json(['errors' => ['charge_concept_id' => ['Este concepto lo usa el sistema para calcular cobros y no se puede eliminar. Puede cambiar su monto.']]], 422);
        }
        $concepto->update(['status' => 'E']);

        return response()->json(['mensaje' => 'Concepto eliminado']);
    }

    /////////////////////////////// TARIFAS DEL TORNEO ///////////////////////////////

    // GET /championship-fees/{championship_id}?championship_category_id=6
    public function fees(Request $request, $championship_id)
    {
        [$torneo, $unidad, $error] = $this->resolver($championship_id, $request->query('championship_category_id'));
        if ($error) {
            return $error;
        }
        $vigentes = FeeService::vigentes($torneo->championship_id, $unidad?->championship_category_id);

        return response()->json([
            'data' => $vigentes,
            'total_vocalia' => round($vigentes->where('group', 'VOCALIA')->sum('amount'), 2),
        ]);
    }

    /**
     * POST /championship-fees/{championship_id}
     * { championship_category_id: null|6, fees: [{ charge_concept_id: 1, amount: 8.00 | null }] }
     * amount null = quitar el valor propio y volver a heredar.
     */
    public function feesSave(Request $request, $championship_id)
    {
        [$torneo, $unidad, $error] = $this->resolver($championship_id, $request->input('championship_category_id'));
        if ($error) {
            return $error;
        }
        $validator = Validator::make($request->all(), [
            'fees' => ['required', 'array', 'min:1'],
            'fees.*.charge_concept_id' => ['required', 'integer', Rule::exists('charge_concepts', 'charge_concept_id')->where('status', 'V')],
            'fees.*.amount' => ['nullable', 'numeric', 'min:0', 'max:9999'],
        ], [
            'fees.required' => 'No se envió ninguna tarifa.',
            'fees.*.amount.numeric' => 'El monto debe ser un número.',
            'fees.*.amount.min' => 'El monto no puede ser negativo.',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $categoriaId = $unidad?->championship_category_id;
        DB::transaction(function () use ($request, $torneo, $categoriaId) {
            foreach ($request->fees as $fila) {
                $q = Fee::where('charge_concept_id', $fila['charge_concept_id'])
                    ->where('championship_id', $torneo->championship_id)
                    ->when($categoriaId, fn ($q) => $q->where('championship_category_id', $categoriaId), fn ($q) => $q->whereNull('championship_category_id'));

                if (!isset($fila['amount']) || $fila['amount'] === '' || $fila['amount'] === null) {
                    $q->delete();
                    continue;
                }
                $existente = $q->first();
                if ($existente) {
                    $existente->update(['amount' => $fila['amount'], 'updated_by' => $request->user()?->id]);
                } else {
                    Fee::create([
                        'charge_concept_id' => $fila['charge_concept_id'],
                        'championship_id' => $torneo->championship_id,
                        'championship_category_id' => $categoriaId,
                        'amount' => $fila['amount'],
                        'updated_by' => $request->user()?->id,
                    ]);
                }
            }
        });

        $vigentes = FeeService::vigentes($torneo->championship_id, $categoriaId);
        return response()->json([
            'mensaje' => 'Tarifas guardadas',
            'data' => $vigentes,
            'total_vocalia' => round($vigentes->where('group', 'VOCALIA')->sum('amount'), 2),
        ]);
    }

    /////////////////////////////// REGLAS ///////////////////////////////

    public function rules(Request $request, $championship_id)
    {
        [$torneo, $unidad, $error] = $this->resolver($championship_id, $request->query('championship_category_id'));
        if ($error) {
            return $error;
        }
        return response()->json(['data' => RuleService::vigentes($torneo->championship_id, $unidad?->championship_category_id)]);
    }

    /**
     * POST /competition-rules/{championship_id}
     * { championship_category_id: null|6, rules: { puntos_victoria: 3, reinicia_conteo_ta: true, ... } }
     * Un valor null quita el valor propio y vuelve a heredar.
     */
    public function rulesSave(Request $request, $championship_id)
    {
        [$torneo, $unidad, $error] = $this->resolver($championship_id, $request->input('championship_category_id'));
        if ($error) {
            return $error;
        }

        $reglas = ['rules' => ['required', 'array']];
        foreach (LigaCatalogo::REGLAS as $key => [$label, $tipo, $defecto, $grupo, $min, $max]) {
            $reglas["rules.$key"] = match ($tipo) {
                'int' => ['nullable', 'integer', "min:$min", "max:$max"],
                'decimal' => ['nullable', 'numeric', "min:$min", "max:$max"],
                'bool' => ['nullable', 'boolean'],
            };
        }
        $validator = Validator::make($request->all(), $reglas);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $categoriaId = $unidad?->championship_category_id;
        DB::transaction(function () use ($request, $torneo, $categoriaId) {
            foreach ($request->rules as $key => $valor) {
                if (!array_key_exists($key, LigaCatalogo::REGLAS)) {
                    continue;
                }
                $q = CompetitionRule::where('championship_id', $torneo->championship_id)->where('key', $key)
                    ->when($categoriaId, fn ($q) => $q->where('championship_category_id', $categoriaId), fn ($q) => $q->whereNull('championship_category_id'));

                if ($valor === null || $valor === '') {
                    $q->delete();
                    continue;
                }
                $texto = is_bool($valor) ? ($valor ? '1' : '0') : (string) $valor;
                $existente = $q->first();
                if ($existente) {
                    $existente->update(['value' => $texto, 'updated_by' => $request->user()?->id]);
                } else {
                    CompetitionRule::create([
                        'championship_id' => $torneo->championship_id,
                        'championship_category_id' => $categoriaId,
                        'key' => $key,
                        'value' => $texto,
                        'updated_by' => $request->user()?->id,
                    ]);
                }
            }
        });

        return response()->json([
            'mensaje' => 'Reglas guardadas',
            'data' => RuleService::vigentes($torneo->championship_id, $categoriaId),
        ]);
    }

    public function refereeRatings()
    {
        return response()->json(['data' => RefereeRating::where('status', 'V')->orderBy('sort_order')->get()]);
    }

    /////////////////////////////// AUXILIARES ///////////////////////////////

    // Valida el torneo y, si llega, que la categoría pertenezca a ese torneo
    private function resolver($championshipId, $championshipCategoryId): array
    {
        $torneo = championship::where('championship_id', $championshipId)->first();
        if (!$torneo) {
            return [null, null, response()->json(['error' => 'Torneo no encontrado'], 404)];
        }
        $unidad = null;
        if ($championshipCategoryId) {
            $unidad = championship_categories::where('championship_category_id', $championshipCategoryId)
                ->where('championship_id', $torneo->championship_id)->first();
            if (!$unidad) {
                return [null, null, response()->json(['errors' => ['championship_category_id' => ['La categoría no pertenece a este torneo.']]], 422)];
            }
        }
        return [$torneo, $unidad, null];
    }

    private function reglasConcepto(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'group' => ['required', Rule::in(LigaCatalogo::GRUPOS)],
            'periodicity' => ['required', Rule::in(LigaCatalogo::PERIODICIDADES)],
            'default_amount' => ['required', 'numeric', 'min:0', 'max:9999'],
            'manual_amount' => ['nullable', 'boolean'],
            'requires_description' => ['nullable', 'boolean'],
            'refundable' => ['nullable', 'boolean'],
        ];
    }

    private function mensajesConcepto(): array
    {
        return [
            'name.required' => 'El nombre es obligatorio.',
            'group.required' => 'Seleccione el grupo.',
            'periodicity.required' => 'Seleccione cuándo se cobra.',
            'default_amount.required' => 'El monto es obligatorio.',
            'default_amount.min' => 'El monto no puede ser negativo.',
        ];
    }

    private function datosConcepto(Request $request): array
    {
        return [
            'name' => $request->name,
            'group' => $request->group,
            'periodicity' => $request->periodicity,
            'default_amount' => $request->default_amount,
            'manual_amount' => $request->boolean('manual_amount'),
            'requires_description' => $request->boolean('requires_description'),
            'refundable' => $request->boolean('refundable'),
        ];
    }

    private function codigoUnico(string $nombre): string
    {
        $base = strtoupper(substr(preg_replace('/[^A-Za-z0-9]+/', '_', iconv('UTF-8', 'ASCII//TRANSLIT', $nombre)), 0, 30));
        $base = trim($base, '_') ?: 'CONCEPTO';
        $code = $base;
        $i = 2;
        while (ChargeConcept::where('code', $code)->exists()) {
            $code = $base . '_' . $i++;
        }
        return $code;
    }
}
