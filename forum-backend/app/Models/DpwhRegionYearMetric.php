<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DpwhRegionYearMetric extends Model
{
    protected $fillable = [
        'import_run_id',
        'region',
        'fiscal_year',
        'contract_count',
        'completed_count',
        'ongoing_count',
        'terminated_count',
        'for_procurement_count',
        'unique_contractors',
        'total_budget_php',
        'median_budget_php',
        'mean_progress_pct',
        'geotagged_contracts',
        'completion_rate_pct',
        'geotag_coverage_pct',
        'budget_roads_php',
        'budget_buildings_php',
        'budget_flood_php',
        'budget_bridges_php',
        'budget_water_php',
    ];

    protected function casts(): array
    {
        return [
            'fiscal_year' => 'integer',
            'contract_count' => 'integer',
            'completed_count' => 'integer',
            'ongoing_count' => 'integer',
            'terminated_count' => 'integer',
            'for_procurement_count' => 'integer',
            'unique_contractors' => 'integer',
            'geotagged_contracts' => 'integer',
            'total_budget_php' => 'decimal:2',
            'median_budget_php' => 'decimal:2',
            'mean_progress_pct' => 'decimal:3',
            'completion_rate_pct' => 'decimal:3',
            'geotag_coverage_pct' => 'decimal:3',
            'budget_roads_php' => 'decimal:2',
            'budget_buildings_php' => 'decimal:2',
            'budget_flood_php' => 'decimal:2',
            'budget_bridges_php' => 'decimal:2',
            'budget_water_php' => 'decimal:2',
        ];
    }
}
