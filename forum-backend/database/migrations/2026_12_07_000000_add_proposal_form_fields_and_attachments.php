<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposals', function (Blueprint $table) {
            $table->string('target_barangay', 255)->nullable()->after('location');
            $table->string('funding_source', 255)->nullable()->after('estimated_cost_php');
        });

        Schema::create('proposal_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained()->cascadeOnDelete();
            $table->string('original_name', 255);
            $table->string('storage_path');
            $table->string('mime_type', 255)->nullable();
            $table->unsignedBigInteger('file_size');
            $table->timestamps();

            $table->index(['proposal_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proposal_attachments');

        Schema::table('proposals', function (Blueprint $table) {
            $table->dropColumn(['target_barangay', 'funding_source']);
        });
    }
};
