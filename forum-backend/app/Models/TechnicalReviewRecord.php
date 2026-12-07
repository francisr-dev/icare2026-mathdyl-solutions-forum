<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TechnicalReviewRecord extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_UNDER_REVIEW = 'under_review';

    public const STATUS_NEEDS_REVISION = 'needs_revision';

    public const STATUS_REVIEWED = 'reviewed';

    public const DECISION_FOR_REVISION = 'for_revision';

    public const DECISION_VALIDATED = 'validated';

    protected $fillable = [
        'proposal_id',
        'proposal_version_id',
        'submitted_by',
        'reviewer_id',
        'review_round',
        'office_name',
        'review_status',
        'decision',
        'observations',
        'requirements',
        'constraints',
        'recommendation',
        'suggested_cost_php',
        'geotagged_survey_validated',
        'soil_bearing_test_kpa',
        'soil_bearing_test_status',
        'hydraulic_flow_m3_s',
        'right_of_way_status',
        'denr_ecc_status',
        'technical_feasibility_score',
        'engineering_notes',
        'comments',
        'document_path',
        'cost_plan_document_path',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'review_round' => 'integer',
            'suggested_cost_php' => 'decimal:2',
            'geotagged_survey_validated' => 'boolean',
            'soil_bearing_test_kpa' => 'decimal:2',
            'hydraulic_flow_m3_s' => 'decimal:3',
            'technical_feasibility_score' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    protected function comments(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->engineering_notes,
            set: fn (?string $value) => ['engineering_notes' => $value],
        );
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    public function proposalVersion(): BelongsTo
    {
        return $this->belongsTo(ProposalVersion::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TechnicalReviewAttachment::class);
    }

    public function legislativeReview(): HasOne
    {
        return $this->hasOne(LegislativeReviewRecord::class);
    }
}
