<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StrategyComment extends Model
{
    protected $table = 'strategy_comments';

    protected $fillable = [
        'annual_goal_id',
        'department_id',
        'year',
        'month',
        'user_id',
        'comment_text',
    ];

    public function annualGoal()
    {
        return $this->belongsTo(AnnualGoal::class, 'annual_goal_id');
    }

    public function department()
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function commentReplies()
    {
        return $this->hasMany(CommentReply::class, 'target_id')
            ->where('target_type', 'strategy_comment')
            ->orderBy('created_at')
            ->orderBy('id');
    }
}
