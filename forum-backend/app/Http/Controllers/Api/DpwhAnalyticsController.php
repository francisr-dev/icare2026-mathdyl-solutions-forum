<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DpwhRegionYearMetric;
use App\Services\DpwhPanelImporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class DpwhAnalyticsController extends Controller
{
    public function regionYear(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'region' => ['sometimes', 'string', 'max:64'],
            'start_year' => ['sometimes', 'integer', 'between:2016,2026'],
            'end_year' => ['sometimes', 'integer', 'between:2016,2026'],
        ]);
        $this->validateYearRange($filters);

        $query = DpwhRegionYearMetric::query()->orderBy('region')->orderBy('fiscal_year');
        if (isset($filters['region'])) {
            $query->where('region', $filters['region']);
        }
        if (isset($filters['start_year'])) {
            $query->where('fiscal_year', '>=', $filters['start_year']);
        }
        if (isset($filters['end_year'])) {
            $query->where('fiscal_year', '<=', $filters['end_year']);
        }

        return response()->json($query->paginate(100));
    }

    public function summary(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'region' => ['sometimes', 'string', 'max:64'],
            'start_year' => ['sometimes', 'integer', 'between:2016,2026'],
            'end_year' => ['sometimes', 'integer', 'between:2016,2026'],
        ]);
        $this->validateYearRange($filters);

        $query = DpwhRegionYearMetric::query();
        if (isset($filters['region'])) {
            $query->where('region', $filters['region']);
        }
        if (isset($filters['start_year'])) {
            $query->where('fiscal_year', '>=', $filters['start_year']);
        }
        if (isset($filters['end_year'])) {
            $query->where('fiscal_year', '<=', $filters['end_year']);
        }

        $records = $query->get();
        $contractCount = $records->sum('contract_count');
        $completedCount = $records->sum('completed_count');
        $geotaggedCount = $records->sum('geotagged_contracts');
        $summary = [
            'regions_count' => $records->pluck('region')->unique()->count(),
            'region_year_records_count' => $records->count(),
            'contract_count' => $contractCount,
            'completed_count' => $completedCount,
            'ongoing_count' => $records->sum('ongoing_count'),
            'terminated_count' => $records->sum('terminated_count'),
            'for_procurement_count' => $records->sum('for_procurement_count'),
            'total_budget_php' => $records->sum('total_budget_php'),
            'mean_progress_pct' => $this->weightedMeanProgress($records, $contractCount),
            'completion_rate_pct' => $contractCount > 0 ? round($completedCount / $contractCount * 100, 3) : null,
            'geotag_coverage_pct' => $contractCount > 0 ? round($geotaggedCount / $contractCount * 100, 3) : null,
            'budget_roads_php' => $records->sum('budget_roads_php'),
            'budget_buildings_php' => $records->sum('budget_buildings_php'),
            'budget_flood_php' => $records->sum('budget_flood_php'),
            'budget_bridges_php' => $records->sum('budget_bridges_php'),
            'budget_water_php' => $records->sum('budget_water_php'),
        ];

        return response()->json([
            'data' => $summary,
            'data_quality_notes' => [
                'amount_paid_php is not included because it is uniformly zero in the upstream snapshot.',
                'FY2026 rows are pre-award entries with zero budget; interpret FY2026 budget totals accordingly.',
            ],
        ]);
    }

    public function import(DpwhPanelImporter $importer): JsonResponse
    {
        return response()->json([
            'data' => $importer->import(config('dpwh.dataset_path')),
        ], 201);
    }

    private function weightedMeanProgress(Collection $records, int $contractCount): ?float
    {
        if ($contractCount === 0) {
            return null;
        }

        $weightedTotal = $records->sum(
            fn (DpwhRegionYearMetric $record) => (float) $record->mean_progress_pct * $record->contract_count,
        );

        return round($weightedTotal / $contractCount, 3);
    }

    private function validateYearRange(array $filters): void
    {
        if (
            isset($filters['start_year'], $filters['end_year'])
            && $filters['end_year'] < $filters['start_year']
        ) {
            throw ValidationException::withMessages([
                'end_year' => ['The end year must be greater than or equal to the start year.'],
            ]);
        }
    }
}
