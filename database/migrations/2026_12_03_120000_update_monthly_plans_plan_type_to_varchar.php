<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('monthly_plans')) {
            try {
                DB::statement("ALTER TABLE `monthly_plans` MODIFY COLUMN `plan_type` VARCHAR(50) NOT NULL DEFAULT 'OPERATIONAL'");
            } catch (\Throwable $e) {
                // Fallback for non-MySQL drivers
            }
        }

        if (Schema::hasTable('weekly_tasks')) {
            try {
                DB::statement("ALTER TABLE `weekly_tasks` MODIFY COLUMN `plan_type` VARCHAR(50) NOT NULL DEFAULT 'OPERATIONAL'");
                DB::statement("ALTER TABLE `weekly_tasks` MODIFY COLUMN `task_type` VARCHAR(50) NOT NULL DEFAULT 'PLANNED'");
            } catch (\Throwable $e) {
                // Fallback for non-MySQL drivers
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Keep VARCHAR(50) to preserve GM_ADDED records safely
    }
};
