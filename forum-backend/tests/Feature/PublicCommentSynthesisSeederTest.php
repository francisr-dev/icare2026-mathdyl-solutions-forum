<?php

namespace Tests\Feature;

use App\Jobs\AnalyzePublicConcerns;
use App\Models\Proposal;
use App\Models\PublicComment;
use App\Models\PublicConcernAnalysis;
use App\Models\User;
use Database\Seeders\PublicCommentSynthesisSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class PublicCommentSynthesisSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_requires_local_or_testing_environment(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('only be seeded in local or testing environments');

        app(PublicCommentSynthesisSeeder::class)->run();
    }

    public function test_seeder_requires_at_least_one_existing_proposal(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Create at least one proposal');

        app(PublicCommentSynthesisSeeder::class)->run();
    }

    public function test_seeder_creates_examples_for_every_proposal_and_is_idempotent(): void
    {
        $cpdo = User::factory()->withRole('cpdo')->create();
        $open = $this->proposal($cpdo, [
            'status' => 'published',
            'feedback_start' => now()->subDay(),
            'feedback_deadline' => now()->addDay(),
        ]);
        $closed = $this->proposal($cpdo, [
            'status' => 'published',
            'feedback_start' => now()->subDays(2),
            'feedback_deadline' => now()->subDay(),
        ]);
        $draft = $this->proposal($cpdo, [
            'status' => 'draft',
            'feedback_start' => now()->subDay(),
            'feedback_deadline' => now()->addDay(),
        ]);
        $seeder = app(PublicCommentSynthesisSeeder::class);

        $seeder->run();
        $seeder->run();

        $this->assertDatabaseCount('public_comments', 24);
        $this->assertDatabaseCount('comment_votes', 45);
        $this->assertSame(
            8,
            User::query()->where('email', 'like', 'forum-synthesis-test-%@example.test')->count(),
        );
        foreach ([$open, $closed, $draft] as $proposal) {
            $this->assertSame(
                8,
                PublicComment::query()->where('proposal_id', $proposal->id)->approved()->count(),
            );
            $this->assertSame(
                15,
                $proposal->comments()->approved()->withCount('votes')->get()->sum('votes_count'),
            );

            $this->withToken($cpdo->createToken('cpdo')->plainTextToken)
                ->getJson('/api/v1/cpdo/proposals/'.$proposal->id.'/workspace')
                ->assertOk()
                ->assertJsonPath('data.public_feedback.approved_comments_count', 8)
                ->assertJsonPath('data.public_feedback.votes_count', 15);
        }

        $this->getJson('/api/v1/proposals/'.$open->id.'/comments?sort=top')
            ->assertOk()
            ->assertJsonCount(8, 'data')
            ->assertJsonPath('data.0.author_name', 'Forum Test Citizen 01')
            ->assertJsonPath('data.0.votes_count', 5);
        $this->getJson('/api/v1/proposals/'.$closed->id.'/comments?sort=top')
            ->assertOk()
            ->assertJsonCount(8, 'data');
        $this->getJson('/api/v1/proposals/'.$draft->id.'/comments?sort=top')->assertNotFound();
    }

    public function test_seeded_comments_are_synthesis_input_without_calling_a_live_provider(): void
    {
        config([
            'openai.api_key' => 'test-key',
            'openai.model' => 'gpt-4.1-mini',
        ]);
        Http::fake([
            'api.openai.com/*' => Http::response($this->openAiResponse()),
        ]);

        $proposal = $this->openProposal();
        app(PublicCommentSynthesisSeeder::class)->run();

        $analysis = PublicConcernAnalysis::create([
            'proposal_id' => $proposal->id,
            'status' => 'pending',
        ]);
        AnalyzePublicConcerns::dispatchSync($analysis->id);

        $this->assertSame(8, $analysis->fresh()->source_comment_count);
        $this->assertSame(7, $analysis->fresh()->provenance['analyzed_comment_count']);

        Http::assertSent(function ($request): bool {
            if ($request->url() !== 'https://api.openai.com/v1/responses') {
                return false;
            }

            $input = json_decode($request['input'], true, 512, JSON_THROW_ON_ERROR);
            $comments = $input['comments'];
            $texts = array_column($comments, 'text');

            return count($texts) === 7
                && $texts[0] === 'Please add clearly marked pedestrian crossings near the school and market.'
                && count(array_keys($texts, $texts[0], true)) === 1;
        });
    }

    private function openProposal(): Proposal
    {
        $cpdo = User::factory()->withRole('cpdo')->create();

        return $this->proposal($cpdo, [
            'status' => 'published',
            'feedback_start' => now()->subDay(),
            'feedback_deadline' => now()->addDay(),
        ]);
    }

    private function proposal(User $cpdo, array $attributes): Proposal
    {
        return Proposal::create([
            'created_by' => $cpdo->id,
            'title' => 'Test proposal for public synthesis',
            'justification' => 'A synthetic proposal used to validate synthesis test data.',
            'region' => 'Region IV-A',
            'status' => 'draft',
            ...$attributes,
        ]);
    }

    private function openAiResponse(): array
    {
        return [
            'id' => 'resp-test',
            'model' => 'gpt-4.1-mini-test',
            'status' => 'completed',
            'output' => [[
                'type' => 'message',
                'content' => [[
                    'type' => 'output_text',
                    'text' => json_encode([
                        'project_title' => 'Test proposal for public synthesis',
                        'overall_summary' => 'Synthetic feedback is ready for local synthesis tests.',
                        'overall_sentiment' => 'Mixed',
                        'sentiment_explanation' => 'Synthetic examples cover multiple viewpoints.',
                        'main_concerns' => ['Construction access'],
                        'public_suggestions' => ['Add marked crossings'],
                        'positive_feedback' => [],
                        'frequently_discussed_topics' => ['Pedestrian safety'],
                        'questions_raised' => ['When will construction start?'],
                        'recommended_actions' => ['Review traffic management'],
                        'public_feedback_assessment' => 'This test report is based on synthetic comments.',
                        'themes' => [[
                            'label' => 'Pedestrian safety',
                            'summary' => 'The seeded recommendations emphasize safe crossings.',
                            'comment_count' => 1,
                        ]],
                    ], JSON_THROW_ON_ERROR),
                ]],
            ]],
        ];
    }
}
