<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\ReasonCategory;
use App\Models\Submission;
use App\Models\WeeklyAchievement;
use App\Models\WeeklyChallenge;
use App\Models\WeeklyReport;
use App\Models\WeeklyTask;
use App\Models\WeeklyTaskResult;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PerformanceController extends Controller
{
    public function execution(Request $request)
    {
        $user = Auth::user();
        $selectedYear = $request->query('year', kaldis_setting('current_planning_year', config('kaldis.current_planning_year')));
        $selectedMonth = $request->query('month', kaldis_setting('current_planning_month', config('kaldis.current_planning_month')));
        $defaultWeek = function_exists('get_current_planning_week') ? get_current_planning_week($selectedYear, $selectedMonth) : 1;
        $selectedWeek = max(1, min(5, (int)$request->query('week', $defaultWeek)));
        $nextPeriod = function_exists('get_next_planning_week')
            ? get_next_planning_week($selectedYear, $selectedMonth, $selectedWeek)
            : ['year' => $selectedYear, 'month' => $selectedMonth, 'week' => min(5, $selectedWeek + 1)];
        $nextWeek = $nextPeriod['week'];

        if ($user->canAccessAllDepartments()) {
            $allDepartments = Department::where('active', 1)->orderBy('department_name')->get();
            $requestedDeptId = $request->query('department_id');
            $deptId = !empty($requestedDeptId) ? (int)$requestedDeptId : null;
        } else {
            $deptId = $user->department_id;
            $allDepartments = Department::where('id', $deptId)->get();
        }

        $department = $deptId ? Department::findOrFail($deptId) : null;

        if ($department) {
            $submission = Submission::where('department_id', $deptId)
                ->where('year', $selectedYear)
                ->where('month', $selectedMonth)
                ->where('week_number', $selectedWeek)
                ->first();

            $weeklyReport = WeeklyReport::with('commentReplies.user')
                ->where('department_id', $deptId)
                ->where('year', $selectedYear)
                ->where('month', $selectedMonth)
                ->where('week_number', $selectedWeek)
                ->first();

            if ($submission && $weeklyReport && empty($submission->gm_feedback) && !empty($weeklyReport->gm_feedback)) {
                $submission->gm_feedback = $weeklyReport->gm_feedback;
                $submission->gm_feedback_at = $weeklyReport->gm_feedback_at;
            }

            $isSubmitted = is_weekly_performance_submitted($weeklyReport, $submission);
            $isDraftHiddenForGm = $user->isGM() && !$isSubmitted;

            if ($isDraftHiddenForGm) {
                $tasks = collect();
                $achievements = collect();
                $challenges = collect();
                $totalTasks = 0;
                $doneTasks = 0;
                $notDoneTasks = 0;
                $unratedTasks = 0;
                $completionRate = 0;
            } else {
                $tasks = WeeklyTask::with(['monthlyPlan.annualGoal', 'result.commentReplies.user', 'commentReplies.user'])
                    ->where('department_id', $deptId)
                    ->where('year', $selectedYear)
                    ->where('month', $selectedMonth)
                    ->where('week_number', $selectedWeek)
                    ->orderBy('plan_type', 'desc')
                    ->orderBy('id')
                    ->get();

                $achievements = WeeklyAchievement::where('department_id', $deptId)
                    ->where('year', $selectedYear)
                    ->where('month', $selectedMonth)
                    ->where('week_number', $selectedWeek)
                    ->get();

                $challenges = WeeklyChallenge::where('department_id', $deptId)
                    ->where('year', $selectedYear)
                    ->where('month', $selectedMonth)
                    ->where('week_number', $selectedWeek)
                    ->get();

                $totalTasks = $tasks->count();
                $doneTasks = $tasks->filter(fn($t) => $t->result && $t->result->result === 'DONE')->count();
                $notDoneTasks = $tasks->filter(fn($t) => $t->result && $t->result->result === 'NOT_DONE')->count();
                $unratedTasks = $totalTasks - ($doneTasks + $notDoneTasks);
                $completionRate = $totalTasks > 0 ? round(($doneTasks / $totalTasks) * 100, 1) : 0;
            }

            $nextWeekTasks = WeeklyTask::where('department_id', $deptId)
                ->where('year', $nextPeriod['year'])
                ->where('month', $nextPeriod['month'])
                ->where('week_number', $nextPeriod['week'])
                ->get();
            $nextWeekTasksCount = $nextWeekTasks->count();
            $nextWeekStratCount = $nextWeekTasks->where('plan_type', 'STRATEGY')->count();
            $nextWeekOpsCount = $nextWeekTasks->where('plan_type', 'OPERATIONAL')->count();
            $deptSummaries = collect();
        } else {
            $tasks = collect();
            $achievements = collect();
            $challenges = collect();
            $submission = null;
            $weeklyReport = null;
            $isDraftHiddenForGm = false;
            $totalTasks = 0;
            $doneTasks = 0;
            $notDoneTasks = 0;
            $unratedTasks = 0;
            $completionRate = 0;
            $nextWeekTasksCount = 0;
            $nextWeekStratCount = 0;
            $nextWeekOpsCount = 0;

            $deptAggs = DB::table('weekly_tasks as wt')
                ->leftJoin('weekly_task_results as wtr', 'wt.id', '=', 'wtr.weekly_task_id')
                ->where('wt.year', $selectedYear)
                ->where('wt.month', $selectedMonth)
                ->where('wt.week_number', $selectedWeek)
                ->select(
                    'wt.department_id',
                    DB::raw('COUNT(wt.id) as total'),
                    DB::raw("SUM(CASE WHEN wtr.result = 'DONE' THEN 1 ELSE 0 END) as done"),
                    DB::raw("SUM(CASE WHEN wtr.result = 'NOT_DONE' THEN 1 ELSE 0 END) as not_done")
                )
                ->groupBy('wt.department_id')
                ->get()
                ->keyBy('department_id');

            $deptSubs = Submission::where('year', $selectedYear)
                ->where('month', $selectedMonth)
                ->where('week_number', $selectedWeek)
                ->get()
                ->keyBy('department_id');

            $deptReports = WeeklyReport::where('year', $selectedYear)
                ->where('month', $selectedMonth)
                ->where('week_number', $selectedWeek)
                ->get()
                ->keyBy('department_id');

            $deptSummaries = $allDepartments->map(function ($d) use ($deptAggs, $deptSubs, $deptReports, $user) {
                $sub = $deptSubs->get($d->id);
                $rep = $deptReports->get($d->id);
                if ($user->isGM() && !is_weekly_performance_submitted($rep, $sub)) {
                    return [
                        'department' => $d,
                        'total' => 0,
                        'done' => 0,
                        'not_done' => 0,
                        'rate' => 0,
                        'submission' => ($sub && $sub->isDelayPending()) ? $sub : null,
                    ];
                }
                $agg = $deptAggs->get($d->id);
                $total = (int)($agg->total ?? 0);
                $done = (int)($agg->done ?? 0);
                $notDone = (int)($agg->not_done ?? 0);
                return [
                    'department' => $d,
                    'total' => $total,
                    'done' => $done,
                    'not_done' => $notDone,
                    'rate' => $total > 0 ? round(($done / $total) * 100, 1) : 0,
                    'submission' => $sub,
                ];
            });
        }

        $cycleDeadline = function_exists('get_weekly_cycle_deadline')
            ? get_weekly_cycle_deadline($selectedYear, $selectedMonth, $selectedWeek)
            : null;

        return view('weekly.performance', compact(
            'department',
            'tasks',
            'achievements',
            'challenges',
            'submission',
            'weeklyReport',
            'isDraftHiddenForGm',
            'totalTasks',
            'doneTasks',
            'notDoneTasks',
            'unratedTasks',
            'completionRate',
            'nextPeriod',
            'nextWeek',
            'nextWeekTasksCount',
            'nextWeekStratCount',
            'nextWeekOpsCount',
            'allDepartments',
            'deptSummaries',
            'selectedYear',
            'selectedMonth',
            'selectedWeek',
            'cycleDeadline'
        ));
    }

    public function saveEvaluation(Request $request)
    {
        $statusInput = $request->input('status');
        // Accept either DONE/NOT DONE or DONE/NOT_DONE
        $status = ($statusInput === 'NOT DONE' || $statusInput === 'NOT_DONE') ? 'NOT_DONE' : 'DONE';

        $validated = $request->validate([
            'weekly_task_id' => 'required|exists:weekly_tasks,id',
            'status' => 'required',
            'comment' => 'nullable|string',
            'actual_output' => 'nullable|string',
            'reason_explanation' => 'required_if:status,NOT DONE,NOT_DONE|nullable|string',
            'not_done_explanation' => 'nullable|string',
            'next_action' => 'required_if:status,NOT DONE,NOT_DONE|nullable|string',
            'next_action_deadline' => 'nullable|date',
            'expected_completion_date' => 'nullable|date',
        ]);

        $task = WeeklyTask::findOrFail($validated['weekly_task_id']);
        $user = Auth::user();

        if (!$user->canAccessAllDepartments() && $user->department_id != $task->department_id) {
            abort(403, 'Unauthorized department.');
        }

        // Re-evaluation check using Role Permissions Matrix & Maximum Repeat limit
        $existingResult = WeeklyTaskResult::where('weekly_task_id', $task->id)->first();
        $wasAlreadyEvaluated = $existingResult && in_array($existingResult->result, ['DONE', 'NOT_DONE'], true);
        $isLimitedEdit = false;
        $newEditCount = (int)($existingResult->edit_count ?? 0);
        $editMax = 0;

        if ($wasAlreadyEvaluated) {
            $editCheck = kaldis_can_edit_item(
                'weekly_performance',
                $newEditCount,
                $user,
                (int)$task->department_id,
                $existingResult
            );
            if (!$editCheck['allowed']) {
                if ($request->wantsJson() || $request->ajax()) {
                    return response()->json(['success' => false, 'message' => $editCheck['reason']], $editCheck['has_permission'] ? 422 : 403);
                }
                return back()->with('error', $editCheck['reason']);
            }
            if (!$editCheck['unlimited'] && \Illuminate\Support\Facades\Schema::hasColumn('weekly_task_results', 'edit_count')) {
                $isLimitedEdit = true;
                $newEditCount++;
                $editMax = $editCheck['max'];
            }
        }

        $explanation = $validated['not_done_explanation'] ?? ($validated['reason_explanation'] ?? null);
        $deadline = $validated['expected_completion_date'] ?? ($validated['next_action_deadline'] ?? null);
        $comment = $validated['comment'] ?? ($validated['actual_output'] ?? null);

        $resultPayload = [
            'department_id' => $task->department_id,
            'year' => $task->year,
            'month' => $task->month,
            'week_number' => $task->week_number,
            'result' => $status,
            'completed_at' => now(),
            'completed_by' => $user->id,
            'comment' => $status === 'DONE' ? $comment : null,
            'not_done_reason_id' => null,
            'not_done_explanation' => $status === 'NOT_DONE' ? $explanation : null,
            'next_action' => $status === 'NOT_DONE' ? ($validated['next_action'] ?? null) : null,
            'expected_completion_date' => $status === 'NOT_DONE' ? $deadline : null,
        ];
        if ($isLimitedEdit) {
            $resultPayload['edit_count'] = $newEditCount;
        }

        $result = WeeklyTaskResult::updateOrCreate(
            ['weekly_task_id' => $task->id],
            $resultPayload
        );

        $repeatNote = $isLimitedEdit ? " [Edit {$newEditCount}/{$editMax}]" : '';
        AuditLog::log(
            'EVALUATE_TASK',
            'performance',
            "Task '{$task->task_title}' evaluated as {$status}" . (!empty($comment) ? " (Comment: {$comment})" : '') . $repeatNote,
            $task->id
        );

        // Keep existing WeeklyReport metrics synchronized immediately so closing reports never show stale 0%
        $existingReport = WeeklyReport::where('department_id', $task->department_id)
            ->where('year', $task->year)
            ->where('month', $task->month)
            ->where('week_number', $task->week_number)
            ->first();

        if ($existingReport) {
            $tot = WeeklyTask::where('department_id', $task->department_id)
                ->where('year', $task->year)
                ->where('month', $task->month)
                ->where('week_number', $task->week_number)
                ->count();
            $done = DB::table('weekly_tasks as wt')
                ->join('weekly_task_results as wtr', 'wt.id', '=', 'wtr.weekly_task_id')
                ->where('wt.department_id', $task->department_id)
                ->where('wt.year', $task->year)
                ->where('wt.month', $task->month)
                ->where('wt.week_number', $task->week_number)
                ->where('wtr.result', 'DONE')
                ->count();
            $notDone = DB::table('weekly_tasks as wt')
                ->join('weekly_task_results as wtr', 'wt.id', '=', 'wtr.weekly_task_id')
                ->where('wt.department_id', $task->department_id)
                ->where('wt.year', $task->year)
                ->where('wt.month', $task->month)
                ->where('wt.week_number', $task->week_number)
                ->where('wtr.result', 'NOT_DONE')
                ->count();
            $existingReport->total_tasks = $tot;
            $existingReport->done_tasks = $done;
            $existingReport->not_done_tasks = $notDone;
            $existingReport->completion_percentage = $tot > 0 ? round(($done / $tot) * 100, 1) : 0;
            $existingReport->save();
        }

        $msg = "Task evaluated as " . ($status === 'NOT_DONE' ? 'NOT DONE' : 'DONE') . ($isLimitedEdit ? " (Edit {$newEditCount}/{$editMax} used)." : '.');
        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'status' => $status,
                'message' => $msg,
            ]);
        }

        return back()->with('success', $msg);
    }

    public function updateResult(Request $request, $id)
    {
        $user = Auth::user();

        $validated = $request->validate([
            'weekly_task_id' => 'nullable|exists:weekly_tasks,id',
            'result' => 'required|in:DONE,NOT_DONE',
            'comment' => 'nullable|string',
            'not_done_explanation' => 'nullable|string',
            'reason_explanation' => 'nullable|string',
            'next_action' => 'nullable|string',
            'expected_completion_date' => 'nullable|date',
            'next_action_deadline' => 'nullable|date',
        ]);

        // Always look up by weekly_task_id first to prevent ID collision between weekly_tasks and weekly_task_results
        $taskResult = null;
        if (!empty($validated['weekly_task_id'])) {
            $taskResult = WeeklyTaskResult::where('weekly_task_id', $validated['weekly_task_id'])->first();
        }
        if (!$taskResult) {
            $taskResult = WeeklyTaskResult::find($id) ?: WeeklyTaskResult::where('weekly_task_id', $id)->first();
        }

        $targetTask = null;
        if ($taskResult) {
            $targetTask = WeeklyTask::find($taskResult->weekly_task_id);
        } else {
            $targetTask = WeeklyTask::findOrFail($validated['weekly_task_id'] ?? $id);
        }

        $deptId = (int)($taskResult->department_id ?? $targetTask->department_id);
        $wasAlreadyEvaluated = $taskResult && in_array($taskResult->result, ['DONE', 'NOT_DONE'], true);
        $editCheck = kaldis_can_edit_item(
            'weekly_performance',
            (int)($taskResult->edit_count ?? 0),
            $user,
            $deptId,
            $taskResult
        );

        if (!$editCheck['allowed']) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $editCheck['reason']], $editCheck['has_permission'] ? 422 : 403);
            }
            if (!$editCheck['has_permission']) {
                abort(403, $editCheck['reason']);
            }
            return back()->with('error', $editCheck['reason']);
        }

        $status = $validated['result'];
        $explanation = trim((string)($validated['not_done_explanation'] ?? ($validated['reason_explanation'] ?? '')));
        if ($status === 'NOT_DONE' && $explanation === '') {
            $msg = 'Please provide a reason why the performance status is being set to NOT DONE.';
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $msg,
                    'errors' => ['not_done_explanation' => [$msg]],
                ], 422);
            }
            return back()->withInput()->withErrors(['not_done_explanation' => $msg])->with('error', $msg);
        }

        $deadline = $validated['expected_completion_date'] ?? ($validated['next_action_deadline'] ?? null);
        $comment = $validated['comment'] ?? null;

        $previousStatus = $taskResult ? $taskResult->result : null;

        if (!$taskResult) {
            $task = $targetTask;
            $taskResult = new WeeklyTaskResult();
            $taskResult->weekly_task_id = $task->id;
            $taskResult->department_id = $task->department_id;
            $taskResult->year = $task->year;
            $taskResult->month = $task->month;
            $taskResult->week_number = $task->week_number;
            $taskResult->completed_by = $user->id;
        }

        $isLimitedRole = !$editCheck['unlimited'] && $wasAlreadyEvaluated;
        $newEditCount = (int)($taskResult->edit_count ?? 0);
        if ($isLimitedRole && \Illuminate\Support\Facades\Schema::hasColumn('weekly_task_results', 'edit_count')) {
            $newEditCount++;
            $taskResult->edit_count = $newEditCount;
        }

        $taskResult->result = $status;
        $taskResult->completed_at = now();
        $taskResult->comment = ($status === 'DONE') ? $comment : null;
        $taskResult->not_done_reason_id = null;
        $taskResult->not_done_explanation = ($status === 'NOT_DONE') ? $explanation : null;
        $taskResult->next_action = ($status === 'NOT_DONE') ? ($validated['next_action'] ?? null) : null;
        $taskResult->expected_completion_date = ($status === 'NOT_DONE') ? $deadline : null;
        $taskResult->save();

        // Recompute WeeklyReport if existing for this department/week
        $report = WeeklyReport::where('department_id', $taskResult->department_id)
            ->where('year', $taskResult->year)
            ->where('month', $taskResult->month)
            ->where('week_number', $taskResult->week_number)
            ->first();

        if ($report) {
            $tot = WeeklyTask::where('department_id', $taskResult->department_id)
                ->where('year', $taskResult->year)
                ->where('month', $taskResult->month)
                ->where('week_number', $taskResult->week_number)
                ->count();
            $done = DB::table('weekly_tasks as wt')
                ->join('weekly_task_results as wtr', 'wt.id', '=', 'wtr.weekly_task_id')
                ->where('wt.department_id', $taskResult->department_id)
                ->where('wt.year', $taskResult->year)
                ->where('wt.month', $taskResult->month)
                ->where('wt.week_number', $taskResult->week_number)
                ->where('wtr.result', 'DONE')
                ->count();
            $notDone = DB::table('weekly_tasks as wt')
                ->join('weekly_task_results as wtr', 'wt.id', '=', 'wtr.weekly_task_id')
                ->where('wt.department_id', $taskResult->department_id)
                ->where('wt.year', $taskResult->year)
                ->where('wt.month', $taskResult->month)
                ->where('wt.week_number', $taskResult->week_number)
                ->where('wtr.result', 'NOT_DONE')
                ->count();
            $rate = $tot > 0 ? round(($done / $tot) * 100) : 0;
            $report->total_tasks = $tot;
            $report->done_tasks = $done;
            $report->not_done_tasks = $notDone;
            $report->completion_percentage = $rate;
            $report->save();
        }

        $isExecutive = $user->isGM() || $user->isSuperAdmin();
        $actorTitle = $user->isGM() ? 'General Manager' : ($user->isSuperAdmin() ? 'Administrator' : 'Department Head');
        $actorAction = $user->isGM() ? 'GM_UPDATE_PERFORMANCE_RESULT' : ($user->isSuperAdmin() ? 'ADMIN_UPDATE_PERFORMANCE_RESULT' : 'DEPT_UPDATE_PERFORMANCE_RESULT');
        $repeatNote = $isLimitedRole ? " [Edit {$newEditCount}/{$editCheck['max']}]" : '';
        AuditLog::log(
            $actorAction,
            'performance',
            "{$actorTitle} {$user->name} updated performance evaluation for task #{$taskResult->weekly_task_id} to {$status}" . ($status === 'NOT_DONE' ? " (Reason: {$explanation})" : '') . $repeatNote,
            $taskResult->id
        );

        if ($taskResult->department_id && $isExecutive && ($previousStatus !== $status || $status === 'NOT_DONE')) {
            $taskModel = $taskResult->task ?: WeeklyTask::find($taskResult->weekly_task_id);
            $deptModel = Department::find($taskResult->department_id);
            $deptCode = $deptModel->department_code ?? "Dept #{$taskResult->department_id}";
            $taskTitleText = $taskModel ? $taskModel->task_title : "Task #{$taskResult->weekly_task_id}";
            $statusDisplay = $status === 'NOT_DONE' ? '🔴 NOT DONE' : '✅ DONE';
            $targetUrl = route('weekly.performance', [
                'department_id' => $taskResult->department_id,
                'year' => $taskResult->year,
                'month' => $taskResult->month,
                'week' => $taskResult->week_number,
            ]);
            $msgBody = "{$actorTitle} updated the performance evaluation for <b>Week {$taskResult->week_number} ({$taskResult->month} {$taskResult->year})</b>:\n\n"
                . "• <b>Task:</b> " . htmlspecialchars($taskTitleText, ENT_QUOTES, 'UTF-8') . "\n"
                . "• <b>Status:</b> <b>{$statusDisplay}</b>\n";
            if ($status === 'NOT_DONE' && $explanation !== '') {
                $msgBody .= "• <b>Reason:</b> " . htmlspecialchars($explanation, ENT_QUOTES, 'UTF-8') . "\n";
            } elseif ($status === 'DONE' && !empty($comment)) {
                $msgBody .= "• <b>Note:</b> " . htmlspecialchars($comment, ENT_QUOTES, 'UTF-8') . "\n";
            }
            $msgBody .= "• <b>By:</b> " . htmlspecialchars($user->full_name ?: $user->username, ENT_QUOTES, 'UTF-8');

            notify_department_head(
                (int) $taskResult->department_id,
                "Performance Status Updated ({$deptCode} - W{$taskResult->week_number}): " . ($status === 'NOT_DONE' ? 'NOT DONE' : 'DONE'),
                $msgBody,
                $targetUrl
            );
        }

        $successMsg = "Performance evaluation for task #{$taskResult->weekly_task_id} successfully updated by {$actorTitle}" . ($isLimitedRole ? " (Edit {$newEditCount}/{$editCheck['max']} used)." : '.');
        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'status' => $status,
                'message' => $successMsg,
            ]);
        }

        return back()->with('success', $successMsg);
    }

    public function saveAchievement(Request $request)
    {
        $validated = $request->validate([
            'department_id' => 'required|exists:departments,id',
            'year' => 'required|string',
            'month' => 'required|string',
            'week_number' => 'required|integer|min:1|max:5',
            'achievement_title' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'achievement_text' => 'nullable|string',
            'quantified_result' => 'nullable|string|max:100',
        ]);

        $title = trim($validated['achievement_title'] ?? '');
        $desc = trim($validated['description'] ?? '');
        $text = $validated['achievement_text'] ?? ($title !== '' ? $title . ($desc !== '' ? ' - ' . $desc : '') : $desc);
        if (empty($text)) {
            $text = 'Weekly achievement recorded';
        }

        $ach = WeeklyAchievement::create([
            'department_id' => $validated['department_id'],
            'year' => $validated['year'],
            'month' => $validated['month'],
            'week_number' => $validated['week_number'],
            'achievement_text' => $text,
            'created_by' => Auth::id(),
        ]);

        AuditLog::log('CREATE_ACHIEVEMENT', 'performance', "Recorded achievement", $ach->id);

        return back()->with('success', 'Weekly achievement logged successfully.');
    }

    public function deleteAchievement($id)
    {
        $ach = WeeklyAchievement::findOrFail($id);
        $user = Auth::user();

        if (!$user->canAccessAllDepartments() && $user->department_id != $ach->department_id) {
            abort(403);
        }

        $ach->delete();

        AuditLog::log('DELETE_ACHIEVEMENT', 'performance', "Deleted achievement", $id);
        return back()->with('success', 'Achievement removed.');
    }

    public function saveChallenge(Request $request)
    {
        $validated = $request->validate([
            'department_id' => 'required|exists:departments,id',
            'year' => 'required|string',
            'month' => 'required|string',
            'week_number' => 'required|integer|min:1|max:5',
            'challenge_title' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'challenge_text' => 'nullable|string',
            'related_weekly_task_id' => 'nullable|exists:weekly_tasks,id',
        ]);

        $title = trim($validated['challenge_title'] ?? '');
        $desc = trim($validated['description'] ?? '');
        $text = $validated['challenge_text'] ?? ($title !== '' ? $title . ($desc !== '' ? ' - ' . $desc : '') : $desc);
        if (empty($text)) {
            $text = 'Weekly challenge recorded';
        }

        $challenge = WeeklyChallenge::create([
            'department_id' => $validated['department_id'],
            'year' => $validated['year'],
            'month' => $validated['month'],
            'week_number' => $validated['week_number'],
            'challenge_text' => $text,
            'related_weekly_task_id' => $validated['related_weekly_task_id'] ?? null,
            'created_by' => Auth::id(),
        ]);

        AuditLog::log('CREATE_CHALLENGE', 'performance', "Recorded challenge", $challenge->id);

        return back()->with('success', 'Weekly challenge logged successfully.');
    }

    public function deleteChallenge($id)
    {
        $challenge = WeeklyChallenge::findOrFail($id);
        $user = Auth::user();

        if (!$user->canAccessAllDepartments() && $user->department_id != $challenge->department_id) {
            abort(403);
        }

        $challenge->delete();

        AuditLog::log('DELETE_CHALLENGE', 'performance', "Deleted challenge", $id);
        return back()->with('success', 'Challenge removed.');
    }

    public function submitReport(Request $request)
    {
        $validated = $request->validate([
            'department_id' => 'required|exists:departments,id',
            'year' => 'required|string',
            'month' => 'required|string',
            'week_number' => 'required|integer|min:1|max:5',
            'report_summary' => 'nullable|string',
            'notes' => 'nullable|string',
            'delay_reason' => 'nullable|string|max:1000',
        ]);

        $deptId = $validated['department_id'];
        $user = Auth::user();

        if (!$user->canAccessAllDepartments() && $user->department_id != $deptId) {
            abort(403, 'Unauthorized department.');
        }

        $tasks = WeeklyTask::with('result')
            ->where('department_id', $deptId)
            ->where('year', $validated['year'])
            ->where('month', $validated['month'])
            ->where('week_number', $validated['week_number'])
            ->get();

        $totalTasks = $tasks->count();

        if ($totalTasks === 0) {
            return back()->withErrors(['submission' => 'Cannot submit an empty report. Please add weekly tasks first.']);
        }

        $unratedTasks = $tasks->filter(fn($t) => !$t->result || !in_array($t->result->result, ['DONE', 'NOT_DONE']))->count();

        if ($unratedTasks > 0) {
            return back()->withErrors(['submission' => "Cannot submit report: {$unratedTasks} task(s) have not been evaluated as DONE or NOT DONE."]);
        }

        $doneTasks = $tasks->filter(fn($t) => $t->result->result === 'DONE')->count();
        $notDoneTasks = $tasks->filter(fn($t) => $t->result->result === 'NOT_DONE')->count();
        $completionRate = round(($doneTasks / $totalTasks) * 100, 2);

        // Determine ON_TIME or LATE compliance based on Monday 6:30 LT (12:30 PM) cutoff
        $now = Carbon::now('Africa/Addis_Ababa');
        $deadlineInfo = function_exists('get_weekly_cycle_deadline')
            ? get_weekly_cycle_deadline($validated['year'], $validated['month'], (int)$validated['week_number'], $now)
            : [
                'deadline_carbon' => $now,
                'deadline_display' => 'Monday 6:30 LT (12:30 PM)',
                'compliance' => 'ON_TIME'
            ];
        $deadline = $deadlineInfo['deadline_carbon'];
        $compliance = $deadlineInfo['compliance'];

        // Check if GM previously approved delay
        $existingReport = WeeklyReport::where('department_id', $deptId)
            ->where('year', $validated['year'])
            ->where('month', $validated['month'])
            ->where('week_number', $validated['week_number'])
            ->first();

        $delayReason = $validated['delay_reason'] ?? ($existingReport->delay_reason ?? null);
        $delayStatus = $existingReport->delay_status ?? null;

        if ($existingReport && ($existingReport->delay_status === 'APPROVED' || $existingReport->submission_status === 'DELAY_APPROVED')) {
            $compliance = 'DELAY_APPROVED';
            $delayStatus = 'APPROVED';
        } elseif ($compliance === 'LATE' && !empty($delayReason) && $delayStatus !== 'APPROVED') {
            $delayStatus = 'PENDING';
        }

        DB::transaction(function () use ($validated, $totalTasks, $doneTasks, $notDoneTasks, $completionRate, $compliance, $deadline, $delayReason, $delayStatus, $user, $now) {
            $reportData = [
                'status' => 'SUBMITTED',
                'total_tasks' => $totalTasks,
                'done_tasks' => $doneTasks,
                'not_done_tasks' => $notDoneTasks,
                'completion_percentage' => $completionRate,
                'submitted_by' => $user->id,
                'submitted_at' => $now,
                'submission_status' => $compliance,
                'notes' => $validated['notes'] ?? ($validated['report_summary'] ?? ''),
            ];

            if (!empty($delayReason)) {
                $reportData['delay_reason'] = $delayReason;
                $reportData['delay_status'] = $delayStatus ?: 'PENDING';
            }

            WeeklyReport::updateOrCreate(
                [
                    'department_id' => $validated['department_id'],
                    'year' => $validated['year'],
                    'month' => $validated['month'],
                    'week_number' => $validated['week_number'],
                ],
                $reportData
            );

            $subData = [
                'deadline_at' => $deadline,
                'submitted_at' => $now,
                'status' => $compliance,
                'submission_channel' => 'WEB',
                'submitted_by' => $user->id,
                'remarks' => $validated['notes'] ?? ($validated['report_summary'] ?? ''),
            ];

            if (!empty($delayReason)) {
                $subData['delay_reason'] = $delayReason;
                $subData['delay_status'] = $delayStatus ?: 'PENDING';
            }

            Submission::updateOrCreate(
                [
                    'department_id' => $validated['department_id'],
                    'year' => $validated['year'],
                    'month' => $validated['month'],
                    'week_number' => $validated['week_number'],
                ],
                $subData
            );

            AuditLog::log(
                'SUBMIT_WEEKLY_REPORT',
                'performance',
                "Submitted weekly report for Week {$validated['week_number']} ({$compliance}, {$completionRate}%)"
            );
        });

        // Dispatch GM notification (In-app + Telegram) with Official Vouchers
        $dept = Department::find($deptId);
        $statusEmoji = ($compliance === 'ON_TIME' || $compliance === 'DELAY_APPROVED') ? '🟢 [ON-TIME]' : '🟡 [LATE]';
        $statusBadge = ($compliance === 'DELAY_APPROVED')
            ? '🟢 DELAY APPROVED (EXCUSED ON-TIME)'
            : (($compliance === 'ON_TIME') ? '🟢 ON-TIME SUBMISSION' : '🟡 LATE SUBMISSION');
        $deptCode = htmlspecialchars($dept->department_code ?? "Dept #{$deptId}", ENT_QUOTES, 'UTF-8');
        $deptName = htmlspecialchars($dept->department_name ?? 'Department', ENT_QUOTES, 'UTF-8');

        // Check and link the upcoming week operational plan (Week W performance + next cycle Week W+1 or Next Month W1 plan)
        $nextPeriod = function_exists('get_next_planning_week')
            ? get_next_planning_week($validated['year'], $validated['month'], (int)$validated['week_number'])
            : ['year' => $validated['year'], 'month' => $validated['month'], 'week' => min(5, (int)$validated['week_number'] + 1)];
        $nextWeek = $nextPeriod['week'];
        $nextMonth = $nextPeriod['month'];
        $nextYear = $nextPeriod['year'];

        $nextWeekTasks = WeeklyTask::where('department_id', $deptId)
            ->where('year', $nextYear)
            ->where('month', $nextMonth)
            ->where('week_number', $nextWeek)
            ->get();
        $nextWeekCount = $nextWeekTasks->count();
        $nextWeekStrat = $nextWeekTasks->where('plan_type', 'STRATEGY')->count();
        $nextWeekOps = $nextWeekTasks->where('plan_type', 'OPERATIONAL')->count();

        if ($nextWeekCount > 0) {
            $existingNextPlan = \App\Models\WeeklyPlan::where('department_id', $deptId)
                ->where('year', $nextYear)
                ->where('month', $nextMonth)
                ->where('week_number', $nextWeek)
                ->first();

            $nextPlanTiming = ($existingNextPlan && ($existingNextPlan->delay_status === 'APPROVED' || $existingNextPlan->submission_status === 'DELAY_APPROVED'))
                ? 'DELAY_APPROVED'
                : $compliance;

            $planPayload = [
                'status' => 'SUBMITTED',
                'submitted_at' => $existingNextPlan && $existingNextPlan->submitted_at ? $existingNextPlan->submitted_at : $now,
                'submission_status' => ($existingNextPlan && in_array($existingNextPlan->submission_status, ['ON_TIME', 'LATE', 'DELAY_APPROVED']))
                    ? $existingNextPlan->submission_status
                    : $nextPlanTiming,
                'created_by' => $user->id,
            ];

            try {
                if (\Illuminate\Support\Facades\Schema::hasColumn('weekly_plans', 'notes')) {
                    $planPayload['notes'] = "Submitted in combined weekly cycle with Week {$validated['week_number']} ({$validated['month']}) performance report.";
                }
            } catch (\Throwable $e) {}

            \App\Models\WeeklyPlan::updateOrCreate(
                [
                    'department_id' => $deptId,
                    'year' => $nextYear,
                    'month' => $nextMonth,
                    'week_number' => $nextWeek,
                ],
                $planPayload
            );
        }

        // Dual Official Vouchers: Performance Report + Upcoming Task Plan
        $perfVoucherUrl = route('weekly.voucher', [
            'department_id' => $deptId,
            'year' => $validated['year'],
            'month' => $validated['month'],
            'week' => $validated['week_number'],
            'type' => 'performance',
        ]);

        $planVoucherUrl = route('weekly.voucher', [
            'department_id' => $deptId,
            'year' => $nextYear,
            'month' => $nextMonth,
            'week' => $nextWeek,
            'type' => 'plan',
        ]);

        if ($nextWeekCount > 0) {
            $notifTitle = "📝 Weekly Task Scheduled: {$deptCode}";
            $notifMessage = "<b>{$deptName}</b> has officially submitted their <b>Weekly Task Schedule</b> for <b>Week {$nextWeek} ({$nextMonth} {$nextYear})</b> along with <b>Week {$validated['week_number']} ({$validated['month']}) Performance Report</b>.\n\n"
                          . "📋 <b>WEEK {$nextWeek} SCHEDULED TASKS ({$nextWeekCount} Total)</b>\n"
                          . "• <b>Breakdown:</b> {$nextWeekStrat} Strategic | {$nextWeekOps} Operational\n\n";

            $displayNext = $nextWeekTasks->take(10);
            $tNum = 1;
            foreach ($displayNext as $t) {
                $tTitle = htmlspecialchars($t->task_title, ENT_QUOTES, 'UTF-8');
                $notifMessage .= "{$tNum}. <b>{$tTitle}</b>\n";
                $tNum++;
            }
            if ($nextWeekCount > 10) {
                $remCount = $nextWeekCount - 10;
                $notifMessage .= "   <i>... and {$remCount} more task(s) (view Plan Voucher)</i>\n";
            }

            $notifMessage .= "\n━━━━━━━━━━━━━━━━━━━━━━━━━━\n"
                           . "📊 <b>LAST WEEK PERFORMANCE REPORT (Week {$validated['week_number']}, {$validated['month']} {$validated['year']})</b>\n"
                           . "• <b>Completion Rate:</b> <b>{$completionRate}%</b>\n"
                           . "• <b>Binary Execution:</b> <b>{$doneTasks} DONE</b> &bull; <b>{$notDoneTasks} NOT DONE</b> ({$totalTasks} planned)\n"
                           . "• <b>Submission Status:</b> <b>{$statusBadge}</b>\n";
        } else {
            $notifTitle = "{$statusEmoji} Weekly Performance Report: {$deptCode}";
            $notifMessage = "<b>{$deptName}</b> has officially submitted their Weekly Performance Report for <b>Week {$validated['week_number']} ({$validated['month']} {$validated['year']})</b>.\n\n"
                          . "📊 <b>WEEK {$validated['week_number']} PERFORMANCE EXECUTION</b>\n"
                          . "• <b>Timing Status:</b> <b>{$statusBadge}</b>\n"
                          . "• <b>Completion Rate:</b> <b>{$completionRate}%</b>\n"
                          . "• <b>Binary Execution:</b> <b>{$doneTasks} DONE</b> &bull; <b>{$notDoneTasks} NOT DONE</b> ({$totalTasks} planned)\n\n"
                          . "ℹ️ <i>Notice: No upcoming tasks have been scheduled yet for Week {$nextWeek} ({$nextMonth}).</i>\n";
        }

        $remarks = !empty($validated['notes']) ? $validated['notes'] : (!empty($validated['report_summary']) ? $validated['report_summary'] : null);
        if (!empty($remarks)) {
            $notifMessage .= "\n💬 <b>Remarks:</b> <i>" . htmlspecialchars($remarks, ENT_QUOTES, 'UTF-8') . "</i>\n";
        }

        $notifMessage .= "━━━━━━━━━━━━━━━━━━━━━━━━━━";

        $replyMarkup = [
            'inline_keyboard' => [
                [
                    ['text' => "📊 Week {$validated['week_number']} Performance Voucher", 'url' => $perfVoucherUrl],
                ],
                [
                    ['text' => "📝 Week {$nextWeek} Plan Voucher", 'url' => $planVoucherUrl],
                ],
            ]
        ];

        notify_both_gm_and_head($deptId, $notifTitle, $notifMessage, $perfVoucherUrl, $replyMarkup);

        return back()->with('success', "Weekly package (Week {$validated['week_number']} Performance & Week {$nextWeek} Plan) submitted successfully to General Management! Status: {$compliance} ({$completionRate}% Completion).");
    }

    public function submitDelayReason(Request $request)
    {
        $user = Auth::user();
        $deptId = (int)$request->input('department_id', $user->department_id);

        if (!$user->canAccessAllDepartments() && $user->department_id != $deptId) {
            abort(403, 'Unauthorized department.');
        }

        $validated = $request->validate([
            'department_id' => 'required|exists:departments,id',
            'year' => 'required|string',
            'month' => 'required|string',
            'week_number' => 'required|integer|min:1|max:5',
            'delay_reason' => 'required|string|max:1000',
        ]);

        $existingReport = WeeklyReport::where('department_id', $deptId)
            ->where('year', $validated['year'])
            ->where('month', $validated['month'])
            ->where('week_number', $validated['week_number'])
            ->first();

        $delayStatus = ($existingReport && $existingReport->delay_status === 'APPROVED') ? 'APPROVED' : 'PENDING';
        $submissionStatus = ($delayStatus === 'APPROVED') ? 'DELAY_APPROVED' : ($existingReport->submission_status ?? 'WAITING');

        WeeklyReport::updateOrCreate([
            'department_id' => $deptId,
            'year' => $validated['year'],
            'month' => $validated['month'],
            'week_number' => $validated['week_number'],
        ], [
            'delay_reason' => $validated['delay_reason'],
            'delay_status' => $delayStatus,
            'submission_status' => $submissionStatus,
        ]);

        $deadlineInfo = function_exists('get_weekly_cycle_deadline')
            ? get_weekly_cycle_deadline($validated['year'], $validated['month'], (int)$validated['week_number'])
            : ['deadline_carbon' => now()];

        Submission::updateOrCreate([
            'department_id' => $deptId,
            'year' => $validated['year'],
            'month' => $validated['month'],
            'week_number' => $validated['week_number'],
        ], [
            'deadline_at' => $deadlineInfo['deadline_carbon'] ?? now(),
            'delay_reason' => $validated['delay_reason'],
            'delay_status' => $delayStatus,
            'status' => $submissionStatus,
            'submission_channel' => 'WEB',
        ]);

        AuditLog::log('SUBMIT_DELAY_REASON', 'performance', "Submitted delay reason for Week {$validated['week_number']} Performance Report ({$validated['month']} {$validated['year']})");

        $dept = Department::find($deptId);
        $notifTitle = "⏳ Performance Report Delay Reason: {$dept->department_code}";
        $notifMessage = "<b>{$dept->department_name}</b> has submitted a <b>Delay Reason</b> for Week {$validated['week_number']} Performance Report (<b>{$validated['month']} {$validated['year']}</b>):\n\n"
                      . "📝 <b>Reason:</b> <i>" . htmlspecialchars($validated['delay_reason'], ENT_QUOTES, 'UTF-8') . "</i>\n\n"
                      . "👉 Please review and approve/reject on the GM Management Dashboard.";
        $gmUrl = route('dashboard.gm', ['year' => $validated['year'], 'month' => $validated['month'], 'week' => $validated['week_number']]);
        notify_both_gm_and_head($deptId, $notifTitle, $notifMessage, $gmUrl);

        return back()->with('success', 'Delay reason for weekly performance report submitted successfully to General Management.');
    }

    public function weeklyScorecard(Request $request)
    {
        $user = Auth::user();
        $selectedYear = $request->query('year', kaldis_setting('current_planning_year', config('kaldis.current_planning_year')));
        $selectedMonth = $request->query('month', kaldis_setting('current_planning_month', config('kaldis.current_planning_month')));
        $selectedWeek = (int)$request->query('week', 1);

        $departments = $user->isDeptHead()
            ? Department::where('id', $user->department_id)->get()
            : Department::where('active', 1)->orderBy('department_name')->get();

        $deptIds = $departments->pluck('id')->toArray();
        $tasksByDept = WeeklyTask::with('result')
            ->whereIn('department_id', $deptIds)
            ->where('year', $selectedYear)
            ->where('month', $selectedMonth)
            ->where('week_number', $selectedWeek)
            ->get()
            ->groupBy('department_id');

        $submissionsByDept = Submission::whereIn('department_id', $deptIds)
            ->where('year', $selectedYear)
            ->where('month', $selectedMonth)
            ->where('week_number', $selectedWeek)
            ->get()
            ->keyBy('department_id');

        $reportsByDept = WeeklyReport::whereIn('department_id', $deptIds)
            ->where('year', $selectedYear)
            ->where('month', $selectedMonth)
            ->where('week_number', $selectedWeek)
            ->get()
            ->keyBy('department_id');

        $deadlineCarbon = function_exists('get_weekly_cycle_deadline')
            ? get_weekly_cycle_deadline($selectedYear, $selectedMonth, $selectedWeek)['deadline_carbon']
            : null;

        $matrix = [];
        foreach ($departments as $dept) {
            $tasks = $tasksByDept->get($dept->id, collect());
            $total = $tasks->count();
            $done = $tasks->filter(fn($t) => $t->result && $t->result->result === 'DONE')->count();
            $notDone = $tasks->filter(fn($t) => $t->result && $t->result->result === 'NOT_DONE')->count();
            $rate = $total > 0 ? round(($done / $total) * 100, 1) : 0;
            $submission = $submissionsByDept->get($dept->id);
            $report = $reportsByDept->get($dept->id);

            $eval = evaluate_weekly_cycle_compliance($dept->id, $selectedYear, $selectedMonth, $selectedWeek, [
                'report' => $report,
                'submission' => $submission,
                'upcoming_plan' => null,
                'live_total' => $total,
                'live_done' => $done,
                'live_not_done' => $notDone,
                'upcoming_plan_tasks' => 0,
                'deadline_carbon' => $deadlineCarbon,
            ]);

            if ($user->isGM() && empty($eval['perf_submitted'])) {
                $total = 0;
                $done = 0;
                $notDone = 0;
                $rate = 0;
            }

            $matrix[] = [
                'department' => $dept,
                'total' => $total,
                'done' => $done,
                'not_done' => $notDone,
                'rate' => $rate,
                'submission' => $submission,
                'report' => $report,
                'perf_status' => $eval['perf_status'],
                'is_delay_pending' => $eval['is_delay_pending'],
                'delay_reason' => $eval['delay_reason'],
            ];
        }

        return view('performance.scorecard', compact(
            'departments',
            'matrix',
            'selectedYear',
            'selectedMonth',
            'selectedWeek'
        ));
    }

    protected function getSubmittedWeeklyPairs(string $year, string $month): array
    {
        $reports = WeeklyReport::where('year', $year)
            ->where('month', $month)
            ->get()
            ->keyBy(fn($r) => $r->department_id . '_' . $r->week_number);

        $subs = Submission::where('year', $year)
            ->where('month', $month)
            ->get()
            ->keyBy(fn($s) => $s->department_id . '_' . $s->week_number);

        $keys = $reports->keys()->merge($subs->keys())->unique();
        $submitted = [];
        foreach ($keys as $key) {
            if (is_weekly_performance_submitted($reports->get($key), $subs->get($key))) {
                $submitted[$key] = true;
            }
        }
        return $submitted;
    }

    public function monthlyScorecard(Request $request)
    {
        $user = Auth::user();
        $selectedYear = $request->query('year', kaldis_setting('current_planning_year', config('kaldis.current_planning_year')));
        $selectedMonth = $request->query('month', kaldis_setting('current_planning_month', config('kaldis.current_planning_month')));

        $departments = $user->isDeptHead()
            ? Department::where('id', $user->department_id)->get()
            : Department::where('active', 1)->orderBy('department_name')->get();
        $submittedPairs = $user->isGM() ? $this->getSubmittedWeeklyPairs($selectedYear, $selectedMonth) : null;
        $monthlyData = [];

        foreach ($departments as $dept) {
            if ($user->isGM()) {
                $deptTasks = WeeklyTask::with('result')
                    ->where('department_id', $dept->id)
                    ->where('year', $selectedYear)
                    ->where('month', $selectedMonth)
                    ->get()
                    ->filter(fn($t) => isset($submittedPairs[$dept->id . '_' . $t->week_number]));
                $total = $deptTasks->count();
                $done = $deptTasks->filter(fn($t) => $t->result && $t->result->result === 'DONE')->count();
                $notDone = $deptTasks->filter(fn($t) => $t->result && $t->result->result === 'NOT_DONE')->count();
            } else {
                $total = WeeklyTask::where('department_id', $dept->id)
                    ->where('year', $selectedYear)
                    ->where('month', $selectedMonth)
                    ->count();

                $done = DB::table('weekly_tasks as wt')
                    ->join('weekly_task_results as wtr', 'wt.id', '=', 'wtr.weekly_task_id')
                    ->where('wt.department_id', $dept->id)
                    ->where('wt.year', $selectedYear)
                    ->where('wt.month', $selectedMonth)
                    ->where('wtr.result', 'DONE')
                    ->count();

                $notDone = DB::table('weekly_tasks as wt')
                    ->join('weekly_task_results as wtr', 'wt.id', '=', 'wtr.weekly_task_id')
                    ->where('wt.department_id', $dept->id)
                    ->where('wt.year', $selectedYear)
                    ->where('wt.month', $selectedMonth)
                    ->where('wtr.result', 'NOT_DONE')
                    ->count();
            }

            $rate = $total > 0 ? round(($done / $total) * 100, 1) : 0;

            $monthlyData[] = [
                'department' => $dept,
                'total' => $total,
                'done' => $done,
                'not_done' => $notDone,
                'rate' => $rate,
            ];
        }

        return view('performance.monthly', compact('departments', 'monthlyData', 'selectedYear', 'selectedMonth'));
    }

    public function notDoneAnalysis(Request $request)
    {
        $user = Auth::user();
        $selectedYear = $request->query('year', kaldis_setting('current_planning_year', config('kaldis.current_planning_year')));
        $selectedMonth = $request->query('month', kaldis_setting('current_planning_month', config('kaldis.current_planning_month')));
        $departmentId = $request->query('department_id');

        $query = DB::table('weekly_tasks as wt')
            ->join('weekly_task_results as wtr', 'wt.id', '=', 'wtr.weekly_task_id')
            ->join('departments as d', 'wt.department_id', '=', 'd.id')
            ->where('wt.year', $selectedYear)
            ->where('wt.month', $selectedMonth)
            ->where('wtr.result', 'NOT_DONE');

        if ($user->isDeptHead()) {
            $query->where('wt.department_id', $user->department_id);
        } elseif (!empty($departmentId)) {
            $query->where('wt.department_id', (int)$departmentId);
        }

        $notDoneList = $query->select(
            'wt.id as task_id',
            'wt.department_id',
            'wt.task_title',
            'wt.week_number',
            'wt.plan_type',
            'wt.responsible_person',
            'd.department_name',
            'd.department_code',
            'wtr.not_done_explanation as reason_explanation',
            'wtr.next_action',
            'wtr.expected_completion_date as next_action_deadline'
        )->orderBy('d.department_name')->orderBy('wt.week_number')->get();

        if ($user->isGM()) {
            $submittedPairs = $this->getSubmittedWeeklyPairs($selectedYear, $selectedMonth);
            $notDoneList = $notDoneList->filter(fn($row) => isset($submittedPairs[$row->department_id . '_' . $row->week_number]))->values();
        }

        $departments = $user->canAccessAllDepartments()
            ? Department::where('active', 1)->orderBy('department_name')->get()
            : Department::where('id', $user->department_id)->get();

        return view('performance.not_done', compact('notDoneList', 'departments', 'selectedYear', 'selectedMonth', 'departmentId'));
    }

    public function achievementsFeed(Request $request)
    {
        $user = Auth::user();
        $selectedYear = $request->query('year', kaldis_setting('current_planning_year', config('kaldis.current_planning_year')));
        $selectedMonth = $request->query('month', kaldis_setting('current_planning_month', config('kaldis.current_planning_month')));

        $query = WeeklyAchievement::with('department')
            ->where('year', $selectedYear)
            ->where('month', $selectedMonth);

        if ($user->isDeptHead()) {
            $query->where('department_id', $user->department_id);
        }

        $achievements = $query->orderByDesc('id')->get();
        if ($user->isGM()) {
            $submittedPairs = $this->getSubmittedWeeklyPairs($selectedYear, $selectedMonth);
            $achievements = $achievements->filter(fn($item) => isset($submittedPairs[$item->department_id . '_' . $item->week_number]))->values();
        }

        return view('performance.achievements', compact('achievements', 'selectedYear', 'selectedMonth'));
    }

    public function challengesFeed(Request $request)
    {
        $user = Auth::user();
        $selectedYear = $request->query('year', kaldis_setting('current_planning_year', config('kaldis.current_planning_year')));
        $selectedMonth = $request->query('month', kaldis_setting('current_planning_month', config('kaldis.current_planning_month')));

        $query = WeeklyChallenge::with('department')
            ->where('year', $selectedYear)
            ->where('month', $selectedMonth);

        if ($user->isDeptHead()) {
            $query->where('department_id', $user->department_id);
        }

        $challenges = $query->orderByDesc('id')->get();
        if ($user->isGM()) {
            $submittedPairs = $this->getSubmittedWeeklyPairs($selectedYear, $selectedMonth);
            $challenges = $challenges->filter(fn($item) => isset($submittedPairs[$item->department_id . '_' . $item->week_number]))->values();
        }

        return view('performance.challenges', compact('challenges', 'selectedYear', 'selectedMonth'));
    }

    public function saveWeeklyFeedback(Request $request)
    {
        $user = Auth::user();
        if (!$user->isGM() && !$user->isSuperAdmin()) {
            abort(403, 'Only General Management can submit executive review comments.');
        }

        $validated = $request->validate([
            'department_id' => 'required|exists:departments,id',
            'year' => 'required|string',
            'month' => 'required|string',
            'week_number' => 'required|integer|min:1|max:5',
            'approval_status' => 'required|in:PENDING,APPROVED,REVISION_REQUESTED',
            'gm_feedback' => 'nullable|string',
        ]);

        WeeklyReport::updateOrCreate([
            'department_id' => $validated['department_id'],
            'year' => $validated['year'],
            'month' => $validated['month'],
            'week_number' => $validated['week_number'],
        ], [
            'approval_status' => $validated['approval_status'],
            'gm_feedback' => $validated['gm_feedback'],
            'gm_feedback_at' => now(),
        ]);

        Submission::updateOrCreate([
            'department_id' => $validated['department_id'],
            'year' => $validated['year'],
            'month' => $validated['month'],
            'week_number' => $validated['week_number'],
        ], [
            'approval_status' => $validated['approval_status'],
        ]);

        AuditLog::log('GM_FEEDBACK_WEEKLY', 'performance', "GM evaluated Weekly Report Week {$validated['week_number']} for Dept {$validated['department_id']}: {$validated['approval_status']}");

        $statusLabel = match($validated['approval_status']) {
            'APPROVED' => '✅ APPROVED',
            'REVISION_REQUESTED' => '⚠️ REVISION REQUESTED',
            default => '⏳ PENDING'
        };
        $dept = Department::find($validated['department_id']);
        $deptName = htmlspecialchars($dept ? $dept->department_name : 'Department', ENT_QUOTES, 'UTF-8');

        $feedbackText = !empty($validated['gm_feedback']) ? "\n\n<b>Executive Feedback:</b>\n" . htmlspecialchars($validated['gm_feedback'], ENT_QUOTES, 'UTF-8') : '';

        notify_department_head(
            (int) $validated['department_id'],
            "Weekly Report {$statusLabel}: Week {$validated['week_number']}",
            "Executive management has reviewed the Week {$validated['week_number']} ({$validated['month']} {$validated['year']}) performance report for {$deptName}.\nStatus: <b>{$statusLabel}</b>{$feedbackText}",
            url('/weekly/plans?year=' . urlencode($validated['year']) . '&month=' . urlencode($validated['month']) . '&week=' . $validated['week_number'])
        );

        return back()->with('success', 'General Manager feedback & approval status saved successfully.');
    }
}
