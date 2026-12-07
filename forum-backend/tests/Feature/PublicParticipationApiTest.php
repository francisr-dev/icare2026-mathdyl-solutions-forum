<?php

namespace Tests\Feature;

use App\Mail\CitizenEmailOtpMail;
use App\Models\CitizenEmailOtp;
use App\Models\Proposal;
use App\Models\PublicComment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PublicParticipationApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_proposal_browsing_needs_no_login(): void
    {
        $this->getJson('/api/v1/proposals')->assertOk();
    }

    public function test_citizen_registration_requires_email_verification_before_token_issuance(): void
    {
        Mail::fake();

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Ari Santos',
            'email' => 'ari@example.test',
            'password' => 'safe-password-123',
            'password_confirmation' => 'safe-password-123',
        ])->assertAccepted()
            ->assertJsonMissingPath('token');

        $user = User::query()->where('email', 'ari@example.test')->firstOrFail();
        $challenge = CitizenEmailOtp::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame('citizen', $user->role);
        $this->assertNull($user->email_verified_at);
        $this->assertSame(0, $challenge->attempts);
        $this->assertFalse(Hash::check('123456', $challenge->code_hash));

        $code = null;
        Mail::assertSent(CitizenEmailOtpMail::class, function (CitizenEmailOtpMail $mail) use (&$code): bool {
            $code = $mail->code;

            return $mail->hasTo('ari@example.test');
        });

        $this->postJson('/api/v1/auth/register/verify', [
            'email' => 'ari@example.test',
            'code' => $code,
        ])->assertOk()
            ->assertJsonPath('data.name', 'Ari Santos')
            ->assertJsonPath('data.role', 'citizen')
            ->assertJsonStructure(['token']);

        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertDatabaseMissing('citizen_email_otps', ['user_id' => $user->id]);
    }

    public function test_unverified_citizens_cannot_login_or_participate(): void
    {
        $citizen = User::factory()->unverified()->withRole('citizen')->create([
            'email' => 'unverified@example.test',
            'password' => 'safe-password-123',
        ]);
        $proposal = $this->publishedProposal();

        $this->postJson('/api/v1/auth/login', [
            'email' => 'unverified@example.test',
            'password' => 'safe-password-123',
        ])->assertUnprocessable();

        $this->withToken($citizen->createToken('test')->plainTextToken)
            ->postJson('/api/v1/proposals/'.$proposal->id.'/comments', [
                'category' => 'recommendation',
                'description' => 'Please add a pedestrian crossing.',
            ])->assertForbidden();
    }

    public function test_otp_expiry_attempt_cap_and_resend_cooldown_are_enforced(): void
    {
        Mail::fake();

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Mika Reyes',
            'email' => 'mika@example.test',
            'password' => 'safe-password-123',
            'password_confirmation' => 'safe-password-123',
        ])->assertAccepted();

        $user = User::query()->where('email', 'mika@example.test')->firstOrFail();
        $challenge = CitizenEmailOtp::query()->where('user_id', $user->id)->firstOrFail();
        $initialCode = null;
        Mail::assertSent(CitizenEmailOtpMail::class, function (CitizenEmailOtpMail $mail) use (&$initialCode): bool {
            $initialCode = $mail->code;

            return $mail->hasTo('mika@example.test');
        });
        $incorrectCode = $initialCode === '000000' ? '000001' : '000000';

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/auth/register/verify', [
                'email' => 'mika@example.test',
                'code' => $incorrectCode,
            ])->assertUnprocessable();
        }

        $this->assertSame(5, $challenge->fresh()->attempts);
        $this->postJson('/api/v1/auth/register/resend', ['email' => 'mika@example.test'])
            ->assertStatus(429);

        $this->travel(61)->seconds();
        $this->postJson('/api/v1/auth/register/resend', ['email' => 'mika@example.test'])
            ->assertAccepted();
        $this->assertSame(0, $challenge->fresh()->attempts);

        $code = null;
        Mail::assertSent(CitizenEmailOtpMail::class, function (CitizenEmailOtpMail $mail) use (&$code): bool {
            $code = $mail->code;

            return $mail->hasTo('mika@example.test');
        });
        $this->travel(11)->minutes();
        $this->postJson('/api/v1/auth/register/verify', [
            'email' => 'mika@example.test',
            'code' => $code,
        ])->assertUnprocessable();
    }

    public function test_login_issues_a_token_and_logout_revokes_it(): void
    {
        $user = User::factory()->create([
            'email' => 'login@example.test',
            'password' => 'safe-password-123',
            'role' => 'citizen',
        ]);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'login@example.test',
            'password' => 'safe-password-123',
        ])->assertOk();
        $token = $login->json('token');

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();

        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $user->id,
        ]);
    }

    public function test_ai_approved_comments_are_public_and_votes_are_unique_per_citizen(): void
    {
        config([
            'forum_ai.base_url' => 'https://ai.example/v1',
            'forum_ai.api_key' => 'test-key',
        ]);
        Http::fake([
            'ai.example/*' => Http::response([
                'decision' => 'approved',
                'reasons' => [],
                'model' => 'test-model',
            ]),
        ]);

        $citizen = User::factory()->withRole('citizen')->create();
        $proposal = $this->publishedProposal();
        $token = $citizen->createToken('test')->plainTextToken;

        $commentResponse = $this->withToken($token)->postJson(
            '/api/v1/proposals/'.$proposal->id.'/comments',
            [
                'category' => 'recommendation',
                'description' => 'Please add a pedestrian crossing near the school.',
                'location' => 'Barangay Central',
                'latitude' => 14.5995,
                'longitude' => 120.9842,
            ],
        );

        $commentResponse->assertCreated()
            ->assertJsonPath('data.moderation_status', 'approved');
        Http::assertSent(fn ($request) => $request->url() === 'https://ai.example/v1/moderate');

        $comment = PublicComment::query()->firstOrFail();
        $this->getJson('/api/v1/proposals/'.$proposal->id.'/comments')
            ->assertOk()
            ->assertJsonPath('data.0.id', $comment->id)
            ->assertJsonPath('data.0.votes_count', 0);

        $this->withToken($token)->postJson('/api/v1/comments/'.$comment->id.'/votes')
            ->assertCreated()
            ->assertJsonPath('votes_count', 1);
        $this->withToken($token)->postJson('/api/v1/comments/'.$comment->id.'/votes')
            ->assertUnprocessable();

        $this->assertDatabaseCount('comment_votes', 1);
    }

    public function test_comment_stays_pending_and_hidden_when_ai_moderation_is_unavailable(): void
    {
        config([
            'forum_ai.base_url' => null,
            'forum_ai.api_key' => null,
        ]);

        $citizen = User::factory()->withRole('citizen')->create();
        $proposal = $this->publishedProposal();
        $token = $citizen->createToken('test')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/proposals/'.$proposal->id.'/comments', [
            'category' => 'concern',
            'description' => 'The proposed location may block local access.',
        ])->assertAccepted()
            ->assertJsonPath('data.moderation_status', 'pending');

        $this->assertDatabaseHas('public_comments', [
            'proposal_id' => $proposal->id,
            'moderation_status' => 'pending',
        ]);
        $this->getJson('/api/v1/proposals/'.$proposal->id.'/comments')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_cpdo_can_review_a_pending_comment_after_an_ai_outage(): void
    {
        config([
            'forum_ai.base_url' => null,
            'forum_ai.api_key' => null,
        ]);
        $citizen = User::factory()->withRole('citizen')->create();
        $cpdo = User::factory()->withRole('cpdo')->create();
        $proposal = $this->publishedProposal();

        $submitted = $this->withToken($citizen->createToken('citizen')->plainTextToken)
            ->postJson('/api/v1/proposals/'.$proposal->id.'/comments', [
                'category' => 'concern',
                'description' => 'The proposed location may block local access.',
            ]);
        $commentId = $submitted->assertAccepted()->json('data.id');

        $this->app['auth']->forgetGuards();
        $moderatorToken = $cpdo->createToken('cpdo')->plainTextToken;
        $this->withToken($moderatorToken)
            ->getJson('/api/v1/cpdo/comments/pending')
            ->assertOk()
            ->assertJsonPath('data.0.id', $commentId);

        $this->withToken($moderatorToken)
            ->patchJson('/api/v1/cpdo/comments/'.$commentId.'/moderation', [
                'decision' => 'approved',
                'reason' => 'Reviewed by CPDO.',
            ])
            ->assertOk()
            ->assertJsonPath('data.moderation_status', 'approved');

        $this->getJson('/api/v1/proposals/'.$proposal->id.'/comments')
            ->assertOk()
            ->assertJsonPath('data.0.id', $commentId);
    }

    public function test_comments_and_votes_are_rejected_after_the_deadline(): void
    {
        $citizen = User::factory()->withRole('citizen')->create();
        $proposal = $this->publishedProposal(feedbackDeadline: now()->subMinute());
        $token = $citizen->createToken('test')->plainTextToken;
        $comment = PublicComment::create([
            'proposal_id' => $proposal->id,
            'user_id' => $citizen->id,
            'category' => 'recommendation',
            'description' => 'Already approved suggestion.',
            'moderation_status' => 'approved',
        ]);

        $this->withToken($token)->postJson('/api/v1/proposals/'.$proposal->id.'/comments', [
            'category' => 'concern',
            'description' => 'This comment arrives too late.',
        ])->assertStatus(409);

        $this->withToken($token)->postJson('/api/v1/comments/'.$comment->id.'/votes')
            ->assertStatus(409);
    }

    public function test_comments_and_votes_are_rejected_before_the_start_time(): void
    {
        $citizen = User::factory()->withRole('citizen')->create();
        $proposal = $this->publishedProposal(feedbackStart: now()->addMinute());
        $token = $citizen->createToken('test')->plainTextToken;
        $comment = PublicComment::create([
            'proposal_id' => $proposal->id,
            'user_id' => $citizen->id,
            'category' => 'recommendation',
            'description' => 'Suggestion pending the consultation window.',
            'moderation_status' => 'approved',
        ]);

        $this->withToken($token)->postJson('/api/v1/proposals/'.$proposal->id.'/comments', [
            'category' => 'concern',
            'description' => 'This comment arrives too early.',
        ])->assertStatus(409);

        $this->withToken($token)->postJson('/api/v1/comments/'.$comment->id.'/votes')
            ->assertStatus(409);
    }

    public function test_non_recommendation_comments_cannot_be_upvoted(): void
    {
        $citizen = User::factory()->withRole('citizen')->create();
        $proposal = $this->publishedProposal();
        $comment = PublicComment::create([
            'proposal_id' => $proposal->id,
            'user_id' => $citizen->id,
            'category' => 'concern',
            'description' => 'This is a concern rather than a recommendation.',
            'moderation_status' => 'approved',
        ]);

        $this->withToken($citizen->createToken('test')->plainTextToken)
            ->postJson('/api/v1/comments/'.$comment->id.'/votes')
            ->assertStatus(409);

        $this->assertDatabaseCount('comment_votes', 0);
    }

    public function test_public_proposal_filters_include_only_matching_open_consultations(): void
    {
        $proposal = $this->publishedProposal();
        $proposal->forceFill([
            'beneficiary_count' => 3200,
            'project_start_date' => '2027-01-15',
            'project_end_date' => '2027-09-15',
            'corridor_start_latitude' => 14.27,
            'corridor_start_longitude' => 121.12,
            'corridor_end_latitude' => 14.28,
            'corridor_end_longitude' => 121.13,
            'corridor_length_m' => 250,
            'estimated_cost_php' => 1250000,
        ])->save();
        $citizen = User::factory()->withRole('citizen')->create(['name' => 'Lia Cruz']);
        $comment = PublicComment::create([
            'proposal_id' => $proposal->id,
            'user_id' => $citizen->id,
            'category' => 'recommendation',
            'description' => 'Please add safe lighting.',
            'moderation_status' => 'approved',
        ]);
        $comment->votes()->create(['user_id' => User::factory()->withRole('citizen')->create()->id]);

        $result = $this->getJson('/api/v1/proposals?status=public_review&search=walkway&date_from='.now()->toDateString());

        $result->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $proposal->id)
            ->assertJsonPath('data.0.beneficiary_count', 3200)
            ->assertJsonPath('data.0.approved_recommendations_count', 1)
            ->assertJsonPath('data.0.recommendation_votes_count', 1)
            ->assertJsonPath('data.0.unit_cost_php', 5000)
            ->assertJsonPath('data.0.portal_status', 'public_review');
    }

    public function test_public_proposal_browsing_excludes_drafts(): void
    {
        $published = $this->publishedProposal();
        $draft = $this->publishedProposal();
        $draft->forceFill(['status' => 'draft'])->save();
        $citizen = User::factory()->withRole('citizen')->create();
        $draftComment = PublicComment::create([
            'proposal_id' => $draft->id,
            'user_id' => $citizen->id,
            'category' => 'recommendation',
            'description' => 'A recommendation attached before publication.',
            'moderation_status' => 'approved',
        ]);
        $draftComment->votes()->create([
            'user_id' => User::factory()->withRole('citizen')->create()->id,
        ]);

        $response = $this->getJson('/api/v1/proposals')->assertOk();
        $this->assertCount(1, $response->json('data'));
        $response->assertJsonPath('data.0.id', $published->id);
        $this->assertDatabaseHas('proposals', ['id' => $published->id, 'status' => 'published']);
        $this->assertDatabaseHas('proposals', ['id' => $draft->id, 'status' => 'draft']);
        $this->getJson('/api/v1/proposals?status=draft')
            ->assertUnprocessable();

        $this->getJson('/api/v1/proposals/'.$draft->id)
            ->assertNotFound();
        $this->getJson('/api/v1/proposals/'.$draft->id.'/comments')->assertNotFound();
        $this->getJson('/api/v1/proposals/'.$draft->id.'/budget-benchmark')->assertNotFound();
    }

    public function test_recommendations_include_public_identity_and_current_citizen_vote_state(): void
    {
        $owner = User::factory()->withRole('citizen')->create(['name' => 'Nico Dela Cruz']);
        $voter = User::factory()->withRole('citizen')->create();
        $proposal = $this->publishedProposal();
        $comment = PublicComment::create([
            'proposal_id' => $proposal->id,
            'user_id' => $owner->id,
            'category' => 'recommendation',
            'description' => 'Add a shaded waiting area.',
            'moderation_status' => 'approved',
        ]);
        $comment->votes()->create(['user_id' => $voter->id]);

        $this->withToken($owner->createToken('owner')->plainTextToken)
            ->getJson('/api/v1/proposals/'.$proposal->id.'/comments?category=recommendation&sort=top')
            ->assertOk()
            ->assertJsonPath('data.0.author_name', 'Nico Dela Cruz')
            ->assertJsonPath('data.0.is_mine', true)
            ->assertJsonPath('data.0.has_voted', false)
            ->assertJsonPath('data.0.votes_count', 1);

        $this->app['auth']->forgetGuards();
        $this->withToken($voter->createToken('voter')->plainTextToken)
            ->getJson('/api/v1/proposals/'.$proposal->id.'/comments?sort=newest')
            ->assertOk()
            ->assertJsonPath('data.0.is_mine', false)
            ->assertJsonPath('data.0.has_voted', true);
    }

    public function test_recommendation_owner_can_soft_delete_during_consultation_without_deleting_vote_audit(): void
    {
        $owner = User::factory()->withRole('citizen')->create();
        $voter = User::factory()->withRole('citizen')->create();
        $proposal = $this->publishedProposal();
        $comment = PublicComment::create([
            'proposal_id' => $proposal->id,
            'user_id' => $owner->id,
            'category' => 'recommendation',
            'description' => 'Install a safer pedestrian crossing.',
            'moderation_status' => 'approved',
        ]);
        $comment->votes()->create(['user_id' => $voter->id]);

        $this->withToken($owner->createToken('owner')->plainTextToken)
            ->deleteJson('/api/v1/comments/'.$comment->id)
            ->assertNoContent();

        $this->assertSoftDeleted('public_comments', ['id' => $comment->id]);
        $this->assertDatabaseHas('comment_votes', ['public_comment_id' => $comment->id]);
        $this->getJson('/api/v1/proposals/'.$proposal->id.'/comments')
            ->assertOk()
            ->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/proposals/'.$proposal->id)
            ->assertOk()
            ->assertJsonPath('data.approved_recommendations_count', 0)
            ->assertJsonPath('data.recommendation_votes_count', 0);
    }

    private function publishedProposal(
        mixed $feedbackDeadline = null,
        mixed $feedbackStart = null,
    ): Proposal {
        $cpdo = User::factory()->withRole('cpdo')->create();

        return Proposal::create([
            'created_by' => $cpdo->id,
            'title' => 'Community walkway',
            'justification' => 'Improve pedestrian safety.',
            'region' => 'NCR',
            'status' => 'published',
            'feedback_start' => $feedbackStart ?? now()->subHour(),
            'feedback_deadline' => $feedbackDeadline ?? now()->addHour(),
            'published_at' => now(),
        ]);
    }
}
