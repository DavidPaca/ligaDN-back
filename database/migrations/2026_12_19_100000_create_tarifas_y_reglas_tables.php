<?php

use App\Support\LigaCatalogo;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fase 2: conceptos de cobro, tarifas por torneo/categoría, reglas de la
     * competencia y calificación del árbitro. Carga los valores de la liga.
     */
    public function up(): void
    {
        // Catálogo de todo lo que la liga cobra
        Schema::create('charge_concepts', function (Blueprint $table) {
            $table->id('charge_concept_id');
            $table->string('code', 40)->unique();
            $table->string('name', 120);
            $table->string('group', 20);                       // VOCALIA, INSCRIPCION, GARANTIA, MULTA, SANCION
            $table->string('periodicity', 20);                 // POR_PARTIDO, UNA_VEZ, POR_EVENTO
            $table->decimal('default_amount', 10, 2)->default(0);
            $table->boolean('manual_amount')->default(false);  // el monto se digita al registrar (p. ej. Varios)
            $table->boolean('requires_description')->default(false);
            $table->boolean('refundable')->default(false);     // se devuelve al final (garantía)
            $table->integer('sort_order')->default(0);
            $table->char('status', 2)->default('V');
            $table->timestamps();
        });

        // Monto de cada concepto en un torneo; con categoría, solo para esa categoría
        Schema::create('fees', function (Blueprint $table) {
            $table->id('fee_id');
            $table->unsignedBigInteger('charge_concept_id');
            $table->unsignedBigInteger('championship_id');
            $table->unsignedBigInteger('championship_category_id')->nullable();
            $table->decimal('amount', 10, 2);
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['charge_concept_id', 'championship_id', 'championship_category_id'], 'fees_concepto_torneo_categoria_unique');
            $table->index('championship_id');
        });

        // Reglas de la competencia (clave/valor) por torneo y, opcionalmente, por categoría
        Schema::create('competition_rules', function (Blueprint $table) {
            $table->id('competition_rule_id');
            $table->unsignedBigInteger('championship_id');
            $table->unsignedBigInteger('championship_category_id')->nullable();
            $table->string('key', 60);
            $table->string('value', 60);
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['championship_id', 'championship_category_id', 'key'], 'rules_torneo_categoria_clave_unique');
        });

        Schema::create('referee_ratings', function (Blueprint $table) {
            $table->id('referee_rating_id');
            $table->string('name', 40);
            $table->integer('sort_order')->default(0);
            $table->char('status', 2)->default('V');
            $table->timestamps();
        });

        // Enlace del catálogo viejo de sanciones con los conceptos nuevos
        Schema::table('referee_sanctions', function (Blueprint $table) {
            $table->unsignedBigInteger('charge_concept_id')->nullable()->after('referee_sanction_id');
        });

        $ahora = now();
        foreach (LigaCatalogo::CONCEPTOS as [$code, $name, $group, $periodicity, $amount, $manual, $desc, $refundable, $order]) {
            DB::table('charge_concepts')->insertOrIgnore([
                'code' => $code, 'name' => $name, 'group' => $group, 'periodicity' => $periodicity,
                'default_amount' => $amount, 'manual_amount' => $manual, 'requires_description' => $desc,
                'refundable' => $refundable, 'sort_order' => $order, 'status' => 'V',
                'created_at' => $ahora, 'updated_at' => $ahora,
            ]);
        }

        foreach (['Muy buena', 'Buena', 'Regular', 'Mala'] as $i => $nombre) {
            DB::table('referee_ratings')->insert(['name' => $nombre, 'sort_order' => $i + 1, 'status' => 'V', 'created_at' => $ahora, 'updated_at' => $ahora]);
        }

        // T.A / T.R del catálogo viejo => conceptos TA / TR
        $conceptos = DB::table('charge_concepts')->pluck('charge_concept_id', 'code');
        foreach (DB::table('referee_sanctions')->get() as $sancion) {
            $code = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) $sancion->word_initials));
            if (isset($conceptos[$code])) {
                DB::table('referee_sanctions')->where('referee_sanction_id', $sancion->referee_sanction_id)
                    ->update(['charge_concept_id' => $conceptos[$code]]);
            }
        }

        // La vista de sanciones cuenta tarjetas por el código del concepto, no por el texto 'T.A'
        DB::statement("DROP VIEW IF EXISTS view_sanciones_jugadores");
        DB::statement("
            CREATE VIEW view_sanciones_jugadores AS
            SELECT
                p.player_id,
                p.name AS nombre,
                p.last_name AS apellido,
                e.nombre_completo AS equipo,
                SUM(CASE WHEN cc.code = 'TA' THEN 1 ELSE 0 END) AS total_amarillas,
                SUM(CASE WHEN cc.code = 'TR' THEN 1 ELSE 0 END) AS total_rojas,
                SUM(rs.price) AS total_deuda_economica
            FROM players p
            JOIN equipos e ON p.equipo_id = e.equipo_id
            JOIN match_details md ON p.player_id = md.player_id
            JOIN referee_sanctions rs ON md.referee_sanction_id = rs.referee_sanction_id
            LEFT JOIN charge_concepts cc ON rs.charge_concept_id = cc.charge_concept_id
            WHERE md.event_type = 'SANCTION'
              AND md.status = 'V'
              AND p.status = 'V'
            GROUP BY p.player_id, p.name, p.last_name, e.nombre_completo
        ");
    }

    public function down(): void
    {
        DB::statement("DROP VIEW IF EXISTS view_sanciones_jugadores");
        DB::statement("
            CREATE VIEW view_sanciones_jugadores AS
            SELECT
                p.player_id,
                p.name AS nombre,
                p.last_name AS apellido,
                e.nombre_completo AS equipo,
                SUM(CASE WHEN rs.word_initials = 'T.A' THEN 1 ELSE 0 END) AS total_amarillas,
                SUM(CASE WHEN rs.word_initials = 'T.R' THEN 1 ELSE 0 END) AS total_rojas,
                SUM(rs.price) AS total_deuda_economica
            FROM players p
            JOIN equipos e ON p.equipo_id = e.equipo_id
            JOIN match_details md ON p.player_id = md.player_id
            JOIN referee_sanctions rs ON md.referee_sanction_id = rs.referee_sanction_id
            WHERE md.event_type = 'SANCTION'
              AND md.status = 'V'
              AND p.status = 'V'
            GROUP BY p.player_id, p.name, p.last_name, e.nombre_completo
        ");

        Schema::table('referee_sanctions', function (Blueprint $table) {
            $table->dropColumn('charge_concept_id');
        });
        Schema::dropIfExists('referee_ratings');
        Schema::dropIfExists('competition_rules');
        Schema::dropIfExists('fees');
        Schema::dropIfExists('charge_concepts');
    }
};
