<?php

namespace App\Services;

use App\Models\Charge;
use App\Models\equipo;
use App\Models\matches;
use App\Models\MatchSheet;
use App\Models\MatchSheetTeam;
use App\Models\player;
use App\Models\playing_schedule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Hoja de vocalía (Fase 3).
 *
 * Al generar la hoja de un partido:
 *  1. Se le da el siguiente número correlativo de la liga (0153, 0154...).
 *  2. Se guarda la plantilla vigente de cada equipo (foto del momento).
 *  3. Se crea el cobro de vocalía de cada equipo con las tarifas vigentes
 *     (arbitraje + seguro + aporte + otros gastos = $13).
 *  4. Lo que el equipo tenga pendiente (sanciones, multas) se pasa a esta hoja.
 *
 * Generar dos veces el mismo partido devuelve la misma hoja. Para rehacerla
 * (p. ej. se inscribió un jugador nuevo) se usa "regenerar": conserva el número,
 * pero solo si la hoja no está digitada ni tiene cobros pagados.
 */
class MatchSheetService
{
    public const FILAS_MINIMAS = 22;
    public const ORIGEN_PARTIDO = 'PARTIDO';
    // Estos se cobran al inscribirse, nunca en la hoja de vocalía
    public const ORIGENES_FUERA_DE_HOJA = ['PARTIDO', 'INSCRIPCION', 'GARANTIA'];

    /** Motivo por el que un partido no puede tener hoja, o null si puede. */
    public static function motivoNoGenerable(matches $match): ?string
    {
        if ($match->status !== 'V') {
            return 'El partido fue eliminado.';
        }
        if (!$match->local_team_id || !$match->visitor_team_id) {
            return 'El partido todavía no tiene definidos los dos equipos.';
        }
        if ($match->status_match === 'JU' && !$match->sheet) {
            return 'El partido ya se jugó y no tiene hoja.';
        }
        return null;
    }

    /**
     * Genera (o devuelve) las hojas de varios partidos. Los numera en el orden
     * en que se juegan: fecha, hora, cancha.
     * @return array{hojas: Collection, omitidos: array}
     */
    public static function generarVarios(Collection $partidos, ?int $userId, bool $regenerar = false, ?int $numeroInicial = null): array
    {
        $hojas = collect();
        $omitidos = [];

        foreach (self::ordenar($partidos) as $match) {
            $motivo = self::motivoNoGenerable($match);
            if ($motivo) {
                $omitidos[] = ['match_id' => (int) $match->match_id, 'motivo' => $motivo];
                continue;
            }
            try {
                $hojas->push(self::generar($match, $userId, $regenerar, $numeroInicial));
            } catch (\DomainException $e) {
                // Hoja digitada o con pagos: se deja como está y se informa
                $existente = MatchSheet::where('match_id', $match->match_id)->where('status', 'V')->first();
                if ($existente) {
                    $hojas->push($existente);
                }
                $omitidos[] = ['match_id' => (int) $match->match_id, 'motivo' => $e->getMessage()];
            }
        }

        return ['hojas' => $hojas, 'omitidos' => $omitidos];
    }

