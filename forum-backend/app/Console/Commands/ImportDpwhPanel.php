<?php

namespace App\Console\Commands;

use App\Services\DpwhPanelImporter;
use Illuminate\Console\Command;

class ImportDpwhPanel extends Command
{
    protected $signature = 'dpwh:import-region-year';

    protected $description = 'Import the configured DPWH regional/year XLSX panel into MySQL.';

    public function handle(DpwhPanelImporter $importer): int
    {
        $result = $importer->import(config('dpwh.dataset_path'));

        $this->info('Imported '.$result['record_count'].' DPWH regional/year records.');
        $this->line('Import run: '.$result['import_run_id']);
        $this->line('SHA-256: '.$result['sha256']);

        return self::SUCCESS;
    }
}
