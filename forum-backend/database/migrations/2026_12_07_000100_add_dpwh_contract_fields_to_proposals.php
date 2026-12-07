<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposals', function (Blueprint $table) {
            $table->string('dpwh_contract_id', 64)->nullable()->unique()->after('created_by');
            $table->string('contractor', 255)->nullable()->after('dpwh_contract_id');
            $table->unsignedSmallInteger('infrastructure_year')->nullable()->after('contractor');
            $table->string('dpwh_office', 255)->nullable()->after('infrastructure_year');
            $table->string('dpwh_program', 255)->nullable()->after('dpwh_office');
            $table->decimal('approved_budget_php', 18, 2)->nullable()->after('estimated_cost_php');
            $table->decimal('contract_cost_php', 18, 2)->nullable()->after('approved_budget_php');
            $table->decimal('progress_pct', 5, 2)->nullable()->after('contract_cost_php');
            $table->string('dpwh_status', 32)->nullable()->after('progress_pct');
        });
    }

    public function down(): void
    {
        Schema::table('proposals', function (Blueprint $table) {
            $table->dropUnique(['dpwh_contract_id']);
            $table->dropColumn([
                'dpwh_contract_id',
                'contractor',
                'infrastructure_year',
                'dpwh_office',
                'dpwh_program',
                'approved_budget_php',
                'contract_cost_php',
                'progress_pct',
                'dpwh_status',
            ]);
        });
    }
};
