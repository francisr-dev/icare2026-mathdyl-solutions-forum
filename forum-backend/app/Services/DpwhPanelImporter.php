<?php

namespace App\Services;

use App\Models\DpwhImportRun;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;

class DpwhPanelImporter
{
    private const HEADERS = [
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

    private const COUNT_FIELDS = [
        'contract_count',
        'completed_count',
        'ongoing_count',
        'terminated_count',
        'for_procurement_count',
        'unique_contractors',
        'geotagged_contracts',
    ];

    private const PERCENT_FIELDS = [
        'mean_progress_pct',
        'completion_rate_pct',
        'geotag_coverage_pct',
    ];

    private const BUDGET_FIELDS = [
        'total_budget_php',
        'median_budget_php',
        'budget_roads_php',
        'budget_buildings_php',
        'budget_flood_php',
        'budget_bridges_php',
        'budget_water_php',
    ];

    public function import(string $path): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('The configured DPWH workbook is missing or unreadable.');
        }

        $sha256 = hash_file('sha256', $path);
        if (! is_string($sha256)) {
            throw new RuntimeException('The configured DPWH workbook could not be checksummed.');
        }

        $rows = IOFactory::load($path)->getActiveSheet()->toArray(null, true, true, false);
        if ($rows === []) {
            throw new InvalidArgumentException('The DPWH workbook is empty.');
        }

        $headers = array_map(
            fn (mixed $header) => strtolower(trim(str_replace("\xEF\xBB\xBF", '', (string) $header))),
            $rows[0],
        );
        if (
            count($headers) !== count(self::HEADERS)
            || count(array_unique($headers)) !== count(self::HEADERS)
            || array_diff(self::HEADERS, $headers) !== []
        ) {
            throw new InvalidArgumentException('The DPWH workbook columns do not match the regional/year dataset.');
        }

        $records = [];
        $seenKeys = [];
        foreach (array_slice($rows, 1) as $rowNumber => $row) {
            if (count(array_filter($row, fn (mixed $value) => $value !== null && $value !== '')) === 0) {
                continue;
            }

            if (count($row) !== count(self::HEADERS)) {
                throw new InvalidArgumentException('Invalid column count at workbook row '.($rowNumber + 2).'.');
            }

            $record = array_combine($headers, array_values($row));
            $record = array_intersect_key($record, array_flip(self::HEADERS));
            $record['region'] = trim((string) $record['region']);
            if ($record['region'] === '' || mb_strlen($record['region']) > 64) {
                throw new InvalidArgumentException('Invalid region value at workbook row '.($rowNumber + 2).'.');
            }

            $year = $this->number($record['fiscal_year'], 'fiscal_year', $rowNumber + 2);
            if (floor($year) !== $year || $year < 2016 || $year > 2026) {
                throw new InvalidArgumentException('Invalid fiscal year at workbook row '.($rowNumber + 2).'.');
            }
            $record['fiscal_year'] = (int) $year;

            foreach (self::COUNT_FIELDS as $field) {
                $number = $this->number($record[$field], $field, $rowNumber + 2);
                if (floor($number) !== $number || $number < 0) {
                    throw new InvalidArgumentException('Invalid count value for '.$field.' at workbook row '.($rowNumber + 2).'.');
                }
                $record[$field] = (int) $number;
            }

            foreach (self::PERCENT_FIELDS as $field) {
                $number = $this->number($record[$field], $field, $rowNumber + 2);
                if ($number < 0 || $number > 100) {
                    throw new InvalidArgumentException('Invalid percentage for '.$field.' at workbook row '.($rowNumber + 2).'.');
                }
                $record[$field] = $number;
            }

            foreach (self::BUDGET_FIELDS as $field) {
                $number = $this->number($record[$field], $field, $rowNumber + 2);
                if ($number < 0) {
                    throw new InvalidArgumentException('Invalid budget for '.$field.' at workbook row '.($rowNumber + 2).'.');
                }
                $record[$field] = $number;
            }

            $key = $record['region'].'|'.$record['fiscal_year'];
            if (isset($seenKeys[$key])) {
                throw new InvalidArgumentException('Duplicate region/year key at workbook row '.($rowNumber + 2).'.');
            }
            $seenKeys[$key] = true;
            $records[] = $record;
        }

        if ($records === []) {
            throw new InvalidArgumentException('The DPWH workbook contains no data rows.');
        }

        return DB::transaction(function () use ($path, $sha256, $records): array {
            $importRun = DpwhImportRun::create([
                'source_file' => basename($path),
                'sha256' => $sha256,
                'record_count' => count($records),
                'imported_at' => now(),
            ]);

            $now = now();
            $upsertRecords = array_map(fn (array $record) => [
                ...$record,
                'import_run_id' => $importRun->id,
                'created_at' => $now,
                'updated_at' => $now,
            ], $records);

            DB::table('dpwh_region_year_metrics')->delete();
            foreach (array_chunk($upsertRecords, 100) as $chunk) {
                DB::table('dpwh_region_year_metrics')->insert($chunk);
            }

            return [
                'import_run_id' => $importRun->id,
                'record_count' => count($records),
                'sha256' => $sha256,
                'source_file' => basename($path),
            ];
        });
    }

    private function number(mixed $value, string $field, int $row): int|float
    {
        if (! is_numeric($value)) {
            throw new InvalidArgumentException('Invalid numeric value for '.$field.' at workbook row '.$row.'.');
        }

        return (float) $value;
    }
}
