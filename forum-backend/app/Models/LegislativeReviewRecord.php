<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LegislativeReviewRecord extends Model
{
    public const STATUS_CITY_COUNCIL_REVIEW = 'city_council_review';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_FOR_REVISION = 'for_revision';

    public const STATUS_ENACTED = 'enacted';

    protected $fillable = [
        'proposal_id',
        'proposal_version_id',
        'technical_review_record_id',
        'status',
        'development_fund_commitment_php',
        'development_fund_cap_php',
        'development_fund_check',
        'development_fund_evidence',
        'clup_check',
        'clup_evidence',
        'council_conditions',
        'decision_reason',
        'ordinance_number',
        'implementation_budget_php',
        'implementation_start_date',
        'implementation_end_date',
        'decided_by',
        'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'development_fund_commitment_php' => 'decimal:2',
            'development_fund_cap_php' => 'decimal:2',
            'implementation_budget_php' => 'decimal:2',
            'implementation_start_date' => 'date',
            'implementation_end_date' => 'date',
            'decided_at' => 'datetime',
        ];
    }

    public function hasPassingComplianceFindings(): bool
    {
        $technicalReview = $this->technicalReview;

        return $this->development_fund_check === 'pass'
            && $this->clup_check === 'pass'
            && $this->development_fund_commitment_php !== null
            && $this->development_fund_cap_php !== null
            && (float) $this->development_fund_commitment_php <= (float) $this->development_fund_cap_php
            && $technicalReview?->geotagged_survey_validated === true
            && $technicalReview?->soil_bearing_test_status === 'passed'
            && $technicalReview?->right_of_way_status === 'clear'
            && $technicalReview?->denr_ecc_status === 'clear';
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    public function proposalVersion(): BelongsTo
    {
        return $this->belongsTo(ProposalVersion::class);
    }

    public function technicalReview(): BelongsTo
    {
        return $this->belongsTo(TechnicalReviewRecord::class, 'technical_review_record_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
