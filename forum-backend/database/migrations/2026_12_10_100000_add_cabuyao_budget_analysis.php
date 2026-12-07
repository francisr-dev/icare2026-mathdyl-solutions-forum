<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposals', function (Blueprint $table) {
            $table->string('dpwh_city', 100)->nullable()->after('infrastructure_year')->index();
        });

        Schema::table('public_concern_analyses', function (Blueprint $table) {
            $table->json('report')->nullable()->after('themes');
        });

        Schema::create('proposal_budget_analyses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 24)->default('running')->index();
            $table->text('remarks')->nullable();
            $table->string('assessment', 32)->nullable();
            $table->json('caveats')->nullable();
            $table->json('source_snapshot')->nullable();
            $table->unsignedInteger('source_record_count')->default(0);
            $table->string('provider_model', 160)->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proposal_budget_analyses');

        Schema::table('public_concern_analyses', function (Blueprint $table) {
            $table->dropColumn('report');
        });

        Schema::table('proposals', function (Blueprint $table) {
            $table->dropIndex(['dpwh_city']);
            $table->dropColumn('dpwh_city');
        });
    }
};