    public static function generar(matches $match, ?int $userId, bool $regenerar = false, ?int $numeroInicial = null): MatchSheet
    {
        return DB::transaction(function () use ($match, $userId, $regenerar, $numeroInicial) {
            $hoja = MatchSheet::where('match_id', $match->match_id)->where('status', 'V')->lockForUpdate()->first();

            if ($hoja && !$regenerar) {
                return $hoja;
            }

            $unidad = CompetitionService::findUnit($match->championship_category_id);
            $championshipId = (int) $unidad->championship_id;
            $ccId = (int) $unidad->championship_category_id;

            if ($hoja) {
                self::deshacer($hoja);
            } else {
                $hoja = MatchSheet::create([
                    'match_id' => $match->match_id,
                    'sheet_number' => self::siguienteNumero($numeroInicial),
                    'championship_id' => $championshipId,
                    'championship_category_id' => $ccId,
                    'created_by' => $userId,
                    'status' => 'V',
                ]);
            }

            $vocalia = FeeService::vigentes($championshipId, $ccId)
                ->where('group', 'VOCALIA')
                ->filter(fn ($c) => $c['amount'] > 0);

            foreach (['LOCAL' => $match->local_team_id, 'VISITANTE' => $match->visitor_team_id] as $rol => $equipoId) {
                foreach ($vocalia as $c) {
                    Charge::create([
                        'championship_id' => $championshipId,
                        'championship_category_id' => $ccId,
                        'equipo_id' => $equipoId,
                        'charge_concept_id' => $c['charge_concept_id'],
                        'concept_code' => $c['code'],
                        'description' => $c['name'],
                        'quantity' => 1,
                        'unit_amount' => $c['amount'],
                        'amount' => $c['amount'],
                        'origin_type' => self::ORIGEN_PARTIDO,
                        'origin_id' => $match->match_id,
                        'match_id' => $match->match_id,
                        'match_sheet_id' => $hoja->match_sheet_id,
                        'status' => Charge::PENDIENTE,
                        'created_by' => $userId,
                    ]);
                }

                // Sanciones y multas pendientes del equipo se cobran en esta hoja
                Charge::where('equipo_id', $equipoId)
                    ->where('status', Charge::PENDIENTE)
                    ->whereNull('match_sheet_id')
                    ->whereNotIn('origin_type', self::ORIGENES_FUERA_DE_HOJA)
                    ->update(['match_sheet_id' => $hoja->match_sheet_id]);

                $total = Charge::where('match_sheet_id', $hoja->match_sheet_id)
                    ->where('equipo_id', $equipoId)
                    ->where('status', '!=', Charge::ANULADO)
                    ->sum('amount');

                MatchSheetTeam::create([
                    'match_sheet_id' => $hoja->match_sheet_id,
                    'equipo_id' => $equipoId,
                    'role' => $rol,
                    'roster' => self::plantilla($equipoId, $match),
                    'total_amount' => round((float) $total, 2),
                ]);
            }

            return $hoja->fresh();
        });
    }

    /** Quita lo generado en la hoja para volver a armarla (mismo número). */
    private static function deshacer(MatchSheet $hoja): void
    {
        if ($hoja->digitized_at) {
            throw new \DomainException("La hoja N.º {$hoja->numero} ya fue digitada: no se puede regenerar.");
        }
        $pagados = Charge::where('match_sheet_id', $hoja->match_sheet_id)->where('status', Charge::PAGADO)->exists();
        if ($pagados) {
            throw new \DomainException("La hoja N.º {$hoja->numero} ya tiene cobros pagados: no se puede regenerar.");
        }

        Charge::where('match_sheet_id', $hoja->match_sheet_id)
            ->where('origin_type', self::ORIGEN_PARTIDO)
            ->where('status', Charge::PENDIENTE)
            ->delete();
        // Lo pendiente vuelve a quedar libre para la próxima hoja (o esta misma)
        Charge::where('match_sheet_id', $hoja->match_sheet_id)
            ->where('status', Charge::PENDIENTE)
            ->update(['match_sheet_id' => null]);
        MatchSheetTeam::where('match_sheet_id', $hoja->match_sheet_id)->delete();
    }

    /**
     * Motivo por el que no se pueden anular las hojas de estos partidos
     * (alguna está digitada o tiene cobros pagados), o null si se puede.
     */
    public static function motivoNoAnulable(Collection $matchIds): ?string
    {
        $hojas = MatchSheet::whereIn('match_id', $matchIds)->where('status', 'V')->get();
        foreach ($hojas as $hoja) {
            if ($hoja->digitized_at) {
                return "La hoja de vocalía N.º {$hoja->numero} ya fue digitada.";
            }
            if (Charge::where('match_sheet_id', $hoja->match_sheet_id)->where('status', Charge::PAGADO)->exists()) {
                return "La hoja de vocalía N.º {$hoja->numero} ya tiene cobros pagados.";
            }
        }
        return null;
    }

    /**
     * Al eliminar partidos: su hoja se anula, el cobro de vocalía se anula y lo
     * pendiente que se había pasado a esa hoja queda libre para la siguiente.
     * Llamar después de comprobar motivoNoAnulable().
     */
    public static function anularDePartidos(Collection $matchIds): void
    {
        $hojaIds = MatchSheet::whereIn('match_id', $matchIds)->where('status', 'V')->pluck('match_sheet_id');
        if ($hojaIds->isEmpty()) {
            return;
        }
        Charge::whereIn('match_sheet_id', $hojaIds)->where('origin_type', self::ORIGEN_PARTIDO)
            ->where('status', Charge::PENDIENTE)->update(['status' => Charge::ANULADO]);
        Charge::whereIn('match_sheet_id', $hojaIds)->where('status', Charge::PENDIENTE)
            ->update(['match_sheet_id' => null]);
        MatchSheet::whereIn('match_sheet_id', $hojaIds)->update(['status' => 'E']);
    }

