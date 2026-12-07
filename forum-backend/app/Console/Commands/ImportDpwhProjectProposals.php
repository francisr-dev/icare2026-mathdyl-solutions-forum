<?php

namespace App\Console\Commands;

use App\Services\DpwhProjectProposalImporter;
use App\Services\ProposalVersioningService;
use Illuminate\Console\Command;

class ImportDpwhProjectProposals extends Command
{
    protected $signature = 'dpwh:import-proposals';

    protected $description = 'Import the configured DPWH project CSV as draft proposals.';

    public function handle(
        DpwhProjectProposalImporter $importer,
        ProposalVersioningService $versioning,
    ): int {
        $result = $importer->import(config('dpwh.projects_path'), $versioning);

        $this->info(
            'Processed '.$result['record_count'].' DPWH project records; created '
            .$result['created_count'].' and updated '.$result['changed_count'].' proposals.',
        );
        $this->line('Source: '.$result['source_file']);
        $this->line('SHA-256: '.$result['sha256']);

        return self::SUCCESS;
    }
}
