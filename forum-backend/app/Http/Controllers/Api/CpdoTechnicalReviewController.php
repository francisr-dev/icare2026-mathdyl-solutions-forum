<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Proposal;
use App\Models\TechnicalReviewRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CpdoTechnicalReviewController extends Controller
{
    public function returnedProposals(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'string', 'max:200'],
            'status' => ['sometimes', 'string', 'in:for_revision'],
            'date_from' => ['sometimes', 'date'],
            'date_to' => ['sometimes', 'date', 'after_or_equal:date_from'],
        ]);

        $proposals = Proposal::query()
            ->where('technical_review_status', Proposal::TECHNICAL_REVIEW_FOR_REVISION)
            ->with('latestTechnicalReview')
            ->when(
                isset($filters['search']),
                fn (Builder $query) => $query->where('title', 'like', '%'.$filters['search'].'%'),
            )
            ->when(
                isset($filters['date_from']),
                fn (Builder $query) => $query->whereHas(
                    'latestTechnicalReview',
                    fn (Builder $review) => $review->whereDate('reviewed_at', '>=', $filters['date_from']),
                ),
            )
            ->when(
                isset($filters['date_to']),
                fn (Builder $query) => $query->whereHas(
                    'latestTechnicalReview',
                    fn (Builder $review) => $review->whereDate('reviewed_at', '<=', $filters['date_to']),
                ),
            )
            ->latest('updated_at')
            ->paginate(25);

        $proposals->getCollection()->transform(fn (Proposal $proposal) => [
            'proposal' => $proposal,
            'latest_technical_review' => $proposal->latestTechnicalReview,
        ]);

        return response()->json($proposals);
    }

    public function submit(Request $request, Proposal $proposal): JsonResponse
    {
        $submitted = DB::transaction(function () use ($request, $proposal): TechnicalReviewRecord {
            $lockedProposal = Proposal::query()->lockForUpdate()->findOrFail($proposal->id);
            abort_unless($lockedProposal->status === 'published', 409, 'Only published proposals can be submitted for technical review.');

            $currentState = $lockedProposal->technical_review_status;
            $returnedFromLegislative = $lockedProposal->latestLegislativeReview()->value('status')
                === 'for_revision';
            abort_unless(
                in_array($currentState, [
                    Proposal::TECHNICAL_REVIEW_NOT_SUBMITTED,
                    Proposal::TECHNICAL_REVIEW_FOR_REVISION,
                ], true) || $returnedFromLegislative,
                409,
                'This proposal is not ready for a new technical review submission.',
            );

            $latestVersion = $lockedProposal->versions()->latest('version')->first();
            abort_unless($latestVersion !== null, 409, 'Publish a versioned proposal before technical review submission.');

            $previousRound = $lockedProposal->latestTechnicalReview()->first();
            if (
                $currentState === Proposal::TECHNICAL_REVIEW_FOR_REVISION
                || $returnedFromLegislative
            ) {
                abort_unless(
                    $previousRound !== null && $previousRound->proposal_version_id !== $latestVersion->id,
                    409,
                    'Revise the proposal before resubmitting it for technical review.',
                );
            }

            $nextRound = ((int) $lockedProposal->technicalReviews()
                ->whereNotNull('review_round')
                ->max('review_round')) + 1;

            $review = $lockedProposal->technicalReviews()->create([
                'proposal_version_id' => $latestVersion->id,
                'submitted_by' => $request->user()->id,
                'review_round' => $nextRound,
                'office_name' => 'Technical Review',
                'review_status' => TechnicalReviewRecord::STATUS_PENDING,
            ]);

            $lockedProposal->forceFill([
                'technical_review_status' => Proposal::TECHNICAL_REVIEW_PENDING,
            ])->save();

            return $review;
        });

        return response()->json([
            'data' => [
                'id' => $submitted->id,
                'proposal_id' => $submitted->proposal_id,
                'proposal_version_id' => $submitted->proposal_version_id,
                'review_round' => $submitted->review_round,
                'review_status' => $submitted->review_status,
            ],
        ], 201);
    }
}
