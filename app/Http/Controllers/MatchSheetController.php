<?php

namespace App\Http\Controllers;

use App\Models\equipo;
use App\Models\matches;
use App\Models\MatchSheet;
use App\Services\CompetitionService;
use App\Services\MatchSheetService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;

/**
 * Hoja de vocalía (Fase 3).
 * Generar crea la hoja y el cobro de vocalía; el PDF solo imprime hojas ya generadas.
 */
class MatchSheetController extends Controller
{
    /** Asigna (o quita, con null) el equipo que hace la vocalía del partido. */
    public function setVocalTeam(Request $request, $match_id)
    {
        $validator = Validator::make($request->all(), [
            'vocal_team_id' => 'nullable|integer|exists:equipos,equipo_id',
        ], [
            'vocal_team_id.exists' => 'El equipo vocal no existe.',
        ]);
        if ($validator->fails()) {
            return CompetitionService::invalid('vocal_team_id', $validator->errors()->first());
        }

        $match = matches::where('match_id', $match_id)->where('status', 'V')->first();
        if (!$match) {
            return response()->json(['error' => 'Partido no encontrado'], 404);
        }

        $vocalId = $request->input('vocal_team_id');
        if ($vocalId && in_array((int) $vocalId, [(int) $match->local_team_id, (int) $match->visitor_team_id], true)) {
            return CompetitionService::invalid('vocal_team_id', 'El equipo vocal no puede ser uno de los equipos que juegan.');
        }

        $match->update(['vocal_team_id' => $vocalId ?: null]);

        return response()->json([
            'mensaje' => $vocalId ? 'Equipo vocal asignado' : 'Equipo vocal quitado',
            'data' => CompetitionService::formatMatches(collect([$match->fresh()]))[0],
        ]);
    }

    /** Genera la hoja de un partido (si ya existe, la devuelve; con regenerar=true la rehace). */
    public function generate(Request $request, $match_id)
    {
        $match = matches::where('match_id', $match_id)->first();
        if (!$match) {
            return response()->json(['error' => 'Partido no encontrado'], 404);
        }

        $motivo = MatchSheetService::motivoNoGenerable($match);
        if ($motivo) {
            return CompetitionService::invalid('match_id', $motivo);
        }

        try {
            $hoja = MatchSheetService::generar($match, $request->user()?->id, $request->boolean('regenerar'), $request->integer('numero_inicial') ?: null);
        } catch (\DomainException $e) {
            return CompetitionService::invalid('match_id', $e->getMessage());
        }

        return response()->json(['mensaje' => "Hoja N.º {$hoja->numero} lista", 'data' => MatchSheetService::datos($hoja)]);
    }

    /**
     * Genera las hojas de una fecha de la competencia (round_number) o de un día
     * completo de todas las categorías (match_date). Devuelve también los omitidos.
     */
    public function generateMany(Request $request)
    {
        $partidos = $this->partidosSolicitados($request);
        if ($partidos instanceof \Illuminate\Http\JsonResponse) {
            return $partidos;
        }

        $resultado = MatchSheetService::generarVarios($partidos, $request->user()?->id, $request->boolean('regenerar'), $request->integer('numero_inicial') ?: null);

        return response()->json([
            'mensaje' => $resultado['hojas']->count() . ' hoja(s) lista(s)',
            'data' => $resultado['hojas']->map(fn ($h) => [
                'match_sheet_id' => (int) $h->match_sheet_id,
                'match_id' => (int) $h->match_id,
                'numero' => $h->numero,
            ])->values(),
            'omitidos' => $resultado['omitidos'],
        ]);
    }

    /** Datos de la hoja para la vista previa. */
    public function show($match_id)
    {
        $hoja = MatchSheet::where('match_id', $match_id)->where('status', 'V')->first();
        if (!$hoja) {
            return response()->json(['error' => 'Este partido todavía no tiene hoja de vocalía.'], 404);
        }
        return response()->json(['data' => MatchSheetService::datos($hoja)]);
    }

    /** PDF de la hoja de un partido. */
    public function pdf($match_id)
    {
        $hoja = MatchSheet::where('match_id', $match_id)->where('status', 'V')->first();
        if (!$hoja) {
            return response()->json(['error' => 'Este partido todavía no tiene hoja de vocalía.'], 404);
        }
        return $this->descargar(collect([$hoja]), "hoja-vocalia-{$hoja->numero}.pdf");
    }

    /** PDF de todas las hojas ya generadas de una fecha (round_number) o de un día (match_date). */
    public function pdfMany(Request $request)
    {
        $partidos = $this->partidosSolicitados($request);
        if ($partidos instanceof \Illuminate\Http\JsonResponse) {
            return $partidos;
        }

        $ordenados = MatchSheetService::ordenar($partidos)->pluck('match_id');
        $hojas = MatchSheet::whereIn('match_id', $ordenados)->where('status', 'V')->get()
            ->sortBy(fn ($h) => $ordenados->search($h->match_id))->values();

        if ($hojas->isEmpty()) {
            return response()->json(['error' => 'No hay hojas generadas para imprimir. Primero genérelas.'], 404);
        }

        $nombre = $request->filled('match_date')
            ? 'hojas-vocalia-' . $request->input('match_date') . '.pdf'
            : 'hojas-vocalia-fecha-' . $request->input('round_number') . '.pdf';

        return $this->descargar($hojas, $nombre);
    }

    /**
     * Partidos pedidos: championship_category_id + round_number (+ stage opcional),
     * o match_date (todas las categorías de ese día).
     */
    private function partidosSolicitados(Request $request): Collection|\Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'match_date' => 'nullable|date|required_without:championship_category_id',
            'championship_category_id' => 'nullable|integer|required_without:match_date',
            'round_number' => 'nullable|integer|min:1|required_with:championship_category_id',
            'stage' => 'nullable|in:RE,EL',
        ], [
            'match_date.required_without' => 'Indique el día o la competencia y la fecha.',
            'championship_category_id.required_without' => 'Indique el día o la competencia y la fecha.',
            'round_number.required_with' => 'Indique el número de fecha.',
        ]);
        if ($validator->fails()) {
            $campo = array_key_first($validator->errors()->toArray());
            return CompetitionService::invalid($campo, $validator->errors()->first());
        }

        $query = matches::where('status', 'V')->with('sheet');
        if ($request->filled('match_date')) {
            $query->whereDate('match_date', $request->input('match_date'));
        } else {
            $query->where('championship_category_id', $request->integer('championship_category_id'))
                ->where('round_number', $request->integer('round_number'));
            if ($request->filled('stage')) {
                $query->where('stage', $request->input('stage'));
            }
        }

        $partidos = $query->get();
        if ($partidos->isEmpty()) {
            return response()->json(['error' => 'No hay partidos para esa fecha.'], 404);
        }
        return $partidos;
    }

    private function descargar(Collection $hojas, string $nombre)
    {
        $datos = $hojas->map(fn ($h) => MatchSheetService::datos($h))->all();

        MatchSheet::whereIn('match_sheet_id', $hojas->pluck('match_sheet_id'))->increment('print_count', 1, ['last_printed_at' => now()]);

        return Pdf::loadView('pdf.hoja-vocalia', [
            'hojas' => $datos,
            'escudo' => MatchSheetService::escudo(),
        ])
            ->setPaper('a4', 'portrait')
            ->setOption('defaultFont', 'DejaVu Sans')
            ->stream($nombre);
    }
}
