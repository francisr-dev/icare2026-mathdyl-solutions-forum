<?php

namespace Tests\Feature;

use App\Models\LegislativeReviewRecord;
use App\Models\Proposal;
use App\Models\PublicComment;
use App\Models\TechnicalReviewRecord;
use App\Models\User;
use App\Services\ProposalVersioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LegislativeReviewApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_technical_validation_creates_a_version_bound_city_council_docket_item(): void
    {
        [$proposal, , , $technicalReview, $legislativeReview] = $this->validatedProposal();

        $this->assertSame(LegislativeReviewRecord::STATUS_CITY_COUNCIL_REVIEW, $legislativeReview->status);
        $this->assertSame($proposal->id, $legislativeReview->proposal_id);
        $this->assertSame($technicalReview->proposal_version_id, $legislativeReview->proposal_version_id);
        $this->assertSame($technicalReview->id, $legislativeReview->technical_review_record_id);
        $this->assertDatabaseCount('legislative_review_records', 1);
    }

    public function test_legislative_docket_returns_audit_summaries_and_is_role_protected(): void
    {
        [$proposal, , , , $legislativeReview] = $this->validatedProposal();
        $comment = PublicComment::create([
            'proposal_id' => $proposal->id,
            'category' => 'recommendation',
            'description' => 'The drainage needs maintenance access.',
            'moderation_status' => 'approved',
            'moderated_at' => now(),
        ]);
        DB::table('comment_votes')->insert([
            'public_comment_id' => $comment->id,
            'user_id' => User::factory()->withRole('citizen')->create()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('comment_votes')->insert([
            'public_comment_id' => $comment->id,
            'user_id' => User::factory()->unverified()->withRole('citizen')->create()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $legislativeUser = User::factory()->withRole('legislative')->create();
        $this->app['auth']->forgetGuards();
        $this->withToken($legislativeUser->createToken('legislative')->plainTextToken)
            ->getJson('/api/v1/legislative/reviews?status=city_council_review&search=Community')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', LegislativeReviewRecord::STATUS_CITY_COUNCIL_REVIEW)
            ->assertJsonPath('data.0.proposal.title', $proposal->title)
            ->assertJsonPath('data.0.public_audit.approved_comments_count', 1)
            ->assertJsonPath('data.0.public_audit.verified_upvotes', 1)
            ->assertJsonPath('data.0.technical_audit.decision', TechnicalReviewRecord::DECISION_VALIDATED);

        $this->app['auth']->forgetGuards();
        $this->withToken($legislativeUser->createToken('legislative-detail')->plainTextToken)
            ->getJson('/api/v1/legislative/reviews/'.$legislativeReview->id)
            ->assertOk()
            ->assertJsonPath('data.public_audit.approved_comments_count', 1)
            ->assertJsonPath('data.public_audit.verified_upvotes', 1)
            ->assertJsonPath('data.public_audit.comments_by_category.0.category', 'recommendation');

        $this->app['auth']->forgetGuards();
        $this->withToken($legislativeUser->createToken('legislative-summary')->plainTextToken)
            ->getJson('/api/v1/legislative/summary')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.by_status.city_council_review', 1);

        $reviewer = User::factory()->withRole('reviewer')->create();
        $this->app['auth']->forgetGuards();
        $this->withToken($reviewer->createToken('reviewer')->plainTextToken)
            ->getJson('/api/v1/legislative/reviews')
            ->assertForbidden();
    }

    public function test_enactment_requires_both_compliance_checks_to_pass_and_records_decision(): void
    {
        [, , , , $review] = $this->validatedProposal();
        $review->forceFill([
            'development_fund_commitment_php' => 130000000,
            'development_fund_cap_php' => 120000000,
            'development_fund_check' => 'pass',
            'development_fund_evidence' => 'Recorded fund ceiling evidence.',
            'clup_check' => 'pass',
            'clup_evidence' => 'Infrastructure zone.',
        ])->save();
        $legislativeUser = User::factory()->withRole('legislative')->create();
        $token = $legislativeUser->createToken('legislative')->plainTextToken;
        $decisionUrl = '/api/v1/legislative/reviews/'.$review->id.'/decision';
        $decision = [
            'decision' => 'enacted',
            'decision_reason' => 'Awaiting final zoning confirmation.',
            'ordinance_number' => 'ORD-2026-014',
            'implementation_budget_php' => 45000000,
            'implementation_start_date' => '2027-01-15',
            'implementation_end_date' => '2027-12-31',
        ];

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->patchJson($decisionUrl, [
                ...$decision,
                'development_fund_commitment_php' => 45000000,
                'development_fund_cap_php' => 120000000,
                'development_fund_check' => 'pass',
                'clup_check' => 'pass',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('decision');

        $review->forceFill([
            'development_fund_commitment_php' => 45000000,
            'development_fund_cap_php' => 120000000,
            'clup_check' => 'pending',
        ])->save();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->patchJson($decisionUrl, $decision)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('decision');

        $review->forceFill(['clup_check' => 'pass'])->save();
        $missingOrdinance = $decision;
        unset($missingOrdinance['ordinance_number']);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->patchJson($decisionUrl, $missingOrdinance)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ordinance_number');

        $invalidDateRange = $decision;
        $invalidDateRange['implementation_end_date'] = '2027-01-01';
        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->patchJson($decisionUrl, $invalidDateRange)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('implementation_end_date');

        $this->assertDatabaseHas('legislative_review_records', [
            'id' => $review->id,
            'status' => LegislativeReviewRecord::STATUS_CITY_COUNCIL_REVIEW,
            'decided_by' => null,
        ]);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->patchJson($decisionUrl, $decision)
            ->assertOk()
            ->assertJsonPath('data.status', LegislativeReviewRecord::STATUS_ENACTED)
            ->assertJsonPath('data.development_fund.check', 'pass')
            ->assertJsonPath('data.clup.check', 'pass')
            ->assertJsonPath('data.development_fund.commitment_php', '45000000.00')
            ->assertJsonPath('data.development_fund.cap_php', '120000000.00')
            ->assertJsonPath('data.clup.evidence', 'Infrastructure zone.')
            ->assertJsonPath('data.enactment_details.ordinance_number', 'ORD-2026-014')
            ->assertJsonPath('data.enactment_details.implementation_budget_php', '45000000.00')
            ->assertJsonPath('data.enactment_details.implementation_start_date', '2027-01-15')
            ->assertJsonPath('data.decided_by.id', $legislativeUser->id);

        $this->assertDatabaseHas('legislative_review_records', [
            'id' => $review->id,
            'status' => LegislativeReviewRecord::STATUS_ENACTED,
            'ordinance_number' => 'ORD-2026-014',
            'decided_by' => $legislativeUser->id,
        ]);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->patchJson($decisionUrl, $decision)
            ->assertStatus(409);
    }

    public function test_enactment_requires_all_technical_clearances_for_clup_to_pass(): void
    {
        [, , , $technicalReview, $review] = $this->validatedProposal();
        $review->forceFill([
            'development_fund_commitment_php' => 45000000,
            'development_fund_cap_php' => 120000000,
            'development_fund_check' => 'pass',
            'clup_check' => 'pass',
        ])->save();
        $legislativeUser = User::factory()->withRole('legislative')->create();
        $token = $legislativeUser->createToken('legislative')->plainTextToken;
        $decision = [
            'decision' => 'enacted',
            'decision_reason' => 'Technical and land-use findings are complete.',
            'ordinance_number' => 'ORD-2026-015',
            'implementation_budget_php' => 45000000,
            'implementation_start_date' => '2027-01-15',
            'implementation_end_date' => '2027-12-31',
        ];
        $passingChecks = [
            'geotagged_survey_validated' => true,
            'soil_bearing_test_status' => 'passed',
            'right_of_way_status' => 'clear',
            'denr_ecc_status' => 'clear',
        ];
        $failedChecks = [
            ['geotagged_survey_validated' => false],
            ['soil_bearing_test_status' => 'needs_retest'],
            ['right_of_way_status' => 'blocked'],
            ['denr_ecc_status' => 'needs_revision'],
        ];

        foreach ($failedChecks as $failedCheck) {
            $technicalReview->forceFill([...$passingChecks, ...$failedCheck])->save();
            $this->app['auth']->forgetGuards();
            $this->withToken($token)
                ->patchJson('/api/v1/legislative/reviews/'.$review->id.'/decision', $decision)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('decision');
        }

        $this->assertDatabaseHas('legislative_review_records', [
            'id' => $review->id,
            'status' => LegislativeReviewRecord::STATUS_CITY_COUNCIL_REVIEW,
        ]);
    }

    public function test_legislative_document_access_is_authenticated_and_role_protected(): void
    {
        Storage::fake('local');
        [, , $reviewer, $technicalReview, $legislativeReview] = $this->validatedProposal();
        $documentPath = 'technical-review-documents/assessment.pdf';
        Storage::disk('local')->put($documentPath, 'technical assessment');
        $technicalReview->forceFill(['document_path' => $documentPath])->save();

        $legislativeUser = User::factory()->withRole('legislative')->create();
        $this->app['auth']->forgetGuards();
        $this->withToken($legislativeUser->createToken('legislative')->plainTextToken)
            ->get('/api/v1/legislative/reviews/'.$legislativeReview->id.'/technical-documents/assessment')
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($reviewer->createToken('reviewer')->plainTextToken)
            ->get('/api/v1/legislative/reviews/'.$legislativeReview->id.'/technical-documents/assessment')
            ->assertForbidden();
    }

    public function test_for_revision_returns_proposal_to_cpdo_and_reenters_after_new_technical_validation(): void
    {
        [$proposal, $cpdo, $reviewer, $technicalReview, $legislativeReview] = $this->validatedProposal();
        $legislativeUser = User::factory()->withRole('legislative')->create();

        $this->app['auth']->forgetGuards();
        $this->withToken($legislativeUser->createToken('legislative')->plainTextToken)
            ->patchJson('/api/v1/legislative/reviews/'.$legislativeReview->id.'/decision', [
                'decision' => 'for_revision',
                'development_fund_commitment_php' => 45000000,
                'development_fund_cap_php' => 120000000,
                'development_fund_check' => 'pass',
                'clup_check' => 'fail',
                'clup_evidence' => 'The location needs a zoning review.',
                'decision_reason' => 'Revise the location plan to comply with the CLUP.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', LegislativeReviewRecord::STATUS_FOR_REVISION);
        $this->assertDatabaseHas('legislative_review_records', [
            'id' => $legislativeReview->id,
            'development_fund_commitment_php' => null,
            'development_fund_cap_php' => null,
            'development_fund_check' => 'pending',
            'clup_check' => 'pending',
        ]);

        $this->app['auth']->forgetGuards();
        $cpdoToken = $cpdo->createToken('cpdo')->plainTextToken;
        $this->withToken($cpdoToken)
            ->getJson('/api/v1/cpdo/proposals/legislative-review/revisions')
            ->assertOk()
            ->assertJsonPath('data.0.proposal.id', $proposal->id)
            ->assertJsonPath('data.0.legislative_review.status', LegislativeReviewRecord::STATUS_FOR_REVISION);

        $this->app['auth']->forgetGuards();
        $this->withToken($cpdoToken)
            ->patchJson('/api/v1/cpdo/proposals/'.$proposal->id, [
                'objectives' => 'Update the alignment to meet the approved land-use plan.',
            ])
            ->assertOk();

        $this->withToken($cpdoToken)
            ->postJson('/api/v1/cpdo/proposals/'.$proposal->id.'/technical-review')
            ->assertCreated()
            ->assertJsonPath('data.review_round', 2);

        $latestReview = TechnicalReviewRecord::query()
            ->where('proposal_id', $proposal->id)
            ->where('review_round', 2)
            ->firstOrFail();
        $this->assertDatabaseCount('legislative_review_records', 1);

        $this->app['auth']->forgetGuards();
        $reviewerToken = $reviewer->createToken('reviewer')->plainTextToken;
        $this->withToken($reviewerToken)
            ->postJson('/api/v1/reviewer/technical-reviews/'.$latestReview->id.'/claim')
            ->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($reviewerToken)
            ->patchJson('/api/v1/reviewer/technical-reviews/'.$latestReview->id.'/assessment', [
                'office_name' => 'City Engineering',
                'engineering_notes' => 'The revised alignment is technically acceptable.',
                'geotagged_survey_validated' => true,
                'decision' => 'validated',
            ])
            ->assertOk();

        $newDocketItem = LegislativeReviewRecord::query()
            ->where('technical_review_record_id', $latestReview->id)
            ->firstOrFail();
        $this->assertSame(LegislativeReviewRecord::STATUS_CITY_COUNCIL_REVIEW, $newDocketItem->status);
        $this->assertNotSame($technicalReview->proposal_version_id, $newDocketItem->proposal_version_id);
        $this->assertDatabaseHas('legislative_review_records', [
            'id' => $legislativeReview->id,
            'status' => LegislativeReviewRecord::STATUS_FOR_REVISION,
        ]);
        $this->assertDatabaseCount('legislative_review_records', 2);
    }

    private function validatedProposal(): array
    {
        $cpdo = User::factory()->withRole('cpdo')->create();
        $reviewer = User::factory()->withRole('reviewer')->create();
        $proposal = Proposal::create([
            'created_by' => $cpdo->id,
            'title' => 'Community walkway',
            'justification' => 'Improve pedestrian safety.',
            'objectives' => 'Connect the school and transit stop.',
            'location' => 'Barangay Central',
            'region' => 'NCR',
            'estimated_cost_php' => 45000000,
            'status' => 'published',
            'feedback_start' => now()->subHour(),
            'feedback_deadline' => now()->addDay(),
            'published_at' => now(),
        ]);
        app(ProposalVersioningService::class)->capture($proposal, $cpdo);

        $this->app['auth']->forgetGuards();
        $this->withToken($cpdo->createToken('cpdo')->plainTextToken)
            ->postJson('/api/v1/cpdo/proposals/'.$proposal->id.'/technical-review')
            ->assertCreated();
        $technicalReview = TechnicalReviewRecord::query()
            ->where('proposal_id', $proposal->id)
            ->where('review_round', 1)
            ->firstOrFail();

        $this->app['auth']->forgetGuards();
        $reviewerToken = $reviewer->createToken('reviewer')->plainTextToken;
        $this->withToken($reviewerToken)
            ->postJson('/api/v1/reviewer/technical-reviews/'.$technicalReview->id.'/claim')
            ->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($reviewerToken)
            ->patchJson('/api/v1/reviewer/technical-reviews/'.$technicalReview->id.'/assessment', [
                'office_name' => 'City Engineering',
                'engineering_notes' => 'The proposal meets technical requirements.',
                'geotagged_survey_validated' => true,
                'soil_bearing_test_status' => 'passed',
                'right_of_way_status' => 'clear',
                'denr_ecc_status' => 'clear',
                'decision' => 'validated',
            ])
            ->assertOk();

        return [
            $proposal->fresh(),
            $cpdo,
            $reviewer,
            $technicalReview->fresh(),
            LegislativeReviewRecord::query()->where('proposal_id', $proposal->id)->firstOrFail(),
        ];
    }
}
