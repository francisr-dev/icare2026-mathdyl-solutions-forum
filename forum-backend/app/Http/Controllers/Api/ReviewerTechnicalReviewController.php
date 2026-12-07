<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LegislativeReviewRecord;
use App\Models\Proposal;
use App\Models\ProposalAttachment;
use App\Models\TechnicalReviewAttachment;
use App\Models\TechnicalReviewRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ReviewerTechnicalReviewController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'string', 'max:200'],
            'status' => ['sometimes', 'string', 'in:pending,under_review,needs_revision,reviewed'],
            'review_phase' => ['sometimes', 'string', 'in:initial,refinement'],
            'date_from' => ['sometimes', 'date'],
            'date_to' => ['sometimes', 'date', 'after_or_equal:date_from'],
        ]);

        $reviews = TechnicalReviewRecord::query()
            ->whereNotNull('review_round')
            ->whereIn('review_status', isset($filters['status'])
                ? [$filters['status']]
                : [TechnicalReviewRecord::STATUS_PENDING, TechnicalReviewRecord::STATUS_UNDER_REVIEW])
            ->when(
                isset($filters['search']),
                fn (Builder $query) => $query->whereHas(
                    'proposal',
                    fn (Builder $proposalQuery) => $proposalQuery
                        ->where('title', 'like', '%'.$filters['search'].'%'),
                ),
            )
            ->when(
                isset($filters['review_phase']),
                fn (Builder $query) => $filters['review_phase'] === 'initial'
                    ? $query->where('review_round', 1)
                    : $query->where('review_round', '>', 1),
            )
            ->when(
                isset($filters['date_from']),
                fn (Builder $query) => $query->whereDate('created_at', '>=', $filters['date_from']),
            )
            ->when(
                isset($filters['date_to']),
                fn (Builder $query) => $query->whereDate('created_at', '<=', $filters['date_to']),
            )
            ->with(['proposal', 'proposalVersion', 'submitter'])
            ->orderByRaw('CASE WHEN review_status = ? THEN 0 ELSE 1 END', [
                TechnicalReviewRecord::STATUS_PENDING,
            ])
            ->latest()
            ->paginate(25)
            ->withQueryString();

        $reviews->getCollection()->transform(
            fn (TechnicalReviewRecord $review) => $this->reviewPayload($review, $request->user()->id),
        );

        return response()->json($reviews);
    }

    public function show(Request $request, TechnicalReviewRecord $review): JsonResponse
    {
        abort_unless($review->review_round !== null, 404);

        $review->load(['proposal', 'proposalVersion', 'submitter', 'attachments']);

        return response()->json([
            'data' => $this->reviewPayload($review, $request->user()->id, includeHistory: true),
        ]);
    }

    public function claim(Request $request, TechnicalReviewRecord $review): JsonResponse
    {
        $claimed = DB::transaction(function () use ($request, $review): TechnicalReviewRecord {
            $lockedReview = TechnicalReviewRecord::query()->lockForUpdate()->findOrFail($review->id);
            abort_unless($lockedReview->review_round !== null, 404);
            abort_unless(
                in_array($lockedReview->review_status, [
                    TechnicalReviewRecord::STATUS_PENDING,
                    TechnicalReviewRecord::STATUS_UNDER_REVIEW,
                ], true),
                409,
                'This technical review is no longer available.',
            );

            if (
                $lockedReview->review_status === TechnicalReviewRecord::STATUS_UNDER_REVIEW
                && $lockedReview->reviewer_id !== $request->user()->id
            ) {
                abort(409, 'This technical review has already been claimed by another reviewer.');
            }

            $proposal = Proposal::query()->lockForUpdate()->findOrFail($lockedReview->proposal_id);
            abort_unless(
                in_array($proposal->technical_review_status, [
                    Proposal::TECHNICAL_REVIEW_PENDING,
                    Proposal::TECHNICAL_REVIEW_UNDER_REVIEW,
                ], true),
                409,
                'The proposal is not currently awaiting technical review.',
            );

            $lockedReview->forceFill([
                'review_status' => TechnicalReviewRecord::STATUS_UNDER_REVIEW,
                'reviewer_id' => $request->user()->id,
            ])->save();
            $proposal->forceFill([
                'technical_review_status' => Proposal::TECHNICAL_REVIEW_UNDER_REVIEW,
            ])->save();

            return $lockedReview;
        });

        return response()->json([
            'data' => [
                'id' => $claimed->id,
                'proposal_id' => $claimed->proposal_id,
                'review_round' => $claimed->review_round,
                'review_status' => $claimed->review_status,
            ],
        ]);
    }

    public function submitAssessment(Request $request, TechnicalReviewRecord $review): JsonResponse
    {
        if (! $request->exists('engineering_notes') && $request->exists('comments')) {
            $request->merge(['engineering_notes' => $request->input('comments')]);
        }

        $data = $request->validate([
            'office_name' => ['nullable', 'string', 'max:160'],
            'observations' => ['nullable', 'string', 'max:10000'],
            'requirements' => ['nullable', 'string', 'max:10000'],
            'constraints' => ['nullable', 'string', 'max:10000'],
            'recommendation' => ['nullable', 'string', 'max:10000'],
            'suggested_cost_php' => ['nullable', 'numeric', 'min:0'],
            'comments' => ['nullable', 'string', 'max:10000'],
            'engineering_notes' => ['required', 'string', 'max:10000'],
            'geotagged_survey_validated' => ['required', 'boolean'],
            'soil_bearing_test_kpa' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'soil_bearing_test_status' => ['nullable', 'string', 'in:pending,passed,needs_retest'],
            'hydraulic_flow_m3_s' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'right_of_way_status' => ['nullable', 'string', 'in:clear,pending,not_applicable,needs_revision,blocked'],
            'denr_ecc_status' => ['nullable', 'string', 'in:clear,pending,not_applicable,needs_revision'],
            'technical_feasibility_score' => ['nullable', 'integer', 'between:0,100'],
            'decision' => ['required', 'string', 'in:validated,for_revision'],
            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*' => ['file', 'mimes:pdf,doc,docx,xls,xlsx,csv,jpg,jpeg,png', 'max:20480'],
            'assessment_document' => ['nullable', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:20480'],
            'cost_plan_document' => ['nullable', 'file', 'mimes:pdf,xls,xlsx', 'max:20480'],
        ]);

        $attachmentFiles = $data['attachments'] ?? [];
        $data['engineering_notes'] = $data['comments'] ?? $data['engineering_notes'] ?? null;
        unset($data['attachments'], $data['comments']);
        $storedPaths = [];
        $storedAttachments = [];
        try {
            $assessmentPath = isset($data['assessment_document'])
                ? $data['assessment_document']->store('technical-review-documents', 'local')
                : null;
            if ($assessmentPath === false) {
                throw new RuntimeException('The technical assessment document could not be stored.');
            }
            if ($assessmentPath !== null) {
                $storedPaths[] = $assessmentPath;
            }

            $costPlanPath = isset($data['cost_plan_document'])
                ? $data['cost_plan_document']->store('technical-review-cost-plans', 'local')
                : null;
            if ($costPlanPath === false) {
                throw new RuntimeException('The technical cost-plan document could not be stored.');
            }
            if ($costPlanPath !== null) {
                $storedPaths[] = $costPlanPath;
            }

            foreach ($attachmentFiles as $file) {
                $path = $file->store('technical-review-attachments', 'local');
                if ($path === false) {
                    throw new RuntimeException('A technical review attachment could not be stored.');
                }
                $storedPaths[] = $path;
                $storedAttachments[] = [
                    'original_name' => $file->getClientOriginalName(),
                    'storage_path' => $path,
                    'mime_type' => $file->getMimeType(),
                    'file_size' => $file->getSize(),
                ];
            }

            unset($data['assessment_document'], $data['cost_plan_document']);
            $updatedReview = DB::transaction(function () use (
                $request,
                $review,
                $data,
                $assessmentPath,
                $costPlanPath,
                $storedAttachments,
            ): TechnicalReviewRecord {
                $lockedReview = TechnicalReviewRecord::query()->lockForUpdate()->findOrFail($review->id);
                abort_unless(
                    $lockedReview->review_status === TechnicalReviewRecord::STATUS_UNDER_REVIEW
                        && $lockedReview->reviewer_id === $request->user()->id,
                    409,
                    'Claim this technical review before submitting an assessment.',
                );

                $proposal = Proposal::query()->lockForUpdate()->findOrFail($lockedReview->proposal_id);
                abort_unless(
                    $proposal->technical_review_status === Proposal::TECHNICAL_REVIEW_UNDER_REVIEW
                        && $proposal->latestTechnicalReview()->first()?->id === $lockedReview->id,
                    409,
                    'This review round is no longer active.',
                );

                $decision = $data['decision'];
                $lockedReview->forceFill([
                    ...$data,
                    'office_name' => $data['office_name'] ?? $lockedReview->office_name ?? 'DPWH District Engineering Office',
                    'review_status' => $decision === TechnicalReviewRecord::DECISION_VALIDATED
                        ? TechnicalReviewRecord::STATUS_REVIEWED
                        : TechnicalReviewRecord::STATUS_NEEDS_REVISION,
                    'document_path' => $assessmentPath ?? $lockedReview->document_path,
                    'cost_plan_document_path' => $costPlanPath ?? $lockedReview->cost_plan_document_path,
                    'reviewed_at' => now(),
                ])->save();
                foreach ($storedAttachments as $attachment) {
                    $lockedReview->attachments()->create($attachment);
                }
                $proposal->forceFill([
                    'technical_review_status' => $decision === TechnicalReviewRecord::DECISION_VALIDATED
                        ? Proposal::TECHNICAL_REVIEW_VALIDATED
                        : Proposal::TECHNICAL_REVIEW_FOR_REVISION,
                ])->save();

                if ($decision === TechnicalReviewRecord::DECISION_VALIDATED) {
                    LegislativeReviewRecord::query()->create([
                        'proposal_id' => $proposal->id,
                        'proposal_version_id' => $lockedReview->proposal_version_id,
                        'technical_review_record_id' => $lockedReview->id,
                    ]);
                }

                return $lockedReview->fresh(['proposal', 'proposalVersion', 'submitter', 'attachments']);
            });
        } catch (Throwable $exception) {
            foreach ($storedPaths as $path) {
                if (! Storage::disk('local')->delete($path)) {
                    Log::error('Temporary technical review upload could not be removed.', [
                        'review_id' => $review->id,
                        'file_path' => $path,
                    ]);
                }
            }

            throw $exception;
        }

        return response()->json([
            'data' => $this->reviewPayload($updatedReview, $request->user()->id, includeHistory: true),
        ]);
    }

    public function document(TechnicalReviewRecord $review, string $kind): StreamedResponse
    {
        abort_unless($review->review_round !== null, 404);

        $path = match ($kind) {
            'assessment' => $review->document_path,
            'cost-plan' => $review->cost_plan_document_path,
            default => null,
        };
        abort_unless($path !== null && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }

    public function attachment(
        TechnicalReviewRecord $review,
        TechnicalReviewAttachment $attachment,
    ): StreamedResponse {
        abort_unless(
            $attachment->technical_review_record_id === $review->id
                && Storage::disk('local')->exists($attachment->storage_path),
            404,
        );

        return Storage::disk('local')->response($attachment->storage_path, $attachment->original_name);
    }

    public function proposalAttachment(
        TechnicalReviewRecord $review,
        ProposalAttachment $attachment,
    ): StreamedResponse {
        $versionSnapshot = $review->proposalVersion?->snapshot ?? [];
        $versionAttachmentIds = collect($versionSnapshot['attachments'] ?? [])
            ->pluck('id');

        abort_unless(
            $attachment->proposal_id === $review->proposal_id
                && $versionAttachmentIds->contains($attachment->id)
                && Storage::disk('local')->exists($attachment->storage_path),
            404,
        );

        return Storage::disk('local')->response($attachment->storage_path, $attachment->original_name);
    }

    private function reviewPayload(
        TechnicalReviewRecord $review,
        int $requesterId,
        bool $includeHistory = false,
    ): array {
        $payload = [
            'id' => $review->id,
            'proposal_id' => $review->proposal_id,
            'proposal_title' => $review->proposal->title,
            'proposal_region' => $review->proposal->region,
            'proposal_location' => $review->proposal->location,
            'proposal_snapshot' => $review->proposalVersion?->snapshot,
            'proposal_version_id' => $review->proposal_version_id,
            'review_round' => $review->review_round,
            'review_status' => $review->review_status,
            'decision' => $review->decision,
            'submitted_by' => $review->submitted_by,
            'submitted_at' => $review->created_at,
            'reviewer_id' => $review->reviewer_id,
            'is_assigned_to_current_user' => $review->review_status === TechnicalReviewRecord::STATUS_UNDER_REVIEW
                && (int) $review->reviewer_id === $requesterId,
            'office_name' => $review->office_name,
            'observations' => $review->observations,
            'requirements' => $review->requirements,
            'constraints' => $review->constraints,
            'recommendation' => $review->recommendation,
            'suggested_cost_php' => $review->suggested_cost_php,
            'geotagged_survey_validated' => $review->geotagged_survey_validated,
            'soil_bearing_test_kpa' => $review->soil_bearing_test_kpa,
            'soil_bearing_test_status' => $review->soil_bearing_test_status,
            'hydraulic_flow_m3_s' => $review->hydraulic_flow_m3_s,
            'right_of_way_status' => $review->right_of_way_status,
            'denr_ecc_status' => $review->denr_ecc_status,
            'technical_feasibility_score' => $review->technical_feasibility_score,
            'comments' => $review->engineering_notes,
            'engineering_notes' => $review->engineering_notes,
            'assessment_document_url' => $review->document_path
                ? route('reviewer-technical-reviews.document', [
                    'review' => $review->id,
                    'kind' => 'assessment',
                ])
                : null,
            'cost_plan_document_url' => $review->cost_plan_document_path
                ? route('reviewer-technical-reviews.document', [
                    'review' => $review->id,
                    'kind' => 'cost-plan',
                ])
                : null,
            'reviewed_at' => $review->reviewed_at,
        ];

        if ($includeHistory) {
            $proposalSnapshot = $review->proposalVersion?->snapshot ?? [];
            $proposalAttachments = collect($proposalSnapshot['attachments'] ?? [])
                ->map(fn (array $attachment) => [
                    'id' => 'proposal-'.$attachment['id'],
                    'original_name' => $attachment['original_name'],
                    'file_size' => $attachment['file_size'],
                    'download_path' => '/reviewer/technical-reviews/'.$review->id
                        .'/proposal-attachments/'.$attachment['id'],
                ]);
            $reviewAttachments = $review->attachments
                ->map(fn (TechnicalReviewAttachment $attachment) => [
                    'id' => 'review-'.$attachment->id,
                    'original_name' => $attachment->original_name,
                    'file_size' => $attachment->file_size,
                    'download_path' => '/reviewer/technical-reviews/'.$review->id
                        .'/attachments/'.$attachment->id,
                ]);
            $legacyAttachments = collect([
                ['kind' => 'assessment', 'path' => $review->document_path, 'label' => 'Assessment report'],
                ['kind' => 'cost-plan', 'path' => $review->cost_plan_document_path, 'label' => 'Cost plan / DUPA'],
            ])
                ->filter(fn (array $file) => $file['path'] !== null)
                ->map(fn (array $file) => [
                    'id' => 'legacy-'.$file['kind'],
                    'original_name' => $file['label'],
                    'file_size' => null,
                    'download_path' => '/reviewer/technical-reviews/'.$review->id
                        .'/documents/'.$file['kind'],
                ]);
            $payload['attachments'] = $proposalAttachments
                ->concat($reviewAttachments)
                ->concat($legacyAttachments)
                ->values();
            $payload['proposal_versions'] = $review->proposal->versions()
                ->latest('version')
                ->get(['id', 'version', 'snapshot', 'created_at'])
                ->map(fn ($version) => [
                    'id' => $version->id,
                    'version' => $version->version,
                    'snapshot' => $version->snapshot,
                    'created_at' => $version->created_at,
                ])
                ->values();
        }

        return $payload;
    }
}
