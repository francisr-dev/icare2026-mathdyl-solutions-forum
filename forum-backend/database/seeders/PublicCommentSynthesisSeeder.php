<?php

namespace Database\Seeders;

use App\Models\Proposal;
use App\Models\PublicComment;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class PublicCommentSynthesisSeeder extends Seeder
{
    private const CITIZENS = [
        'Forum Test Citizen 01',
        'Forum Test Citizen 02',
        'Forum Test Citizen 03',
        'Forum Test Citizen 04',
        'Forum Test Citizen 05',
        'Forum Test Citizen 06',
        'Forum Test Citizen 07',
        'Forum Test Citizen 08',
    ];

    private const COMMENTS = [
        [
            'author' => 0,
            'category' => 'recommendation',
            'description' => 'Please add clearly marked pedestrian crossings near the school and market.',
            'voters' => [1, 2, 3, 4, 5],
        ],
        [
            'author' => 1,
            'category' => 'recommendation',
            'description' => 'Please add clearly marked pedestrian crossings near the school and market.',
            'voters' => [2],
        ],
        [
            'author' => 2,
            'category' => 'concern',
            'description' => 'Please make sure construction does not block driveway access for nearby homes.',
            'voters' => [],
        ],
        [
            'author' => 3,
            'category' => 'recommendation',
            'description' => 'Add covered drainage inlets so heavy rain does not flood the road.',
            'voters' => [0, 1, 5],
        ],
        [
            'author' => 4,
            'category' => 'question',
            'description' => 'What is the expected construction schedule and how will residents be notified?',
            'voters' => [],
        ],
        [
            'author' => 5,
            'category' => 'recommendation',
            'description' => 'Please include street lighting along the pedestrian route.',
            'voters' => [1, 4],
        ],
        [
            'author' => 6,
            'category' => 'concern',
            'description' => 'Temporary traffic diversions should keep an accessible path open for residents.',
            'voters' => [],
        ],
        [
            'author' => 7,
            'category' => 'recommendation',
            'description' => 'Schedule the noisiest work outside school arrival and dismissal times.',
            'voters' => [0, 1, 2, 3],
        ],
    ];

    public function run(): void
    {
        if (! App::environment(['local', 'testing'])) {
            throw new RuntimeException('Synthesis test comments may only be seeded in local or testing environments.');
        }

        $proposalCount = DB::transaction(function (): int {
            $proposals = Proposal::query()->orderBy('id')->get();
            if ($proposals->isEmpty()) {
                throw new RuntimeException('Create at least one proposal before seeding synthesis test comments.');
            }

            $citizens = collect(self::CITIZENS)->map(function (string $name, int $index): User {
                $email = sprintf('forum-synthesis-test-%02d@example.test', $index + 1);
                $citizen = User::query()->firstOrCreate(
                    ['email' => $email],
                    [
                        'name' => $name,
                        'password' => Str::random(48),
                        'email_verified_at' => now(),
                    ],
                );

                if ($citizen->role !== null && $citizen->role !== 'citizen') {
                    throw new RuntimeException("Synthetic test account {$email} is not a citizen.");
                }

                $citizen->forceFill([
                    'name' => $name,
                    'role' => 'citizen',
                    'email_verified_at' => $citizen->email_verified_at ?? now(),
                ])->save();

                return $citizen;
            })->values();

            $seededUserIds = $citizens->pluck('id');

            foreach ($proposals as $proposal) {
                $seededComments = collect(self::COMMENTS)->map(function (array $comment) use ($proposal, $citizens): PublicComment {
                    return PublicComment::withTrashed()->updateOrCreate(
                        [
                            'proposal_id' => $proposal->id,
                            'user_id' => $citizens[$comment['author']]->id,
                            'category' => $comment['category'],
                        ],
                        [
                            'description' => $comment['description'],
                            'moderation_status' => 'approved',
                            'moderated_at' => now(),
                            'moderation_error' => null,
                            'deleted_at' => null,
                        ],
                    );
                });

                foreach ($seededComments as $comment) {
                    $comment->votes()->whereIn('user_id', $seededUserIds)->delete();
                }

                foreach (self::COMMENTS as $index => $commentData) {
                    $comment = $seededComments[$index];
                    foreach ($commentData['voters'] as $voterIndex) {
                        $comment->votes()->create([
                            'user_id' => $citizens[$voterIndex]->id,
                        ]);
                    }
                }
            }

            return $proposals->count();
        });

        $this->command?->info(
            'Seeded '.count(self::COMMENTS).' public synthesis comments for each of '.$proposalCount.' proposals.',
        );
    }
}
