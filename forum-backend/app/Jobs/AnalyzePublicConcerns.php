<?php

namespace App\Jobs;

use App\Models\PublicComment;
use App\Models\PublicConcernAnalysis;
use App\Services\OpenAiPlanningClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class AnalyzePublicConcerns implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 60;

    public int $uniqueFor = 900;

    public function __construct(public int $analysisId) {}

    public function uniqueId(): string
    {
        return 'public-concern-analysis-'.$this->analysisId;
    }

    public function handle(OpenAiPlanningClient $ai): void
    {
        $analysis = PublicConcernAnalysis::query()->with('proposal')->findOrFail($this->analysisId);
        $analysis->forceFill([
            'status' => 'running',
            'error_message' => null,
        ])->save();
        $consultationClosed = $analysis->proposal->feedback_deadline
            && now()->gt($analysis->proposal->feedback_deadline);

        $totalCount = $analysis->proposal->comments()->approved()->count();
        $comments = $analysis->proposal->comments()
            ->approved()
            ->withCount('votes')
            ->orderByDesc('votes_count')
            ->orderBy('id')
            ->limit(max(1, (int) config('forum_ai.max_comments', 250)))
            ->get(['id', 'category', 'description']);

        if ($totalCount === 0) {
            $analysis->forceFill([
                'status' => 'completed',
                'summary' => 'No approved citizen comments were available when synthesis was requested.',
                'themes' => [],
                'report' => null,
                'provenance' => [
                    'comment_ids' => [],
                    'analyzed_comment_count' => 0,
                    'omitted_comment_count' => 0,
                    'consultation_closed' => (bool) $consultationClosed,
                ],
                'source_comment_count' => 0,
                'completed_at' => now(),
            ])->save();

            return;
        }

        $seenDescriptions = [];
        $uniqueComments = $comments->filter(function (PublicComment $comment) use (&$seenDescriptions): bool {
            $description = trim($comment->description);
            if (isset($seenDescriptions[$description])) {
                return false;
            }

            $seenDescriptions[$description] = true;

            return true;
        })->values();

        $inputComments = $uniqueComments->map(fn (PublicComment $comment) => [
            'category' => $comment->category,
            'text' => $comment->description,
            'upvotes' => $comment->votes_count,
        ])->all();

        $result = $ai->analyzeConcerns(
            $analysis->proposal->title,
            $inputComments,
            [
                'project_type' => $analysis->proposal->project_type,
                'description' => $analysis->proposal->justification,
                'objectives' => $analysis->proposal->objectives,
                'location' => $analysis->proposal->location,
            ],
        );

        $analysis->forceFill([
            'status' => 'completed',
            'summary' => $result['summary'],
            'themes' => $result['themes'],
            'report' => $result['report'],
            'provenance' => [
                'comment_ids' => $uniqueComments->pluck('id')->all(),
                'analyzed_comment_count' => $uniqueComments->count(),
                'omitted_comment_count' => max(0, $totalCount - $uniqueComments->count()),
                'consultation_closed' => (bool) $consultationClosed,
            ],
            'provider_model' => $result['model'],
            'source_comment_count' => $totalCount,
            'error_message' => null,
            'completed_at' => now(),
        ])->save();
    }

    public function failed(Throwable $exception): void
    {
        PublicConcernAnalysis::query()
            ->whereKey($this->analysisId)
            ->update([
                'status' => 'failed',
                'error_message' => 'Concern analysis is unavailable; retry the analysis.',
                'updated_at' => now(),
            ]);

        Log::error('Public concern analysis failed after retries.', [
            'analysis_id' => $this->analysisId,
            'exception' => $exception::class,
            'failure_reason' => $exception->getMessage(),
        ]);
    }
}
