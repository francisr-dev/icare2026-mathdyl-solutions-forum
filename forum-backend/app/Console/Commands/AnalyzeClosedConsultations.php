<?php

namespace App\Console\Commands;

use App\Jobs\AnalyzePublicConcerns;
use App\Models\Proposal;
use App\Models\PublicConcernAnalysis;
use Illuminate\Console\Command;

class AnalyzeClosedConsultations extends Command
{
    protected $signature = 'forum:analyze-closed-consultations';

    protected $description = 'Queue public concern analysis for closed consultations.';

    public function handle(): int
    {
        $queued = 0;

        Proposal::query()
            ->published()
            ->whereNotNull('feedback_deadline')
            ->where('feedback_deadline', '<', now())
            ->whereDoesntHave('comments', fn ($query) => $query->where('moderation_status', 'pending'))
            ->select('id')
            ->chunkById(100, function ($proposals) use (&$queued): void {
                foreach ($proposals as $proposal) {
                    $analysis = PublicConcernAnalysis::query()->firstOrCreate(
                        ['proposal_id' => $proposal->id],
                        ['status' => 'pending'],
                    );

                    $needsFinalAnalysis = $analysis->status === 'pending'
                        || (
                            $analysis->status === 'completed'
                            && ! ($analysis->provenance['consultation_closed'] ?? false)
                        );

                    if ($needsFinalAnalysis) {
                        $analysis->forceFill([
                            'status' => 'pending',
                        ])->save();
                        AnalyzePublicConcerns::dispatch($analysis->id);
                        $queued++;
                    }
                }
            });

        $this->info('Queued '.$queued.' concern-analysis job(s).');

        return self::SUCCESS;
    }
}
