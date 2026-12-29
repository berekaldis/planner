<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CommentReply;
use App\Models\Department;
use App\Models\MonthlyPlan;
use App\Models\MonthlyReport;
use App\Models\MonthlySubmission;
use App\Models\StrategyComment;
use App\Models\WeeklyReport;
use App\Models\WeeklyTask;
use App\Models\WeeklyTaskResult;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CommentReplyController extends Controller
{
    public function store(Request $request)
    {
        $user = Auth::user();

        $validated = $request->validate([
            'target_type' => 'required|string|in:monthly_plan,weekly_task,weekly_task_result,monthly_submission,monthly_report,weekly_report,strategy_comment',
            'target_id' => 'required|integer|min:1',
            'reply_text' => 'required|string|max:2000',
            'source_context' => 'nullable|string|in:monthly_plan,monthly_performance,weekly_plan,weekly_performance,strategy_annual,strategy_activation',
        ]);

        $meta = $this->resolveTargetMeta(
            $validated['target_type'],
            (int) $validated['target_id'],
            $validated['source_context'] ?? null
        );

        if (!$meta) {
            abort(404, 'Comment target not found.');
        }

        if (!$user->canAccessAllDepartments() && (int) $user->department_id !== (int) $meta['department_id']) {
            abort(403, 'Unauthorized: you can only reply to comments for your own department.');
        }

        if (empty($meta['original_comment'])) {
            return back()->with('error', 'There is no GM comment on this item to reply to.');
        }

        $replyText = trim($validated['reply_text']);
        if ($replyText === '') {
            return back()->with('error', 'Reply text cannot be empty.');
        }

        $authorRole = $user->isGM()
            ? 'GM'
            : ($user->isSuperAdmin() ? 'Admin' : ($user->isDeptHead() ? 'Dept Head' : 'User'));

        $reply = CommentReply::create([
            'target_type' => $validated['target_type'],
            'target_id' => (int) $validated['target_id'],
            'user_id' => $user->id,
            'author_role' => $authorRole,
            'reply_text' => $replyText,
        ]);

        AuditLog::log(
            'REPLY_GM_COMMENT',
            $meta['audit_module'],
            "{$authorRole} {$user->name} replied to GM comment on {$meta['item_title']} ({$meta['period_label']}): {$replyText}",
            $reply->id
        );

        $dept = $meta['department_id'] ? Department::find($meta['department_id']) : null;
        $deptCode = $dept->department_code ?? "Dept #{$meta['department_id']}";
        $deptName = htmlspecialchars($dept->department_name ?? 'Department', ENT_QUOTES, 'UTF-8');
        $safeTitle = htmlspecialchars($meta['item_title'], ENT_QUOTES, 'UTF-8');
        $safeOriginal = htmlspecialchars(mb_strimwidth((string) $meta['original_comment'], 0, 220, '...'), ENT_QUOTES, 'UTF-8');
        $safeReply = htmlspecialchars($replyText, ENT_QUOTES, 'UTF-8');
        $safeAuthor = htmlspecialchars(($user->full_name ?: $user->username) . " ({$authorRole})", ENT_QUOTES, 'UTF-8');

        $isExecutive = $user->isGM() || $user->isSuperAdmin();
        $origLabel = ($validated['target_type'] === 'strategy_comment') ? 'Department Comment' : 'GM Comment';

        if ($isExecutive) {
            if ($meta['department_id']) {
                $notifTitle = "↩️ GM Reply on {$meta['scope_name']} ({$deptCode})";
                $notifMsg = "General Management replied in the comment thread for <b>{$deptName}</b> ({$meta['period_label']}):\n\n"
                    . "• <b>Item:</b> {$safeTitle}\n"
                    . "• <b>{$origLabel}:</b> <i>{$safeOriginal}</i>\n"
                    . "• <b>Reply:</b> {$safeReply}\n"
                    . "• <b>By:</b> {$safeAuthor}";
                notify_department_head((int) $meta['department_id'], $notifTitle, $notifMsg, $meta['url']);
            }
        } else {
            $notifTitle = "↩️ Reply on {$meta['scope_name']}: {$deptCode}";
            $notifMsg = "<b>{$deptName}</b> replied in the comment thread for <b>{$meta['period_label']}</b>:\n\n"
                . "• <b>Item:</b> {$safeTitle}\n"
                . "• <b>{$origLabel}:</b> <i>{$safeOriginal}</i>\n"
                . "• <b>Department Reply:</b> {$safeReply}\n"
                . "• <b>By:</b> {$safeAuthor}";

            $gmTargetUrl = $meta['gm_url'] ?? $meta['url'];
            $replyMarkup = [
                'inline_keyboard' => [
                    [
                        ['text' => '💬 View & Respond in Portal', 'url' => $gmTargetUrl],
                    ],
                ],
            ];
            notify_gm_submission($notifTitle, $notifMsg, (int) $meta['department_id'], $gmTargetUrl, $replyMarkup);
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Reply posted successfully.',
                'reply' => [
                    'id' => $reply->id,
                    'author_name' => $user->full_name ?: $user->username,
                    'author_role' => $authorRole,
                    'reply_text' => $reply->reply_text,
                    'created_at_human' => $reply->created_at ? $reply->created_at->diffForHumans() : 'Just now',
                ],
            ]);
        }

        return back()->with('success', 'Your reply to the GM comment has been posted and notified.');
    }

    private function resolveTargetMeta(string $targetType, int $targetId, ?string $sourceContext): ?array
    {
        switch ($targetType) {
            case 'monthly_plan':
                $plan = MonthlyPlan::find($targetId);
                if (!$plan) {
                    return null;
                }
                $isPerf = ($sourceContext === 'monthly_performance');
                return [
                    'department_id' => (int) $plan->department_id,
                    'original_comment' => $plan->gm_comment,
                    'item_title' => $plan->title,
                    'scope_name' => $isPerf ? 'Monthly Performance' : 'Monthly Plan',
                    'period_label' => "{$plan->month} {$plan->year}",
                    'audit_module' => $isPerf ? 'performance' : 'monthly_plans',
                    'url' => route($isPerf ? 'monthly.performance' : 'monthly.plans', [
                        'department_id' => $plan->department_id,
                        'year' => $plan->year,
                        'month' => $plan->month,
                    ]),
                ];

            case 'weekly_task':
                $task = WeeklyTask::find($targetId);
                if (!$task) {
                    return null;
                }
                $isPerf = ($sourceContext === 'weekly_performance');
                return [
                    'department_id' => (int) $task->department_id,
                    'original_comment' => $task->gm_comment,
                    'item_title' => $task->task_title,
                    'scope_name' => $isPerf ? 'Weekly Performance' : 'Weekly Task',
                    'period_label' => "Week {$task->week_number} ({$task->month} {$task->year})",
                    'audit_module' => $isPerf ? 'performance' : 'weekly_plans',
                    'url' => route($isPerf ? 'weekly.performance' : 'weekly.plans', [
                        'department_id' => $task->department_id,
                        'year' => $task->year,
                        'month' => $task->month,
                        'week' => $task->week_number,
                    ]),
                ];

            case 'weekly_task_result':
                $result = WeeklyTaskResult::with('task')->find($targetId);
                if (!$result) {
                    return null;
                }
                $deptId = (int) ($result->department_id ?: ($result->task->department_id ?? 0));
                $year = $result->year ?: ($result->task->year ?? '');
                $month = $result->month ?: ($result->task->month ?? '');
                $week = $result->week_number ?: ($result->task->week_number ?? 1);
                return [
                    'department_id' => $deptId,
                    'original_comment' => $result->gm_comment,
                    'item_title' => $result->task ? $result->task->task_title : "Task Result #{$result->id}",
                    'scope_name' => 'Weekly Performance',
                    'period_label' => "Week {$week} ({$month} {$year})",
                    'audit_module' => 'performance',
                    'url' => route('weekly.performance', [
                        'department_id' => $deptId,
                        'year' => $year,
                        'month' => $month,
                        'week' => $week,
                    ]),
                ];

            case 'monthly_submission':
                $sub = MonthlySubmission::find($targetId);
                if (!$sub) {
                    return null;
                }
                return [
                    'department_id' => (int) $sub->department_id,
                    'original_comment' => $sub->gm_feedback,
                    'item_title' => "Monthly Plan Package ({$sub->month} {$sub->year})",
                    'scope_name' => 'Monthly Plan Feedback',
                    'period_label' => "{$sub->month} {$sub->year}",
                    'audit_module' => 'monthly_plans',
                    'url' => route('monthly.plans', [
                        'department_id' => $sub->department_id,
                        'year' => $sub->year,
                        'month' => $sub->month,
                    ]),
                ];

            case 'monthly_report':
                $rep = MonthlyReport::find($targetId);
                if (!$rep) {
                    return null;
                }
                return [
                    'department_id' => (int) $rep->department_id,
                    'original_comment' => $rep->gm_feedback,
                    'item_title' => "Monthly Performance Report ({$rep->month} {$rep->year})",
                    'scope_name' => 'Monthly Performance Feedback',
                    'period_label' => "{$rep->month} {$rep->year}",
                    'audit_module' => 'performance',
                    'url' => route('monthly.performance', [
                        'department_id' => $rep->department_id,
                        'year' => $rep->year,
                        'month' => $rep->month,
                    ]),
                ];

            case 'weekly_report':
                $rep = WeeklyReport::find($targetId);
                if (!$rep) {
                    return null;
                }
                $isPerf = ($sourceContext === 'weekly_performance');
                return [
                    'department_id' => (int) $rep->department_id,
                    'original_comment' => $rep->gm_feedback,
                    'item_title' => "Week {$rep->week_number} Report ({$rep->month} {$rep->year})",
                    'scope_name' => $isPerf ? 'Weekly Performance Feedback' : 'Weekly Plan Feedback',
                    'period_label' => "Week {$rep->week_number} ({$rep->month} {$rep->year})",
                    'audit_module' => $isPerf ? 'performance' : 'weekly_plans',
                    'url' => route($isPerf ? 'weekly.performance' : 'weekly.plans', [
                        'department_id' => $rep->department_id,
                        'year' => $rep->year,
                        'month' => $rep->month,
                        'week' => $rep->week_number,
                    ]),
                ];

            case 'strategy_comment':
                $sc = StrategyComment::with('annualGoal')->find($targetId);
                if (!$sc) {
                    return null;
                }
                $goalCode = $sc->annualGoal ? $sc->annualGoal->goal_code : '';
                $goalTitle = $sc->annualGoal ? "[{$goalCode}] {$sc->annualGoal->title}" : "Strategic Plan #{$sc->annual_goal_id}";
                return [
                    'department_id' => (int) $sc->department_id,
                    'original_comment' => $sc->comment_text,
                    'item_title' => $goalTitle,
                    'scope_name' => 'Active Strategic Plan',
                    'period_label' => "{$sc->month} {$sc->year}",
                    'audit_module' => 'strategy',
                    'url' => route('strategy.annual', [
                        'year' => $sc->year,
                        'month' => $sc->month,
                    ]),
                    'gm_url' => route('strategy.activation', [
                        'year' => $sc->year,
                        'month' => $sc->month,
                        'search' => $goalCode,
                    ]),
                ];
        }

        return null;
    }
}
