<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3: hoja de vocalía.
 * - matches.vocal_team_id: equipo que hace la vocalía del partido.
 * - match_sheets: una hoja por partido, con número correlativo de la liga.
 * - match_sheet_teams: lo que se imprimió para cada equipo (plantilla y cobro).
 * - charges: todo lo que un equipo debe (vocalía, sanciones, multas...). El monto
 *   se COPIA al crear el cobro, así cambiar una tarifa no altera cobros hechos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('matches', function (Blueprint $table) {
            $table->unsignedBigInteger('vocal_team_id')->nullable()->after('vocalia_id');
        });

        Schema::create('match_sheets', function (Blueprint $table) {
            $table->id('match_sheet_id');
            $table->unsignedBigInteger('match_id')->unique();
            $table->unsignedInteger('sheet_number')->unique();
            $table->unsignedBigInteger('championship_id');
            $table->unsignedBigInteger('championship_category_id');
            // Se llenan al digitar la hoja física (Fase 4)
            $table->string('referee_name')->nullable();
            $table->unsignedBigInteger('referee_rating_id')->nullable();
            $table->text('vocal_observations')->nullable();
            $table->text('referee_observations')->nullable();
            $table->text('penalty_notes')->nullable();
            $table->timestamp('digitized_at')->nullable();
            $table->unsignedBigInteger('digitized_by')->nullable();
            // Control de impresión
            $table->unsignedInteger('print_count')->default(0);
            $table->timestamp('last_printed_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->char('status', 2)->default('V');
            $table->timestamps();

            $table->index(['championship_category_id']);
        });

        Schema::create('match_sheet_teams', function (Blueprint $table) {
            $table->id('match_sheet_team_id');
            $table->unsignedBigInteger('match_sheet_id');
            $table->unsignedBigInteger('equipo_id');
            $table->string('role', 10); // LOCAL | VISITANTE
            $table->json('roster')->nullable(); // plantilla impresa (foto del momento)
            $table->decimal('total_amount', 10, 2)->default(0);
            // Se llenan al digitar (Fase 4)
            $table->boolean('has_ball')->nullable();
            $table->boolean('has_armband')->nullable();
            $table->boolean('paid')->nullable();
            $table->string('payment_method', 15)->nullable(); // EFECTIVO | TRANSFERENCIA
            $table->timestamps();

            $table->unique(['match_sheet_id', 'role']);
            $table->index(['equipo_id']);
        });

        Schema::create('charges', function (Blueprint $table) {
            $table->id('charge_id');
            $table->unsignedBigInteger('championship_id')->nullable();
            $table->unsignedBigInteger('championship_category_id')->nullable();
            $table->unsignedBigInteger('equipo_id');
            $table->unsignedBigInteger('charge_concept_id');
            $table->string('concept_code', 30);
            $table->string('description', 255)->nullable();
            $table->decimal('quantity', 8, 2)->default(1);
            $table->decimal('unit_amount', 10, 2);
            $table->decimal('amount', 10, 2);
            // De dónde salió el cobro: PARTIDO (vocalía), SANCION, MULTA, MANUAL...
            $table->string('origin_type', 15);
            $table->unsignedBigInteger('origin_id')->nullable();
            $table->unsignedBigInteger('match_id')->nullable();
            // Hoja en la que se cobra (las sanciones van a la hoja siguiente del equipo)
            $table->unsignedBigInteger('match_sheet_id')->nullable();
            $table->char('status', 2)->default('PE'); // PE pendiente | PA pagado | AN anulado
            $table->timestamp('paid_at')->nullable();
            $table->string('payment_method', 15)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['equipo_id', 'status']);
            $table->index(['match_sheet_id']);
            $table->index(['origin_type', 'origin_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('charges');
        Schema::dropIfExists('match_sheet_teams');
        Schema::dropIfExists('match_sheets');
        Schema::table('matches', function (Blueprint $table) {
            $table->dropColumn('vocal_team_id');
        });
    }
};
