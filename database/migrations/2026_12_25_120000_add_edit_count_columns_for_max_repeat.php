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
        if (Schema::hasTable('monthly_plans')) {
            Schema::table('monthly_plans', function (Blueprint $table) {
                if (!Schema::hasColumn('monthly_plans', 'plan_edit_count')) {
                    $table->unsignedInteger('plan_edit_count')->default(0)->after('notes');
                }
                if (!Schema::hasColumn('monthly_plans', 'perf_edit_count')) {
                    $table->unsignedInteger('perf_edit_count')->default(0)->after('completion_notes');
                }
            });
        }

        if (Schema::hasTable('weekly_tasks')) {
            Schema::table('weekly_tasks', function (Blueprint $table) {
                if (!Schema::hasColumn('weekly_tasks', 'edit_count')) {
                    $table->unsignedInteger('edit_count')->default(0)->after('notes');
                }
            });
        }

        if (Schema::hasTable('weekly_task_results')) {
            Schema::table('weekly_task_results', function (Blueprint $table) {
                if (!Schema::hasColumn('weekly_task_results', 'edit_count')) {
                    $table->unsignedInteger('edit_count')->default(0)->after('attachment');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('monthly_plans')) {
            Schema::table('monthly_plans', function (Blueprint $table) {
                $cols = array_values(array_filter(['plan_edit_count', 'perf_edit_count'], fn ($c) => Schema::hasColumn('monthly_plans', $c)));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('weekly_tasks') && Schema::hasColumn('weekly_tasks', 'edit_count')) {
            Schema::table('weekly_tasks', function (Blueprint $table) {
                $table->dropColumn('edit_count');
            });
        }

        if (Schema::hasTable('weekly_task_results') && Schema::hasColumn('weekly_task_results', 'edit_count')) {
            Schema::table('weekly_task_results', function (Blueprint $table) {
                $table->dropColumn('edit_count');
            });
        }
    }
};