    private static function siguienteNumero(?int $numeroInicial): int
    {
        $max = (int) MatchSheet::lockForUpdate()->max('sheet_number');
        $siguiente = $max + 1;
        return ($numeroInicial && $numeroInicial > $max) ? $numeroInicial : $siguiente;
    }

    /** Plantilla vigente del equipo, ordenada por dorsal. */
    public static function plantilla(int $equipoId, matches $match): array
    {
        $suspendidos = self::suspendidos($equipoId, $match);

        return player::where('equipo_id', $equipoId)
            ->where('status', 'V')
            ->orderByRaw('shirt_number IS NULL, shirt_number')
            ->orderBy('last_name')
            ->get(['player_id', 'ci', 'name', 'last_name', 'shirt_number'])
            ->map(fn ($p) => [
                'player_id' => (int) $p->player_id,
                'n' => $p->shirt_number !== null ? (string) $p->shirt_number : '',
                'ci' => (string) $p->ci,
                'name' => mb_strtoupper(trim("{$p->last_name} {$p->name}")),
                'suspension' => $suspendidos[$p->player_id] ?? null,
            ])
            ->values()
            ->all();
    }

    /**
     * Jugadores que no pueden jugar este partido: [player_id => 'T.R. · faltan 2'].
     * Las suspensiones se calculan en la Fase 4 (penalización); por ahora no hay.
     */
    public static function suspendidos(int $equipoId, matches $match): array
    {
        return [];
    }

    public static function ordenar(Collection $partidos): Collection
    {
        $horas = playing_schedule::whereIn('playing_schedule_id', $partidos->pluck('playing_schedule_id')->filter()->unique())
            ->pluck('start_time', 'playing_schedule_id');

        return $partidos->sortBy([
            fn ($a, $b) => strcmp((string) $a->match_date, (string) $b->match_date),
            fn ($a, $b) => strcmp((string) ($horas[$a->playing_schedule_id] ?? '99'), (string) ($horas[$b->playing_schedule_id] ?? '99')),
            fn ($a, $b) => strnatcmp((string) $a->field_number, (string) $b->field_number),
            fn ($a, $b) => $a->match_id <=> $b->match_id,
        ])->values();
    }

