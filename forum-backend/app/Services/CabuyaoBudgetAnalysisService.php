<?php

namespace App\Services;

use App\Exceptions\AiApiException;
use App\Models\Proposal;
use App\Models\ProposalBudgetAnalysis;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class CabuyaoBudgetAnalysisService
{
    private const MINIMUM_COMPARABLES = 3;

    private const PUBLIC_FAILURE_COOLDOWN_MINUTES = 5;

    public function __construct(private OpenAiPlanningClient $ai) {}

    public function publicBenchmark(Proposal $proposal): array
    {
        $evidence = $this->buildEvidence($proposal);
        $analysis = $proposal->budgetAnalysis;
        if ($this->analysisMatchesProposal($analysis, $proposal, $evidence)) {
            return $this->publicBenchmarkPayload($proposal, $evidence, $analysis);
        }

        if ($proposal->status !== 'published') {
            return $this->publicBenchmarkPayload($proposal, $evidence, $analysis);
        }

        if ($evidence['source_record_count'] < self::MINIMUM_COMPARABLES
            || $evidence['candidate_estimated_cost_php'] === null) {
            return $this->publicBenchmarkPayload($proposal, $evidence, $analysis);
        }

        if (
            $analysis?->status === 'running'
            && $analysis->updated_at?->greaterThan(now()->subMinutes(2))
        ) {
            return $this->publicBenchmarkPayload($proposal, $evidence, $analysis);
        }

        if (
            $analysis?->status === 'failed'
            && $analysis->updated_at?->greaterThan(now()->subMinutes(self::PUBLIC_FAILURE_COOLDOWN_MINUTES))
        ) {
            return $this->publicBenchmarkPayload(
                $proposal,
                $evidence,
                $analysis,
                'The AI interpretation is temporarily unavailable. Please try again later.',
            );
        }

        try {
            $analysis = $this->generate($proposal);
        } catch (AiApiException) {
            $analysis = ProposalBudgetAnalysis::query()
                ->where('proposal_id', $proposal->id)
                ->first();

            return $this->publicBenchmarkPayload(
                $proposal,
                $evidence,
                $analysis,
                'The AI interpretation is temporarily unavailable. Please try again later.',
            );
        } catch (ConflictHttpException) {
            $analysis = ProposalBudgetAnalysis::query()
                ->where('proposal_id', $proposal->id)
                ->first();

            return $this->publicBenchmarkPayload($proposal, $evidence, $analysis);
        }

        return $this->publicBenchmarkPayload($proposal, $evidence, $analysis);
    }

    private function publicBenchmarkPayload(
        Proposal $proposal,
        array $evidence,
        ?ProposalBudgetAnalysis $analysis,
        ?string $aiError = null,
    ): array {
        $medianApprovedBudget = $evidence['median_approved_budget_php'];
        $estimatedCost = $evidence['candidate_estimated_cost_php'];
        $corridorLength = (float) $proposal->corridor_length_m;
        $snapshot = $analysis?->source_snapshot ?? [];
        $analysisMatchesProposal = $this->analysisMatchesProposal($analysis, $proposal, $evidence);
        $variance = $estimatedCost !== null && $medianApprovedBudget !== null && $medianApprovedBudget > 0
            ? round((($estimatedCost - $medianApprovedBudget) / $medianApprovedBudget) * 100, 2)
            : null;

        return [
            'status' => $evidence['source_record_count'] >= self::MINIMUM_COMPARABLES && $estimatedCost !== null
                ? 'available'
                : 'insufficient_data',
            'scope' => $evidence['scope'],
            'project_type' => $evidence['project_type'],
            'source_record_count' => $evidence['source_record_count'],
            'minimum_comparable_count' => self::MINIMUM_COMPARABLES,
            'year_range' => $evidence['year_range'],
            'approved_budget_range_php' => $evidence['approved_budget_range_php'],
            'contract_cost_range_php' => $evidence['contract_cost_range_php'],
            'median_approved_budget_php' => $medianApprovedBudget,
            'median_contract_cost_php' => $evidence['median_contract_cost_php'],
            'median_contract_variance_pct' => $evidence['median_contract_variance_pct'],
            'proposed_cost_php' => $estimatedCost,
            'proposed_cost_per_meter_php' => $corridorLength > 0 && $estimatedCost !== null
                ? round($estimatedCost / $corridorLength, 2)
                : null,
            'variance_from_median_pct' => $variance,
            'unit_cost_comparison_available' => false,
            'ai_summary_status' => $analysisMatchesProposal
                ? 'available'
                : match ($analysis?->status) {
                    'completed' => 'outdated',
                    'failed' => 'unavailable',
                    'running' => 'generating',
                    'insufficient_data' => 'not_comparable',
                    default => 'not_generated',
                },
            'ai_error' => $aiError,
            'ai_summary' => $analysisMatchesProposal ? [
                'assessment' => $analysis->assessment,
                'remarks' => $analysis->remarks,
                'caveats' => $analysis->caveats ?? [],
                'generated_at' => $analysis->generated_at,
            ] : null,
        ];
    }

    private function analysisMatchesProposal(
        ?ProposalBudgetAnalysis $analysis,
        Proposal $proposal,
        array $evidence,
    ): bool {
        $snapshot = $analysis?->source_snapshot ?? [];

        return $analysis?->status === 'completed'
            && $evidence['candidate_estimated_cost_php'] !== null
            && is_numeric($snapshot['candidate_estimated_cost_php'] ?? null)
            && round((float) $snapshot['candidate_estimated_cost_php'], 2)
                === round((float) $evidence['candidate_estimated_cost_php'], 2)
            && ($snapshot['candidate_title'] ?? null) === $proposal->title
            && ($snapshot['candidate_location'] ?? null) === $evidence['candidate_location']
            && ($snapshot['project_type'] ?? null) === $evidence['project_type']
            && ($snapshot['comparable_contract_ids'] ?? null) === $evidence['comparable_contract_ids']
            && ($snapshot['year_range'] ?? null) === $evidence['year_range']
            && $this->sameRange($evidence['approved_budget_range_php'], $snapshot['approved_budget_range_php'] ?? null)
            && $this->sameRange($evidence['contract_cost_range_php'], $snapshot['contract_cost_range_php'] ?? null)
            && $this->sameNumber($evidence['median_approved_budget_php'], $snapshot['median_approved_budget_php'] ?? null)
            && $this->sameNumber($evidence['median_contract_cost_php'], $snapshot['median_contract_cost_php'] ?? null)
            && $this->sameNumber($evidence['median_contract_variance_pct'], $snapshot['median_contract_variance_pct'] ?? null);
    }

    public function generate(Proposal $proposal): ProposalBudgetAnalysis
    {
        $evidence = $this->buildEvidence($proposal);
        $analysis = DB::transaction(function () use ($proposal, $evidence): ProposalBudgetAnalysis {
            Proposal::query()->lockForUpdate()->findOrFail($proposal->id);
            $analysis = ProposalBudgetAnalysis::query()
                ->where('proposal_id', $proposal->id)
                ->lockForUpdate()
                ->first();

            if ($analysis?->status === 'running') {
                throw new ConflictHttpException('Budget analysis is already running for this proposal.');
            }

            $analysis ??= new ProposalBudgetAnalysis(['proposal_id' => $proposal->id]);
            $analysis->forceFill([
                'status' => 'running',
                'remarks' => null,
                'assessment' => null,
                'caveats' => [],
                'source_snapshot' => $evidence,
                'source_record_count' => count($evidence['comparable_contract_ids']),
                'provider_model' => null,
                'error_message' => null,
                'generated_at' => null,
            ])->save();

            return $analysis;
        });

        if ($analysis->source_record_count < self::MINIMUM_COMPARABLES) {
            $analysis->forceFill([
                'status' => 'insufficient_data',
                'remarks' => 'There are not enough comparable Cabuyao contracts to assess this proposal budget.',
                'assessment' => 'not_comparable',
                'caveats' => [
                    'At least '.self::MINIMUM_COMPARABLES.' comparable same-type contracts are required.',
                    'Only eligible records from the specified Cabuyao DPWH CSV are included.',
                ],
                'generated_at' => now(),
            ])->save();

            return $analysis->fresh();
        }

        if ($proposal->estimated_cost_php === null) {
            $analysis->forceFill([
                'status' => 'insufficient_data',
                'remarks' => 'A proposal budget is required before historical contract costs can be compared.',
                'assessment' => 'not_comparable',
                'caveats' => ['No project-level budget estimate has been provided.'],
                'generated_at' => now(),
            ])->save();

            return $analysis->fresh();
        }

        try {
            $aiEvidence = $evidence;
            unset(
                $aiEvidence['candidate_title'],
                $aiEvidence['candidate_location'],
                $aiEvidence['comparable_contract_ids'],
                $aiEvidence['proposal_id'],
                $aiEvidence['source'],
            );
            $result = $this->ai->generateBudgetRemarks([
                'title' => $proposal->title,
                'project_type' => $proposal->project_type,
                'location' => $evidence['candidate_location'],
                'estimated_cost_php' => (float) $proposal->estimated_cost_php,
            ], $aiEvidence);
        } catch (AiApiException $exception) {
            $analysis->forceFill([
                'status' => 'failed',
                'error_message' => 'Budget analysis is unavailable; retry the analysis.',
            ])->save();

            Log::warning('Cabuyao budget analysis failed.', [
                'proposal_id' => $proposal->id,
                'exception' => $exception::class,
                'failure_reason' => $exception->getMessage(),
            ]);

            throw $exception;
        }

        $analysis->forceFill([
            'status' => 'completed',
            'remarks' => $result['remarks'],
            'assessment' => $result['assessment'],
            'caveats' => $result['caveats'],
            'provider_model' => $result['model'],
            'error_message' => null,
            'generated_at' => now(),
        ])->save();

        return $analysis->fresh();
    }

    private function buildEvidence(Proposal $proposal): array
    {
        $projectType = trim((string) $proposal->project_type);
        $comparables = Proposal::query()
            ->whereNotNull('dpwh_contract_id')
            ->where('dpwh_city', 'Cabuyao City')
            ->whereRaw('LOWER(TRIM(project_type)) = ?', [mb_strtolower($projectType)])
            ->where('id', '<>', $proposal->id)
            ->whereNotNull('approved_budget_php')
            ->where('approved_budget_php', '>', 0)
            ->whereNotNull('contract_cost_php')
            ->where('contract_cost_php', '>', 0)
            ->where(function (Builder $query) {
                $query->whereNull('dpwh_status')
                    ->orWhereRaw('LOWER(dpwh_status) <> ?', ['terminated']);
            })
            ->orderBy('infrastructure_year')
            ->orderBy('dpwh_contract_id')
            ->get([
                'id',
                'dpwh_contract_id',
                'infrastructure_year',
                'approved_budget_php',
                'contract_cost_php',
            ]);

        $approvedBudgets = $comparables->pluck('approved_budget_php')->map(fn ($amount) => (float) $amount)->all();
        $contractCosts = $comparables->pluck('contract_cost_php')->map(fn ($amount) => (float) $amount)->all();
        $variances = $comparables->map(fn (Proposal $contract) => (((float) $contract->contract_cost_php - (float) $contract->approved_budget_php)
                / (float) $contract->approved_budget_php) * 100
        )->all();
        $years = $comparables->pluck('infrastructure_year')->filter()->map(fn ($year) => (int) $year);
        $candidateLocation = $proposal->target_barangay
            ? $proposal->target_barangay.', Cabuyao City'
            : 'Cabuyao City';

        return [
            'source' => basename((string) config('dpwh.projects_path')),
            'scope' => 'Cabuyao City',
            'proposal_id' => $proposal->id,
            'candidate_title' => $proposal->title,
            'candidate_location' => $candidateLocation,
            'candidate_estimated_cost_php' => $proposal->estimated_cost_php === null
                ? null
                : (float) $proposal->estimated_cost_php,
            'project_type' => $projectType,
            'minimum_comparable_count' => self::MINIMUM_COMPARABLES,
            'comparable_contract_ids' => $comparables->pluck('dpwh_contract_id')->all(),
            'source_record_count' => $comparables->count(),
            'year_range' => $years->isNotEmpty()
                ? [$years->min(), $years->max()]
                : null,
            'approved_budget_range_php' => $this->range($approvedBudgets),
            'contract_cost_range_php' => $this->range($contractCosts),
            'median_approved_budget_php' => $this->median($approvedBudgets),
            'median_contract_cost_php' => $this->median($contractCosts),
            'median_contract_variance_pct' => $this->median($variances),
        ];
    }

    private function range(array $values): ?array
    {
        if ($values === []) {
            return null;
        }

        return [
            round(min($values), 2),
            round(max($values), 2),
        ];
    }

    private function sameRange(?array $expected, mixed $actual): bool
    {
        if ($expected === null || ! is_array($actual) || count($expected) !== count($actual)) {
            return $expected === null && $actual === null;
        }

        foreach (array_values($expected) as $index => $value) {
            if (! $this->sameNumber((float) $value, $actual[$index] ?? null)) {
                return false;
            }
        }

        return true;
    }

    private function sameNumber(?float $expected, mixed $actual): bool
    {
        if ($expected === null) {
            return $actual === null;
        }

        return is_numeric($actual) && round($expected, 2) === round((float) $actual, 2);
    }

    private function median(array $values): ?float
    {
        if ($values === []) {
            return null;
        }

        sort($values, SORT_NUMERIC);
        $middle = intdiv(count($values), 2);

        return count($values) % 2 === 0
            ? round(($values[$middle - 1] + $values[$middle]) / 2, 2)
            : round($values[$middle], 2);
    }
}
