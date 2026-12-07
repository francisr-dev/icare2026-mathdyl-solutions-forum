<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProposalBudgetAnalysis extends Model
{
    protected $fillable = [
        'proposal_id',
        'status',
        'remarks',
        'assessment',
        'caveats',
        'source_snapshot',
        'source_record_count',
        'provider_model',
        'error_message',
        'generated_at',
    ];

    protected function casts(): array
    {
        return [
            'caveats' => 'array',
            'source_snapshot' => 'array',
            'source_record_count' => 'integer',
            'generated_at' => 'datetime',
        ];
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }
}
