<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MonthlyReport extends Model
{
    protected $table = 'monthly_reports';

    protected $fillable = [
        'department_id',
        'year',
        'month',
        'status',
        'total_plans',
        'done_plans',
        'partial_plans',
        'not_done_plans',
        'completion_percentage',
        'submitted_by',
        'submitted_at',
        'submission_status',
        'notes',
        'challenges',
        'gm_feedback',
        'gm_feedback_at',
        'gm_reviewed_by',
        'approval_status',
        'delay_reason',
        'delay_status',
        'delay_approved_by',
        'delay_approved_at',
        'delay_gm_notes',
    ];

    protected function casts(): array
    {
        return [
            'completion_percentage' => 'decimal:2',
            'submitted_at' => 'datetime',
            'gm_feedback_at' => 'datetime',
            'delay_approved_at' => 'datetime',
        ];
    }

    public function department()
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function submitter()
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'gm_reviewed_by');
    }

    public function delayApprover()
    {
        return $this->belongsTo(User::class, 'delay_approved_by');
    }

    public function commentReplies()
    {
        return $this->hasMany(CommentReply::class, 'target_id')
            ->where('target_type', 'monthly_report')
            ->orderBy('created_at')
            ->orderBy('id');
    }

    public function isDelayApproved(): bool
    {
        return $this->delay_status === 'APPROVED' || $this->submission_status === 'DELAY_APPROVED';
    }

    public function isDelayPending(): bool
    {
        return $this->delay_status === 'PENDING';
    }
}
