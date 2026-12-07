<?php

namespace Tests\Feature;

use App\Models\Proposal;
use App\Models\TechnicalReviewRecord;
use App\Models\User;
use App\Services\ProposalVersioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReviewerTechnicalReviewApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_cpdo_submits_published_proposal_to_reviewer_queue_without_closing_public_consultation(): void
    {
        $cpdo = User::factory()->withRole('cpdo')->create();
        $reviewer = User::factory()->withRole('reviewer')->create();
        $citizen = User::factory()->withRole('citizen')->create();
        $proposal = $this->publishedProposal($cpdo);
        $this->publishedProposal($cpdo);

        $this->withToken($citizen->createToken('citizen')->plainTextToken)
            ->postJson('/api/v1/cpdo/proposals/'.$proposal->id.'/technical-review')
            ->assertForbidden();

        $this->app['auth']->forgetGuards();
        $submitted = $this->withToken($cpdo->createToken('cpdo')->plainTextToken)
            ->postJson('/api/v1/cpdo/proposals/'.$proposal->id.'/technical-review')
            ->assertCreated()
            ->assertJsonPath('data.review_round', 1)
            ->assertJsonPath('data.review_status', 'pending');

        $this->assertDatabaseHas('proposals', [
            'id' => $proposal->id,
            'status' => 'published',
            'technical_review_status' => Proposal::TECHNICAL_REVIEW_PENDING,
        ]);
        $this->assertTrue($proposal->fresh()->consultationIsOpen());

        $this->app['auth']->forgetGuards();
        $this->withToken($reviewer->createToken('reviewer')->plainTextToken)
            ->getJson('/api/v1/reviewer/technical-reviews')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $submitted->json('data.id'))
            ->assertJsonPath('data.0.proposal_snapshot.title', $proposal->title);

        $this->app['auth']->forgetGuards();
        $this->withToken($citizen->createToken('citizen')->plainTextToken)
            ->getJson('/api/v1/reviewer/technical-reviews')
            ->assertForbidden();
    }

    public function test_reviewer_can_claim_assess_and_validate_a_review(): void
    {
        [$proposal, $reviewer, $review] = $this->submittedReview();
        $this->app['auth']->forgetGuards();
        $reviewerToken = $reviewer->createToken('reviewer')->plainTextToken;

        $this->withToken($reviewerToken)
            ->postJson('/api/v1/reviewer/technical-reviews/'.$review->id.'/claim')
            ->assertOk()
            ->assertJsonPath('data.review_status', TechnicalReviewRecord::STATUS_UNDER_REVIEW);

        $this->withToken($reviewerToken)
            ->getJson('/api/v1/reviewer/technical-reviews/'.$review->id)
            ->assertOk()
            ->assertJsonPath('data.is_assigned_to_current_user', true);

        $assessment = $this->withToken($reviewerToken)
            ->patchJson('/api/v1/reviewer/technical-reviews/'.$review->id.'/assessment', [
                'office_name' => 'DPWH District Engineering Office',
                'observations' => 'The proposed site is feasible.',
                'requirements' => 'Include the drainage plan in the final scope.',
                'constraints' => 'Seasonal access limitations.',
                'recommendation' => 'Proceed with the submitted scope.',
                'geotagged_survey_validated' => true,
                'soil_bearing_test_kpa' => 150,
                'hydraulic_flow_m3_s' => 12.5,
                'right_of_way_status' => 'clear',
                'denr_ecc_status' => 'clear',
                'technical_feasibility_score' => 88,
                'engineering_notes' => 'Use reinforced concrete culverts and gabion protection.',
                'decision' => 'validated',
            ]);

        $assessment->assertOk()
            ->assertJsonPath('data.decision', 'validated')
            ->assertJsonPath('data.technical_feasibility_score', 88);
        $this->assertDatabaseHas('proposals', [
            'id' => $proposal->id,
            'technical_review_status' => Proposal::TECHNICAL_REVIEW_VALIDATED,
        ]);
        $this->assertDatabaseHas('technical_review_records', [
            'id' => $review->id,
            'reviewer_id' => $reviewer->id,
            'review_status' => TechnicalReviewRecord::STATUS_REVIEWED,
            'decision' => TechnicalReviewRecord::DECISION_VALIDATED,
        ]);

        $this->withToken($reviewerToken)
            ->getJson('/api/v1/reviewer/technical-reviews?status=reviewed')
            ->assertOk()
            ->assertJsonPath('data.0.review_status', TechnicalReviewRecord::STATUS_REVIEWED);
        $this->withToken($reviewerToken)
            ->getJson('/api/v1/reviewer/technical-reviews/'.$review->id)
            ->assertOk()
            ->assertJsonCount(1, 'data.proposal_versions');
    }

    public function test_review_is_not_editable_for_a_different_reviewer(): void
    {
        [, $reviewer, $review] = $this->submittedReview();
        $this->app['auth']->forgetGuards();
        $reviewerToken = $reviewer->createToken('reviewer')->plainTextToken;
        $this->withToken($reviewerToken)
            ->postJson('/api/v1/reviewer/technical-reviews/'.$review->id.'/claim')
            ->assertOk();

        $otherReviewer = User::factory()->withRole('reviewer')->create();
        $this->app['auth']->forgetGuards();
        $this->withToken($otherReviewer->createToken('other-reviewer')->plainTextToken)
            ->getJson('/api/v1/reviewer/technical-reviews/'.$review->id)
            ->assertOk()
            ->assertJsonPath('data.is_assigned_to_current_user', false);
    }

    public function test_stitch_assessment_status_fields_accept_supported_values_and_reject_invalid_values(): void
    {
        [, $reviewer, $review] = $this->submittedReview();
        $this->app['auth']->forgetGuards();
        $reviewerToken = $reviewer->createToken('reviewer')->plainTextToken;

        $this->withToken($reviewerToken)
            ->postJson('/api/v1/reviewer/technical-reviews/'.$review->id.'/claim')
            ->assertOk();

        $this->withToken($reviewerToken)
            ->patchJson('/api/v1/reviewer/technical-reviews/'.$review->id.'/assessment', [
                'office_name' => 'DPWH District Engineering Office',
                'engineering_notes' => 'The corridor requires a revised right-of-way plan.',
                'geotagged_survey_validated' => false,
                'soil_bearing_test_kpa' => 135.5,
                'soil_bearing_test_status' => 'needs_retest',
                'right_of_way_status' => 'blocked',
                'denr_ecc_status' => 'needs_revision',
                'decision' => 'for_revision',
            ])
            ->assertOk()
            ->assertJsonPath('data.soil_bearing_test_status', 'needs_retest')
            ->assertJsonPath('data.soil_bearing_test_kpa', '135.50')
            ->assertJsonPath('data.right_of_way_status', 'blocked');

        $this->assertDatabaseHas('technical_review_records', [
            'id' => $review->id,
            'soil_bearing_test_status' => 'needs_retest',
            'right_of_way_status' => 'blocked',
            'decision' => 'for_revision',
        ]);
    }

    public function test_assessment_requires_engineering_notes_and_an_explicit_geotag_boolean(): void
    {
        [, $reviewer, $review] = $this->submittedReview();
        $this->app['auth']->forgetGuards();
        $reviewerToken = $reviewer->createToken('reviewer')->plainTextToken;
        $this->withToken($reviewerToken)
            ->postJson('/api/v1/reviewer/technical-reviews/'.$review->id.'/claim')
            ->assertOk();

        $assessmentUrl = '/api/v1/reviewer/technical-reviews/'.$review->id.'/assessment';
        $this->withToken($reviewerToken)
            ->patchJson($assessmentUrl, [
                'geotagged_survey_validated' => false,
                'decision' => 'for_revision',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('engineering_notes');

        $this->app['auth']->forgetGuards();
        $this->withToken($reviewerToken)
            ->patchJson($assessmentUrl, [
                'engineering_notes' => 'Survey validation is required for this assessment.',
                'decision' => 'for_revision',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('geotagged_survey_validated');

        $this->app['auth']->forgetGuards();
        $this->withToken($reviewerToken)
            ->patch($assessmentUrl, [
                'engineering_notes' => 'The submitted survey is not validated.',
                'geotagged_survey_validated' => '0',
                'decision' => 'for_revision',
            ])
            ->assertOk()
            ->assertJsonPath('data.geotagged_survey_validated', false)
            ->assertJsonPath('data.engineering_notes', 'The submitted survey is not validated.');
    }

    public function test_feasibility_score_above_one_hundred_is_rejected(): void
    {
        [, $reviewer, $review] = $this->submittedReview();
        $this->app['auth']->forgetGuards();
        $reviewerToken = $reviewer->createToken('reviewer')->plainTextToken;

        $this->withToken($reviewerToken)
            ->postJson('/api/v1/reviewer/technical-reviews/'.$review->id.'/claim')
            ->assertOk();
        $this->withToken($reviewerToken)
            ->patchJson('/api/v1/reviewer/technical-reviews/'.$review->id.'/assessment', [
                'office_name' => 'DPWH District Engineering Office',
                'engineering_notes' => 'The feasibility score must be within its allowed range.',
                'geotagged_survey_validated' => true,
                'technical_feasibility_score' => 101,
                'decision' => 'validated',
            ])
            ->assertUnprocessable();

        $this->assertDatabaseHas('technical_review_records', [
            'id' => $review->id,
            'review_status' => TechnicalReviewRecord::STATUS_UNDER_REVIEW,
            'decision' => null,
        ]);
    }

    public function test_for_revision_returns_proposal_to_cpdo_and_resubmits_a_new_review_round(): void
    {
        [$proposal, $reviewer, $review] = $this->submittedReview();
        $this->app['auth']->forgetGuards();
        $reviewerToken = $reviewer->createToken('reviewer')->plainTextToken;

        $this->withToken($reviewerToken)
            ->postJson('/api/v1/reviewer/technical-reviews/'.$review->id.'/claim')
            ->assertOk();
        $this->withToken($reviewerToken)
            ->patchJson('/api/v1/reviewer/technical-reviews/'.$review->id.'/assessment', [
                'office_name' => 'DPWH District Engineering Office',
                'recommendation' => 'Revise the drainage design before approval.',
                'engineering_notes' => 'The drainage design requires revision before validation.',
                'geotagged_survey_validated' => false,
                'decision' => 'for_revision',
            ])
            ->assertOk()
            ->assertJsonPath('data.decision', 'for_revision');

        $this->assertDatabaseCount('legislative_review_records', 0);

        $this->app['auth']->forgetGuards();
        $cpdoToken = User::query()->findOrFail($proposal->created_by)->createToken('cpdo')->plainTextToken;
        $this->withToken($cpdoToken)
            ->getJson('/api/v1/cpdo/proposals/technical-review/revisions')
            ->assertOk()
            ->assertJsonPath('data.0.proposal.id', $proposal->id)
            ->assertJsonPath('data.0.latest_technical_review.decision', 'for_revision');

        $this->withToken($cpdoToken)
            ->patchJson('/api/v1/cpdo/proposals/'.$proposal->id, [])
            ->assertOk();

        $this->withToken($cpdoToken)
            ->postJson('/api/v1/cpdo/proposals/'.$proposal->id.'/technical-review')
            ->assertStatus(409);

        $this->withToken($cpdoToken)
            ->patchJson('/api/v1/cpdo/proposals/'.$proposal->id, [
                'objectives' => 'Connect the school and transit stop with improved drainage.',
            ])
            ->assertOk();

        $resubmission = $this->withToken($cpdoToken)
            ->postJson('/api/v1/cpdo/proposals/'.$proposal->id.'/technical-review')
            ->assertCreated()
            ->assertJsonPath('data.review_round', 2)
            ->assertJsonPath('data.review_status', 'pending');

        $this->assertDatabaseHas('technical_review_records', [
            'id' => $review->id,
            'decision' => 'for_revision',
            'review_round' => 1,
        ]);
        $this->assertDatabaseHas('technical_review_records', [
            'id' => $resubmission->json('data.id'),
            'decision' => null,
            'review_round' => 2,
        ]);
        $this->app['auth']->forgetGuards();
        $this->withToken($reviewerToken)
            ->getJson('/api/v1/reviewer/technical-reviews?status=pending&review_phase=refinement')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.review_round', 2);
        $this->withToken($reviewerToken)
            ->getJson('/api/v1/reviewer/technical-reviews?status=pending&review_phase=initial')
            ->assertOk()
            ->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('proposals', [
            'id' => $proposal->id,
            'technical_review_status' => Proposal::TECHNICAL_REVIEW_PENDING,
        ]);
    }

    public function test_assessment_and_cost_plan_documents_are_private_and_role_protected(): void
    {
        Storage::fake('local');
        [$proposal, $reviewer, $review] = $this->submittedReview();
        $this->app['auth']->forgetGuards();
        $reviewerToken = $reviewer->createToken('reviewer')->plainTextToken;

        $this->withToken($reviewerToken)
            ->postJson('/api/v1/reviewer/technical-reviews/'.$review->id.'/claim')
            ->assertOk();

        $this->withToken($reviewerToken)
            ->patch('/api/v1/reviewer/technical-reviews/'.$review->id.'/assessment', [
                'office_name' => 'DPWH District Engineering Office',
                'decision' => 'validated',
                'comments' => 'The proposed design meets technical requirements.',
                'geotagged_survey_validated' => '1',
                'attachments' => [
                    UploadedFile::fake()->create('POW_DUPA_Banlic.pdf', 20, 'application/pdf'),
                    UploadedFile::fake()->create('WBS_Specs.xlsx', 20, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
                ],
                'assessment_document' => UploadedFile::fake()->create('assessment.pdf', 20, 'application/pdf'),
                'cost_plan_document' => UploadedFile::fake()->create('materials-cost-plan.pdf', 20, 'application/pdf'),
            ])
            ->assertOk()
            ->assertJsonPath('data.comments', 'The proposed design meets technical requirements.')
            ->assertJsonCount(4, 'data.attachments');

        $review->refresh();
        Storage::disk('local')->assertExists($review->document_path);
        Storage::disk('local')->assertExists($review->cost_plan_document_path);
        $this->assertDatabaseCount('technical_review_attachments', 2);
        $attachment = $review->attachments()->firstOrFail();
        Storage::disk('local')->assertExists($attachment->storage_path);
        $this->withToken($reviewerToken)
            ->get('/api/v1/reviewer/technical-reviews/'.$review->id.'/attachments/'.$attachment->id)
            ->assertOk();
        $this->getJson('/api/v1/reviewer/technical-reviews/'.$review->id.'/documents/assessment')
            ->assertOk();
        $citizen = User::factory()->withRole('citizen')->create();
        $this->app['auth']->forgetGuards();
        $this->withToken($citizen->createToken('citizen')->plainTextToken)
            ->get('/api/v1/cpdo/technical-reviews/'.$review->id.'/document')
            ->assertForbidden();

        $this->app['auth']->forgetGuards();
        $cpdoToken = User::query()->findOrFail($proposal->created_by)->createToken('cpdo')->plainTextToken;
        $this->withToken($cpdoToken)
            ->get('/api/v1/cpdo/technical-reviews/'.$review->id.'/document')
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($citizen->createToken('citizen')->plainTextToken)
            ->getJson('/api/v1/reviewer/technical-reviews/'.$review->id.'/documents/cost-plan')
            ->assertForbidden();
    }

    public function test_reviewer_can_read_dpwh_aggregates_but_citizens_cannot(): void
    {
        $reviewer = User::factory()->withRole('reviewer')->create();
        $reviewerToken = $reviewer->createToken('reviewer')->plainTextToken;

        $this->withToken($reviewerToken)
            ->getJson('/api/v1/reviewer/planning/dpwh/summary?region=NCR&start_year=2024&end_year=2024')
            ->assertOk()
            ->assertJsonPath('data.contract_count', 0);

        $citizen = User::factory()->withRole('citizen')->create();
        $this->app['auth']->forgetGuards();
        $this->withToken($citizen->createToken('citizen')->plainTextToken)
            ->getJson('/api/v1/reviewer/planning/dpwh/summary')
            ->assertForbidden();
    }

    private function submittedReview(): array
    {
        $cpdo = User::factory()->withRole('cpdo')->create();
        $reviewer = User::factory()->withRole('reviewer')->create();
        $proposal = $this->publishedProposal($cpdo);
        $response = $this->withToken($cpdo->createToken('cpdo')->plainTextToken)
            ->postJson('/api/v1/cpdo/proposals/'.$proposal->id.'/technical-review')
            ->assertCreated();

        return [
            $proposal,
            $reviewer,
            TechnicalReviewRecord::findOrFail($response->json('data.id')),
        ];
    }

    private function publishedProposal(User $cpdo): Proposal
    {
        $proposal = Proposal::create([
            'created_by' => $cpdo->id,
            'title' => 'Community walkway',
            'justification' => 'Improve pedestrian safety.',
            'objectives' => 'Connect the school and transit stop.',
            'location' => 'Barangay Central',
            'region' => 'NCR',
            'status' => 'published',
            'feedback_start' => now()->subHour(),
            'feedback_deadline' => now()->addDay(),
            'published_at' => now(),
        ]);
        app(ProposalVersioningService::class)->capture($proposal, $cpdo);

        return $proposal;
    }
}
