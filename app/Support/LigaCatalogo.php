<?php

namespace App\Support;

/**
 * Valores iniciales de la Liga Divino Niño (reunión con la directiva, diciembre 2026).
 * Se cargan una sola vez en la base de datos; después se editan desde el sistema.
 */
class LigaCatalogo
{
    // [code, nombre, grupo, periodicidad, monto por defecto, monto manual, requiere descripción, reembolsable, orden]
    public const CONCEPTOS = [
        ['ARBITRAJE', 'Arbitraje', 'VOCALIA', 'POR_PARTIDO', 8.00, false, false, false, 10],
        ['SEGURO', 'Seguro del deportista', 'VOCALIA', 'POR_PARTIDO', 1.00, false, false, false, 20],
        ['APORTE_LIGA', 'Aporte a la liga', 'VOCALIA', 'POR_PARTIDO', 3.00, false, false, false, 30],
        ['OTROS_GASTOS', 'Otros gastos', 'VOCALIA', 'POR_PARTIDO', 1.00, false, false, false, 40],
        ['INSCRIPCION', 'Inscripción', 'INSCRIPCION', 'UNA_VEZ', 35.00, false, false, false, 50],
        ['GARANTIA', 'Garantía', 'GARANTIA', 'UNA_VEZ', 70.00, false, false, true, 60],
        ['ATRASO_REUNION', 'Atraso a reunión', 'MULTA', 'POR_EVENTO', 1.00, false, false, false, 70],
        ['INASISTENCIA_REUNION', 'Inasistencia a reunión', 'MULTA', 'POR_EVENTO', 3.00, false, false, false, 80],
        ['MULTA_VARIOS', 'Varios', 'MULTA', 'POR_EVENTO', 0.00, true, true, false, 90],
        ['TA', 'Tarjeta amarilla (T.A.)', 'SANCION', 'POR_EVENTO', 0.50, false, false, false, 100],
        ['TR', 'Tarjeta roja (T.R.)', 'SANCION', 'POR_EVENTO', 1.00, false, false, false, 110],
        ['SIN_CINTA', 'Sin cinta de capitán', 'SANCION', 'POR_EVENTO', 1.00, false, false, false, 120],
        ['SIN_BALON', 'Sin balón', 'SANCION', 'POR_EVENTO', 3.00, false, false, false, 130],
        ['MALA_VOCALIA', 'Mala vocalía', 'SANCION', 'POR_EVENTO', 5.00, false, false, false, 140],
        ['NO_VOCALIA', 'No realizó vocalía', 'SANCION', 'POR_EVENTO', 3.00, false, false, false, 150],
        ['NO_PRESENTACION_1', '1.ª no presentación', 'SANCION', 'POR_EVENTO', 5.00, false, false, false, 160],
        ['NO_PRESENTACION_2', '2.ª no presentación', 'SANCION', 'POR_EVENTO', 10.00, false, false, false, 170],
        ['NO_PRESENTACION_3', '3.ª no presentación', 'SANCION', 'POR_EVENTO', 20.00, false, false, false, 180],
        ['IMPUGNACION', 'Impugnación', 'SANCION', 'POR_EVENTO', 1.00, false, false, false, 190],
    ];

    public const GRUPOS = ['VOCALIA', 'INSCRIPCION', 'GARANTIA', 'MULTA', 'SANCION'];
    public const PERIODICIDADES = ['POR_PARTIDO', 'UNA_VEZ', 'POR_EVENTO'];

    /**
     * Reglas de la competencia. Cada torneo puede cambiarlas y cada categoría
     * puede tener las suyas; si no, se usa el valor por defecto.
     * tipo: int | decimal | bool
     */
    public const REGLAS = [
        'puntos_victoria' => ['Puntos por partido ganado', 'int', 3, 'Puntos', 0, 10],
        'puntos_empate' => ['Puntos por partido empatado', 'int', 1, 'Puntos', 0, 10],
        'puntos_derrota' => ['Puntos por partido perdido', 'int', 0, 'Puntos', 0, 10],
        'ta_para_suspension' => ['Tarjetas amarillas acumuladas que suspenden', 'int', 4, 'Suspensiones', 1, 20],
        'partidos_suspension_acumulacion' => ['Partidos de suspensión por amarillas acumuladas', 'int', 1, 'Suspensiones', 0, 20],
        'partidos_suspension_doble_ta' => ['Partidos de suspensión por doble amarilla', 'int', 2, 'Suspensiones', 0, 20],
        'partidos_suspension_tr' => ['Partidos de suspensión por roja directa', 'int', 3, 'Suspensiones', 0, 20],
        'reinicia_conteo_ta' => ['El conteo de amarillas vuelve a cero al cumplir la suspensión', 'bool', true, 'Suspensiones', null, null],
        'ta_cuentan_eliminatoria' => ['Las amarillas cuentan también en la eliminatoria', 'bool', true, 'Suspensiones', null, null],
        'doble_ta_cobra_tr' => ['La doble amarilla se cobra como 2 T.A. + 1 T.R.', 'bool', true, 'Cobros', null, null],
        'valla_minimo_porcentaje' => ['Valla menos vencida: % mínimo de partidos del equipo', 'int', 70, 'Premios', 0, 100],
    ];
}
