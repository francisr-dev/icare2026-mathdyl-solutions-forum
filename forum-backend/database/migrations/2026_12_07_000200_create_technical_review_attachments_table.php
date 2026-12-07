<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('technical_review_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('technical_review_record_id')->constrained()->cascadeOnDelete();
            $table->string('original_name', 255);
            $table->string('storage_path');
            $table->string('mime_type', 127)->nullable();
            $table->unsignedBigInteger('file_size');
            $table->timestamps();

            $table->index(
                ['technical_review_record_id', 'created_at'],
                'tra_record_created_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('technical_review_attachments');
    }
};
