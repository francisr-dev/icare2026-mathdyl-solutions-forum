<?php

namespace App\Services;

use App\Models\Proposal;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class DpwhProjectProposalImporter
{
    private const HEADERS = [
        'dpwh_contract_id',
        'contractor',
        'infra_year',
        'region',
        'province',
        'title',
        'type_of_work',
        'program',
        'abc_php',
        'contract_cost_php',
        'progress_pct',
        'status',
    ];

    public function import(string $path, ProposalVersioningService $versioning): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('The configured DPWH projects CSV is missing or unreadable.');
        }

        $sha256 = hash_file('sha256', $path);
        if (! is_string($sha256)) {
            throw new RuntimeException('The configured DPWH projects CSV could not be checksummed.');
        }

        $records = $this->readRecords($path);
        $cpdo = User::query()->where('role', 'cpdo')->oldest('id')->first();
        if (! $cpdo) {
            throw new RuntimeException('A CPDO account is required before importing DPWH projects.');
        }

        return DB::transaction(function () use ($path, $sha256, $records, $cpdo, $versioning): array {
            $createdCount = 0;
            $changedCount = 0;

            foreach ($records as $record) {
                $proposal = Proposal::query()
                    ->where('dpwh_contract_id', $record['dpwh_contract_id'])
                    ->first();
                $isNew = $proposal === null;
                $proposal ??= new Proposal;

                $sourceAttributes = [
                    'dpwh_contract_id' => $record['dpwh_contract_id'],
                    'contractor' => $record['contractor'],
                    'infrastructure_year' => $record['infrastructure_year'],
                    'dpwh_city' => $record['dpwh_city'],
                    'dpwh_office' => $record['dpwh_office'],
                    'dpwh_program' => $record['dpwh_program'],
                    'approved_budget_php' => $record['approved_budget_php'],
                    'contract_cost_php' => $record['contract_cost_php'],
                    'progress_pct' => $record['progress_pct'],
                    'dpwh_status' => $record['dpwh_status'],
                    'title' => $record['title'],
                    'project_type' => $record['project_type'],
                    'region' => $record['region'],
                    'estimated_cost_php' => $record['approved_budget_php'],
                ];
                $proposal->fill($sourceAttributes);

                $changed = $isNew || $proposal->isDirty(array_keys($sourceAttributes));
                if ($isNew) {
                    $proposal->fill([
                        'created_by' => $cpdo->id,
                        'justification' => 'Historical DPWH contract imported for planning reference.',
                        'status' => 'draft',
                    ]);
                    $createdCount++;
                } elseif ($changed) {
                    $changedCount++;
                }

                if ($changed) {
                    $proposal->save();
                    $versioning->capture($proposal, $cpdo);
                }
            }

            return [
                'record_count' => count($records),
                'created_count' => $createdCount,
                'changed_count' => $changedCount,
                'sha256' => $sha256,
                'source_file' => basename($path),
            ];
        });
    }

    private function readRecords(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('The configured DPWH projects CSV could not be opened.');
        }

        try {
            $headers = fgetcsv($handle, null, ',', '"', '');
            if ($headers === false) {
                throw new InvalidArgumentException('The DPWH projects CSV is empty.');
            }

            $headers = array_map(
                fn (mixed $header) => strtolower(trim(str_replace("\xEF\xBB\xBF", '', (string) $header))),
                $headers,
            );
            if (
                count($headers) !== count(self::HEADERS)
                || count(array_unique($headers)) !== count(self::HEADERS)
                || array_diff(self::HEADERS, $headers) !== []
            ) {
                throw new InvalidArgumentException('The DPWH projects CSV columns do not match the expected dataset.');
            }

            $records = [];
            $seenIds = [];
            $rowNumber = 1;
            while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
                $rowNumber++;
                if (count(array_filter($row, fn (mixed $value) => $value !== null && trim((string) $value) !== '')) === 0) {
                    continue;
                }

                if (count($row) !== count($headers)) {
                    throw new InvalidArgumentException('Invalid column count at CSV row '.$rowNumber.'.');
                }

                $record = array_combine($headers, array_map(
                    fn (mixed $value) => trim((string) $value),
                    $row,
                ));
                if ($record === false) {
                    throw new InvalidArgumentException('Invalid data at CSV row '.$rowNumber.'.');
                }

                $contractId = $this->requiredString($record, 'dpwh_contract_id', 64, $rowNumber);
                if (isset($seenIds[$contractId])) {
                    throw new InvalidArgumentException('Duplicate DPWH contract ID at CSV row '.$rowNumber.'.');
                }
                $seenIds[$contractId] = true;

                $year = $this->number($record['infra_year'], 'infra_year', $rowNumber);
                if (floor($year) !== $year || $year < 1 || $year > 65535) {
                    throw new InvalidArgumentException('Invalid infrastructure year at CSV row '.$rowNumber.'.');
                }

                $progress = $this->number($record['progress_pct'], 'progress_pct', $rowNumber);
                if ($progress < 0 || $progress > 100) {
                    throw new InvalidArgumentException('Invalid progress percentage at CSV row '.$rowNumber.'.');
                }

                $records[] = [
                    'dpwh_contract_id' => $contractId,
                    'contractor' => $this->requiredString($record, 'contractor', 255, $rowNumber),
                    'infrastructure_year' => (int) $year,
                    'dpwh_city' => $this->inferProjectCity($record['title'], $record['province']),
                    'region' => $this->requiredString($record, 'region', 64, $rowNumber),
                    'dpwh_office' => $this->requiredString($record, 'province', 255, $rowNumber),
                    'title' => $this->requiredString($record, 'title', 200, $rowNumber),
                    'project_type' => $this->requiredString($record, 'type_of_work', 100, $rowNumber),
                    'dpwh_program' => $this->requiredString($record, 'program', 255, $rowNumber),
                    'approved_budget_php' => $this->money($record['abc_php'], 'abc_php', $rowNumber),
                    'contract_cost_php' => $this->money($record['contract_cost_php'], 'contract_cost_php', $rowNumber),
                    'progress_pct' => number_format($progress, 2, '.', ''),
                    'dpwh_status' => $this->requiredString($record, 'status', 32, $rowNumber),
                ];
            }

            if ($records === []) {
                throw new InvalidArgumentException('The DPWH projects CSV contains no data rows.');
            }

            return $records;
        } finally {
            fclose($handle);
        }
    }

    private function requiredString(array $record, string $field, int $maxLength, int $row): string
    {
        $value = trim($record[$field]);
        if ($value === '' || mb_strlen($value) > $maxLength) {
            throw new InvalidArgumentException('Invalid '.$field.' value at CSV row '.$row.'.');
        }

        return $value;
    }

    private function money(string $value, string $field, int $row): string
    {
        $number = $this->number($value, $field, $row);
        if ($number < 0) {
            throw new InvalidArgumentException('Invalid amount for '.$field.' at CSV row '.$row.'.');
        }

        return number_format($number, 2, '.', '');
    }

    private function number(string $value, string $field, int $row): float
    {
        if (! is_numeric($value)) {
            throw new InvalidArgumentException('Invalid numeric value for '.$field.' at CSV row '.$row.'.');
        }

        return (float) $value;
    }

    private function inferProjectCity(string $title, string $office): ?string
    {
        $normalizedTitle = mb_strtoupper($title);
        if (preg_match('/\b(?:STA\.?\s*ROSA|SANTA\s*ROSA|PADRE\s+BURGOS|QUEZON)\b/u', $normalizedTitle)) {
            return null;
        }

        if (str_contains($normalizedTitle, 'CABUYAO')) {
            return 'Cabuyao City';
        }

        if (mb_strtoupper(trim($office)) !== 'LAGUNA 2ND DEO') {
            return null;
        }

        $barangayPattern = '/\b(?:BARANGAY|BRGY\.?)\s+(?:BANLIC|BANAYBANAY|BIGAA|BUTONG|CASILE|DIEZMO|GULOD|MAMATID|MARINIG|NIUGAN|PULO|SALA|SAN\s+ISIDRO|BACLARAN|POBLACION(?:\s+(?:UNO|DOS|TRES|UNO\s*\(POB\.\)))?)\b/u';

        return preg_match($barangayPattern, $normalizedTitle) ? 'Cabuyao City' : null;
    }
}