    /** Todo lo que se imprime en la hoja (también sirve para la vista previa). */
    public static function datos(MatchSheet $hoja): array
    {
        $match = matches::with(['championshipCategory.category', 'championshipCategory.championship', 'playingSchedule', 'vocalTeam'])
            ->where('match_id', $hoja->match_id)->first();
        $unidad = $match->championshipCategory;
        $championshipId = (int) $unidad->championship_id;
        $ccId = (int) $unidad->championship_category_id;

        $equipos = equipo::whereIn('equipo_id', [$match->local_team_id, $match->visitor_team_id])->get()->keyBy('equipo_id');
        $cobros = Charge::where('match_sheet_id', $hoja->match_sheet_id)->where('status', '!=', Charge::ANULADO)->orderBy('charge_id')->get();
        $teams = MatchSheetTeam::where('match_sheet_id', $hoja->match_sheet_id)->orderByRaw("role = 'VISITANTE'")->get();

        $ta = FeeService::monto('TA', $championshipId, $ccId);
        $tr = FeeService::monto('TR', $championshipId, $ccId);
        $dobleTaCobraTr = (bool) RuleService::valor('doble_ta_cobra_tr', $championshipId, $ccId);

        $categoria = $unidad->category;
        $hora = $match->playingSchedule?->start_time
            ? substr($match->playingSchedule->start_time, 0, 5)
            : ($match->playingSchedule?->details ?? '');

        $equiposHoja = $teams->map(function (MatchSheetTeam $t) use ($cobros, $equipos) {
            $propios = $cobros->where('equipo_id', $t->equipo_id);
            $vocalia = $propios->where('origin_type', self::ORIGEN_PARTIDO);
            $otros = $propios->where('origin_type', '!=', self::ORIGEN_PARTIDO);

            $lineas = [];
            if ($vocalia->count()) {
                $lineas[] = ['label' => 'Vocalía', 'amount' => (float) $vocalia->sum('amount')];
            }
            foreach ($otros as $c) {
                $lineas[] = ['label' => $c->description ?: $c->concept_code, 'amount' => (float) $c->amount];
            }

            $filas = $t->roster ?? [];
            while (count($filas) < self::FILAS_MINIMAS) {
                $filas[] = ['player_id' => null, 'n' => '', 'ci' => '', 'name' => '', 'suspension' => null];
            }

            return [
                'role' => $t->role,
                'equipo_id' => (int) $t->equipo_id,
                'name' => $equipos[$t->equipo_id]->nombre_completo ?? '',
                'lines' => $lineas,
                'total' => round((float) $propios->sum('amount'), 2),
                'rows' => $filas,
            ];
        })->values()->all();

        // Ambos equipos con el mismo número de filas (mínimo 22), para que las tablas queden parejas
        $filas = max(array_map(fn ($t) => count($t['rows']), $equiposHoja) ?: [self::FILAS_MINIMAS]);
        foreach ($equiposHoja as &$t) {
            while (count($t['rows']) < $filas) {
                $t['rows'][] = ['player_id' => null, 'n' => '', 'ci' => '', 'name' => '', 'suspension' => null];
            }
        }
        unset($t);

        $local = $equiposHoja[0]['name'] ?? '';
        $visitante = $equiposHoja[1]['name'] ?? '';

        return [
            'match_sheet_id' => (int) $hoja->match_sheet_id,
            'match_id' => (int) $match->match_id,
            'numero' => $hoja->numero,
            'liga' => config('liga.nombre', 'LIGA DEPORTIVA BARRIAL “DIVINO NIÑO”'),
            'campeonato' => $unidad->championship->name ?? '',
            'fecha_numero' => $match->round_number !== null ? str_pad((string) $match->round_number, 2, '0', STR_PAD_LEFT) : '',
            'fase' => self::fase($match),
            'categoria' => trim(($categoria->details ?? '') . ' ' . (['M' => 'Masculino', 'F' => 'Femenino'][strtoupper((string) ($categoria->gender ?? ''))] ?? ($categoria->gender ?? ''))),
            'dia' => $match->match_date ? date('d/m/Y', strtotime($match->match_date)) : '',
            'hora' => $hora,
            'lugar' => config('liga.lugar', 'Divino Niño'),
            'campo' => $match->field_number ? 'Cancha N.º ' . str_pad($match->field_number, 2, '0', STR_PAD_LEFT) : '',
            'equipo_vocal' => $match->vocalTeam->nombre_completo ?? '',
            'local' => $local,
            'visitante' => $visitante,
            'tarifario' => [
                'vocalia' => FeeService::totalVocalia($championshipId, $ccId),
                'ta' => $ta,
                'tr' => $tr,
                'doble_ta' => $dobleTaCobraTr ? round(2 * $ta + $tr, 2) : round(2 * $ta, 2),
                'doble_ta_texto' => $dobleTaCobraTr ? '2 T.A. + 1 T.R.' : '2 T.A.',
            ],
            'teams' => $equiposHoja,
            'calificaciones' => DB::table('referee_ratings')->where('status', 'V')->orderBy('sort_order')->pluck('name')->all(),
            'digitada' => (bool) $hoja->digitized_at,
            'impresiones' => (int) $hoja->print_count,
        ];
    }

    public static function fase(matches $match): string
    {
        if ($match->stage === 'EL') {
            return $match->round_name ?: 'Eliminatoria';
        }
        return (int) $match->leg === 2 ? 'Segunda vuelta' : 'Primera vuelta';
    }

    /** Escudo de la liga incrustado en el PDF (public/img/escudo-liga.png), o null. */
    public static function escudo(): ?string
    {
        foreach (['png', 'jpg', 'jpeg'] as $ext) {
            $ruta = public_path("img/escudo-liga.{$ext}");
            if (is_file($ruta)) {
                $mime = $ext === 'png' ? 'image/png' : 'image/jpeg';
                return "data:{$mime};base64," . base64_encode(file_get_contents($ruta));
            }
        }
        return null;
    }
}
