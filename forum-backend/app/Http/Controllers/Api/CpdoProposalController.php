<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DpwhRegionYearMetric;
use App\Models\Proposal;
use App\Models\ProposalAttachment;
use App\Models\PublicComment;
use App\Models\TechnicalReviewAttachment;
use App\Models\TechnicalReviewRecord;
use App\Services\ProposalVersioningService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class CpdoProposalController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'string', 'max:200'],
            'status' => [
                'sometimes',
                'string',
                'in:draft,public_review,technical_review,for_revision,legislative_review,enacted,expired,rejected',
            ],
            'date_from' => ['sometimes', 'date'],
            'date_to' => ['sometimes', 'date', 'after_or_equal:date_from'],
        ]);

        $proposals = Proposal::query()
            ->with(['latestTechnicalReview', 'latestLegislativeReview'])
            ->when(
                isset($filters['search']),
                fn (Builder $query) => $query->where('title', 'like', '%'.$filters['search'].'%'),
            )
            ->when(
                isset($filters['status']),
                fn (Builder $query) => $this->applyWorkflowStatusFilter($query, $filters['status']),
            )
            ->when(
                isset($filters['date_from']),
                fn (Builder $query) => $query->whereDate('created_at', '>=', $filters['date_from']),
            )
            ->when(
                isset($filters['date_to']),
                fn (Builder $query) => $query->whereDate('created_at', '<=', $filters['date_to']),
            )
            ->latest('updated_at')
            ->paginate(25)
            ->withQueryString();

        $proposals->getCollection()->transform(fn (Proposal $proposal) => [
            'id' => $proposal->id,
            'dpwh_contract_id' => $proposal->dpwh_contract_id,
            'contractor' => $proposal->contractor,
            'infrastructure_year' => $proposal->infrastructure_year,
            'dpwh_city' => $proposal->dpwh_city,
            'dpwh_office' => $proposal->dpwh_office,
            'dpwh_program' => $proposal->dpwh_program,
            'approved_budget_php' => $proposal->approved_budget_php,
            'contract_cost_php' => $proposal->contract_cost_php,
            'progress_pct' => $proposal->progress_pct,
            'dpwh_status' => $proposal->dpwh_status,
            'title' => $proposal->title,
            'project_type' => $proposal->project_type,
            'location' => $proposal->location,
            'target_barangay' => $proposal->target_barangay,
            'estimated_cost_php' => $proposal->estimated_cost_php,
            'funding_source' => $proposal->funding_source,
            'proposal_status' => $proposal->status,
            'technical_review_status' => $proposal->technical_review_status,
            'legislative_review_status' => $proposal->latestLegislativeReview?->status,
            'portal_status' => $this->workflowStatus($proposal),
            'created_at' => $proposal->created_at,
            'updated_at' => $proposal->updated_at,
        ]);

        return response()->json($proposals);
    }

    public function store(Request $request, ProposalVersioningService $versioning): JsonResponse
    {
        $data = $request->validate($this->proposalRules());
        $attachments = $data['attachments'] ?? [];
        unset($data['attachments']);
        $data = $this->applyLockedCityLocation($data);
        $this->validateFeedbackWindow($data['feedback_start'] ?? null, $data['feedback_deadline'] ?? null);
        $this->validateProjectMetadata($data);

        $storedPaths = [];
        try {
            $proposal = DB::transaction(function () use ($data, $attachments, &$storedPaths, $request, $versioning): Proposal {
                $proposal = Proposal::create([
                    ...$data,
                    'created_by' => $request->user()->id,
                    'status' => 'draft',
                ]);

                $this->storeAttachments($proposal, $attachments, $storedPaths);
                $versioning->capture($proposal, $request->user());

                return $proposal->load('attachments');
            });
        } catch (Throwable $error) {
            Storage::disk('local')->delete($storedPaths);
            throw $error;
        }

        return response()->json(['data' => $proposal], 201);
    }

    public function update(
        Request $request,
        Proposal $proposal,
        ProposalVersioningService $versioning,
    ): JsonResponse {
        $data = $request->validate($this->proposalRules(partial: true));
        $attachments = $data['attachments'] ?? [];
        unset($data['attachments']);
        $data = $this->applyLockedCityLocation($data);
        $storedPaths = [];

        try {
            $updatedProposal = DB::transaction(function () use (
                $proposal,
                $data,
                $attachments,
                &$storedPaths,
                $request,
                $versioning,
            ): Proposal {
                $lockedProposal = Proposal::query()->lockForUpdate()->findOrFail($proposal->id);
                $isDraft = $lockedProposal->status === 'draft';
                $consultationClosed = $lockedProposal->status === 'published'
                    && $lockedProposal->feedback_deadline
                    && now()->gt($lockedProposal->feedback_deadline);
                $returnedForTechnicalRevision = $lockedProposal->status === 'published'
                    && $lockedProposal->technical_review_status === Proposal::TECHNICAL_REVIEW_FOR_REVISION;
                $returnedForLegislativeRevision = $lockedProposal->status === 'published'
                    && $lockedProposal->latestLegislativeReview()->value('status') === 'for_revision';
                abort_unless(
                    $isDraft || $consultationClosed || $returnedForTechnicalRevision || $returnedForLegislativeRevision,
                    409,
                    'Published proposals can only be refined after consultation closes or a review layer requests revision.',
                );

                if (
                    ! $isDraft
                    && (array_key_exists('feedback_start', $data) || array_key_exists('feedback_deadline', $data))
                ) {
                    throw ValidationException::withMessages([
                        'feedback_start' => ['Consultation dates cannot be changed after publication.'],
                    ]);
                }

                $feedbackStart = array_key_exists('feedback_start', $data)
                    ? $data['feedback_start']
                    : $lockedProposal->feedback_start;
                $feedbackDeadline = array_key_exists('feedback_deadline', $data)
                    ? $data['feedback_deadline']
                    : $lockedProposal->feedback_deadline;
                $this->validateFeedbackWindow($feedbackStart, $feedbackDeadline);
                $this->validateProjectMetadata($data, $lockedProposal);

                $lockedProposal->fill($data);
                $proposalChanged = $lockedProposal->isDirty();
                if ($proposalChanged) {
                    $lockedProposal->save();
                }

                $this->storeAttachments($lockedProposal, $attachments, $storedPaths);
                if ($proposalChanged || $attachments !== []) {
                    $versioning->capture($lockedProposal, $request->user());
                }

                return $lockedProposal->fresh()->load('attachments');
            });
        } catch (Throwable $error) {
            Storage::disk('local')->delete($storedPaths);
            throw $error;
        }

        return response()->json(['data' => $updatedProposal]);
    }

    public function publish(
        Request $request,
        Proposal $proposal,
        ProposalVersioningService $versioning,
    ): JsonResponse {
        $publishedProposal = DB::transaction(function () use ($proposal, $request, $versioning): Proposal {
            $lockedProposal = Proposal::query()->lockForUpdate()->findOrFail($proposal->id);
            abort_unless($lockedProposal->status === 'draft', 409, 'Only draft proposals can be published.');
            $this->validateFeedbackWindow(
                $lockedProposal->feedback_start,
                $lockedProposal->feedback_deadline,
                requireWindow: true,
            );
            if (Carbon::parse($lockedProposal->feedback_deadline)->lte(now())) {
                throw ValidationException::withMessages([
                    'feedback_deadline' => ['The feedback deadline must be in the future when publishing.'],
                ]);
            }

            $lockedProposal->forceFill([
                'status' => 'published',
                'published_at' => now(),
            ])->save();
            $versioning->capture($lockedProposal, $request->user());

            return $lockedProposal;
        });

        return response()->json(['data' => $publishedProposal->fresh()]);
    }

    public function workspace(Request $request, Proposal $proposal): JsonResponse
    {
        $proposal->load('attachments');
        $year = $request->validate([
            'fiscal_year' => ['sometimes', 'integer', 'between:2016,2026'],
        ])['fiscal_year'] ?? null;

        $comments = $proposal->comments()->approved();
        $feedbackByCategory = (clone $comments)
            ->select('category', DB::raw('COUNT(*) as comments_count'))
            ->groupBy('category')
            ->get();

        $feedbackSummary = [
            'approved_comments_count' => (clone $comments)->count(),
            'votes_count' => DB::table('comment_votes')
                ->join('public_comments', 'public_comments.id', '=', 'comment_votes.public_comment_id')
                ->where('public_comments.proposal_id', $proposal->id)
                ->where('public_comments.moderation_status', 'approved')
                ->whereNull('public_comments.deleted_at')
                ->count(),
            'by_category' => $feedbackByCategory,
        ];

        $metricsQuery = DpwhRegionYearMetric::query()->where('region', $proposal->region);
        if ($year !== null) {
            $metricsQuery->where('fiscal_year', $year);
        }

        $metrics = $proposal->region
            ? $metricsQuery->orderBy('fiscal_year')->get()
            : collect();

        return response()->json([
            'data' => [
                'proposal' => $proposal,
                'latest_version' => $proposal->versions()->latest('version')->first(),
                'latest_technical_review' => $proposal->latestTechnicalReview,
                'latest_legislative_review' => $proposal->latestLegislativeReview,
                'public_feedback' => $feedbackSummary,
                'technical_reviews' => $proposal->technicalReviews()
                    ->latest()
                    ->get()
                    ->map(fn (TechnicalReviewRecord $review) => [
                        'id' => $review->id,
                        'office_name' => $review->office_name,
                        'review_status' => $review->review_status,
                        'review_round' => $review->review_round,
                        'decision' => $review->decision,
                        'submitted_by' => $review->submitted_by,
                        'proposal_version_id' => $review->proposal_version_id,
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
                        'comments' => $review->comments,
                        'engineering_notes' => $review->engineering_notes,
                        'attachments' => $review->attachments->map(fn (TechnicalReviewAttachment $attachment) => [
                            'id' => $attachment->id,
                            'original_name' => $attachment->original_name,
                            'file_size' => $attachment->file_size,
                            'download_url' => route('technical-reviews.attachments', [
                                'review' => $review->id,
                                'attachment' => $attachment->id,
                            ]),
                        ])->values(),
                        'reviewed_at' => $review->reviewed_at,
                        'document_url' => $review->document_path
                            ? route('technical-reviews.document', ['review' => $review->id])
                            : null,
                        'cost_plan_document_url' => $review->cost_plan_document_path
                            ? route('technical-reviews.cost-plan', ['review' => $review->id])
                            : null,
                    ]),
                'public_concern_analysis' => $proposal->concernAnalysis,
                'dpwh_region_year_metrics' => $metrics,
            ],
        ]);
    }

    public function technicalReviewDocument(TechnicalReviewRecord $review): StreamedResponse
    {
        abort_unless($review->document_path !== null, 404);
        abort_unless(Storage::disk('local')->exists($review->document_path), 404);

        return Storage::disk('local')->response($review->document_path);
    }

    public function attachment(Proposal $proposal, ProposalAttachment $attachment): StreamedResponse
    {
        abort_unless($proposal->attachments()->whereKey($attachment->id)->exists(), 404);
        abort_unless(Storage::disk('local')->exists($attachment->storage_path), 404);

        return Storage::disk('local')->download(
            $attachment->storage_path,
            $attachment->original_name,
            ['Content-Type' => $attachment->mime_type ?? 'application/octet-stream'],
        );
    }

    public function technicalReviewCostPlan(TechnicalReviewRecord $review): StreamedResponse
    {
        abort_unless($review->cost_plan_document_path !== null, 404);
        abort_unless(Storage::disk('local')->exists($review->cost_plan_document_path), 404);

        return Storage::disk('local')->response($review->cost_plan_document_path);
    }

    public function technicalReviewAttachment(
        TechnicalReviewRecord $review,
        TechnicalReviewAttachment $attachment,
    ): StreamedResponse {
        abort_unless(
            $attachment->technical_review_record_id === $review->id
                && Storage::disk('local')->exists($attachment->storage_path),
            404,
        );

        return Storage::disk('local')->download(
            $attachment->storage_path,
            $attachment->original_name,
            ['Content-Type' => $attachment->mime_type ?? 'application/octet-stream'],
        );
    }

    public function generateBrief(
        Request $request,
        Proposal $proposal,
        ProposalVersioningService $versioning,
    ): JsonResponse {
        abort_unless($proposal->status === 'published', 409, 'Only published proposals can be refined.');
        abort_unless(
            $proposal->feedback_deadline && now()->gt($proposal->feedback_deadline),
            409,
            'The public consultation must close before a final brief is generated.',
        );

        $approvedComments = $proposal->comments()->approved();
        $approvedCommentCount = (clone $approvedComments)->count();
        $categoryCounts = (clone $approvedComments)
            ->select('category', DB::raw('COUNT(*) as comments_count'))
            ->groupBy('category')
            ->pluck('comments_count', 'category')
            ->all();
        $votesCount = DB::table('comment_votes')
            ->join('public_comments', 'public_comments.id', '=', 'comment_votes.public_comment_id')
            ->where('public_comments.proposal_id', $proposal->id)
            ->where('public_comments.moderation_status', 'approved')
            ->whereNull('public_comments.deleted_at')
            ->count();
        $topComments = (clone $approvedComments)
            ->withCount('votes')
            ->orderByDesc('votes_count')
            ->limit(10)
            ->get();
        $technicalReviews = $proposal->technicalReviews()->latest()->get();
        $analysis = $proposal->concernAnalysis()->where('status', 'completed')->first();
        $panelMetrics = $proposal->region
            ? DpwhRegionYearMetric::query()
                ->where('region', $proposal->region)
                ->orderBy('fiscal_year')
                ->get()
            : collect();

        $evidence = [
            'public_feedback' => [
                'approved_comments_count' => $approvedCommentCount,
                'votes_count' => $votesCount,
                'category_counts' => $categoryCounts,
                'top_comments' => $topComments->map(fn (PublicComment $comment) => [
                    'comment_id' => $comment->id,
                    'category' => $comment->category,
                    'description' => $comment->description,
                    'votes_count' => $comment->votes_count,
                ])->values()->all(),
                'concern_analysis_id' => $analysis?->id,
                'concern_summary' => $analysis?->summary,
                'concern_themes' => $analysis?->themes ?? [],
            ],
            'technical_review_record_ids' => $technicalReviews->pluck('id')->all(),
            'technical_reviews' => $technicalReviews->map(fn (TechnicalReviewRecord $review) => [
                'id' => $review->id,
                'office_name' => $review->office_name,
                'review_status' => $review->review_status,
                'recommendation' => $review->recommendation,
                'suggested_cost_php' => $review->suggested_cost_php,
            ])->all(),
            'dpwh_panel_records' => $panelMetrics->map(fn (DpwhRegionYearMetric $metric) => [
                'region' => $metric->region,
                'fiscal_year' => $metric->fiscal_year,
                'contract_count' => $metric->contract_count,
                'total_budget_php' => $metric->total_budget_php,
                'mean_progress_pct' => $metric->mean_progress_pct,
                'completion_rate_pct' => $metric->completion_rate_pct,
            ])->all(),
        ];

        $markdown = $this->buildBrief($proposal, $evidence);

        $version = DB::transaction(function () use ($proposal, $request, $versioning, $evidence, $markdown) {
            $lockedProposal = Proposal::query()->lockForUpdate()->findOrFail($proposal->id);

            return $versioning->capture($lockedProposal, $request->user(), $evidence, $markdown);
        });

        return response()->json([
            'data' => [
                'proposal_id' => $proposal->id,
                'version' => $version->version,
                'evidence_snapshot' => $evidence,
                'brief_markdown' => $markdown,
            ],
        ], 201);
    }

    private function proposalRules(bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return [
            'title' => [$required, 'string', 'max:200'],
            'project_type' => ['sometimes', 'nullable', 'string', 'max:100'],
            'justification' => [$required, 'string', 'max:10000'],
            'objectives' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'location' => ['sometimes', 'nullable', 'string', 'max:255'],
            'target_barangay' => ['sometimes', 'nullable', 'string', 'max:255'],
            'region' => ['sometimes', 'nullable', 'string', 'max:64'],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'estimated_cost_php' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'funding_source' => ['sometimes', 'nullable', 'string', 'max:255'],
            'beneficiary_count' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000'],
            'project_start_date' => ['sometimes', 'nullable', 'date'],
            'project_end_date' => ['sometimes', 'nullable', 'date'],
            'corridor_start_latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'corridor_start_longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'corridor_end_latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'corridor_end_longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'corridor_length_m' => ['sometimes', 'nullable', 'numeric', 'min:0.01', 'max:10000000'],
            'feedback_start' => ['sometimes', 'nullable', 'date'],
            'feedback_deadline' => ['sometimes', 'nullable', 'date'],
            'attachments' => ['sometimes', 'array', 'max:10'],
            'attachments.*' => ['file', 'mimes:pdf,xlsx,csv,jpg,jpeg,png', 'max:10240'],
        ];
    }

    private function applyLockedCityLocation(array $data): array
    {
        if (array_key_exists('target_barangay', $data)) {
            $barangay = trim((string) $data['target_barangay']);
            $data['target_barangay'] = $barangay === '' ? null : $barangay;
            $data['location'] = $barangay === ''
                ? 'Cabuyao City, Laguna'
                : $barangay.', Cabuyao City, Laguna';
            $data['region'] = 'Region IV-A';
        }

        return $data;
    }

    private function storeAttachments(Proposal $proposal, array $files, array &$storedPaths): void
    {
        foreach ($files as $file) {
            $path = $file->store('proposal-attachments/'.$proposal->id, 'local');
            $storedPaths[] = $path;
            $originalName = basename(str_replace('\\', '/', $file->getClientOriginalName()));

            $proposal->attachments()->create([
                'original_name' => mb_substr($originalName, 0, 255),
                'storage_path' => $path,
                'mime_type' => $file->getMimeType(),
                'file_size' => $file->getSize(),
            ]);
        }
    }

    private function validateProjectMetadata(array $data, ?Proposal $proposal = null): void
    {
        $fields = [
            'project_start_date',
            'project_end_date',
            'corridor_start_latitude',
            'corridor_start_longitude',
            'corridor_end_latitude',
            'corridor_end_longitude',
            'corridor_length_m',
        ];
        $values = array_merge(
            $proposal?->only($fields) ?? array_fill_keys($fields, null),
            $data,
        );

        if (
            $values['project_start_date']
            && $values['project_end_date']
            && Carbon::parse($values['project_end_date'])->lt(Carbon::parse($values['project_start_date']))
        ) {
            throw ValidationException::withMessages([
                'project_end_date' => ['The project end date must be on or after the project start date.'],
            ]);
        }

        $corridorCoordinateFields = [
            'corridor_start_latitude',
            'corridor_start_longitude',
            'corridor_end_latitude',
            'corridor_end_longitude',
        ];
        $hasCorridorData = $values['corridor_length_m'] !== null
            || collect($corridorCoordinateFields)->contains(fn (string $field) => $values[$field] !== null);
        if (
            $hasCorridorData
            && collect($corridorCoordinateFields)->contains(fn (string $field) => $values[$field] === null)
        ) {
            throw ValidationException::withMessages([
                'corridor_start_latitude' => [
                    'Provide both corridor endpoints, or leave all corridor fields empty.',
                ],
            ]);
        }
    }

    private function applyWorkflowStatusFilter(Builder $query, string $status): Builder
    {
        return match ($status) {
            'draft' => $query->where('status', 'draft'),
            'public_review' => $query
                ->where('status', 'published')
                ->where('feedback_start', '<=', now())
                ->where('feedback_deadline', '>=', now()),
            'technical_review' => $query->whereIn('technical_review_status', [
                Proposal::TECHNICAL_REVIEW_PENDING,
                Proposal::TECHNICAL_REVIEW_UNDER_REVIEW,
            ]),
            'for_revision' => $query->where(function (Builder $proposals): void {
                $proposals->where('technical_review_status', Proposal::TECHNICAL_REVIEW_FOR_REVISION)
                    ->orWhereHas('latestLegislativeReview', fn (Builder $review) => $review
                        ->where('status', 'for_revision'));
            }),
            'legislative_review' => $query->whereHas(
                'latestLegislativeReview',
                fn (Builder $review) => $review->where('status', 'city_council_review'),
            ),
            'enacted', 'rejected' => $query->whereHas(
                'latestLegislativeReview',
                fn (Builder $review) => $review->where('status', $status),
            ),
            'expired' => $query
                ->where('status', 'published')
                ->where('feedback_deadline', '<', now())
                ->whereDoesntHave('latestLegislativeReview', fn (Builder $review) => $review
                    ->whereIn('status', ['enacted', 'rejected'])),
        };
    }

    private function workflowStatus(Proposal $proposal): string
    {
        $legislativeStatus = $proposal->latestLegislativeReview?->status;
        if (in_array($legislativeStatus, ['enacted', 'rejected'], true)) {
            return $legislativeStatus;
        }
        if (
            $proposal->technical_review_status === Proposal::TECHNICAL_REVIEW_FOR_REVISION
            || $legislativeStatus === 'for_revision'
        ) {
            return 'for_revision';
        }
        if ($legislativeStatus === 'city_council_review') {
            return 'legislative_review';
        }
        if (in_array($proposal->technical_review_status, [
            Proposal::TECHNICAL_REVIEW_PENDING,
            Proposal::TECHNICAL_REVIEW_UNDER_REVIEW,
        ], true)) {
            return 'technical_review';
        }
        if ($proposal->status === 'draft') {
            return 'draft';
        }

        return $proposal->consultationStatus() === 'closed' ? 'expired' : 'public_review';
    }

    private function validateFeedbackWindow(
        mixed $start,
        mixed $deadline,
        bool $requireWindow = false,
    ): void {
        if ($requireWindow && (! $start || ! $deadline)) {
            throw ValidationException::withMessages([
                'feedback_start' => ['A feedback start and deadline are required before publication.'],
            ]);
        }

        if ($start && $deadline && ! Carbon::parse($deadline)->gt(Carbon::parse($start))) {
            throw ValidationException::withMessages([
                'feedback_deadline' => ['The feedback deadline must be later than the feedback start.'],
            ]);
        }
    }

    private function buildBrief(Proposal $proposal, array $evidence): string
    {
        $lines = [
            '# Evidence-Based Proposal Brief',
            '',
            '## Proposal',
            '- Title: '.$this->briefText($proposal->title),
            '- Type: '.$this->briefText($proposal->project_type, 'Not specified'),
            '- Location: '.$this->briefText($proposal->location, 'Not specified'),
            '- Region: '.$this->briefText($proposal->region, 'Not specified'),
            '- Estimated cost (PHP): '.($proposal->estimated_cost_php ?? 'Not specified'),
            '',
            '## Justification and objectives',
            $this->briefText($proposal->justification),
            $this->briefText($proposal->objectives, 'Objectives not provided.'),
            '',
            '## Public participation',
            '- Approved comments: '.$evidence['public_feedback']['approved_comments_count'],
            '- Recommendation upvotes: '.$evidence['public_feedback']['votes_count'],
            '- Category counts: '.json_encode($evidence['public_feedback']['category_counts'], JSON_UNESCAPED_UNICODE),
            '- Concern analysis: '.$this->briefText(
                $evidence['public_feedback']['concern_summary'],
                'Not available.',
            ),
            '',
            '## Technical review',
        ];

        if ($evidence['technical_reviews'] === []) {
            $lines[] = 'No technical review records are available.';
        } else {
            foreach ($evidence['technical_reviews'] as $review) {
                $lines[] = '- '.$review['office_name'].' ('.$review['review_status'].'): '
                    .$this->briefText($review['recommendation'], 'No recommendation recorded.');
            }
        }

        $lines[] = '';
        $lines[] = '## DPWH regional/year context';
        if ($evidence['dpwh_panel_records'] === []) {
            $lines[] = 'No matching regional panel records are available.';
        } else {
            foreach ($evidence['dpwh_panel_records'] as $record) {
                $lines[] = '- '.$this->briefText($record['region']).' '.$record['fiscal_year'].': '
                    .$record['contract_count'].' contracts; total budget PHP '
                    .$record['total_budget_php'].'; mean progress '
                    .$record['mean_progress_pct'].'%.';
            }
        }

        $lines[] = '';
        $lines[] = '## Evidence references';
        $lines[] = '- Public comment IDs: '.implode(', ', array_column(
            $evidence['public_feedback']['top_comments'],
            'comment_id',
        ));
        $lines[] = '- Technical review record IDs: '.implode(', ', $evidence['technical_review_record_ids']);
        $lines[] = '- Public concern analysis ID: '.($evidence['public_feedback']['concern_analysis_id'] ?? 'Not available');
        $lines[] = '- DPWH source: dpwh_region_year_panel_2016_2026.xlsx; filtered to the proposal region.';

        return implode("\n", $lines);
    }

    private function briefText(?string $value, string $fallback = ''): string
    {
        $text = str_replace(["\r", "\n"], ' ', $value ?? $fallback);

        return strtr($text, [
            '\\' => '\\\\',
            '`' => '\\`',
            '*' => '\\*',
            '_' => '\\_',
            '{' => '\\{',
            '}' => '\\}',
            '[' => '\\[',
            ']' => '\\]',
            '(' => '\\(',
            ')' => '\\)',
            '#' => '\\#',
            '+' => '\\+',
            '-' => '\\-',
            '.' => '\\.',
            '!' => '\\!',
            '|' => '\\|',
            '>' => '\\>',
        ]);
    }
}
