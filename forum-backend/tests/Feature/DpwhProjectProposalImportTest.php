<?php

namespace Tests\Feature;

use App\Models\Proposal;
use App\Models\User;
use App\Services\DpwhProjectProposalImporter;
use App\Services\ProposalVersioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class DpwhProjectProposalImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_cabuyao_dpwh_csv_import_creates_draft_proposals_and_is_repeatable(): void
    {
        $cpdo = User::factory()->withRole('cpdo')->create();
        $importer = app(DpwhProjectProposalImporter::class);
        $versioning = app(ProposalVersioningService::class);

        $firstImport = $importer->import(config('dpwh.projects_path'), $versioning);

        $this->assertSame(51, $firstImport['record_count']);
        $this->assertSame(51, $firstImport['created_count']);
        $this->assertSame(0, $firstImport['changed_count']);
        $this->assertDatabaseCount('proposals', 51);
        $this->assertDatabaseHas('proposals', [
            'created_by' => $cpdo->id,
            'dpwh_contract_id' => '21DI0004',
            'contractor' => 'ALAGON CONSTRUCTION (32626)',
            'infrastructure_year' => 2021,
            'dpwh_city' => 'Cabuyao City',
            'dpwh_office' => 'LAGUNA 2ND DEO',
            'dpwh_program' => 'Regular Infra',
            'project_type' => 'Buildings and Facilities',
            'approved_budget_php' => '7920000.00',
            'contract_cost_php' => '7919965.76',
            'progress_pct' => '100.00',
            'dpwh_status' => 'Completed',
            'estimated_cost_php' => '7920000.00',
            'status' => 'draft',
        ]);
        $this->assertDatabaseHas('proposals', [
            'dpwh_contract_id' => '21DM0053',
            'dpwh_city' => null,
        ]);
        $this->assertDatabaseHas('proposals', [
            'dpwh_contract_id' => '24DI0008',
            'dpwh_city' => null,
        ]);
        $this->assertDatabaseHas('proposal_versions', [
            'proposal_id' => Proposal::query()->where('dpwh_contract_id', '21DI0004')->value('id'),
            'version' => 1,
        ]);

        $secondImport = $importer->import(config('dpwh.projects_path'), $versioning);

        $this->assertSame(51, $secondImport['record_count']);
        $this->assertSame(0, $secondImport['created_count']);
        $this->assertSame(0, $secondImport['changed_count']);
        $this->assertDatabaseCount('proposals', 51);
        $this->assertDatabaseCount('proposal_versions', 51);
    }

    public function test_import_requires_a_cpdo_account(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('A CPDO account is required');

        app(DpwhProjectProposalImporter::class)->import(
            config('dpwh.projects_path'),
            app(ProposalVersioningService::class),
        );
    }
}
