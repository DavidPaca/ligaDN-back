<?php

namespace App\Http\Controllers;

use App\Models\standings_adjustment;
use App\Services\CompetitionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class StandingsController extends Controller
{
    public function index($championship_category_id)
    {
        $unidad = CompetitionService::findUnit($championship_category_id);
        if (!$unidad) {
            return CompetitionService::notFound();
        }

        return response()->json(CompetitionService::standings($unidad), 200);
    }

    public function storeAdjustment(Request $request, $championship_category_id)
    {
        $unidad = CompetitionService::findUnit($championship_category_id);
        if (!$unidad) {
            return CompetitionService::notFound();
        }

        $validator = Validator::make($request->all(), [
            'equipo_id' => 'required|integer',
            'points'    => 'required|integer|not_in:0',
            'reason'    => 'required|string|max:255',
        ], [
            'equipo_id.required' => 'Debe seleccionar el equipo.',
            'points.required'    => 'Debe indicar cuántos puntos se suman o se quitan.',
            'points.integer'     => 'Los puntos deben ser un número entero.',
            'points.not_in'      => 'Un ajuste de 0 puntos no tiene efecto.',
            'reason.required'    => 'Debe indicar el motivo del ajuste.',
            'reason.max'         => 'El motivo no puede superar los 255 caracteres.',
        ]);

        if ($validator->fails()) {
            return response()->json(['error' => 'Datos inválidos', 'detalles' => $validator->errors()], 422);
        }

        $inscrito = CompetitionService::enrolledTeams($unidad->championship_category_id)
            ->contains('equipo_id', (int) $request->input('equipo_id'));
        if (!$inscrito) {
            return CompetitionService::invalid('equipo_id', 'El equipo no está inscrito en esta competencia.');
        }

        try {
            $ajuste = standings_adjustment::create([
                'championship_category_id' => $unidad->championship_category_id,
                'equipo_id' => (int) $request->input('equipo_id'),
                'points' => (int) $request->input('points'),
                'reason' => $request->input('reason'),
                'applied_by' => auth()->id(),
                'status' => 'V',
            ]);
        } catch (\Exception $e) {
            return response()->json(['error' => 'No se pudo aplicar el ajuste', 'detalles' => $e->getMessage()], 500);
        }

        return response()->json([
            'mensaje' => 'Ajuste aplicado',
            'data' => $this->formatear($ajuste->load(['equipo', 'appliedBy'])),
        ], 201);
    }

    public function adjustments($championship_category_id)
    {
        $unidad = CompetitionService::findUnit($championship_category_id);
        if (!$unidad) {
            return CompetitionService::notFound();
        }

        $ajustes = standings_adjustment::with(['equipo', 'appliedBy'])
            ->where('championship_category_id', $unidad->championship_category_id)
            ->where('status', 'V')
            ->orderByDesc('standings_adjustment_id')
            ->get()
            ->map(fn ($ajuste) => $this->formatear($ajuste));

        return response()->json(['data' => $ajustes], 200);
    }

    private function formatear(standings_adjustment $ajuste): array
    {
        return [
            'adjustment_id' => (int) $ajuste->standings_adjustment_id,
            'equipo_id' => (int) $ajuste->equipo_id,
            'team_name' => $ajuste->equipo?->nombre_completo,
            'points' => (int) $ajuste->points,
            'reason' => $ajuste->reason,
            'applied_by' => $ajuste->appliedBy
                ? ['id' => (int) $ajuste->appliedBy->id, 'name' => $ajuste->appliedBy->name]
                : null,
            'created_at' => $ajuste->created_at?->toISOString(),
        ];
    }
}
