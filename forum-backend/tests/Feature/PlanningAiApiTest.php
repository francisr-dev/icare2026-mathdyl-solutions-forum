<?php

namespace Tests\Feature;

use App\Jobs\AnalyzePublicConcerns;
use App\Models\Proposal;
use App\Models\ProposalBudgetAnalysis;
use App\Models\PublicComment;
use App\Models\PublicConcernAnalysis;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PlanningAiApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_cpdo_can_queue_comment_synthesis_while_consultation_is_open(): void
    {
        Queue::fake();
        $cpdo = User::factory()->withRole('cpdo')->create();
        $proposal = $this->publishedProposal();

        $this->postJson('/api/v1/cpdo/proposals/'.$proposal->id.'/concern-analysis')
            ->assertUnauthorized();

        $reviewer = User::factory()->withRole('reviewer')->create();
        $this->withToken($reviewer->createToken('reviewer')->plainTextToken)
            ->postJson('/api/v1/cpdo/proposals/'.$proposal->id.'/concern-analysis')
            ->assertForbidden();

        $this->app['auth']->forgetGuards();
        $response = $this->withToken($cpdo->createToken('cpdo')->plainTextToken)
            ->postJson('/api/v1/cpdo/proposals/'.$proposal->id.'/concern-analysis');

        $response->assertAccepted()
            ->assertJsonPath('data.status', 'pending');
        Queue::assertPushed(AnalyzePublicConcerns::class);
        $this->assertDatabaseHas('public_concern_analyses', [
            'proposal_id' => $proposal->id,
            'status' => 'pending',
        ]);
    }

    public function test_cpdo_cannot_synthesize_before_the_consultation_opens(): void
    {
        Queue::fake();
        $cpdo = User::factory()->withRole('cpdo')->create();
        $proposal = $this->publishedProposal();
        $proposal->forceFill(['feedback_start' => now()->addHour()])->save();

        $this->withToken($cpdo->createToken('cpdo')->plainTextToken)
            ->postJson('/api/v1/cpdo/proposals/'.$proposal->id.'/concern-analysis')
            ->assertStatus(409);

        Queue::assertNothingPushed();
        $this->assertDatabaseMissing('public_concern_analyses', [
            'proposal_id' => $proposal->id,
        ]);
    }

    public function test_openai_synthesis_uses_ranked_approved_unique_text_and_stores_provenance(): void
    {
        config([
            'openai.api_key' => 'test-key',
            'openai.model' => 'gpt-4.1-mini',
        ]);
        Http::fake([
            'api.openai.com/*' => Http::response($this->openAiResponse($this->concernReport())),
        ]);

        $proposal = $this->publishedProposal();
        $citizen = User::factory()->withRole('citizen')->create();
        $top = $this->comment($proposal, $citizen, 'Add a marked crossing.', 'recommendation');
        $top->votes()->create(['user_id' => User::factory()->withRole('citizen')->create()->id]);
        $top->votes()->create(['user_id' => User::factory()->withRole('citizen')->create()->id]);

        $duplicate = $this->comment($proposal, $citizen, 'Add a marked crossing.', 'recommendation');
        $duplicate->votes()->create(['user_id' => User::factory()->withRole('citizen')->create()->id]);
        $other = $this->comment($proposal, $citizen, 'Improve drainage near the school.', 'concern');
        $pending = $this->comment($proposal, $citizen, 'Pending content must not be sent.', 'concern', 'pending');

        $analysis = PublicConcernAnalysis::create([
            'proposal_id' => $proposal->id,
            'status' => 'pending',
        ]);

        AnalyzePublicConcerns::dispatchSync($analysis->id);

        $saved = $analysis->fresh();
        $this->assertSame('completed', $saved->status);
        $this->assertSame(3, $saved->source_comment_count);
        $this->assertSame([$top->id, $other->id], $saved->provenance['comment_ids']);
        $this->assertSame(2, $saved->provenance['analyzed_comment_count']);
        $this->assertSame(1, $saved->provenance['omitted_comment_count']);
        $this->assertSame('Mixed', $saved->report['overall_sentiment']);

        Http::assertSent(function ($request): bool {
            if ($request->url() !== 'https://api.openai.com/v1/responses') {
                return false;
            }

            $input = json_decode($request['input'], true, 512, JSON_THROW_ON_ERROR);
            $texts = array_column($input['comments'], 'text');

            return $texts === [
                'Add a marked crossing.',
                'Improve drainage near the school.',
            ] && ! in_array('Pending content must not be sent.', $texts, true)
                && ! array_key_exists('comment_id', $input['comments'][0]);
        });
    }

    public function test_budget_remarks_use_only_same_type_cabuyao_contracts_and_exclude_candidate(): void
    {
        config([
            'openai.api_key' => 'test-key',
            'openai.model' => 'gpt-4.1-mini',
        ]);
        Http::fake([
            'api.openai.com/*' => Http::response($this->openAiResponse([
                'remarks' => 'The estimate is close to the observed historical median.',
                'assessment' => 'within_reference',
                'caveats' => ['Contract scopes may differ.'],
            ])),
        ]);

        $cpdo = User::factory()->withRole('cpdo')->create();
        $candidate = $this->proposal($cpdo, [
            'dpwh_contract_id' => 'CANDIDATE-01',
            'dpwh_city' => 'Cabuyao City',
            'project_type' => 'Roads',
            'estimated_cost_php' => 210,
            'approved_budget_php' => 210,
            'contract_cost_php' => 200,
        ]);
        $first = $this->historicalContract($cpdo, 'CAB-01', 'Roads', 100, 90, 2021);
        $second = $this->historicalContract($cpdo, 'CAB-02', 'Roads', 200, 220, 2022);
        $third = $this->historicalContract($cpdo, 'CAB-03', 'Roads', 300, 330, 2023);
        $this->historicalContract($cpdo, 'OUT-01', 'Roads', 400, 390, 2024, city: null);
        $this->historicalContract($cpdo, 'TYPE-01', 'Bridges', 500, 480, 2024);
        $this->historicalContract($cpdo, 'TERM-01', 'Roads', 600, 0, 2024, status: 'Terminated');

        $response = $this->withToken($cpdo->createToken('cpdo')->plainTextToken)
            ->postJson('/api/v1/cpdo/proposals/'.$candidate->id.'/budget-analysis');

        $response->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.source_record_count', 3)
            ->assertJsonPath('data.assessment', 'within_reference')
            ->assertJsonPath('data.source_snapshot.median_approved_budget_php', 200)
            ->assertJsonPath('data.source_snapshot.median_contract_cost_php', 220)
            ->assertJsonPath('data.source_snapshot.median_contract_variance_pct', 10)
            ->assertJsonPath('data.source_snapshot.comparable_contract_ids', [
                $first->dpwh_contract_id,
                $second->dpwh_contract_id,
                $third->dpwh_contract_id,
            ]);
    }

    public function test_public_budget_benchmark_generates_and_caches_ai_summary_without_exposing_source_ids(): void
    {
        config(['openai.api_key' => 'test-key', 'openai.model' => 'gpt-4.1-mini']);
        Http::fake([
            'api.openai.com/*' => Http::response($this->openAiResponse([
                'remarks' => 'The proposed amount is close to the observed historical median.',
                'assessment' => 'within_reference',
                'caveats' => ['Contract scopes may differ.'],
            ])),
        ]);

        $cpdo = User::factory()->withRole('cpdo')->create();
        $candidate = $this->publishedProposal();
        $candidate->forceFill([
            'corridor_length_m' => 450,
            'funding_source' => '20% Local Development Fund',
        ])->save();
        $this->historicalContract($cpdo, 'CAB-01', 'Roads', 100, 90, 2021);
        $this->historicalContract($cpdo, 'CAB-02', 'Roads', 200, 220, 2022);
        $this->historicalContract($cpdo, 'CAB-03', 'Roads', 300, 330, 2023);

        $this->getJson('/api/v1/proposals/'.$candidate->id.'/budget-benchmark')
            ->assertOk()
            ->assertJsonPath('data.status', 'available')
            ->assertJsonPath('data.approved_budget_range_php', [100, 300])
            ->assertJsonPath('data.contract_cost_range_php', [90, 330])
            ->assertJsonPath('data.median_approved_budget_php', 200)
            ->assertJsonPath('data.proposed_cost_per_meter_php', 0.47)
            ->assertJsonPath('data.variance_from_median_pct', 5)
            ->assertJsonPath('data.unit_cost_comparison_available', false)
            ->assertJsonPath('data.ai_summary_status', 'available')
            ->assertJsonPath('data.ai_summary.assessment', 'within_reference')
            ->assertJsonPath('data.ai_summary.remarks', 'The proposed amount is close to the observed historical median.')
            ->assertJsonMissingPath('data.comparable_contract_ids')
            ->assertJsonMissingPath('data.provider_model')
            ->assertJsonMissingPath('data.ai_summary.provider_model');

        Http::assertSent(function ($request): bool {
            if ($request->url() !== 'https://api.openai.com/v1/responses') {
                return false;
            }

            $input = json_decode($request['input'], true, 512, JSON_THROW_ON_ERROR);

            return $input['proposal']['title'] === 'Cabuyao road safety project'
                && $input['historical_evidence']['approved_budget_range_php'] === [100, 300]
                && ! array_key_exists('comparable_contract_ids', $input['historical_evidence']);
        });

        $this->getJson('/api/v1/proposals/'.$candidate->id.'/budget-benchmark')
            ->assertOk()
            ->assertJsonPath('data.ai_summary_status', 'available')
            ->assertJsonPath('data.ai_summary.remarks', 'The proposed amount is close to the observed historical median.');

        Http::assertSentCount(1);
    }

    public function test_public_budget_benchmark_only_returns_a_current_cached_ai_summary(): void
    {
        $cpdo = User::factory()->withRole('cpdo')->create();
        $candidate = $this->publishedProposal();
        $first = $this->historicalContract($cpdo, 'CAB-01', 'Roads', 100, 90, 2021);
        $second = $this->historicalContract($cpdo, 'CAB-02', 'Roads', 200, 220, 2022);
        $third = $this->historicalContract($cpdo, 'CAB-03', 'Roads', 300, 330, 2023);
        ProposalBudgetAnalysis::create([
            'proposal_id' => $candidate->id,
            'status' => 'completed',
            'remarks' => 'The proposed amount is close to the observed historical median.',
            'assessment' => 'within_reference',
            'caveats' => ['Contract scopes may differ.'],
            'source_snapshot' => [
                'candidate_estimated_cost_php' => 210,
                'candidate_title' => $candidate->title,
                'candidate_location' => 'Cabuyao City',
                'project_type' => 'Roads',
                'year_range' => [2021, 2023],
                'comparable_contract_ids' => [
                    $first->dpwh_contract_id,
                    $second->dpwh_contract_id,
                    $third->dpwh_contract_id,
                ],
                'approved_budget_range_php' => [100, 300],
                'contract_cost_range_php' => [90, 330],
                'median_approved_budget_php' => 200,
                'median_contract_cost_php' => 220,
                'median_contract_variance_pct' => 10,
            ],
        ]);

        $this->getJson('/api/v1/proposals/'.$candidate->id.'/budget-benchmark')
            ->assertOk()
            ->assertJsonPath('data.ai_summary_status', 'available')
            ->assertJsonPath('data.ai_summary.assessment', 'within_reference')
            ->assertJsonPath('data.ai_summary.remarks', 'The proposed amount is close to the observed historical median.')
            ->assertJsonPath('data.ai_summary.caveats.0', 'Contract scopes may differ.')
            ->assertJsonMissingPath('data.ai_summary.provider_model')
            ->assertJsonMissingPath('data.comparable_contract_ids');

        config(['openai.api_key' => 'test-key', 'openai.model' => 'gpt-4.1-mini']);
        Http::fake([
            'api.openai.com/*' => Http::response($this->openAiResponse([
                'remarks' => 'The revised proposal still aligns with the historical range.',
                'assessment' => 'within_reference',
                'caveats' => ['Contract scopes may differ.'],
            ])),
        ]);
        $candidate->forceFill(['title' => 'Updated Cabuyao road project'])->save();

        $this->getJson('/api/v1/proposals/'.$candidate->id.'/budget-benchmark')
            ->assertOk()
            ->assertJsonPath('data.ai_summary_status', 'available')
            ->assertJsonPath('data.ai_summary.remarks', 'The revised proposal still aligns with the historical range.');

        Http::assertSentCount(1);
    }

    public function test_public_budget_benchmark_reports_openai_failure_and_caches_retry_cooldown(): void
    {
        config(['openai.api_key' => 'test-key', 'openai.model' => 'gpt-4.1-mini']);
        Http::fake([
            'api.openai.com/*' => Http::response(['error' => 'unavailable'], 503),
        ]);

        $cpdo = User::factory()->withRole('cpdo')->create();
        $candidate = $this->publishedProposal();
        $this->historicalContract($cpdo, 'CAB-01', 'Roads', 100, 90, 2021);
        $this->historicalContract($cpdo, 'CAB-02', 'Roads', 200, 220, 2022);
        $this->historicalContract($cpdo, 'CAB-03', 'Roads', 300, 330, 2023);

        $this->getJson('/api/v1/proposals/'.$candidate->id.'/budget-benchmark')
            ->assertOk()
            ->assertJsonPath('data.status', 'available')
            ->assertJsonPath('data.ai_summary_status', 'unavailable')
            ->assertJsonPath('data.ai_error', 'The AI interpretation is temporarily unavailable. Please try again later.');

        $this->getJson('/api/v1/proposals/'.$candidate->id.'/budget-benchmark')
            ->assertOk()
            ->assertJsonPath('data.ai_summary_status', 'unavailable')
            ->assertJsonPath('data.ai_error', 'The AI interpretation is temporarily unavailable. Please try again later.');

        Http::assertSentCount(1);
    }

    public function test_public_budget_benchmark_does_not_call_openai_with_fewer_than_three_comparables(): void
    {
        config(['openai.api_key' => 'test-key', 'openai.model' => 'gpt-4.1-mini']);
        Http::fake();

        $cpdo = User::factory()->withRole('cpdo')->create();
        $candidate = $this->publishedProposal();
        $this->historicalContract($cpdo, 'CAB-01', 'Roads', 100, 90, 2021);
        $this->historicalContract($cpdo, 'CAB-02', 'Roads', 200, 190, 2022);

        $this->getJson('/api/v1/proposals/'.$candidate->id.'/budget-benchmark')
            ->assertOk()
            ->assertJsonPath('data.status', 'insufficient_data')
            ->assertJsonPath('data.source_record_count', 2)
            ->assertJsonPath('data.ai_summary', null);

        Http::assertNothingSent();
    }

    public function test_public_budget_benchmark_is_not_available_for_unpublished_proposals(): void
    {
        $cpdo = User::factory()->withRole('cpdo')->create();
        $draft = $this->proposal($cpdo);

        $this->getJson('/api/v1/proposals/'.$draft->id.'/budget-benchmark')
            ->assertNotFound();
    }

    public function test_budget_analysis_returns_insufficient_data_below_three_comparables_without_calling_openai(): void
    {
        config(['openai.api_key' => 'test-key', 'openai.model' => 'gpt-4.1-mini']);
        Http::fake();

        $cpdo = User::factory()->withRole('cpdo')->create();
        $candidate = $this->proposal($cpdo, [
            'project_type' => 'Roads',
            'estimated_cost_php' => 100,
        ]);
        $this->historicalContract($cpdo, 'CAB-01', 'Roads', 100, 95, 2021);
        $this->historicalContract($cpdo, 'CAB-02', 'Roads', 120, 110, 2022);

        $this->withToken($cpdo->createToken('cpdo')->plainTextToken)
            ->postJson('/api/v1/cpdo/proposals/'.$candidate->id.'/budget-analysis')
            ->assertOk()
            ->assertJsonPath('data.status', 'insufficient_data')
            ->assertJsonPath('data.source_record_count', 2)
            ->assertJsonPath('data.assessment', 'not_comparable');

        Http::assertNothingSent();
    }

    public function test_budget_analysis_endpoint_is_role_protected(): void
    {
        $proposal = $this->publishedProposal();
        $reviewer = User::factory()->withRole('reviewer')->create();

        $this->withToken($reviewer->createToken('reviewer')->plainTextToken)
            ->postJson('/api/v1/cpdo/proposals/'.$proposal->id.'/budget-analysis')
            ->assertForbidden();
    }

    public function test_budget_analysis_surfaces_openai_failure_and_records_failed_state(): void
    {
        config(['openai.api_key' => 'test-key', 'openai.model' => 'gpt-4.1-mini']);
        Http::fake([
            'api.openai.com/*' => Http::response(['error' => 'unavailable'], 503),
        ]);

        $cpdo = User::factory()->withRole('cpdo')->create();
        $candidate = $this->proposal($cpdo, ['project_type' => 'Roads', 'estimated_cost_php' => 100]);
        $this->historicalContract($cpdo, 'CAB-01', 'Roads', 100, 95, 2021);
        $this->historicalContract($cpdo, 'CAB-02', 'Roads', 120, 110, 2022);
        $this->historicalContract($cpdo, 'CAB-03', 'Roads', 140, 130, 2023);

        $this->withToken($cpdo->createToken('cpdo')->plainTextToken)
            ->postJson('/api/v1/cpdo/proposals/'.$candidate->id.'/budget-analysis')
            ->assertStatus(503)
            ->assertJsonPath('message', 'Budget analysis is unavailable; retry the analysis.');

        $this->assertDatabaseHas('proposal_budget_analyses', [
            'proposal_id' => $candidate->id,
            'status' => 'failed',
            'error_message' => 'Budget analysis is unavailable; retry the analysis.',
        ]);
    }

    private function publishedProposal(): Proposal
    {
        $cpdo = User::factory()->withRole('cpdo')->create();

        return $this->proposal($cpdo, [
            'status' => 'published',
            'feedback_start' => now()->subHour(),
            'feedback_deadline' => now()->addDay(),
            'published_at' => now(),
        ]);
    }

    private function proposal(User $cpdo, array $attributes = []): Proposal
    {
        return Proposal::create([
            'created_by' => $cpdo->id,
            'title' => 'Cabuyao road safety project',
            'justification' => 'Improve local access and road safety.',
            'location' => 'Cabuyao City, Laguna',
            'region' => 'Region IV-A',
            'project_type' => 'Roads',
            'estimated_cost_php' => 210,
            'status' => 'draft',
            ...$attributes,
        ]);
    }

    private function comment(
        Proposal $proposal,
        User $citizen,
        string $description,
        string $category,
        string $moderationStatus = 'approved',
    ): PublicComment {
        return PublicComment::create([
            'proposal_id' => $proposal->id,
            'user_id' => $citizen->id,
            'category' => $category,
            'description' => $description,
            'moderation_status' => $moderationStatus,
        ]);
    }

    private function historicalContract(
        User $cpdo,
        string $contractId,
        string $projectType,
        float $approvedBudget,
        float $contractCost,
        int $year,
        ?string $city = 'Cabuyao City',
        string $status = 'Completed',
    ): Proposal {
        return $this->proposal($cpdo, [
            'dpwh_contract_id' => $contractId,
            'dpwh_city' => $city,
            'infrastructure_year' => $year,
            'project_type' => $projectType,
            'approved_budget_php' => $approvedBudget,
            'contract_cost_php' => $contractCost,
            'dpwh_status' => $status,
        ]);
    }

    private function concernReport(): array
    {
        return [
            'project_title' => 'Cabuyao road safety project',
            'overall_summary' => 'Residents highlighted road safety and drainage.',
            'overall_sentiment' => 'Mixed',
            'sentiment_explanation' => 'The comments contain both support and concerns.',
            'main_concerns' => ['Road safety'],
            'public_suggestions' => ['Add a marked crossing.'],
            'positive_feedback' => [],
            'frequently_discussed_topics' => ['Crossings'],
            'questions_raised' => [],
            'recommended_actions' => ['Review crossing locations.'],
            'public_feedback_assessment' => 'The synthesis covers approved comments only.',
            'themes' => [[
                'label' => 'Road safety',
                'summary' => 'Comments mention crossing safety.',
                'comment_count' => 1,
            ]],
        ];
    }

    private function openAiResponse(array $result): array
    {
        return [
            'id' => 'resp-test',
            'model' => 'gpt-4.1-mini-test',
            'status' => 'completed',
            'output' => [[
                'type' => 'message',
                'content' => [[
                    'type' => 'output_text',
                    'text' => json_encode($result, JSON_THROW_ON_ERROR),
                ]],
            ]],
        ];
    }
}
