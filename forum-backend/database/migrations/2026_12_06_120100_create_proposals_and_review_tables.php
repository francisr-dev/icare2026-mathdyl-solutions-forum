<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('title', 200);
            $table->string('project_type', 100)->nullable();
            $table->text('justification');
            $table->text('objectives')->nullable();
            $table->string('location', 255)->nullable();
            $table->string('region', 64)->nullable()->index();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('estimated_cost_php', 18, 2)->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->timestamp('feedback_start')->nullable();
            $table->timestamp('feedback_deadline')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'feedback_deadline']);
        });

        Schema::create('proposal_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('snapshot');
            $table->json('evidence_snapshot')->nullable();
            $table->longText('final_brief_markdown')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['proposal_id', 'version']);
        });

        Schema::create('technical_review_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('office_name', 160);
            $table->string('review_status', 32)->default('reviewed')->index();
            $table->text('observations')->nullable();
            $table->text('requirements')->nullable();
            $table->text('constraints')->nullable();
            $table->text('recommendation')->nullable();
            $table->decimal('suggested_cost_php', 18, 2)->nullable();
            $table->string('document_path')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['proposal_id', 'review_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('technical_review_records');
        Schema::dropIfExists('proposal_versions');
        Schema::dropIfExists('proposals');
    }
};
