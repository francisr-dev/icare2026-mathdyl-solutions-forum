<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LegislativeReviewRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CpdoLegislativeReviewController extends Controller
{
    public function returnedProposals(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'string', 'max:200'],
            'status' => ['sometimes', 'string', 'in:for_revision'],
            'date_from' => ['sometimes', 'date'],
            'date_to' => ['sometimes', 'date', 'after_or_equal:date_from'],
        ]);

        $latestReviewIds = DB::table('legislative_review_records')
            ->selectRaw('MAX(id)')
            ->groupBy('proposal_id');

        $reviews = LegislativeReviewRecord::query()
            ->whereIn('id', $latestReviewIds)
            ->where('status', LegislativeReviewRecord::STATUS_FOR_REVISION)
            ->with(['proposal', 'proposalVersion', 'technicalReview'])
            ->when(
                isset($filters['search']),
                fn (Builder $query) => $query->whereHas(
                    'proposal',
                    fn (Builder $proposal) => $proposal
                        ->where('title', 'like', '%'.$filters['search'].'%'),
                ),
            )
            ->when(
                isset($filters['date_from']),
                fn (Builder $query) => $query->whereDate('decided_at', '>=', $filters['date_from']),
            )
            ->when(
                isset($filters['date_to']),
                fn (Builder $query) => $query->whereDate('decided_at', '<=', $filters['date_to']),
            )
            ->latest('updated_at')
            ->paginate(25)
            ->withQueryString();

        $reviews->getCollection()->transform(fn (LegislativeReviewRecord $review) => [
            'proposal' => $review->proposal,
            'legislative_review' => $review,
            'proposal_snapshot' => $review->proposalVersion?->snapshot,
            'technical_review' => $review->technicalReview,
        ]);

        return response()->json($reviews);
    }
}
