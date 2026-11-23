<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('monthly_strategy_activations')) {
            try {
                DB::statement("SET FOREIGN_KEY_CHECKS=0");
                DB::statement("ALTER TABLE `monthly_strategy_activations` MODIFY COLUMN `department_id` INT NULL");
                DB::statement("SET FOREIGN_KEY_CHECKS=1");
            } catch (\Throwable $e) {
                // In case of unsupported driver or environment
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // No down migration needed
    }
};
