<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('technical_review_records', function (Blueprint $table) {
            $table->string('soil_bearing_test_status', 24)->nullable()->after('soil_bearing_test_kpa');
        });
    }

    public function down(): void
    {
        Schema::table('technical_review_records', function (Blueprint $table) {
            $table->dropColumn('soil_bearing_test_status');
        });
    }
};
