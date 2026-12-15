<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('monthly_reports')) {
            Schema::create('monthly_reports', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('department_id');
                $table->string('year', 50);
                $table->string('month', 50);
                $table->string('status', 50)->default('DRAFT');
                $table->integer('total_plans')->default(0);
                $table->integer('done_plans')->default(0);
                $table->integer('partial_plans')->default(0);
                $table->integer('not_done_plans')->default(0);
                $table->decimal('completion_percentage', 5, 2)->default(0.00);
                $table->unsignedBigInteger('submitted_by')->nullable();
                $table->dateTime('submitted_at')->nullable();
                $table->string('submission_status', 50)->nullable();
                $table->text('notes')->nullable();
                $table->text('challenges')->nullable();
                $table->text('gm_feedback')->nullable();
                $table->dateTime('gm_feedback_at')->nullable();
                $table->unsignedBigInteger('gm_reviewed_by')->nullable();
                $table->string('approval_status', 50)->default('PENDING');
                $table->text('delay_reason')->nullable();
                $table->string('delay_status', 50)->nullable();
                $table->unsignedBigInteger('delay_approved_by')->nullable();
                $table->dateTime('delay_approved_at')->nullable();
                $table->text('delay_gm_notes')->nullable();
                $table->timestamps();

                $table->unique(['department_id', 'year', 'month'], 'uk_dept_monthly_report_period');
                $table->index(['year', 'month'], 'idx_mr_period');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('monthly_reports');
    }
};
