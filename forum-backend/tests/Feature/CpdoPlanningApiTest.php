<?php

namespace Tests\Feature;

use App\Jobs\AnalyzePublicConcerns;
use App\Models\DpwhRegionYearMetric;
use App\Models\Proposal;
use App\Models\ProposalAttachment;
use App\Models\PublicComment;
use App\Models\PublicConcernAnalysis;
use App\Models\TechnicalReviewRecord;
use App\Models\User;
use App\Services\DpwhPanelImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class CpdoPlanningApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_cpdo_can_create_and_version_a_proposal(): void
    {
        $citizen = User::factory()->withRole('citizen')->create();
        $cpdo = User::factory()->withRole('cpdo')->create();
        $this->assertSame('cpdo', $cpdo->fresh()->role);

        $this->withToken($citizen->createToken('citizen')->plainTextToken)
            ->postJson('/api/v1/cpdo/proposals', $this->proposalPayload())
            ->assertForbidden();

        $this->app['auth']->forgetGuards();
        $response = $this->withToken($cpdo->createToken('cpdo')->plainTextToken)
            ->postJson('/api/v1/cpdo/proposals', $this->proposalPayload());

        $response->assertCreated()->assertJsonPath('data.status', 'draft');
        $proposalId = $response->json('data.id');
        $this->assertDatabaseHas('proposal_versions', [
            'proposal_id' => $proposalId,
            'version' => 1,
        ]);

        $this->withToken($cpdo->createToken('cpdo')->plainTextToken)
            ->patchJson('/api/v1/cpdo/proposals/'.$proposalId, ['title' => 'Updated project title'])
            ->assertOk()
            ->assertJsonPath('data.title', 'Updated project title');

        $this->assertDatabaseHas('proposal_versions', [
            'proposal_id' => $proposalId,
            'version' => 2,
        ]);
    }

    public function test_proposal_form_fields_and_supporting_files_are_saved_and_access_controlled(): void
    {
        Storage::fake('local');
        $cpdo = User::factory()->withRole('cpdo')->create();
        $cpdoToken = $cpdo->createToken('cpdo')->plainTextToken;

        $response = $this->withToken($cpdoToken)->post(
            '/api/v1/cpdo/proposals',
            [
                ...$this->proposalPayload(),
                'target_barangay' => 'Barangay Banlic',
                'project_type' => 'Flood Control & Drainage',
                'funding_source' => '20% Local Development Fund (LDF)',
                'attachments' => [UploadedFile::fake()->image('AIP_2026_Entry.png')],
            ],
            ['Accept' => 'application/json'],
        );

        $response->assertCreated()
            ->assertJsonPath('data.target_barangay', 'Barangay Banlic')
            ->assertJsonPath('data.project_type', 'Flood Control & Drainage')
            ->assertJsonPath('data.funding_source', '20% Local Development Fund (LDF)')
            ->assertJsonPath('data.location', 'Barangay Banlic, Cabuyao City, Laguna')
            ->assertJsonPath('data.attachments.0.original_name', 'AIP_2026_Entry.png');

        $proposalId = $response->json('data.id');
        $attachmentId = $response->json('data.attachments.0.id');
        $attachment = ProposalAttachment::findOrFail($attachmentId);
        Storage::disk('local')->assertExists($attachment->storage_path);

        $this->withToken($cpdoToken)
            ->get("/api/v1/cpdo/proposals/{$proposalId}/attachments/{$attachmentId}")
            ->assertOk();

        $citizen = User::factory()->withRole('citizen')->create();
        $this->withToken($citizen->createToken('citizen')->plainTextToken)
            ->get("/api/v1/cpdo/proposals/{$proposalId}/attachments/{$attachmentId}")
            ->assertForbidden();
    }

    public function test_published_proposals_can_be_refined_only_after_the_deadline(): void
    {
        $cpdo = User::factory()->withRole('cpdo')->create();
        $proposal = $this->closedProposal($cpdo);
        $token = $cpdo->createToken('cpdo')->plainTextToken;

        $this->withToken($token)
            ->patchJson('/api/v1/cpdo/proposals/'.$proposal->id, [
                'justification' => 'Updated after reviewing public and technical evidence.',
            ])
            ->assertOk()
            ->assertJsonPath('data.justification', 'Updated after reviewing public and technical evidence.');

        $this->withToken($token)
            ->patchJson('/api/v1/cpdo/proposals/'.$proposal->id, [
                'feedback_deadline' => now()->addDay()->toISOString(),
            ])
            ->assertUnprocessable();
    }

    public function test_closed_consultation_queues_analysis_and_persists_api_results(): void
    {
        config([
            'openai.api_key' => 'test-key',
            'openai.model' => 'gpt-4.1-mini',
        ]);
        Http::fake([
            'api.openai.com/*' => Http::response([
                'id' => 'resp-test',
                'model' => 'test-model',
                'status' => 'completed',
                'output' => [[
                    'type' => 'message',
                    'content' => [[
                        'type' => 'output_text',
                        'text' => json_encode([
                            'project_title' => 'Community walkway',
                            'overall_summary' => 'Residents most often requested safer crossings.',
                            'overall_sentiment' => 'Mixed',
                            'sentiment_explanation' => 'Comments include support and concerns.',
                            'main_concerns' => ['Crossing safety'],
                            'public_suggestions' => ['Add a marked crossing'],
                            'positive_feedback' => [],
                            'frequently_discussed_topics' => ['Pedestrian safety'],
                            'questions_raised' => [],
                            'recommended_actions' => ['Review crossing locations'],
                            'public_feedback_assessment' => 'One approved comment is limited evidence.',
                            'themes' => [[
                                'label' => 'Pedestrian safety',
                                'summary' => 'Requests for safer crossings and walkways.',
                                'comment_count' => 1,
                            ]],
                        ], JSON_THROW_ON_ERROR),
                    ]],
                ]],
            ]),
        ]);

        $proposal = $this->closedProposal();
        $citizen = User::factory()->withRole('citizen')->create();
        PublicComment::create([
            'proposal_id' => $proposal->id,
            'user_id' => $citizen->id,
            'category' => 'recommendation',
            'description' => 'Please add a safe pedestrian crossing.',
            'moderation_status' => 'approved',
        ]);
        $analysis = PublicConcernAnalysis::create([
            'proposal_id' => $proposal->id,
            'status' => 'pending',
        ]);

        AnalyzePublicConcerns::dispatchSync($analysis->id);

        $this->assertDatabaseHas('public_concern_analyses', [
            'id' => $analysis->id,
            'status' => 'completed',
            'source_comment_count' => 1,
        ]);
        $this->assertSame(
            'Pedestrian safety',
            PublicConcernAnalysis::findOrFail($analysis->id)->themes[0]['label'],
        );
        $this->assertSame(
            'Mixed',
            PublicConcernAnalysis::findOrFail($analysis->id)->report['overall_sentiment'],
        );
        Http::assertSent(fn ($request) => $request->url() === 'https://api.openai.com/v1/responses');
    }

    public function test_scheduler_queues_analysis_only_after_the_deadline(): void
    {
        Queue::fake();
        $this->closedProposal();
        Proposal::create([
            'created_by' => User::factory()->withRole('cpdo')->create()->id,
            'title' => 'Future consultation',
            'justification' => 'A future project.',
            'status' => 'published',
            'feedback_start' => now()->addHour(),
            'feedback_deadline' => now()->addDay(),
            'published_at' => now(),
        ]);

        $this->artisan('forum:analyze-closed-consultations')->assertSuccessful();

        Queue::assertPushedTimes(AnalyzePublicConcerns::class, 1);
    }

    public function test_scheduler_refreshes_open_window_synthesis_after_consultation_closes(): void
    {
        Queue::fake();
        $proposal = $this->closedProposal();
        $analysis = PublicConcernAnalysis::create([
            'proposal_id' => $proposal->id,
            'status' => 'completed',
            'summary' => 'Pre-deadline summary.',
            'provenance' => [
                'consultation_closed' => false,
                'comment_ids' => [],
                'analyzed_comment_count' => 0,
                'omitted_comment_count' => 0,
            ],
        ]);

        $this->artisan('forum:analyze-closed-consultations')->assertSuccessful();

        Queue::assertPushedTimes(AnalyzePublicConcerns::class, 1);
        $this->assertSame('pending', $analysis->fresh()->status);
    }

    public function test_scheduler_waits_for_pending_comment_moderation(): void
    {
        Queue::fake();
        $proposal = $this->closedProposal();
        $citizen = User::factory()->withRole('citizen')->create();
        PublicComment::create([
            'proposal_id' => $proposal->id,
            'user_id' => $citizen->id,
            'category' => 'concern',
            'description' => 'Awaiting moderation.',
            'moderation_status' => 'pending',
        ]);

        $this->artisan('forum:analyze-closed-consultations')->assertSuccessful();

        Queue::assertNothingPushed();
        $this->assertDatabaseMissing('public_concern_analyses', [
            'proposal_id' => $proposal->id,
        ]);
    }

    public function test_dpwh_panel_import_is_repeatable_and_dashboard_reports_aggregates(): void
    {
        $cpdo = User::factory()->withRole('cpdo')->create();
        $temporaryBase = tempnam(sys_get_temp_dir(), 'dpwh-panel-');
        $this->assertIsString($temporaryBase);
        $path = $temporaryBase.'.xlsx';
        unlink($temporaryBase);

        try {
            $workbook = new Spreadsheet;
            $workbook->getActiveSheet()->fromArray([
                [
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
                ],
                ['NCR', 2024, 10, 5, 2, 1, 2, 9, 1000000, 100000, 50, 8, 50, 80, 400000, 200000, 100000, 200000, 100000],
            ], null, 'A1');
            (new Xlsx($workbook))->save($path);

            $importer = app(DpwhPanelImporter::class);
            $firstImport = $importer->import($path);
            $secondImport = $importer->import($path);

            $this->assertSame(1, $firstImport['record_count']);
            $this->assertSame(1, $secondImport['record_count']);
            $this->assertDatabaseCount('dpwh_region_year_metrics', 1);
            $this->assertDatabaseCount('dpwh_import_runs', 2);

            $this->withToken($cpdo->createToken('cpdo')->plainTextToken)
                ->getJson('/api/v1/cpdo/planning/dpwh/summary?region=NCR&start_year=2024&end_year=2024')
                ->assertOk()
                ->assertJsonPath('data.contract_count', 10)
                ->assertJsonPath('data.completion_rate_pct', 50)
                ->assertJsonCount(2, 'data_quality_notes');
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_final_brief_saves_public_and_technical_evidence_in_a_new_version(): void
    {
        $cpdo = User::factory()->withRole('cpdo')->create();
        $proposal = $this->closedProposal($cpdo);
        $citizen = User::factory()->withRole('citizen')->create();

        PublicComment::create([
            'proposal_id' => $proposal->id,
            'user_id' => $citizen->id,
            'category' => 'concern',
            'description' => 'The area needs a safer crossing.',
            'moderation_status' => 'approved',
        ]);
        TechnicalReviewRecord::create([
            'proposal_id' => $proposal->id,
            'office_name' => 'City Engineering',
            'review_status' => 'reviewed',
            'recommendation' => 'Add drainage work to the scope.',
        ]);
        DpwhRegionYearMetric::create([
            'region' => 'NCR',
            'fiscal_year' => 2024,
            'contract_count' => 10,
            'completed_count' => 5,
            'ongoing_count' => 2,
            'terminated_count' => 1,
            'for_procurement_count' => 2,
            'unique_contractors' => 9,
            'total_budget_php' => 1000000,
            'median_budget_php' => 100000,
            'mean_progress_pct' => 50,
            'geotagged_contracts' => 8,
            'completion_rate_pct' => 50,
            'geotag_coverage_pct' => 80,
            'budget_roads_php' => 400000,
            'budget_buildings_php' => 200000,
            'budget_flood_php' => 100000,
            'budget_bridges_php' => 200000,
            'budget_water_php' => 100000,
        ]);

        $response = $this->withToken($cpdo->createToken('cpdo')->plainTextToken)
            ->postJson('/api/v1/cpdo/proposals/'.$proposal->id.'/brief');

        $response->assertCreated()
            ->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.evidence_snapshot.public_feedback.approved_comments_count', 1)
            ->assertJsonPath('data.evidence_snapshot.technical_reviews.0.office_name', 'City Engineering')
            ->assertJsonPath('data.evidence_snapshot.dpwh_panel_records.0.fiscal_year', 2024);
        $this->assertStringContainsString('Evidence-Based Proposal Brief', $response->json('data.brief_markdown'));
    }

    private function proposalPayload(): array
    {
        return [
            'title' => 'Community walkway',
            'justification' => 'Improve pedestrian safety.',
            'objectives' => 'Connect the school and transit stop.',
            'location' => 'Barangay Central',
            'region' => 'NCR',
            'estimated_cost_php' => 1000000,
            'feedback_start' => now()->addHour()->toISOString(),
            'feedback_deadline' => now()->addDays(8)->toISOString(),
        ];
    }

    private function closedProposal(?User $cpdo = null): Proposal
    {
        $cpdo ??= User::factory()->withRole('cpdo')->create();

        return Proposal::create([
            'created_by' => $cpdo->id,
            'title' => 'Community walkway',
            'justification' => 'Improve pedestrian safety.',
            'region' => 'NCR',
            'status' => 'published',
            'feedback_start' => now()->subDays(8),
            'feedback_deadline' => now()->subMinute(),
            'published_at' => now()->subDays(8),
        ]);
    }
}
