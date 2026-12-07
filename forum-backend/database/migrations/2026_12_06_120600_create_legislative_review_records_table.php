<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legislative_review_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('proposal_version_id')->constrained()->cascadeOnDelete();
            $table->foreignId('technical_review_record_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 32)->default('city_council_review')->index();
            $table->decimal('development_fund_commitment_php', 18, 2)->nullable();
            $table->decimal('development_fund_cap_php', 18, 2)->nullable();
            $table->string('development_fund_check', 16)->default('pending');
            $table->text('development_fund_evidence')->nullable();
            $table->string('clup_check', 16)->default('pending');
            $table->text('clup_evidence')->nullable();
            $table->text('council_conditions')->nullable();
            $table->text('decision_reason')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legislative_review_records');
    }
};
