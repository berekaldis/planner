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
        if (!Schema::hasTable('strategy_comments')) {
            Schema::create('strategy_comments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('annual_goal_id');
                $table->unsignedBigInteger('department_id');
                $table->string('year', 50);
                $table->string('month', 50);
                $table->unsignedBigInteger('user_id');
                $table->text('comment_text');
                $table->timestamps();

                $table->index(['year', 'month', 'annual_goal_id'], 'idx_strat_comm_period');
                $table->index(['department_id', 'annual_goal_id'], 'idx_strat_comm_dept');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('strategy_comments');
    }
};
