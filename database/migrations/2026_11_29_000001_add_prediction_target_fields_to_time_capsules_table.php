<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('time_capsules', function (Blueprint $table) {
            $table->string('prediction_type', 20)->nullable()->after('visibility');
            $table->date('target_date')->nullable()->after('prediction_type');
            $table->unsignedTinyInteger('target_month')->nullable()->after('target_date');
            $table->unsignedSmallInteger('target_year')->nullable()->after('target_month');

            $table->index(['prediction_type', 'target_date'], 'idx_prediction_daily');
            $table->index(['prediction_type', 'target_year', 'target_month'], 'idx_prediction_monthly');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('time_capsules', function (Blueprint $table) {
            $table->dropIndex('idx_prediction_daily');
            $table->dropIndex('idx_prediction_monthly');
            $table->dropColumn(['prediction_type', 'target_date', 'target_month', 'target_year']);
        });
    }
};

