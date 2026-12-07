<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dpwh_import_runs', function (Blueprint $table) {
            $table->id();
            $table->string('source_file', 255);
            $table->string('sha256', 64);
            $table->unsignedInteger('record_count');
            $table->timestamp('imported_at');
        });

        Schema::create('dpwh_region_year_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_run_id')->nullable()->constrained('dpwh_import_runs')->nullOnDelete();
            $table->string('region', 64);
            $table->unsignedSmallInteger('fiscal_year');
            $table->unsignedInteger('contract_count');
            $table->unsignedInteger('completed_count');
            $table->unsignedInteger('ongoing_count');
            $table->unsignedInteger('terminated_count');
            $table->unsignedInteger('for_procurement_count');
            $table->unsignedInteger('unique_contractors');
            $table->decimal('total_budget_php', 20, 2);
            $table->decimal('median_budget_php', 20, 2);
            $table->decimal('mean_progress_pct', 8, 3);
            $table->unsignedInteger('geotagged_contracts');
            $table->decimal('completion_rate_pct', 8, 3);
            $table->decimal('geotag_coverage_pct', 8, 3);
            $table->decimal('budget_roads_php', 20, 2);
            $table->decimal('budget_buildings_php', 20, 2);
            $table->decimal('budget_flood_php', 20, 2);
            $table->decimal('budget_bridges_php', 20, 2);
            $table->decimal('budget_water_php', 20, 2);
            $table->timestamps();

            $table->unique(['region', 'fiscal_year']);
            $table->index(['fiscal_year', 'region']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dpwh_region_year_metrics');
        Schema::dropIfExists('dpwh_import_runs');
    }
};
