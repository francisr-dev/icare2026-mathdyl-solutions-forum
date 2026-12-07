<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PublicConcernAnalysis extends Model
{
    protected $fillable = [
        'proposal_id',
        'status',
        'summary',
        'themes',
        'report',
        'provenance',
        'provider_model',
        'source_comment_count',
        'error_message',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'themes' => 'array',
            'report' => 'array',
            'provenance' => 'array',
            'source_comment_count' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }
}
