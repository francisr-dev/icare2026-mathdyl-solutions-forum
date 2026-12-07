<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legislative_review_records', function (Blueprint $table) {
            $table->string('ordinance_number', 64)->nullable()->unique();
            $table->decimal('implementation_budget_php', 18, 2)->nullable();
            $table->date('implementation_start_date')->nullable();
            $table->date('implementation_end_date')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('legislative_review_records', function (Blueprint $table) {
            $table->dropUnique(['ordinance_number']);
            $table->dropColumn([
                'ordinance_number',
                'implementation_budget_php',
                'implementation_start_date',
                'implementation_end_date',
            ]);
        });
    }
};
