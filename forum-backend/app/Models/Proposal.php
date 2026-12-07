<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

class Proposal extends Model
{
    use HasFactory;

    public const TECHNICAL_REVIEW_NOT_SUBMITTED = 'not_submitted';

    public const TECHNICAL_REVIEW_PENDING = 'pending';

    public const TECHNICAL_REVIEW_UNDER_REVIEW = 'under_review';

    public const TECHNICAL_REVIEW_FOR_REVISION = 'for_revision';

    public const TECHNICAL_REVIEW_VALIDATED = 'validated';

    protected $fillable = [
        'created_by',
        'dpwh_contract_id',
        'contractor',
        'infrastructure_year',
        'dpwh_city',
        'dpwh_office',
        'dpwh_program',
        'approved_budget_php',
        'contract_cost_php',
        'progress_pct',
        'dpwh_status',
        'title',
        'project_type',
        'justification',
        'objectives',
        'location',
        'target_barangay',
        'region',
        'latitude',
        'longitude',
        'estimated_cost_php',
        'funding_source',
        'beneficiary_count',
        'project_start_date',
        'project_end_date',
        'corridor_start_latitude',
        'corridor_start_longitude',
        'corridor_end_latitude',
        'corridor_end_longitude',
        'corridor_length_m',
        'status',
        'feedback_start',
        'feedback_deadline',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'estimated_cost_php' => 'decimal:2',
            'approved_budget_php' => 'decimal:2',
            'contract_cost_php' => 'decimal:2',
            'progress_pct' => 'decimal:2',
            'infrastructure_year' => 'integer',
            'beneficiary_count' => 'integer',
            'project_start_date' => 'date:Y-m-d',
            'project_end_date' => 'date:Y-m-d',
            'corridor_start_latitude' => 'decimal:7',
            'corridor_start_longitude' => 'decimal:7',
            'corridor_end_latitude' => 'decimal:7',
            'corridor_end_longitude' => 'decimal:7',
            'corridor_length_m' => 'decimal:2',
            'feedback_start' => 'datetime',
            'feedback_deadline' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(PublicComment::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ProposalVersion::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ProposalAttachment::class);
    }

    public function technicalReviews(): HasMany
    {
        return $this->hasMany(TechnicalReviewRecord::class);
    }

    public function latestTechnicalReview(): HasOne
    {
        return $this->hasOne(TechnicalReviewRecord::class)
            ->whereNotNull('review_round')
            ->latestOfMany('review_round');
    }

    public function legislativeReviews(): HasMany
    {
        return $this->hasMany(LegislativeReviewRecord::class);
    }

    public function latestLegislativeReview(): HasOne
    {
        return $this->hasOne(LegislativeReviewRecord::class)->latestOfMany();
    }

    public function concernAnalysis(): HasOne
    {
        return $this->hasOne(PublicConcernAnalysis::class);
    }

    public function budgetAnalysis(): HasOne
    {
        return $this->hasOne(ProposalBudgetAnalysis::class);
    }

    public function consultationStatus(?Carbon $at = null): string
    {
        if ($this->status !== 'published' || ! $this->feedback_start || ! $this->feedback_deadline) {
            return 'not_scheduled';
        }

        $at ??= now();

        if ($at->lt($this->feedback_start)) {
            return 'upcoming';
        }

        if ($at->gt($this->feedback_deadline)) {
            return 'closed';
        }

        return 'open';
    }

    public function consultationIsOpen(?Carbon $at = null): bool
    {
        return $this->consultationStatus($at) === 'open';
    }
}
