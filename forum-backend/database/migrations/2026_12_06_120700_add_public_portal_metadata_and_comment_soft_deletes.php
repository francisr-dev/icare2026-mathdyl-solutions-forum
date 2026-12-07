<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposals', function (Blueprint $table) {
            $table->unsignedInteger('beneficiary_count')->nullable();
            $table->date('project_start_date')->nullable();
            $table->date('project_end_date')->nullable();
            $table->decimal('corridor_start_latitude', 10, 7)->nullable();
            $table->decimal('corridor_start_longitude', 10, 7)->nullable();
            $table->decimal('corridor_end_latitude', 10, 7)->nullable();
            $table->decimal('corridor_end_longitude', 10, 7)->nullable();
            $table->decimal('corridor_length_m', 12, 2)->nullable();
        });

        Schema::table('public_comments', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('public_comments', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });

        Schema::table('proposals', function (Blueprint $table) {
            $table->dropColumn([
                'beneficiary_count',
                'project_start_date',
                'project_end_date',
                'corridor_start_latitude',
                'corridor_start_longitude',
                'corridor_end_latitude',
                'corridor_end_longitude',
                'corridor_length_m',
            ]);
        });
    }
};
