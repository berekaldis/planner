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
        if (!Schema::hasTable('comment_replies')) {
            Schema::create('comment_replies', function (Blueprint $table) {
                $table->id();
                $table->string('target_type', 64);
                $table->unsignedBigInteger('target_id');
                $table->unsignedBigInteger('user_id');
                $table->string('author_role', 50)->nullable();
                $table->text('reply_text');
                $table->timestamps();

                $table->index(['target_type', 'target_id'], 'idx_comment_replies_target');
                $table->index('user_id', 'idx_comment_replies_user');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('comment_replies');
    }
};
