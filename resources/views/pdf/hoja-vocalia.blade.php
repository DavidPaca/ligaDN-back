<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Hojas de vocalía</title>
<style>
    /* A4 vertical, márgenes de 10 mm. Imprimir al 100 % y a doble cara (borde largo). */
    @page { size: A4 portrait; margin: 10mm; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: 'DejaVu Sans', sans-serif; font-size: 8pt; color: #0f172a; }
    table { border-collapse: collapse; width: 100%; }
    td, th { padding: 0; vertical-align: middle; }
    p { margin: 0; }
    .pagina { width: 190mm; height: 276mm; position: relative; page-break-after: always; }
    .pagina.ultima { page-break-after: auto; }
    .muted { color: #475569; }
    .label { font-size: 6.5pt; color: #64748B; }
    .b { font-weight: bold; }
    .caja { border: 0.3mm solid #1e293b; }
    .linea { border-bottom: 0.4mm solid #1e293b; }
    .chk { font-family: 'DejaVu Sans', sans-serif; font-size: 9pt; line-height: 1; }

    .cab td { padding-bottom: 2mm; }
    .titulo { font-size: 12pt; font-weight: bold; letter-spacing: 0.2pt; }
    .liga { font-size: 7pt; font-weight: bold; letter-spacing: 0.6pt; color: #334155; }
    .escudo { width: 13mm; height: 13mm; }
    .escudo-vacio { width: 13mm; height: 13mm; border-radius: 6.5mm; background: #F1F5F9; font-size: 5pt; color: #64748B; text-align: center; line-height: 13mm; }
    .num-hoja { text-align: center; padding: 1mm 2.5mm; }
    .marcador { background: #F8FAFC; padding: 1mm 2.5mm; }

    .info td { border: 0.25mm solid #CBD5E1; padding: 1mm 1.8mm; width: 16.66%; }
    .tarifario { border: 0.25mm solid #E2E8F0; padding: 0.8mm 2mm; color: #475569; margin-top: 1.5mm; }

    .equipo { border: 0.25mm solid #CBD5E1; }
    .equipo-cab { background: #EBF2F8; padding: 1.2mm 2mm; border-bottom: 0.25mm solid #CBD5E1; }
    .equipo-nombre { font-size: 11pt; font-weight: bold; }
    .controles td { padding: 0.5mm 1.5mm; white-space: nowrap; }
    .total { border: 0.3mm solid #10B981; background: #ECFDF5; color: #064E3B; padding: 0.8mm 1.5mm; }

    /* Lista de jugadores: 6 pt */
    .lista th { font-family: Helvetica, sans-serif; font-size: 6pt; font-weight: bold; color: #334155; background: #F8FAFC; padding: 0.6mm 0; border-top: 0.25mm solid #CBD5E1; }
    .lista td { font-family: Helvetica, sans-serif; font-size: 6pt; border-top: 0.2mm solid #CBD5E1; border-left: 0.2mm solid #E2E8F0; white-space: nowrap; overflow: hidden; }
    .lista td.first { border-left: none; }
    .lista td.c { text-align: center; }
    .lista td.nombre { padding-left: 0.8mm; }
    .susp { background: #E5E7EB; }
    .susp-nombre { background: #E5E7EB; text-decoration: line-through; }
    .susp-texto { background: #E5E7EB; text-align: center; font-weight: bold; font-size: 5.5pt; }
    .goles td { white-space: nowrap; padding: 1.5mm 2mm; background: #F8FAFC; border-top: 0.25mm solid #CBD5E1; }

    .calificacion { border: 0.4mm solid #1e293b; background: #F8FAFC; padding: 1.8mm 2.5mm; }
    .firmas { position: absolute; bottom: 0; left: 0; width: 190mm; }
    .firmas td { width: 25%; padding: 0 2.5mm; text-align: center; }
    .firma { border-top: 0.25mm solid #475569; padding-top: 0.8mm; }

    /* Reverso */
    .seccion { font-size: 8pt; font-weight: bold; letter-spacing: 0.4pt; }
    .renglon { height: 7.4mm; border-bottom: 0.2mm solid #CBD5E1; }
    .renglon-pen { height: 7.8mm; border-bottom: 0.2mm solid #CBD5E1; }
    .obs-cab { background: #EBF2F8; padding: 1.2mm 2mm; border-bottom: 0.25mm solid #CBD5E1; }
</style>
</head>
<body>
@php
    $dinero = fn ($v) => '$' . number_format((float) $v, 2, '.', ',');
    $totalHojas = count($hojas);
@endphp

@foreach ($hojas as $i => $h)
    @php
        $filas = max(array_map(fn ($t) => count($t['rows']), $h['teams']) ?: [\App\Services\MatchSheetService::FILAS_MINIMAS]);
        // Con más de 22 jugadores las filas se achican para que todo quepa en la hoja
        $altoFila = min(6.6, round(145 / max($filas, 1), 2));
    @endphp

    {{-- ======================= CARA (página 1) ======================= --}}
    <div class="pagina">
        <table class="cab">
            <tr>
                <td style="width: 15mm;">
                    @if ($escudo)
                        <img class="escudo" src="{{ $escudo }}" alt="">
                    @else
                        <div class="escudo-vacio">ESCUDO</div>
                    @endif
                </td>
                <td>
                    <p class="liga">{{ $h['liga'] }}</p>
                    <p class="titulo">{{ $h['campeonato'] }}</p>
                    <p class="muted" style="font-size: 7.5pt;">
                        Fecha N.º {{ $h['fecha_numero'] }} · {{ $h['fase'] }} · Categoría {{ $h['categoria'] }} · Hoja 1 de 2
                    </p>
                </td>
                <td style="width: 20mm; padding-left: 2mm;">
                    <div class="caja num-hoja">
                        <p style="font-size: 6pt; font-weight: bold; color: #334155;">HOJA N.º</p>
                        <p style="font-size: 12pt; font-weight: bold;">{{ $h['numero'] }}</p>
                    </div>
                </td>
                <td style="width: 44mm; padding-left: 2mm;">
                    <table class="caja marcador">
                        <tr>
                            <td style="text-align: center; width: 45%; font-size: 6pt; font-weight: bold; color: #334155;">LOCAL</td>
                            <td></td>
                            <td style="text-align: center; width: 45%; font-size: 6pt; font-weight: bold; color: #334155;">VISITANTE</td>
                        </tr>
                        <tr>
                            <td style="padding: 1mm 3mm 0.5mm;"><div class="linea" style="height: 5mm;"></div></td>
                            <td style="text-align: center; font-size: 6.5pt; font-weight: bold; color: #64748B;">VS</td>
                            <td style="padding: 1mm 3mm 0.5mm;"><div class="linea" style="height: 5mm;"></div></td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>

        <table class="info">
            <tr>
                <td><p class="label">Día</p><p class="b">{{ $h['dia'] }}</p></td>
                <td><p class="label">Hora</p><p class="b">{{ $h['hora'] }}</p></td>
                <td><p class="label">Lugar</p><p class="b">{{ $h['lugar'] }}</p></td>
                <td><p class="label">Campo</p><p class="b">{{ $h['campo'] }}</p></td>
                <td><p class="label">Equipo vocal</p><p class="b">{{ $h['equipo_vocal'] ?: ' ' }}</p></td>
                <td style="background: #F8FAFC;"><p class="label b" style="color: #334155;">Árbitro</p><div class="linea" style="height: 3.2mm;"></div></td>
            </tr>
        </table>

        <table class="tarifario">
            <tr>
                <td class="b" style="color: #334155;">Tarifario oficial</td>
                <td style="text-align: right;">
                    Vocalía <b style="color: #0f172a;">{{ $dinero($h['tarifario']['vocalia']) }}</b> ·
                    T. amarilla <b style="color: #0f172a;">{{ $dinero($h['tarifario']['ta']) }}</b> ·
                    T. roja <b style="color: #0f172a;">{{ $dinero($h['tarifario']['tr']) }}</b> ·
                    Doble T.A. = {{ $h['tarifario']['doble_ta_texto'] }} <b style="color: #0f172a;">{{ $dinero($h['tarifario']['doble_ta']) }}</b>
                </td>
            </tr>
        </table>

        <table style="margin-top: 1.8mm;">
            <tr>
                @foreach ($h['teams'] as $k => $t)
                    <td style="width: 50%; vertical-align: top; {{ $k === 0 ? 'padding-right: 1.4mm;' : 'padding-left: 1.4mm;' }}">
                        <div class="equipo">
                            <div class="equipo-cab">
                                <p style="font-size: 6.5pt; font-weight: bold; letter-spacing: 0.5pt; color: #475569;">{{ $t['role'] }}</p>
                                <p class="equipo-nombre">{{ $t['name'] }}</p>
                            </div>

                            <table style="border-bottom: 0.25mm solid #CBD5E1;">
                                <tr>
                                    <td style="width: 54%; vertical-align: top; padding: 1mm 0;">
                                        <table class="controles">
                                            <tr><td class="b">Balón</td><td style="text-align: right;"><span class="chk">☐</span> Sí &nbsp;<span class="chk">☐</span> No</td></tr>
                                            <tr><td class="b">C. Capitán</td><td style="text-align: right;"><span class="chk">☐</span> Sí &nbsp;<span class="chk">☐</span> No</td></tr>
                                            <tr><td class="b" style="border-top: 0.2mm solid #E2E8F0;">Pagado</td><td style="text-align: right; border-top: 0.2mm solid #E2E8F0;"><span class="chk">☐</span> Sí &nbsp;<span class="chk">☐</span> No</td></tr>
                                            <tr><td class="b">Forma</td><td style="text-align: right;"><span class="chk">☐</span> Efe. <span class="chk">☐</span> Transf.</td></tr>
                                        </table>
                                    </td>
                                    <td style="width: 46%; vertical-align: top; border-left: 0.2mm solid #E2E8F0; padding: 1mm 1.5mm;">
                                        <table>
                                            @foreach ($t['lines'] as $l)
                                                <tr>
                                                    <td style="color: #334155; font-size: 7pt;">{{ $l['label'] }}</td>
                                                    <td style="text-align: right; font-size: 7pt;">{{ $dinero($l['amount']) }}</td>
                                                </tr>
                                            @endforeach
                                        </table>
                                        <table class="total" style="margin-top: 1mm;">
                                            <tr>
                                                <td style="font-size: 6.5pt; font-weight: bold;">TOTAL A PAGAR</td>
                                                <td style="text-align: right; font-size: 9.5pt; font-weight: bold;">{{ $dinero($t['total']) }}</td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                            </table>

                            <table class="lista" style="table-layout: fixed;">
                                <thead>
                                    <tr>
                                        <th style="width: 4%; font-family: 'DejaVu Sans', sans-serif;">✓</th>
                                        <th style="width: 5%;">#</th>
                                        <th style="width: 15%;">C.I.</th>
                                        <th style="width: 45%; text-align: left; padding-left: 0.8mm;">Apellidos y nombres</th>
                                        <th style="width: 6.5%;">Gol</th><th style="width: 6.5%;">Cam.</th>
                                        <th style="width: 6%;">T.A.</th><th style="width: 6%;">T.R.</th><th style="width: 6%;">Arq.</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($t['rows'] as $p)
                                        <tr>
                                            <td class="c first" style="height: {{ $altoFila }}mm;"><span class="chk" style="font-size: 7pt;">☐</span></td>
                                            <td class="c b">{{ $p['n'] }}</td>
                                            <td class="c">{{ $p['ci'] }}</td>
                                            @if (!empty($p['suspension']))
                                                <td class="nombre susp-nombre">{{ $p['name'] }}</td>
                                                <td colspan="5" class="susp-texto">SUSPENDIDO · {{ $p['suspension'] }}</td>
                                            @else
                                                <td class="nombre">{{ $p['name'] }}</td>
                                                <td></td><td></td><td></td><td></td><td></td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>

                            <table class="goles">
                                <tr>
                                    <td style="width: 18mm; padding-right: 0;" class="b">Total goles:</td>
                                    <td style="width: 9mm; padding-left: 0;"><div class="linea" style="height: 3mm;"></div></td>
                                    <td style="width: 15mm; padding-right: 0;" class="b">En letras:</td>
                                    <td><div class="linea" style="height: 3mm;"></div></td>
                                </tr>
                            </table>
                        </div>
                    </td>
                @endforeach
            </tr>
        </table>

        <div class="calificacion" style="margin-top: 2mm;"><table>
            <tr>
                <td>
                    <p style="font-weight: bold; letter-spacing: 0.4pt;">CALIFICACIÓN DEL ARBITRAJE</p>
                    <p style="font-size: 7pt; color: #334155;">Únicamente debe marcar el vocal del encuentro.</p>
                </td>
                <td style="text-align: right; font-weight: bold;">
                    @foreach ($h['calificaciones'] as $c)
                        <span class="chk">☐</span> {{ $c }} &nbsp;&nbsp;
                    @endforeach
                </td>
            </tr>
        </table></div>

        <table class="firmas">
            <tr>
                <td><div class="firma"><p class="b">Capitán local</p><p class="muted" style="font-size: 7pt;">{{ $h['local'] }}</p></div></td>
                <td><div class="firma"><p class="b">Capitán visitante</p><p class="muted" style="font-size: 7pt;">{{ $h['visitante'] }}</p></div></td>
                <td><div class="firma"><p class="b">Vocal</p><p class="muted" style="font-size: 7pt;">{{ $h['equipo_vocal'] ?: ' ' }}</p></div></td>
                <td><div class="firma"><p class="b">Árbitro</p><p class="muted" style="font-size: 7pt;">&nbsp;</p></div></td>
            </tr>
        </table>
    </div>

    {{-- ======================= REVERSO (página 2) ======================= --}}
    <div class="pagina {{ $i === $totalHojas - 1 ? 'ultima' : '' }}">
        <table class="cab" style="border-bottom: 0.25mm solid #CBD5E1;">
            <tr>
                <td style="width: 15mm;">
                    @if ($escudo)
                        <img class="escudo" src="{{ $escudo }}" alt="">
                    @else
                        <div class="escudo-vacio">ESCUDO</div>
                    @endif
                </td>
                <td>
                    <p class="liga">{{ $h['liga'] }}</p>
                    <p class="titulo" style="font-size: 12pt;">Acta de Observaciones y Penalizaciones</p>
                </td>
                <td style="text-align: right; font-size: 7.5pt; color: #475569;">
                    <p class="b" style="color: #0f172a;">Fecha N.º {{ $h['fecha_numero'] }} · {{ $h['fase'] }}</p>
                    <p>{{ $h['dia'] }} · {{ $h['campo'] }} · Hoja 2 de 2</p>
                    <p>Hoja N.º {{ $h['numero'] }} · {{ $h['local'] }} vs {{ $h['visitante'] }}</p>
                </td>
            </tr>
        </table>

        <table style="margin-top: 3mm;">
            <tr>
                <td class="seccion">01. OBSERVACIONES DEL ENCUENTRO</td>
                <td class="muted" style="text-align: right;">Incidencias reportadas por vocalía y arbitraje</td>
            </tr>
        </table>
        <table style="border: 0.25mm solid #CBD5E1; margin-top: 1.2mm;">
            <tr>
                <td style="width: 50%; vertical-align: top;">
                    <table class="obs-cab"><tr><td class="b">VOCAL</td><td class="muted" style="text-align: right;">{{ $h['equipo_vocal'] }}</td></tr></table>
                    @for ($r = 0; $r < 16; $r++)<div class="renglon"></div>@endfor
                    <div style="padding: 9mm 4mm 2mm;"><p class="firma b">Firma del vocal</p></div>
                </td>
                <td style="width: 50%; vertical-align: top; border-left: 0.25mm solid #CBD5E1;">
                    <table class="obs-cab"><tr><td class="b">ÁRBITRO</td><td class="muted" style="text-align: right;">Árbitro central</td></tr></table>
                    @for ($r = 0; $r < 16; $r++)<div class="renglon"></div>@endfor
                    <div style="padding: 9mm 4mm 2mm;"><p class="firma b">Firma del árbitro</p></div>
                </td>
            </tr>
        </table>

        <table style="margin-top: 4mm;">
            <tr>
                <td class="seccion">02. PENALIZACIÓN</td>
                <td class="muted" style="text-align: right;">Sanciones reglamentarias o multas aplicables</td>
            </tr>
        </table>
        <div style="border: 0.25mm solid #CBD5E1; margin-top: 1.2mm;">
            @for ($r = 0; $r < 9; $r++)<div class="renglon-pen"></div>@endfor
            <table><tr><td></td><td style="width: 60mm; padding: 9mm 4mm 2mm;"><p class="firma b" style="text-align: center;">Firma</p></td></tr></table>
        </div>
    </div>
@endforeach
</body>
</html>
