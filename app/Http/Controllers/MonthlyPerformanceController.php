<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\MonthlyPlan;
use App\Models\MonthlyReport;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class MonthlyPerformanceController extends Controller
{
    public function execution(Request $request)
    {
        $user = Auth::user();
        $selectedYear = $request->query('year', kaldis_setting('current_planning_year', config('kaldis.current_planning_year')));
        $selectedMonth = $request->query('month', kaldis_setting('current_planning_month', config('kaldis.current_planning_month')));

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
            $report = MonthlyReport::with(['submitter', 'reviewer', 'commentReplies.user'])
                ->where('department_id', $deptId)
                ->where('year', $selectedYear)
                ->where('month', $selectedMonth)
                ->first();

            $isSubmitted = is_monthly_report_submitted($report);
            $isDraftHiddenForGm = $user->isGM() && !$isSubmitted;

            if ($isDraftHiddenForGm) {
                $plans = collect();
                $totalPlans = 0;
                $donePlans = 0;
                $partialPlans = 0;
                $notDonePlans = 0;
                $unratedPlans = 0;
                $completionRate = 0;
                $weeklyStats = (object)['total_tasks' => 0, 'done_tasks' => 0, 'not_done_tasks' => 0];
            } else {
                $plans = MonthlyPlan::with(['annualGoal', 'weeklyTasks.result', 'gmCommenter', 'commentReplies.user'])
                    ->where('department_id', $deptId)
                    ->where('year', $selectedYear)
                    ->where('month', $selectedMonth)
                    ->orderBy('plan_type', 'desc')
                    ->orderBy('id')
                    ->get();

                $totalPlans = $plans->count();
                $donePlans = $plans->filter(fn($p) => $p->performance_status === 'DONE')->count();
                $partialPlans = $plans->filter(fn($p) => $p->performance_status === 'PARTIAL')->count();
                $notDonePlans = $plans->filter(fn($p) => $p->performance_status === 'NOT_DONE')->count();
                $unratedPlans = $totalPlans - ($donePlans + $partialPlans + $notDonePlans);
                $completionRate = $this->calculateRate($plans);

                $weeklyStats = DB::table('weekly_tasks as wt')
                    ->leftJoin('weekly_task_results as wtr', 'wt.id', '=', 'wtr.weekly_task_id')
                    ->where('wt.department_id', $deptId)
                    ->where('wt.year', $selectedYear)
                    ->where('wt.month', $selectedMonth)
                    ->selectRaw("
                        COUNT(wt.id) as total_tasks,
                        SUM(CASE WHEN wtr.result = 'DONE' THEN 1 ELSE 0 END) as done_tasks,
                        SUM(CASE WHEN wtr.result = 'NOT_DONE' THEN 1 ELSE 0 END) as not_done_tasks
                    ")
                    ->first();
            }

            $deptSummaries = collect();
        } else {
            $plans = collect();
            $report = null;
            $isDraftHiddenForGm = false;
            $totalPlans = 0;
            $donePlans = 0;
            $partialPlans = 0;
            $notDonePlans = 0;
            $unratedPlans = 0;
            $completionRate = 0;
            $weeklyStats = (object)['total_tasks' => 0, 'done_tasks' => 0, 'not_done_tasks' => 0];

            $reportsByDept = MonthlyReport::where('year', $selectedYear)
                ->where('month', $selectedMonth)
                ->get()
                ->keyBy('department_id');

            $submittedDeptIds = $reportsByDept->filter(fn($r) => is_monthly_report_submitted($r))->keys()->all();

            $planAggsQuery = MonthlyPlan::where('year', $selectedYear)
                ->where('month', $selectedMonth);
            if ($user->isGM()) {
                if (empty($submittedDeptIds)) {
                    $planAggsQuery->whereRaw('1 = 0');
                } else {
                    $planAggsQuery->whereIn('department_id', $submittedDeptIds);
                }
            }

            $planAggs = $planAggsQuery
                ->selectRaw("
                    department_id,
                    COUNT(*) as total,
                    SUM(CASE WHEN performance_status = 'DONE' THEN 1 ELSE 0 END) as done,
                    SUM(CASE WHEN performance_status = 'PARTIAL' THEN 1 ELSE 0 END) as partial,
                    SUM(CASE WHEN performance_status = 'NOT_DONE' THEN 1 ELSE 0 END) as not_done
                ")
                ->groupBy('department_id')
                ->get()
                ->keyBy('department_id');

            $deptSummaries = $allDepartments->map(function ($d) use ($planAggs, $reportsByDept, $user) {
                $rep = $reportsByDept->get($d->id);
                if ($user->isGM() && !is_monthly_report_submitted($rep)) {
                    return [
                        'department' => $d,
                        'total' => 0,
                        'done' => 0,
                        'partial' => 0,
                        'not_done' => 0,
                        'rate' => 0,
                        'report' => ($rep && $rep->isDelayPending()) ? $rep : null,
                    ];
                }

                $agg = $planAggs->get($d->id);
                $total = (int)($agg->total ?? 0);
                $done = (int)($agg->done ?? 0);
                $partial = (int)($agg->partial ?? 0);
                $notDone = (int)($agg->not_done ?? 0);
                $rate = $total > 0 ? round((($done + ($partial * 0.5)) / $total) * 100, 1) : 0;

                return [
                    'department' => $d,
                    'total' => $total,
                    'done' => $done,
                    'partial' => $partial,
                    'not_done' => $notDone,
                    'rate' => $rate,
                    'report' => $rep,
                ];
            });
        }

        $deadlineInfo = function_exists('get_monthly_performance_deadline_info')
            ? get_monthly_performance_deadline_info($selectedMonth, $selectedYear)
            : null;

        return view('monthly.performance', compact(
            'department',
            'plans',
            'report',
            'isDraftHiddenForGm',
            'totalPlans',
            'donePlans',
            'partialPlans',
            'notDonePlans',
            'unratedPlans',
            'completionRate',
            'weeklyStats',
            'allDepartments',
            'deptSummaries',
            'selectedYear',
            'selectedMonth',
            'deadlineInfo'
        ));
    }

    public function saveEvaluation(Request $request)
    {
        $statusInput = $request->input('status');
        $status = ($statusInput === 'NOT DONE' || $statusInput === 'NOT_DONE') ? 'NOT_DONE' : 'DONE';

        $validated = $request->validate([
            'monthly_plan_id' => 'required|exists:monthly_plans,id',
            'status' => 'required',
            'comment' => 'nullable|string',
            'actual_output' => 'nullable|string',
            'reason_explanation' => 'required_if:status,NOT DONE,NOT_DONE|nullable|string',
            'not_done_explanation' => 'nullable|string',
            'next_action' => 'required_if:status,NOT DONE,NOT_DONE|nullable|string',
        ]);

        $plan = MonthlyPlan::findOrFail($validated['monthly_plan_id']);
        $user = Auth::user();

        if (!$user->canAccessAllDepartments() && $user->department_id != $plan->department_id) {
            abort(403, 'Unauthorized department.');
        }

        $wasAlreadyEvaluated = in_array($plan->performance_status, ['DONE', 'PARTIAL', 'NOT_DONE'], true);
        $isLimitedEdit = false;
        $newEditCount = (int)($plan->perf_edit_count ?? 0);

        if ($wasAlreadyEvaluated) {
            $editCheck = kaldis_can_edit_item(
                'monthly_performance',
                $newEditCount,
                $user,
                (int)$plan->department_id,
                $plan
            );
            if (!$editCheck['allowed']) {
                return back()->with('error', $editCheck['reason']);
            }
            if (!$editCheck['unlimited'] && \Illuminate\Support\Facades\Schema::hasColumn('monthly_plans', 'perf_edit_count')) {
                $isLimitedEdit = true;
                $newEditCount++;
                $plan->perf_edit_count = $newEditCount;
                $editMax = $editCheck['max'];
            }
        }

        $explanation = trim((string)($validated['not_done_explanation'] ?? ($validated['reason_explanation'] ?? '')));
        if ($status === 'NOT_DONE' && $explanation === '') {
            return back()->withInput()->withErrors(['reason_explanation' => 'Detailed explanation is required when marking a plan as NOT DONE.']);
        }

        $comment = trim((string)($validated['comment'] ?? ($validated['actual_output'] ?? '')));
        $nextAction = trim((string)($validated['next_action'] ?? ''));

        $plan->performance_status = $status;
        $plan->achievement_percentage = ($status === 'DONE') ? 100 : 0;
        $plan->actual_result = ($status === 'DONE' && $comment !== '') ? $comment : null;
        $plan->completion_notes = ($status === 'NOT_DONE') ? $explanation : null;
        if ($status === 'NOT_DONE' && $nextAction !== '') {
            $plan->notes = $nextAction;
        }
        $plan->save();

        $this->syncMonthlyReportMetrics($plan->department_id, $plan->year, $plan->month);

        $repeatNote = $isLimitedEdit ? " [Edit {$newEditCount}/{$editMax}]" : '';
        AuditLog::log(
            'EVALUATE_MONTHLY_PLAN',
            'performance',
            "Monthly plan '{$plan->title}' ({$plan->month} {$plan->year}) evaluated as {$status}" . ($comment !== '' ? " (Output: {$comment})" : '') . $repeatNote,
            $plan->id
        );

        return back()->with('success', 'Monthly plan evaluated as ' . ($status === 'NOT_DONE' ? 'NOT DONE' : 'DONE') . ($isLimitedEdit ? " (Edit {$newEditCount}/{$editMax} used)." : '.'));
    }

    public function updateResult(Request $request, $id)
    {
        $user = Auth::user();
        $plan = MonthlyPlan::findOrFail($id);

        if (!$user->canAccessAllDepartments() && (int)$user->department_id !== (int)$plan->department_id) {
            abort(403, 'Unauthorized department.');
        }

        $wasAlreadyEvaluated = in_array($plan->performance_status, ['DONE', 'PARTIAL', 'NOT_DONE'], true);
        $editCheck = kaldis_can_edit_item(
            'monthly_performance',
            (int)($plan->perf_edit_count ?? 0),
            $user,
            (int)$plan->department_id,
            $plan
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

        $allowedStatuses = ($user->isGM() || $user->isSuperAdmin()) ? 'in:DONE,PARTIAL,NOT_DONE' : 'in:DONE,NOT_DONE';
        $validated = $request->validate([
            'result' => "required|{$allowedStatuses}",
            'comment' => 'nullable|string',
            'not_done_explanation' => 'nullable|string',
            'reason_explanation' => 'nullable|string',
            'next_action' => 'nullable|string',
            'achievement_percentage' => 'nullable|integer|min:0|max:100',
        ]);

        $status = $validated['result'];
        $explanation = trim((string)($validated['not_done_explanation'] ?? ($validated['reason_explanation'] ?? '')));

        if ($status === 'NOT_DONE' && $explanation === '') {
            $msg = 'Please provide a reason why the monthly performance status is being set to NOT DONE.';
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $msg,
                    'errors' => ['not_done_explanation' => [$msg]],
                ], 422);
            }
            return back()->withInput()->withErrors(['not_done_explanation' => $msg])->with('error', $msg);
        }

        $previousStatus = $plan->performance_status;
        $comment = trim((string)($validated['comment'] ?? ''));
        $nextAction = trim((string)($validated['next_action'] ?? ''));

        $pct = $validated['achievement_percentage'] ?? null;
        if ($status === 'DONE') {
            $pct = 100;
        } elseif ($status === 'NOT_DONE') {
            $pct = 0;
        } else {
            $pct = ($pct !== null && $pct !== '') ? (int)$pct : 50;
        }

        $isLimitedRole = !$editCheck['unlimited'] && $wasAlreadyEvaluated;
        $newEditCount = (int)($plan->perf_edit_count ?? 0);
        if ($isLimitedRole && \Illuminate\Support\Facades\Schema::hasColumn('monthly_plans', 'perf_edit_count')) {
            $newEditCount++;
            $plan->perf_edit_count = $newEditCount;
        }

        $plan->performance_status = $status;
        $plan->achievement_percentage = $pct;
        $plan->actual_result = ($status !== 'NOT_DONE' && $comment !== '') ? $comment : null;
        $plan->completion_notes = ($status === 'NOT_DONE') ? $explanation : ($status === 'PARTIAL' ? ($explanation ?: $comment) : null);
        if ($status === 'NOT_DONE' && $nextAction !== '') {
            $plan->notes = $nextAction;
        }
        $plan->save();

        $this->syncMonthlyReportMetrics($plan->department_id, $plan->year, $plan->month);

        $isExecutive = $user->isGM() || $user->isSuperAdmin();
        $actorTitle = $user->isGM() ? 'General Manager' : ($user->isSuperAdmin() ? 'Administrator' : 'Department Head');
        $actorAction = $user->isGM() ? 'GM_UPDATE_MONTHLY_PERF_RESULT' : ($user->isSuperAdmin() ? 'ADMIN_UPDATE_MONTHLY_PERF_RESULT' : 'DEPT_UPDATE_MONTHLY_PERF_RESULT');
        $repeatNote = $isLimitedRole ? " [Edit {$newEditCount}/{$editCheck['max']}]" : '';
        AuditLog::log(
            $actorAction,
            'performance',
            "{$actorTitle} {$user->name} updated monthly performance for '{$plan->title}' ({$plan->month} {$plan->year}) to {$status}" . ($status === 'NOT_DONE' ? " (Reason: {$explanation})" : '') . $repeatNote,
            $plan->id
        );

        if ($plan->department_id && $isExecutive && ($previousStatus !== $status || $status === 'NOT_DONE')) {
            $deptModel = Department::find($plan->department_id);
            $deptCode = $deptModel->department_code ?? "Dept #{$plan->department_id}";
            $statusDisplay = match ($status) {
                'DONE' => '✅ DONE (100%)',
                'PARTIAL' => "🟡 PARTIAL ({$pct}%)",
                default => '🔴 NOT DONE (0%)',
            };
            $targetUrl = route('monthly.performance', [
                'department_id' => $plan->department_id,
                'year' => $plan->year,
                'month' => $plan->month,
            ]);
            $msgBody = "{$actorTitle} updated the monthly performance status for <b>{$plan->month} {$plan->year}</b>:\n\n"
                . "• <b>Monthly Plan:</b> " . htmlspecialchars($plan->title, ENT_QUOTES, 'UTF-8') . "\n"
                . "• <b>Status:</b> <b>{$statusDisplay}</b>\n";
            if ($status === 'NOT_DONE' && $explanation !== '') {
                $msgBody .= "• <b>Reason:</b> " . htmlspecialchars($explanation, ENT_QUOTES, 'UTF-8') . "\n";
            } elseif ($comment !== '') {
                $msgBody .= "• <b>Note:</b> " . htmlspecialchars($comment, ENT_QUOTES, 'UTF-8') . "\n";
            }
            $msgBody .= "• <b>By:</b> " . htmlspecialchars($user->full_name ?: $user->username, ENT_QUOTES, 'UTF-8');

            notify_department_head(
                (int)$plan->department_id,
                "Monthly Performance Updated ({$deptCode} - {$plan->month}): " . str_replace('_', ' ', $status),
                $msgBody,
                $targetUrl
            );
        }

        return back()->with('success', "Monthly performance status for \"{$plan->title}\" updated to " . str_replace('_', ' ', $status) . " by {$actorTitle}" . ($isLimitedRole ? " (Edit {$newEditCount}/{$editCheck['max']} used)." : '.'));
    }

    public function saveItemGmComment(Request $request, $id)
    {
        $user = Auth::user();
        if (!$user->isGM() && !$user->isSuperAdmin()) {
            abort(403, 'Only General Management or Administrators can comment on monthly performance.');
        }

        $validated = $request->validate([
            'gm_comment' => 'nullable|string|max:2000',
        ]);

        $plan = MonthlyPlan::with('department')->findOrFail($id);
        $comment = !empty($validated['gm_comment']) ? trim($validated['gm_comment']) : null;

        $plan->update([
            'gm_comment' => $comment,
            'gm_comment_at' => $comment ? now() : null,
            'gm_comment_by' => $comment ? $user->id : null,
        ]);

        AuditLog::log('GM_COMMENT_MONTHLY_PERFORMANCE', 'monthly_plans', "GM commented on monthly performance item #{$plan->id}: {$plan->title}", $plan->id);

        if (!empty($comment) && $plan->department_id) {
            $deptCode = $plan->department->department_code ?? "Dept #{$plan->department_id}";
            $targetUrl = route('monthly.performance', [
                'department_id' => $plan->department_id,
                'year' => $plan->year,
                'month' => $plan->month,
            ]);
            notify_department_head(
                (int)$plan->department_id,
                "💬 GM Comment on Monthly Performance ({$deptCode} - {$plan->month})",
                "The General Manager left feedback on a monthly plan evaluation for <b>{$plan->month} {$plan->year}</b>:\n\n"
                    . "• <b>Plan:</b> " . htmlspecialchars($plan->title, ENT_QUOTES, 'UTF-8') . "\n"
                    . "• <b>GM Feedback:</b> " . htmlspecialchars($comment, ENT_QUOTES, 'UTF-8') . "\n"
                    . "• <b>By:</b> " . htmlspecialchars($user->full_name ?: $user->username, ENT_QUOTES, 'UTF-8'),
                $targetUrl
            );
        }

        return back()->with('success', "GM comment for \"{$plan->title}\" saved" . (!empty($comment) ? ' and Department Head notified.' : '.'));
    }

    public function submitReport(Request $request)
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
            'notes' => 'nullable|string',
            'challenges' => 'nullable|string',
        ]);

        $plans = MonthlyPlan::where('department_id', $deptId)
            ->where('year', $validated['year'])
            ->where('month', $validated['month'])
            ->get();

        $totalPlans = $plans->count();
        if ($totalPlans === 0) {
            return back()->withErrors(['submission' => 'Cannot submit an empty monthly performance report. Please add monthly plans first.']);
        }

        $unratedPlans = $plans->filter(fn($p) => !in_array($p->performance_status, ['DONE', 'PARTIAL', 'NOT_DONE']))->count();
        if ($unratedPlans > 0) {
            return back()->withErrors(['submission' => "Cannot submit report: {$unratedPlans} monthly plan(s) have not been evaluated yet."]);
        }

        $donePlans = $plans->filter(fn($p) => $p->performance_status === 'DONE')->count();
        $partialPlans = $plans->filter(fn($p) => $p->performance_status === 'PARTIAL')->count();
        $notDonePlans = $plans->filter(fn($p) => $p->performance_status === 'NOT_DONE')->count();
        $completionRate = $this->calculateRate($plans);

        $now = Carbon::now('Africa/Addis_Ababa');
        $deadlineInfo = function_exists('get_monthly_performance_deadline_info')
            ? get_monthly_performance_deadline_info($validated['month'], $validated['year'], $now)
            : ['compliance' => 'ON_TIME'];

        $existingReport = MonthlyReport::where('department_id', $deptId)
            ->where('year', $validated['year'])
            ->where('month', $validated['month'])
            ->first();

        $subStatus = ($existingReport && ($existingReport->delay_status === 'APPROVED' || $existingReport->submission_status === 'DELAY_APPROVED'))
            ? 'DELAY_APPROVED'
            : ($deadlineInfo['compliance'] ?? 'ON_TIME');

        $report = MonthlyReport::updateOrCreate([
            'department_id' => $deptId,
            'year' => $validated['year'],
            'month' => $validated['month'],
        ], [
            'status' => 'SUBMITTED',
            'total_plans' => $totalPlans,
            'done_plans' => $donePlans,
            'partial_plans' => $partialPlans,
            'not_done_plans' => $notDonePlans,
            'completion_percentage' => $completionRate,
            'submitted_by' => $user->id,
            'submitted_at' => $now,
            'submission_status' => $subStatus,
            'notes' => $validated['notes'] ?? null,
            'challenges' => $validated['challenges'] ?? null,
        ]);

        AuditLog::log(
            'SUBMIT_MONTHLY_REPORT',
            'performance',
            "Submitted monthly performance report for {$validated['month']} {$validated['year']} ({$completionRate}%)",
            $report->id
        );

        $dept = Department::find($deptId);
        $deptCode = htmlspecialchars($dept->department_code ?? "Dept #{$deptId}", ENT_QUOTES, 'UTF-8');
        $deptName = htmlspecialchars($dept->department_name ?? 'Department', ENT_QUOTES, 'UTF-8');
        $perfUrl = route('monthly.performance', [
            'department_id' => $deptId,
            'year' => $validated['year'],
            'month' => $validated['month'],
        ]);

        $statusBadge = ($subStatus === 'DELAY_APPROVED')
            ? '🟢 DELAY APPROVED'
            : (($subStatus === 'ON_TIME') ? '🟢 ON-TIME' : '🟡 LATE');

        $notifTitle = "📊 Monthly Performance Report: {$deptCode} ({$validated['month']})";
        $notifMessage = "<b>{$deptName}</b> has officially submitted their <b>Monthly Performance Report</b> for <b>{$validated['month']} {$validated['year']}</b>.\n\n"
            . "📈 <b>MONTHLY PERFORMANCE EXECUTION</b>\n"
            . "• <b>Timing Status:</b> <b>{$statusBadge}</b>\n"
            . "• <b>Completion Rate:</b> <b>{$completionRate}%</b>\n"
            . "• <b>Deliverables:</b> <b>{$donePlans} DONE</b>"
            . ($partialPlans > 0 ? " &bull; <b>{$partialPlans} PARTIAL</b>" : "")
            . " &bull; <b>{$notDonePlans} NOT DONE</b> ({$totalPlans} total)\n";

        if (!empty($validated['notes'])) {
            $notifMessage .= "\n💬 <b>Executive Summary / Remarks:</b> <i>" . htmlspecialchars($validated['notes'], ENT_QUOTES, 'UTF-8') . "</i>\n";
        }
        if (!empty($validated['challenges'])) {
            $notifMessage .= "⚠️ <b>Challenges:</b> <i>" . htmlspecialchars($validated['challenges'], ENT_QUOTES, 'UTF-8') . "</i>\n";
        }

        $replyMarkup = [
            'inline_keyboard' => [
                [
                    ['text' => "📊 Review {$validated['month']} Performance Sheet", 'url' => $perfUrl],
                ],
            ],
        ];

        notify_both_gm_and_head($deptId, $notifTitle, $notifMessage, $perfUrl, $replyMarkup);

        return back()->with('success', "Monthly Performance Report for {$validated['month']} {$validated['year']} ({$completionRate}%) submitted successfully to General Management!");
    }

    public function saveFeedback(Request $request)
    {
        $user = Auth::user();
        if (!$user->isGM() && !$user->isSuperAdmin()) {
            abort(403, 'Only General Management can submit executive review feedback.');
        }

        $validated = $request->validate([
            'department_id' => 'required|exists:departments,id',
            'year' => 'required|string',
            'month' => 'required|string',
            'approval_status' => 'required|in:PENDING,APPROVED,REVISION_REQUESTED',
            'gm_feedback' => 'nullable|string',
        ]);

        $report = MonthlyReport::updateOrCreate([
            'department_id' => $validated['department_id'],
            'year' => $validated['year'],
            'month' => $validated['month'],
        ], [
            'approval_status' => $validated['approval_status'],
            'gm_feedback' => $validated['gm_feedback'] ?? null,
            'gm_feedback_at' => now(),
            'gm_reviewed_by' => $user->id,
        ]);

        AuditLog::log(
            'GM_FEEDBACK_MONTHLY_PERF',
            'performance',
            "GM evaluated Monthly Performance Report ({$validated['month']} {$validated['year']}) for Dept {$validated['department_id']}: {$validated['approval_status']}",
            $report->id
        );

        $statusLabel = match ($validated['approval_status']) {
            'APPROVED' => '✅ APPROVED',
            'REVISION_REQUESTED' => '⚠️ REVISION REQUESTED',
            default => '⏳ PENDING',
        };
        $dept = Department::find($validated['department_id']);
        $deptName = htmlspecialchars($dept ? $dept->department_name : 'Department', ENT_QUOTES, 'UTF-8');
        $feedbackText = !empty($validated['gm_feedback'])
            ? "\n\n<b>Executive Feedback:</b>\n" . htmlspecialchars($validated['gm_feedback'], ENT_QUOTES, 'UTF-8')
            : '';

        notify_department_head(
            (int)$validated['department_id'],
            "Monthly Performance {$statusLabel}: {$validated['month']}",
            "General Management has reviewed the <b>{$validated['month']} {$validated['year']}</b> monthly performance report for <b>{$deptName}</b>.\n• <b>Decision:</b> <b>{$statusLabel}</b>{$feedbackText}",
            route('monthly.performance', [
                'department_id' => $validated['department_id'],
                'year' => $validated['year'],
                'month' => $validated['month'],
            ])
        );

        return back()->with('success', 'General Manager review feedback & approval status saved and Department Head notified.');
    }

    private function calculateRate($plans): float
    {
        $total = $plans->count();
        if ($total === 0) {
            return 0.0;
        }
        $sum = $plans->sum(function ($p) {
            if ($p->performance_status === 'DONE') {
                return 100;
            }
            if ($p->performance_status === 'PARTIAL') {
                return ($p->achievement_percentage > 0) ? min(100, (int)$p->achievement_percentage) : 50;
            }
            return 0;
        });

        return round($sum / $total, 1);
    }

    private function syncMonthlyReportMetrics(int $deptId, string $year, string $month): void
    {
        $report = MonthlyReport::where('department_id', $deptId)
            ->where('year', $year)
            ->where('month', $month)
            ->first();

        if (!$report) {
            return;
        }

        $plans = MonthlyPlan::where('department_id', $deptId)
            ->where('year', $year)
            ->where('month', $month)
            ->get();

        $report->total_plans = $plans->count();
        $report->done_plans = $plans->filter(fn($p) => $p->performance_status === 'DONE')->count();
        $report->partial_plans = $plans->filter(fn($p) => $p->performance_status === 'PARTIAL')->count();
        $report->not_done_plans = $plans->filter(fn($p) => $p->performance_status === 'NOT_DONE')->count();
        $report->completion_percentage = $this->calculateRate($plans);
        $report->save();
    }
}
