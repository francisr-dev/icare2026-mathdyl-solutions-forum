<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Proposal;
use App\Models\PublicComment;
use App\Services\CabuyaoBudgetAnalysisService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PublicProposalController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'string', 'max:200'],
            'status' => [
                'sometimes',
                'string',
                'in:public_review,for_revision,enacted,expired,rejected,upcoming',
            ],
            'date_from' => ['sometimes', 'date'],
            'date_to' => ['sometimes', 'date', 'after_or_equal:date_from'],
        ]);

        $proposals = Proposal::query()
            ->select('proposals.*')
            ->published()
            ->addSelect([
                'recommendation_votes_count' => DB::table('comment_votes')
                    ->selectRaw('COUNT(*)')
                    ->join('public_comments', 'public_comments.id', '=', 'comment_votes.public_comment_id')
                    ->whereColumn('public_comments.proposal_id', 'proposals.id')
                    ->where('proposals.status', 'published')
                    ->where('public_comments.category', 'recommendation')
                    ->where('public_comments.moderation_status', 'approved')
                    ->whereNull('public_comments.deleted_at'),
            ])
            ->withCount([
                'comments as approved_recommendations_count' => fn ($query) => $query
                    ->where('moderation_status', 'approved')
                    ->where('category', 'recommendation'),
            ])
            ->with(['latestTechnicalReview', 'latestLegislativeReview'])
            ->when(
                isset($filters['search']),
                fn (Builder $query) => $query->where('title', 'like', '%'.$filters['search'].'%'),
            )
            ->when(
                isset($filters['status']),
                fn (Builder $query) => $this->applyStatusFilter($query, $filters['status']),
            )
            ->when(
                isset($filters['date_from']),
                fn (Builder $query) => $query->whereDate('published_at', '>=', $filters['date_from']),
            )
            ->when(
                isset($filters['date_to']),
                fn (Builder $query) => $query->whereDate('published_at', '<=', $filters['date_to']),
            )
            ->orderByDesc('published_at')
            ->paginate(20);

        $proposals->getCollection()->transform(fn (Proposal $proposal) => $this->proposalPayload($proposal));

        return response()->json($proposals);
    }

    public function show(Proposal $proposal): JsonResponse
    {
        abort_unless($proposal->status === 'published', 404);

        $proposal->load(['latestTechnicalReview', 'latestLegislativeReview']);
        $proposal->loadCount([
            'comments as approved_recommendations_count' => fn ($query) => $query
                ->where('moderation_status', 'approved')
                ->where('category', 'recommendation'),
        ]);
        $proposal->setAttribute(
            'recommendation_votes_count',
            $proposal->status === 'published'
                ? DB::table('comment_votes')
                    ->join('public_comments', 'public_comments.id', '=', 'comment_votes.public_comment_id')
                    ->where('public_comments.proposal_id', $proposal->id)
                    ->where('public_comments.category', 'recommendation')
                    ->where('public_comments.moderation_status', 'approved')
                    ->whereNull('public_comments.deleted_at')
                    ->count()
                : 0,
        );

        return response()->json(['data' => $this->proposalPayload($proposal)]);
    }

    public function budgetBenchmark(
        Proposal $proposal,
        CabuyaoBudgetAnalysisService $analysis,
    ): JsonResponse {
        abort_unless($proposal->status === 'published', 404);

        return response()->json([
            'data' => $analysis->publicBenchmark($proposal),
        ]);
    }

    public function comments(Request $request, Proposal $proposal): JsonResponse
    {
        abort_unless($proposal->status === 'published', 404);

        $filters = $request->validate([
            'category' => ['sometimes', 'string', 'in:concern,recommendation,question,other'],
            'sort' => ['sometimes', 'string', 'in:top,newest,oldest'],
        ]);
        $citizen = Auth::guard('sanctum')->user();
        if ($citizen?->role !== 'citizen' || $citizen->email_verified_at === null) {
            $citizen = null;
        }

        $comments = $proposal->comments()
            ->approved()
            ->when(
                isset($filters['category']),
                fn (Builder $query) => $query->where('category', $filters['category']),
            )
            ->with('user:id,name')
            ->withCount('votes')
            ->when(
                $citizen !== null,
                fn (Builder $query) => $query->withCount([
                    'votes as current_user_vote_count' => fn ($votes) => $votes->where('user_id', $citizen->id),
                ]),
            )
            ->when(
                ($filters['sort'] ?? 'top') === 'top',
                fn (Builder $query) => $query->orderByDesc('votes_count')->orderByDesc('created_at'),
            )
            ->when(
                ($filters['sort'] ?? null) === 'newest',
                fn (Builder $query) => $query->orderByDesc('created_at'),
            )
            ->when(
                ($filters['sort'] ?? null) === 'oldest',
                fn (Builder $query) => $query->orderBy('created_at'),
            )
            ->paginate(25);

        $comments->getCollection()->transform(fn (PublicComment $comment) => [
            'id' => $comment->id,
            'category' => $comment->category,
            'description' => $comment->description,
            'author_name' => $comment->user?->name ?? 'Community member',
            'is_mine' => $citizen !== null ? $comment->user_id === $citizen->id : null,
            'has_voted' => $citizen !== null ? (bool) $comment->current_user_vote_count : null,
            'location' => $comment->location,
            'latitude' => $comment->latitude,
            'longitude' => $comment->longitude,
            'image_url' => $comment->image_path
                ? route('public-comments.image', ['comment' => $comment->id])
                : null,
            'votes_count' => $comment->votes_count,
            'created_at' => $comment->created_at,
        ]);

        return response()->json($comments);
    }

    public function commentImage(PublicComment $comment): StreamedResponse
    {
        abort_unless(
            $comment->moderation_status === 'approved' && $comment->image_path !== null,
            404,
        );

        abort_unless(Storage::disk('local')->exists($comment->image_path), 404);

        $disk = Storage::disk('local');

        return response()->stream(function () use ($disk, $comment) {
            $stream = $disk->readStream($comment->image_path);

            if ($stream === false) {
                abort(404);
            }

            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => $disk->mimeType($comment->image_path),
            'Content-Disposition' => 'inline',
        ]);
    }

    private function proposalPayload(Proposal $proposal): array
    {
        $isPublished = $proposal->status === 'published';

        return [
            'id' => $proposal->id,
            'title' => $proposal->title,
            'project_type' => $proposal->project_type,
            'justification' => $proposal->justification,
            'objectives' => $proposal->objectives,
            'location' => $proposal->location,
            'region' => $proposal->region,
            'latitude' => $proposal->latitude,
            'longitude' => $proposal->longitude,
            'estimated_cost_php' => $proposal->estimated_cost_php,
            'funding_source' => $proposal->funding_source,
            'beneficiary_count' => $proposal->beneficiary_count,
            'project_start_date' => $proposal->project_start_date,
            'project_end_date' => $proposal->project_end_date,
            'corridor_start_latitude' => $proposal->corridor_start_latitude,
            'corridor_start_longitude' => $proposal->corridor_start_longitude,
            'corridor_end_latitude' => $proposal->corridor_end_latitude,
            'corridor_end_longitude' => $proposal->corridor_end_longitude,
            'corridor_length_m' => $proposal->corridor_length_m,
            'unit_cost_php' => $proposal->estimated_cost_php !== null
                && $proposal->corridor_length_m !== null
                && (float) $proposal->corridor_length_m > 0
                ? round((float) $proposal->estimated_cost_php / (float) $proposal->corridor_length_m, 2)
                : null,
            'feedback_start' => $proposal->feedback_start,
            'feedback_deadline' => $proposal->feedback_deadline,
            'consultation_status' => $proposal->consultationStatus(),
            'portal_status' => $this->portalStatus($proposal),
            'is_for_revision' => $isPublished && $this->isForRevision($proposal),
            'approved_recommendations_count' => $isPublished ? ($proposal->approved_recommendations_count ?? 0) : 0,
            'recommendation_votes_count' => $isPublished ? (int) ($proposal->recommendation_votes_count ?? 0) : 0,
            'published_at' => $isPublished ? $proposal->published_at : null,
        ];
    }

    private function applyStatusFilter(Builder $query, string $status): Builder
    {
        return match ($status) {
            'public_review' => $query
                ->where('status', 'published')
                ->whereNotNull('feedback_start')
                ->where('feedback_start', '<=', now())
                ->where('feedback_deadline', '>=', now()),
            'upcoming' => $query->where('status', 'published')->where('feedback_start', '>', now()),
            'expired' => $query
                ->where('status', 'published')
                ->whereNotNull('feedback_deadline')
                ->where('feedback_deadline', '<', now())
                ->whereDoesntHave('latestLegislativeReview', fn (Builder $review) => $review
                    ->whereIn('status', ['enacted', 'rejected'])),
            'for_revision' => $query
                ->where('status', 'published')
                ->where(function (Builder $proposals): void {
                    $proposals->where('technical_review_status', Proposal::TECHNICAL_REVIEW_FOR_REVISION)
                        ->orWhereHas('latestLegislativeReview', fn (Builder $review) => $review
                            ->where('status', 'for_revision'));
                }),
            'enacted', 'rejected' => $query
                ->where('status', 'published')
                ->whereHas(
                    'latestLegislativeReview',
                    fn (Builder $review) => $review->where('status', $status),
                ),
        };
    }

    private function portalStatus(Proposal $proposal): string
    {
        if ($proposal->status === 'draft') {
            return 'draft';
        }

        $legislativeStatus = $proposal->latestLegislativeReview?->status;
        if (in_array($legislativeStatus, ['enacted', 'rejected'], true)) {
            return $legislativeStatus;
        }

        return match ($proposal->consultationStatus()) {
            'open' => 'public_review',
            'upcoming' => 'upcoming',
            default => 'expired',
        };
    }

    private function isForRevision(Proposal $proposal): bool
    {
        return $proposal->technical_review_status === Proposal::TECHNICAL_REVIEW_FOR_REVISION
            || $proposal->latestLegislativeReview?->status === 'for_revision';
    }
}
