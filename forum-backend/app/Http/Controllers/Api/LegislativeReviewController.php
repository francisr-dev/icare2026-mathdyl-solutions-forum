<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LegislativeReviewRecord;
use App\Models\PublicComment;
use App\Models\TechnicalReviewAttachment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LegislativeReviewController extends Controller
{
    public function summary(): JsonResponse
    {
        $counts = LegislativeReviewRecord::query()
            ->select('status')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status');
        $statuses = [
            LegislativeReviewRecord::STATUS_CITY_COUNCIL_REVIEW,
            LegislativeReviewRecord::STATUS_REJECTED,
            LegislativeReviewRecord::STATUS_FOR_REVISION,
            LegislativeReviewRecord::STATUS_ENACTED,
        ];
        $byStatus = collect($statuses)
            ->mapWithKeys(fn (string $status) => [$status => (int) $counts->get($status, 0)]);

        return response()->json([
            'data' => [
                'total' => $byStatus->sum(),
                'by_status' => $byStatus,
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => [
                'sometimes',
                'string',
                'in:city_council_review,rejected,for_revision,enacted',
            ],
            'search' => ['sometimes', 'string', 'max:200'],
            'date_from' => ['sometimes', 'date'],
            'date_to' => ['sometimes', 'date', 'after_or_equal:date_from'],
        ]);

        $reviews = $this->withPublicAuditCounts(LegislativeReviewRecord::query())
            ->with([
                'proposal.concernAnalysis',
                'proposalVersion',
                'technicalReview.reviewer',
                'technicalReview.attachments',
                'decider',
            ])
            ->when(
                isset($filters['status']),
                fn ($query) => $query->where('status', $filters['status']),
            )
            ->when(
                isset($filters['search']),
                fn ($query) => $query->whereHas(
                    'proposal',
                    fn ($proposalQuery) => $proposalQuery->where('title', 'like', '%'.$filters['search'].'%'),
                ),
            )
            ->when(
                isset($filters['date_from']),
                fn ($query) => $query->whereDate('created_at', '>=', $filters['date_from']),
            )
            ->when(
                isset($filters['date_to']),
                fn ($query) => $query->whereDate('created_at', '<=', $filters['date_to']),
            )
            ->latest('created_at')
            ->paginate(25)
            ->withQueryString();

        $reviews->getCollection()->transform(
            fn (LegislativeReviewRecord $review) => $this->reviewPayload($review),
        );

        return response()->json($reviews);
    }

    public function show(LegislativeReviewRecord $review): JsonResponse
    {
        $review = $this->withPublicAuditCounts(LegislativeReviewRecord::query())
            ->with([
                'proposal.concernAnalysis',
                'proposalVersion',
                'technicalReview.reviewer',
                'technicalReview.attachments',
                'decider',
            ])
            ->findOrFail($review->id);

        return response()->json(['data' => $this->reviewPayload($review, includeCategoryBreakdown: true)]);
    }

    public function decide(Request $request, LegislativeReviewRecord $review): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'string', 'in:rejected,for_revision,enacted'],
            'decision_reason' => ['required', 'string', 'max:10000'],
            'ordinance_number' => [
                'required_if:decision,enacted',
                'nullable',
                'string',
                'max:64',
                Rule::unique('legislative_review_records', 'ordinance_number')->ignore($review->id),
            ],
            'implementation_budget_php' => ['required_if:decision,enacted', 'nullable', 'numeric', 'min:0'],
            'implementation_start_date' => ['required_if:decision,enacted', 'nullable', 'date'],
            'implementation_end_date' => [
                'required_if:decision,enacted',
                'nullable',
                'date',
                'after_or_equal:implementation_start_date',
            ],
        ]);

        $updatedId = DB::transaction(function () use ($data, $request, $review): int {
            $lockedReview = LegislativeReviewRecord::query()->lockForUpdate()->findOrFail($review->id);
            abort_unless(
                $lockedReview->status === LegislativeReviewRecord::STATUS_CITY_COUNCIL_REVIEW,
                409,
                'This legislative review has already been decided.',
            );

            $decision = $data['decision'];
            if (
                $decision === LegislativeReviewRecord::STATUS_ENACTED
                && ! $lockedReview->hasPassingComplianceFindings()
            ) {
                throw ValidationException::withMessages([
                    'decision' => [
                        'Enactment requires passing fund-cap and CLUP findings, a commitment within the approved cap, and passed geotag, soil, ROW, and DENR checks.',
                    ],
                ]);
            }

            $lockedReview->forceFill([
                'decision_reason' => $data['decision_reason'],
                ...($decision === LegislativeReviewRecord::STATUS_ENACTED ? [
                    'ordinance_number' => $data['ordinance_number'],
                    'implementation_budget_php' => $data['implementation_budget_php'],
                    'implementation_start_date' => $data['implementation_start_date'],
                    'implementation_end_date' => $data['implementation_end_date'],
                ] : []),
                'status' => $decision,
                'decided_by' => $request->user()->id,
                'decided_at' => now(),
            ])->save();

            return $lockedReview->id;
        });

        $updated = $this->withPublicAuditCounts(LegislativeReviewRecord::query())
            ->with([
                'proposal.concernAnalysis',
                'proposalVersion',
                'technicalReview.reviewer',
                'technicalReview.attachments',
                'decider',
            ])
            ->findOrFail($updatedId);

        return response()->json([
            'data' => $this->reviewPayload($updated, includeCategoryBreakdown: true),
        ]);
    }

    public function technicalDocument(
        LegislativeReviewRecord $review,
        string $kind,
    ): StreamedResponse {
        $technicalReview = $review->technicalReview;
        $path = match ($kind) {
            'assessment' => $technicalReview->document_path,
            'cost-plan' => $technicalReview->cost_plan_document_path,
            default => null,
        };
        abort_unless($path !== null && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }

    public function technicalAttachment(
        LegislativeReviewRecord $review,
        TechnicalReviewAttachment $attachment,
    ): StreamedResponse {
        abort_unless(
            $attachment->technical_review_record_id === $review->technical_review_record_id
                && Storage::disk('local')->exists($attachment->storage_path),
            404,
        );

        return Storage::disk('local')->download(
            $attachment->storage_path,
            $attachment->original_name,
            ['Content-Type' => $attachment->mime_type ?? 'application/octet-stream'],
        );
    }

    private function reviewPayload(
        LegislativeReviewRecord $review,
        bool $includeCategoryBreakdown = false,
    ): array {
        $proposal = $review->proposal;
        $technicalReview = $review->technicalReview;

        $publicAudit = [
            'approved_comments_count' => (int) $review->approved_comments_count,
            'verified_upvotes' => (int) $review->verified_upvotes,
        ];
        if ($includeCategoryBreakdown) {
            $publicAudit['comments_by_category'] = PublicComment::query()
                ->where('proposal_id', $review->proposal_id)
                ->approved()
                ->select('category', DB::raw('COUNT(*) as comments_count'))
                ->groupBy('category')
                ->orderBy('category')
                ->get();
        }

        $analysis = $proposal->concernAnalysis;
        $publicAudit['concern_analysis'] = $analysis ? [
            'status' => $analysis->status,
            'summary' => $analysis->summary,
            'themes' => $analysis->themes,
            'provider_model' => $analysis->provider_model,
            'source_comment_count' => $analysis->source_comment_count,
            'completed_at' => $analysis->completed_at,
        ] : null;

        return [
            'id' => $review->id,
            'status' => $review->status,
            'created_at' => $review->created_at,
            'decided_at' => $review->decided_at,
            'decided_by' => $review->decider ? [
                'id' => $review->decider->id,
                'name' => $review->decider->name,
            ] : null,
            'decision_reason' => $review->decision_reason,
            'development_fund' => [
                'commitment_php' => $review->development_fund_commitment_php,
                'cap_php' => $review->development_fund_cap_php,
                'check' => $review->development_fund_check,
                'evidence' => $review->development_fund_evidence,
            ],
            'clup' => [
                'check' => $review->clup_check,
                'evidence' => $review->clup_evidence,
            ],
            'council_conditions' => $review->council_conditions,
            'enactment_details' => [
                'ordinance_number' => $review->ordinance_number,
                'implementation_budget_php' => $review->implementation_budget_php,
                'implementation_start_date' => $review->implementation_start_date?->toDateString(),
                'implementation_end_date' => $review->implementation_end_date?->toDateString(),
            ],
            'proposal' => [
                'id' => $proposal->id,
                'title' => $review->proposalVersion?->snapshot['title'] ?? $proposal->title,
                'region' => $review->proposalVersion?->snapshot['region'] ?? $proposal->region,
                'location' => $review->proposalVersion?->snapshot['location'] ?? $proposal->location,
                'proposal_version_id' => $review->proposal_version_id,
                'snapshot' => $review->proposalVersion?->snapshot,
            ],
            'public_audit' => $publicAudit,
            'technical_audit' => [
                'id' => $technicalReview->id,
                'review_round' => $technicalReview->review_round,
                'status' => $technicalReview->review_status,
                'decision' => $technicalReview->decision,
                'office_name' => $technicalReview->office_name,
                'reviewer' => $technicalReview->reviewer ? [
                    'id' => $technicalReview->reviewer->id,
                    'name' => $technicalReview->reviewer->name,
                ] : null,
                'observations' => $technicalReview->observations,
                'requirements' => $technicalReview->requirements,
                'constraints' => $technicalReview->constraints,
                'recommendation' => $technicalReview->recommendation,
                'suggested_cost_php' => $technicalReview->suggested_cost_php,
                'geotagged_survey_validated' => $technicalReview->geotagged_survey_validated,
                'soil_bearing_test_kpa' => $technicalReview->soil_bearing_test_kpa,
                'soil_bearing_test_status' => $technicalReview->soil_bearing_test_status,
                'hydraulic_flow_m3_s' => $technicalReview->hydraulic_flow_m3_s,
                'right_of_way_status' => $technicalReview->right_of_way_status,
                'denr_ecc_status' => $technicalReview->denr_ecc_status,
                'technical_feasibility_score' => $technicalReview->technical_feasibility_score,
                'comments' => $technicalReview->comments,
                'engineering_notes' => $technicalReview->engineering_notes,
                'attachments' => $technicalReview->attachments->map(fn (TechnicalReviewAttachment $attachment) => [
                    'id' => $attachment->id,
                    'original_name' => $attachment->original_name,
                    'file_size' => $attachment->file_size,
                    'download_url' => route('legislative-reviews.technical-attachment', [
                        'review' => $review->id,
                        'attachment' => $attachment->id,
                    ]),
                ])->values(),
                'reviewed_at' => $technicalReview->reviewed_at,
                'assessment_document_url' => $technicalReview->document_path
                    ? route('legislative-reviews.technical-document', [
                        'review' => $review->id,
                        'kind' => 'assessment',
                    ])
                    : null,
                'cost_plan_document_url' => $technicalReview->cost_plan_document_path
                    ? route('legislative-reviews.technical-document', [
                        'review' => $review->id,
                        'kind' => 'cost-plan',
                    ])
                    : null,
            ],
        ];
    }

    private function withPublicAuditCounts(Builder $query): Builder
    {
        return $query
            ->select('legislative_review_records.*')
            ->addSelect([
                'approved_comments_count' => PublicComment::query()
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('public_comments.proposal_id', 'legislative_review_records.proposal_id')
                    ->approved(),
                'verified_upvotes' => DB::table('comment_votes')
                    ->selectRaw('COUNT(*)')
                    ->join('public_comments', 'public_comments.id', '=', 'comment_votes.public_comment_id')
                    ->join('users', 'users.id', '=', 'comment_votes.user_id')
                    ->whereColumn('public_comments.proposal_id', 'legislative_review_records.proposal_id')
                    ->where('public_comments.category', 'recommendation')
                    ->where('public_comments.moderation_status', 'approved')
                    ->whereNull('public_comments.deleted_at')
                    ->where('users.role', 'citizen')
                    ->whereNotNull('users.email_verified_at'),
            ]);
    }
}
