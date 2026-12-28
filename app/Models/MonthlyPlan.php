<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MonthlyPlan extends Model
{
    protected $table = 'monthly_plans';

    protected $fillable = [
        'department_id',
        'year',
        'month',
        'plan_type',
        'annual_goal_id',
        'title',
        'description',
        'definition_of_done',
        'monthly_target',
        'target_percentage',
        'priority',
        'dependency',
        'responsible_person',
        'notes',
        'plan_edit_count',
        'gm_comment',
        'gm_comment_at',
        'gm_comment_by',
        'performance_status',
        'actual_result',
        'achievement_percentage',
        'completion_notes',
        'perf_edit_count',
        'approval_status',
        'decline_reason',
        'approved_by',
        'approved_at',
        'active',
        'created_by',
    ];

    public function getStatusAttribute(): string
    {
        return ($this->attributes['active'] ?? 1) ? 'ACTIVE' : 'INACTIVE';
    }

    public function setStatusAttribute($value): void
    {
        $this->attributes['active'] = in_array($value, ['ACTIVE', '1', 1, true], true) ? 1 : 0;
    }

    protected function casts(): array
    {
        return [
            'target_percentage' => 'decimal:2',
            'achievement_percentage' => 'integer',
            'plan_edit_count' => 'integer',
            'perf_edit_count' => 'integer',
            'gm_comment_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function gmCommenter()
    {
        return $this->belongsTo(User::class, 'gm_comment_by');
    }

    public function commentReplies()
    {
        return $this->hasMany(CommentReply::class, 'target_id')
            ->where('target_type', 'monthly_plan')
            ->orderBy('created_at')
            ->orderBy('id');
    }

    public function department()
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function annualGoal()
    {
        return $this->belongsTo(AnnualGoal::class, 'annual_goal_id');
    }

    public function weeklyTasks()
    {
        return $this->hasMany(WeeklyTask::class, 'monthly_plan_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isStrategy(): bool
    {
        return $this->plan_type === 'STRATEGY';
    }

    public function isOperational(): bool
    {
        return $this->plan_type === 'OPERATIONAL';
    }

    public function isGmAdded(): bool
    {
        return $this->plan_type === 'GM_ADDED';
    }
}
