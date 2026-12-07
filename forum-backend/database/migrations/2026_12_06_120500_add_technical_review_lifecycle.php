<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposals', function (Blueprint $table) {
            $table->string('technical_review_status', 32)->default('not_submitted')->index();
        });

        Schema::table('technical_review_records', function (Blueprint $table) {
            $table->unsignedSmallInteger('review_round')->nullable();
            $table->foreignId('proposal_version_id')->nullable()->constrained('proposal_versions')->nullOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decision', 24)->nullable();
            $table->boolean('geotagged_survey_validated')->nullable();
            $table->decimal('soil_bearing_test_kpa', 8, 2)->nullable();
            $table->decimal('hydraulic_flow_m3_s', 10, 3)->nullable();
            $table->string('right_of_way_status', 24)->nullable();
            $table->string('denr_ecc_status', 24)->nullable();
            $table->unsignedTinyInteger('technical_feasibility_score')->nullable();
            $table->text('engineering_notes')->nullable();
            $table->string('cost_plan_document_path')->nullable();

            $table->unique(['proposal_id', 'review_round']);
        });
    }

    public function down(): void
    {
        Schema::table('technical_review_records', function (Blueprint $table) {
            $table->dropUnique(['proposal_id', 'review_round']);
            $table->dropForeign(['proposal_version_id']);
            $table->dropForeign(['submitted_by']);
            $table->dropColumn([
                'review_round',
                'proposal_version_id',
                'submitted_by',
                'decision',
                'geotagged_survey_validated',
                'soil_bearing_test_kpa',
                'hydraulic_flow_m3_s',
                'right_of_way_status',
                'denr_ecc_status',
                'technical_feasibility_score',
                'engineering_notes',
                'cost_plan_document_path',
            ]);
        });

        Schema::table('proposals', function (Blueprint $table) {
            $table->dropIndex(['technical_review_status']);
            $table->dropColumn('technical_review_status');
        });
    }
};
