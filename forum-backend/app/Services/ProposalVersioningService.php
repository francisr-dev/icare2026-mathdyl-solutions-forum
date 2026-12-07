<?php

namespace App\Services;

use App\Models\Proposal;
use App\Models\ProposalVersion;
use App\Models\User;

class ProposalVersioningService
{
    private const SNAPSHOT_FIELDS = [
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

    public function capture(
        Proposal $proposal,
        User $actor,
        ?array $evidence = null,
        ?string $briefMarkdown = null,
    ): ProposalVersion {
        $nextVersion = ((int) $proposal->versions()->max('version')) + 1;
        $snapshot = $proposal->only(self::SNAPSHOT_FIELDS);
        $snapshot['attachments'] = $proposal->attachments()
            ->get(['id', 'original_name', 'mime_type', 'file_size'])
            ->map(fn ($attachment) => $attachment->toArray())
            ->all();

        return $proposal->versions()->create([
            'version' => $nextVersion,
            'snapshot' => $snapshot,
            'evidence_snapshot' => $evidence,
            'final_brief_markdown' => $briefMarkdown,
            'created_by' => $actor->id,
        ]);
    }
}
