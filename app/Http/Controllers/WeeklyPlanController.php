<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\MonthlyPlan;
use App\Models\Submission;
use App\Models\WeeklyPlan;
use App\Models\WeeklyReport;
use App\Models\WeeklyTask;
use App\Models\WeeklyTaskResult;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class WeeklyPlanController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();
        $selectedYear = $request->query('year', kaldis_setting('current_planning_year', config('kaldis.current_planning_year')));
        $selectedMonth = $request->query('month', kaldis_setting('current_planning_month', config('kaldis.current_planning_month')));
        $defaultWeek = function_exists('get_current_planning_week') ? get_current_planning_week($selectedYear, $selectedMonth) : 1;
        $selectedWeek = max(1, min(5, (int)$request->query('week', $defaultWeek)));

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
            // Fetch monthly plans for this department & month (hide unsubmitted drafts from GM)
            $monthlySub = \App\Models\MonthlySubmission::where('department_id', $deptId)
                ->where('year', $selectedYear)
                ->where('month', $selectedMonth)
                ->first();
            $hideDraftMonthlyForGm = $user->isGM() && !is_monthly_plan_submitted($monthlySub);

            $monthlyPlans = MonthlyPlan::with('annualGoal')
                ->where('department_id', $deptId)
                ->where('year', $selectedYear)
                ->where('month', $selectedMonth)
                ->when($hideDraftMonthlyForGm, fn($q) => $q->where('plan_type', 'GM_ADDED'))
                ->orderBy('plan_type', 'desc')
                ->get();

            $weeklyPlan = $user->isGM()
                ? WeeklyPlan::where('department_id', $deptId)
                    ->where('year', $selectedYear)
                    ->where('month', $selectedMonth)
                    ->where('week_number', $selectedWeek)
                    ->first()
                : WeeklyPlan::firstOrCreate([
                    'department_id' => $deptId,
                    'year' => $selectedYear,
                    'month' => $selectedMonth,
                    'week_number' => $selectedWeek,
                ], [
                    'status' => 'DRAFT',
                    'created_by' => $user->id,
                ]);

            $submission = Submission::where('department_id', $deptId)
                ->where('year', $selectedYear)
                ->where('month', $selectedMonth)
                ->where('week_number', $selectedWeek)
                ->first();

            $isSubmitted = is_weekly_plan_submitted($weeklyPlan, $submission);
            $isDraftHiddenForGm = $user->isGM() && !$isSubmitted;

            $tasksQuery = WeeklyTask::with(['monthlyPlan.annualGoal', 'result', 'commentReplies.user'])
                ->where('department_id', $deptId)
                ->where('year', $selectedYear)
                ->where('month', $selectedMonth)
                ->where('week_number', $selectedWeek);

            if ($isDraftHiddenForGm) {
                $tasksQuery->where('plan_type', 'GM_ADDED');
            }

            $tasks = $tasksQuery->orderBy('plan_type', 'desc')
                ->orderBy('id')
                ->get();

            // Sync GM feedback from WeeklyReport if present
            $weeklyReport = \App\Models\WeeklyReport::with('commentReplies.user')
                ->where('department_id', $deptId)
                ->where('year', $selectedYear)
                ->where('month', $selectedMonth)
                ->where('week_number', $selectedWeek)
                ->first();

            if ($submission && $weeklyReport && empty($submission->gm_feedback) && !empty($weeklyReport->gm_feedback)) {
                $submission->gm_feedback = $weeklyReport->gm_feedback;
                $submission->gm_feedback_at = $weeklyReport->gm_feedback_at;
            }

            $lastWeekPerf = get_last_week_performance_data($deptId, $selectedYear, $selectedMonth, $selectedWeek);
            $deptSummaries = collect();
        } else {
            // Load monthly plans across departments so GM modal can filter dynamically if Planned is picked
            $submittedMonthlyDeptIds = $user->isGM()
                ? \App\Models\MonthlySubmission::where('year', $selectedYear)
                    ->where('month', $selectedMonth)
                    ->get()
                    ->filter(fn($s) => is_monthly_plan_submitted($s))
                    ->pluck('department_id')
                    ->all()
                : [];

            $monthlyPlans = MonthlyPlan::with('annualGoal')
                ->where('year', $selectedYear)
                ->where('month', $selectedMonth)
                ->when($user->isGM(), function ($q) use ($submittedMonthlyDeptIds) {
                    $q->where(function ($subQ) use ($submittedMonthlyDeptIds) {
                        $subQ->where('plan_type', 'GM_ADDED');
                        if (!empty($submittedMonthlyDeptIds)) {
                            $subQ->orWhereIn('department_id', $submittedMonthlyDeptIds);
                        }
                    });
                })
                ->orderBy('plan_type', 'desc')
                ->get();

            $weeklyPlan = null;
            $tasks = collect();
            $submission = null;
            $weeklyReport = null;
            $lastWeekPerf = [];
            $isDraftHiddenForGm = false;

            $plansByDept = WeeklyPlan::where('year', $selectedYear)
                ->where('month', $selectedMonth)
                ->where('week_number', $selectedWeek)
                ->get()
                ->keyBy('department_id');

            $subsByDept = Submission::where('year', $selectedYear)
                ->where('month', $selectedMonth)
                ->where('week_number', $selectedWeek)
                ->get()
                ->keyBy('department_id');

            $submittedDeptIds = $allDepartments->filter(function ($d) use ($plansByDept, $subsByDept) {
                return is_weekly_plan_submitted($plansByDept->get($d->id), $subsByDept->get($d->id));
            })->pluck('id')->all();

            $taskCounts = WeeklyTask::where('year', $selectedYear)
                ->where('month', $selectedMonth)
                ->where('week_number', $selectedWeek)
                ->when($user->isGM(), function ($q) use ($submittedDeptIds) {
                    $q->where(function ($subQ) use ($submittedDeptIds) {
                        $subQ->where('plan_type', 'GM_ADDED');
                        if (!empty($submittedDeptIds)) {
                            $subQ->orWhereIn('department_id', $submittedDeptIds);
                        }
                    });
                })
                ->selectRaw('department_id, COUNT(*) as total')
                ->groupBy('department_id')
                ->pluck('total', 'department_id');

            $deptSummaries = $allDepartments->map(function ($d) use ($taskCounts, $plansByDept, $subsByDept, $user) {
                $wp = $plansByDept->get($d->id);
                $sub = $subsByDept->get($d->id);
                if ($user->isGM() && !is_weekly_plan_submitted($wp, $sub) && !($wp && $wp->isDelayPending())) {
                    $wp = null;
                }
                return [
                    'department' => $d,
                    'tasks_count' => (int)($taskCounts[$d->id] ?? 0),
                    'weekly_plan' => $wp,
                ];
            });
        }

        $cycleDeadline = function_exists('get_weekly_plan_deadline')
            ? get_weekly_plan_deadline($selectedYear, $selectedMonth, $selectedWeek)
            : (function_exists('get_weekly_cycle_deadline') ? get_weekly_cycle_deadline($selectedYear, $selectedMonth, max(1, $selectedWeek - 1)) : null);

        return view('weekly.plans', compact(
            'department',
            'weeklyPlan',
            'weeklyReport',
            'tasks',
            'monthlyPlans',
            'allDepartments',
            'deptSummaries',
            'selectedYear',
            'selectedMonth',
            'selectedWeek',
            'submission',
            'lastWeekPerf',
            'cycleDeadline',
            'isDraftHiddenForGm'
        ));
    }

    public function storeTask(Request $request)
    {
        $user = Auth::user();
        $deptId = $request->input('department_id', $user->department_id);

        if (!$user->canAccessAllDepartments() && $user->department_id != $deptId) {
            abort(403, 'Unauthorized department.');
        }

        $validated = $request->validate([
            'department_id' => 'required|exists:departments,id',
            'year' => 'required|string',
            'month' => 'required|string',
            'week_number' => 'required|integer|min:1|max:5',
            'task_type' => 'nullable|in:PLANNED,NEW_TASK,GM_ADDED',
            'monthly_plan_id' => 'nullable|exists:monthly_plans,id',
            'plan_type' => 'nullable|in:STRATEGY,OPERATIONAL,GM_ADDED',
            'task_title' => 'required|string|max:255',
            'task_target' => 'nullable|string',
            'expected_result' => 'nullable|string',
            'definition_of_done' => 'nullable|string',
            'task_description' => 'nullable|string',
            'priority' => 'nullable|in:HIGH,MEDIUM,LOW',
            'assigned_to' => 'nullable|string|max:150',
            'responsible_person' => 'nullable|string|max:150',
            'deadline_date' => 'nullable|date',
            'due_date' => 'nullable|date',
        ]);

        $taskType = $validated['task_type'] ?? (!empty($validated['monthly_plan_id']) ? 'PLANNED' : 'NEW_TASK');
        if ($taskType === 'GM_ADDED' && !$user->isGM() && !$user->isSuperAdmin()) {
            abort(403, 'Only General Management or Administrators can create GM Added tasks.');
        }

        $isStrategyMandatory = kaldis_setting('strategy_field_mandatory', 'true') === 'true';

        // Only enforce parent monthly plan if it is a PLANNED task and policy is mandatory
        if ($taskType === 'PLANNED' && $isStrategyMandatory && empty($validated['monthly_plan_id'])) {
            $hasMonthlyPlans = MonthlyPlan::where('department_id', $validated['department_id'])
                ->where('year', $validated['year'])
                ->where('month', $validated['month'])
                ->exists();
            if ($hasMonthlyPlans) {
                return back()->withErrors(['monthly_plan_id' => 'Please select the parent monthly plan this weekly task executes.'])->withInput();
            }
        }

        $monthlyPlanId = ($taskType === 'PLANNED' || $taskType === 'GM_ADDED') ? ($validated['monthly_plan_id'] ?? null) : null;

        $monthlyPlan = !empty($monthlyPlanId)
            ? MonthlyPlan::find($monthlyPlanId)
            : null;

        if ($taskType === 'GM_ADDED') {
            $planType = $monthlyPlan ? $monthlyPlan->plan_type : 'GM_ADDED';
        } else {
            $planType = $monthlyPlan ? $monthlyPlan->plan_type : ($validated['plan_type'] ?? 'OPERATIONAL');
        }
        $annualGoalId = $monthlyPlan ? $monthlyPlan->annual_goal_id : null;

        $weeklyPlan = WeeklyPlan::firstOrCreate([
            'department_id' => $validated['department_id'],
            'year' => $validated['year'],
            'month' => $validated['month'],
            'week_number' => $validated['week_number'],
        ], [
            'status' => 'DRAFT',
            'created_by' => $user->id,
        ]);

        $dod = $validated['definition_of_done'] ?? ($validated['expected_result'] ?? ($validated['task_target'] ?? 'Completed'));
        $isGmAdded = ($taskType === 'GM_ADDED' || $planType === 'GM_ADDED');

        $task = WeeklyTask::create([
            'weekly_plan_id' => $weeklyPlan->id,
            'monthly_plan_id' => $monthlyPlan ? $monthlyPlan->id : null,
            'department_id' => $validated['department_id'],
            'year' => $validated['year'],
            'month' => $validated['month'],
            'week_number' => $validated['week_number'],
            'plan_type' => $planType,
            'task_type' => $taskType,
            'annual_goal_id' => $annualGoalId,
            'task_title' => $validated['task_title'],
            'task_description' => $validated['task_description'] ?? null,
            'expected_result' => $dod,
            'priority' => $validated['priority'] ?? 'MEDIUM',
            'responsible_person' => $validated['responsible_person'] ?? ($validated['assigned_to'] ?? ($user->full_name ?: ($user->username ?: 'Department'))),
            'due_date' => !empty($validated['due_date']) ? $validated['due_date'] : (!empty($validated['deadline_date']) ? $validated['deadline_date'] : null),
            'approval_status' => ($isGmAdded || $user->isGM()) ? 'APPROVED' : 'PENDING',
            'approved_by' => ($isGmAdded || $user->isGM()) ? $user->id : null,
            'approved_at' => ($isGmAdded || $user->isGM()) ? now() : null,
            'created_by' => $user->id,
        ]);

        AuditLog::log('CREATE_WEEKLY_TASK', 'weekly_plans', "Created {$taskType} weekly task: {$task->task_title} (Week {$task->week_number})", $task->id);

        if ($isGmAdded) {
            $dept = Department::find($task->department_id);
            $deptName = $dept ? $dept->department_name : 'Department';
            $url = route('weekly.plans', [
                'department_id' => $task->department_id,
                'year' => $task->year,
                'month' => $task->month,
                'week' => $task->week_number,
            ]);
            notify_department_head(
                (int)$task->department_id,
                "📌 New GM-Added Weekly Task: " . ($dept->department_code ?? 'DEPT'),
                "General Management has added a new <b>GM Added</b> task for <b>{$deptName}</b> (Week {$task->week_number}, {$task->month} {$task->year}):\n\n"
                . "• <b>Task:</b> " . htmlspecialchars($task->task_title, ENT_QUOTES, 'UTF-8') . "\n"
                . "• <b>Definition of Done:</b> " . htmlspecialchars($task->expected_result, ENT_QUOTES, 'UTF-8'),
                $url
            );
            return redirect()->route('weekly.plans', [
                'department_id' => $task->department_id,
                'year' => $task->year,
                'month' => $task->month,
                'week' => $task->week_number,
            ])->with('success', "GM Added weekly task created for {$deptName} (Week {$task->week_number}).");
        }

        // Task created without one-by-one Telegram spamming.
        // Full Weekly Task Schedule with Last Week Performance Report is dispatched when submitted to GM.
        return back()->with('success', 'Weekly task scheduled successfully. Remember to submit your weekly plan when all tasks are added.');
    }

    public function submitPlan(Request $request)
    {
        $user = Auth::user();
        $deptId = $request->input('department_id', $user->department_id);

        if (!$user->canAccessAllDepartments() && $user->department_id != $deptId) {
            abort(403, 'Unauthorized department.');
        }

        $validated = $request->validate([
            'department_id' => 'required|exists:departments,id',
            'year' => 'required|string',
            'month' => 'required|string',
            'week_number' => 'required|integer|min:1|max:5',
            'notes' => 'nullable|string',
            'delay_reason' => 'nullable|string|max:1000',
        ]);

        $department = Department::findOrFail($validated['department_id']);

        $tasks = WeeklyTask::with(['monthlyPlan.annualGoal'])
            ->where('department_id', $validated['department_id'])
            ->where('year', $validated['year'])
            ->where('month', $validated['month'])
            ->where('week_number', $validated['week_number'])
            ->orderBy('plan_type', 'desc')
            ->orderBy('id')
            ->get();

        if ($tasks->isEmpty()) {
            return back()->withErrors(['submission' => 'Cannot submit an empty weekly plan. Please schedule at least one task first.']);
        }

        // Enforce Mandatory Last Week Performance
        $isLastWeekMandatory = kaldis_setting('last_week_performance_mandatory', 'true') === 'true';
        $lastWeekPerf = get_last_week_performance_data(
            (int)$validated['department_id'],
            $validated['year'],
            $validated['month'],
            (int)$validated['week_number']
        );

        if ($isLastWeekMandatory && !empty($lastWeekPerf['is_mandatory_missing'])) {
            $prevWeekLabel = "Week {$lastWeekPerf['prev_week']}" . (!empty($lastWeekPerf['prev_month']) ? " ({$lastWeekPerf['prev_month']} {$lastWeekPerf['prev_year']})" : "");
            $unrated = (int)($lastWeekPerf['unrated_tasks'] ?? 0);
            return back()->withErrors([
                'submission' => "Cannot submit Week {$validated['week_number']} plan: Last week's performance report ({$prevWeekLabel}) has {$unrated} unevaluated task(s). Please evaluate all tasks on the Performance page first."
            ])->withInput();
        }

        $existingPlan = WeeklyPlan::where('department_id', $validated['department_id'])
            ->where('year', $validated['year'])
            ->where('month', $validated['month'])
            ->where('week_number', $validated['week_number'])
            ->first();

        // Calculate deadline compliance for weekly plan in strict Addis Ababa timezone
        $submittedNow = \Carbon\Carbon::now('Africa/Addis_Ababa');
        $deadlineInfo = function_exists('get_weekly_plan_deadline')
            ? get_weekly_plan_deadline($validated['year'], $validated['month'], (int)$validated['week_number'], $submittedNow)
            : ['compliance' => 'ON_TIME', 'deadline_carbon' => null];
        $compliance = $deadlineInfo['compliance'] ?? 'ON_TIME';

        $planPayload = [
            'status' => 'SUBMITTED',
            'submitted_at' => $submittedNow,
            'submission_status' => $compliance,
            'created_by' => $user->id,
        ];

        if ($existingPlan && ($existingPlan->delay_status === 'APPROVED' || $existingPlan->submission_status === 'DELAY_APPROVED')) {
            $planPayload['submission_status'] = 'DELAY_APPROVED';
            $planPayload['delay_status'] = 'APPROVED';
        }

        if (!empty($validated['delay_reason'])) {
            $planPayload['delay_reason'] = $validated['delay_reason'];
            if (($planPayload['delay_status'] ?? null) !== 'APPROVED') {
                $planPayload['delay_status'] = 'PENDING';
            }
        }

        try {
            if (\Illuminate\Support\Facades\Schema::hasColumn('weekly_plans', 'notes') && !empty($validated['notes'])) {
                $planPayload['notes'] = $validated['notes'];
            }
        } catch (\Throwable $e) {}

        $weeklyPlan = WeeklyPlan::updateOrCreate([
            'department_id' => $validated['department_id'],
            'year' => $validated['year'],
            'month' => $validated['month'],
            'week_number' => $validated['week_number'],
        ], $planPayload);

        AuditLog::log(
            'SUBMIT_WEEKLY_PLAN',
            'weekly_plans',
            "Submitted {$tasks->count()} weekly scheduled tasks for Week {$validated['week_number']} ({$validated['month']} {$validated['year']}, {$planPayload['submission_status']})",
            $weeklyPlan->id
        );

        // Fetch Last Week's Performance Report data (live task metrics)
        $lastWeekPerf = get_last_week_performance_data(
            (int)$validated['department_id'],
            $validated['year'],
            $validated['month'],
            (int)$validated['week_number']
        );

        // AUTOMATIC UNIFIED PERFORMANCE SUBMISSION:
        // Only sync prior week's Performance Report & Submission if prior week actually had tasks (> 0) or delay approval.
        if (!empty($lastWeekPerf['prev_week']) && empty($lastWeekPerf['is_first_week_of_year']) && ((int)($lastWeekPerf['total_tasks'] ?? 0) > 0 || !empty($lastWeekPerf['is_delay_approved']))) {
            $pWeek = (int)$lastWeekPerf['prev_week'];
            $pYear = $lastWeekPerf['prev_year'] ?? $validated['year'];
            $pMonth = $lastWeekPerf['prev_month'] ?? $validated['month'];
            $pTotal = (int)($lastWeekPerf['total_tasks'] ?? 0);
            $pDone = (int)($lastWeekPerf['done_tasks'] ?? 0);
            $pNotDone = (int)($lastWeekPerf['not_done_tasks'] ?? 0);
            $pRate = (float)($lastWeekPerf['completion_rate'] ?? 0);

            $pDeadlineInfo = function_exists('get_weekly_cycle_deadline')
                ? get_weekly_cycle_deadline($pYear, $pMonth, $pWeek, $submittedNow)
                : ['compliance' => 'ON_TIME', 'deadline_carbon' => null];
            $pCompliance = $pDeadlineInfo['compliance'] ?? 'ON_TIME';

            $existingPrevReport = WeeklyReport::where('department_id', $validated['department_id'])
                ->where('year', $pYear)
                ->where('month', $pMonth)
                ->where('week_number', $pWeek)
                ->first();

            if ($existingPrevReport && ($existingPrevReport->delay_status === 'APPROVED' || $existingPrevReport->submission_status === 'DELAY_APPROVED')) {
                $pCompliance = 'DELAY_APPROVED';
            }

            // Preserve original report submission timing if already formally submitted earlier
            $perfSubmittedAt = ($existingPrevReport && $existingPrevReport->status === 'SUBMITTED' && $existingPrevReport->submitted_at)
                ? $existingPrevReport->submitted_at
                : $submittedNow;
            if ($existingPrevReport && $existingPrevReport->status === 'SUBMITTED' && in_array($existingPrevReport->submission_status, ['ON_TIME', 'LATE', 'DELAY_APPROVED'])) {
                $pCompliance = $existingPrevReport->submission_status;
            }

            WeeklyReport::updateOrCreate(
                [
                    'department_id' => $validated['department_id'],
                    'year' => $pYear,
                    'month' => $pMonth,
                    'week_number' => $pWeek,
                ],
                [
                    'status' => 'SUBMITTED',
                    'total_tasks' => $pTotal,
                    'done_tasks' => $pDone,
                    'not_done_tasks' => $pNotDone,
                    'completion_percentage' => $pRate,
                    'submitted_by' => $user->id,
                    'submitted_at' => $perfSubmittedAt,
                    'submission_status' => $pCompliance,
                    'notes' => "Submitted automatically with Week {$validated['week_number']} task schedule.",
                ]
            );

            Submission::updateOrCreate(
                [
                    'department_id' => $validated['department_id'],
                    'year' => $pYear,
                    'month' => $pMonth,
                    'week_number' => $pWeek,
                ],
                [
                    'deadline_at' => $pDeadlineInfo['deadline_carbon'] ?? null,
                    'submitted_at' => $perfSubmittedAt,
                    'status' => $pCompliance,
                    'submission_channel' => 'WEB',
                    'submitted_by' => $user->id,
                    'remarks' => "Submitted performance automatically with Week {$validated['week_number']} plan.",
                ]
            );

            AuditLog::log(
                'SUBMIT_WEEKLY_REPORT',
                'performance',
                "Automatically submitted performance report for Week {$pWeek} ({$pCompliance}, {$pRate}%) alongside Week {$validated['week_number']} plan"
            );
        }

        // Only auto-create current week WeeklyReport if ALL scheduled tasks in this week are evaluated
        $curEvaluatedCount = DB::table('weekly_tasks as wt')
            ->join('weekly_task_results as wtr', 'wt.id', '=', 'wtr.weekly_task_id')
            ->where('wt.department_id', $validated['department_id'])
            ->where('wt.year', $validated['year'])
            ->where('wt.month', $validated['month'])
            ->where('wt.week_number', $validated['week_number'])
            ->whereIn('wtr.result', ['DONE', 'NOT_DONE'])
            ->count();

        $curTotal = $tasks->count();
        if ($curTotal > 0 && $curEvaluatedCount === $curTotal) {
            $curDone = DB::table('weekly_tasks as wt')
                ->join('weekly_task_results as wtr', 'wt.id', '=', 'wtr.weekly_task_id')
                ->where('wt.department_id', $validated['department_id'])
                ->where('wt.year', $validated['year'])
                ->where('wt.month', $validated['month'])
                ->where('wt.week_number', $validated['week_number'])
                ->where('wtr.result', 'DONE')
                ->count();
            $curNotDone = DB::table('weekly_tasks as wt')
                ->join('weekly_task_results as wtr', 'wt.id', '=', 'wtr.weekly_task_id')
                ->where('wt.department_id', $validated['department_id'])
                ->where('wt.year', $validated['year'])
                ->where('wt.month', $validated['month'])
                ->where('wt.week_number', $validated['week_number'])
                ->where('wtr.result', 'NOT_DONE')
                ->count();
            $curRate = round(($curDone / $curTotal) * 100, 1);

            $curDeadlineInfo = function_exists('get_weekly_cycle_deadline')
                ? get_weekly_cycle_deadline($validated['year'], $validated['month'], (int)$validated['week_number'], $submittedNow)
                : ['compliance' => 'ON_TIME', 'deadline_carbon' => null];
            $curSubStatus = $curDeadlineInfo['compliance'] ?? 'ON_TIME';

            WeeklyReport::updateOrCreate(
                [
                    'department_id' => $validated['department_id'],
                    'year' => $validated['year'],
                    'month' => $validated['month'],
                    'week_number' => $validated['week_number'],
                ],
                [
                    'status' => 'SUBMITTED',
                    'total_tasks' => $curTotal,
                    'done_tasks' => $curDone,
                    'not_done_tasks' => $curNotDone,
                    'completion_percentage' => $curRate,
                    'submitted_by' => $user->id,
                    'submitted_at' => $submittedNow,
                    'submission_status' => $curSubStatus,
                    'notes' => "Submitted automatically with Week {$validated['week_number']} task schedule.",
                ]
            );
        }

        // Build Consolidated Notification: Weekly Task Scheduled with Last Week Performance Report
        $notification = build_weekly_task_scheduled_notification(
            $department,
            $validated['year'],
            $validated['month'],
            (int)$validated['week_number'],
            $tasks,
            $lastWeekPerf,
            $validated['notes'] ?? null,
            $user,
            $planPayload['submission_status']
        );

        notify_both_gm_and_head(
            (int)$validated['department_id'],
            $notification['title'],
            $notification['message'],
            $notification['plan_voucher_url'],
            $notification['reply_markup']
        );

        return back()->with('success', "Weekly task schedule for Week {$validated['week_number']} submitted successfully with Last Week's Performance Report!");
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

        $existingPlan = WeeklyPlan::where('department_id', $deptId)
            ->where('year', $validated['year'])
            ->where('month', $validated['month'])
            ->where('week_number', $validated['week_number'])
            ->first();

        $delayStatus = ($existingPlan && $existingPlan->delay_status === 'APPROVED') ? 'APPROVED' : 'PENDING';
        $submissionStatus = ($delayStatus === 'APPROVED') ? 'DELAY_APPROVED' : ($existingPlan->submission_status ?? 'DRAFT');

        WeeklyPlan::updateOrCreate([
            'department_id' => $deptId,
            'year' => $validated['year'],
            'month' => $validated['month'],
            'week_number' => $validated['week_number'],
        ], [
            'delay_reason' => $validated['delay_reason'],
            'delay_status' => $delayStatus,
            'submission_status' => $submissionStatus,
            'created_by' => $user->id,
        ]);

        AuditLog::log('SUBMIT_DELAY_REASON', 'weekly_plans', "Submitted delay reason for Week {$validated['week_number']} Schedule ({$validated['month']} {$validated['year']})");

        $dept = Department::find($deptId);
        $notifTitle = "⏳ Weekly Schedule Delay Reason: {$dept->department_code}";
        $notifMessage = "<b>{$dept->department_name}</b> has submitted a <b>Delay Reason</b> for Week {$validated['week_number']} Task Schedule (<b>{$validated['month']} {$validated['year']}</b>):\n\n"
                      . "📝 <b>Reason:</b> <i>" . htmlspecialchars($validated['delay_reason'], ENT_QUOTES, 'UTF-8') . "</i>\n\n"
                      . "👉 Please review and approve/reject on the GM Management Dashboard.";
        $gmUrl = route('dashboard.gm', ['year' => $validated['year'], 'month' => $validated['month'], 'week' => $validated['week_number']]);
        notify_both_gm_and_head($deptId, $notifTitle, $notifMessage, $gmUrl);

        return back()->with('success', 'Delay reason for weekly task schedule submitted successfully to General Management.');
    }

    public function updateTask(Request $request, $id)
    {
        $user = Auth::user();
        $task = WeeklyTask::findOrFail($id);

        $editCheck = kaldis_can_edit_item(
            'weekly_plan',
            (int)($task->edit_count ?? 0),
            $user,
            (int)$task->department_id,
            $task
        );

        if (!$editCheck['allowed']) {
            if (!$editCheck['has_permission']) {
                abort(403, $editCheck['reason']);
            }
            return back()->with('error', $editCheck['reason']);
        }

        $validated = $request->validate([
            'task_title' => 'required|string|max:255',
            'expected_result' => 'nullable|string',
            'definition_of_done' => 'nullable|string',
            'plan_type' => 'nullable|in:STRATEGY,OPERATIONAL,GM_ADDED',
            'task_type' => 'nullable|in:PLANNED,NEW_TASK,GM_ADDED',
            'priority' => 'nullable|in:HIGH,MEDIUM,LOW',
            'responsible_person' => 'nullable|string|max:150',
            'due_date' => 'nullable|date',
            'monthly_plan_id' => 'nullable|exists:monthly_plans,id',
            'task_description' => 'nullable|string',
        ]);

        if ((($validated['plan_type'] ?? null) === 'GM_ADDED' || ($validated['task_type'] ?? null) === 'GM_ADDED') && !$user->isGM() && !$user->isSuperAdmin()) {
            abort(403, 'Only General Management or Administrators can assign GM Added tasks.');
        }

        $task->task_title = $validated['task_title'];
        $task->expected_result = $validated['definition_of_done'] ?? ($validated['expected_result'] ?? $task->expected_result);
        
        if (!empty($validated['monthly_plan_id'])) {
            $task->monthly_plan_id = $validated['monthly_plan_id'];
            $parentPlan = MonthlyPlan::find($validated['monthly_plan_id']);
            if ($parentPlan) {
                $task->plan_type = $parentPlan->plan_type;
                if ($parentPlan->annual_goal_id) {
                    $task->annual_goal_id = $parentPlan->annual_goal_id;
                }
            }
        } elseif (!empty($validated['plan_type'])) {
            $task->plan_type = $validated['plan_type'];
        }
        if (!empty($validated['task_type'])) {
            $task->task_type = $validated['task_type'];
        }

        if (!empty($validated['priority'])) {
            $task->priority = $validated['priority'];
        }
        if (isset($validated['responsible_person'])) {
            $task->responsible_person = $validated['responsible_person'];
        }
        if (array_key_exists('due_date', $validated)) {
            $task->due_date = $validated['due_date'];
        }
        if (array_key_exists('task_description', $validated)) {
            $task->task_description = $validated['task_description'];
        }

        $isLimitedRole = !$editCheck['unlimited'];
        $newEditCount = (int)($task->edit_count ?? 0);
        if ($isLimitedRole && \Illuminate\Support\Facades\Schema::hasColumn('weekly_tasks', 'edit_count')) {
            $newEditCount++;
            $task->edit_count = $newEditCount;
        }

        $task->save();

        $actorTitle = $user->isGM() ? 'GM' : ($user->isSuperAdmin() ? 'Admin' : 'Dept Head');
        $auditAction = $user->isGM() ? 'GM_UPDATE_WEEKLY_TASK' : ($user->isSuperAdmin() ? 'ADMIN_UPDATE_WEEKLY_TASK' : 'DEPT_UPDATE_WEEKLY_TASK');
        $repeatNote = $isLimitedRole ? " [Edit {$newEditCount}/{$editCheck['max']}]" : '';
        AuditLog::log(
            $auditAction,
            'weekly_plans',
            "{$actorTitle} {$user->name} updated weekly task #{$task->id} '{$task->task_title}' (Dept: {$task->department_id}){$repeatNote}",
            $task->id
        );

        return back()->with('success', "Weekly task #{$task->id} updated successfully" . ($isLimitedRole ? " (Edit {$newEditCount}/{$editCheck['max']} used)." : '.'));
    }

    public function destroyTask($id)
    {
        $user = Auth::user();
        $task = WeeklyTask::findOrFail($id);

        if (!$user->canAccessAllDepartments() && $user->department_id != $task->department_id) {
            abort(403, 'Unauthorized department.');
        }

        $title = $task->task_title;
        if ($task->result) {
            $task->result->delete();
        }
        $task->challenges()->delete();
        $task->delete();

        AuditLog::log('DELETE_WEEKLY_TASK', 'weekly_plans', "Deleted weekly task: {$title}", $id);

        return back()->with('success', 'Weekly task removed successfully.');
    }

    public function bulkApproveTasks(Request $request)
    {
        $user = Auth::user();
        if (!$user->isGM() && !$user->isSuperAdmin()) {
            abort(403, 'Only the General Manager or Administrator can approve weekly tasks.');
        }

        $query = WeeklyTask::query();

        if ($request->has('task_ids') && is_array($request->input('task_ids')) && count($request->input('task_ids')) > 0) {
            $ids = array_filter(array_map('intval', $request->input('task_ids')));
            $query->whereIn('id', $ids);
        } elseif ($request->filled('department_id')) {
            $query->where('department_id', (int)$request->input('department_id'));
            if ($request->filled('year')) {
                $query->where('year', $request->input('year'));
            }
            if ($request->filled('month')) {
                $query->where('month', $request->input('month'));
            }
            if ($request->filled('week_number')) {
                $query->where('week_number', (int)$request->input('week_number'));
            }
        } else {
            return back()->with('error', 'No weekly tasks were selected for bulk approval.');
        }

        $query->where(function ($q) {
            $q->where('approval_status', '!=', 'APPROVED')
              ->orWhereNull('approval_status');
        });

        $count = $query->count();
        if ($count === 0) {
            return back()->with('info', 'All selected weekly tasks are already approved.');
        }

        $affectedRows = $query->update([
            'approval_status' => 'APPROVED',
            'decline_reason' => null,
            'approved_by' => $user->id,
            'approved_at' => now(),
        ]);

        AuditLog::log('BULK_APPROVE_WEEKLY_TASKS', 'weekly_tasks', "GM approved {$affectedRows} weekly tasks in bulk");

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => "Successfully approved {$affectedRows} weekly tasks in bulk.",
                'count' => $affectedRows,
            ]);
        }

        return back()->with('success', "Successfully approved {$affectedRows} weekly task(s) in bulk.");
    }

    public function approveTask($id)
    {
        $user = Auth::user();
        if (!$user->isGM() && !$user->isSuperAdmin()) {
            abort(403, 'Only the General Manager can approve weekly tasks.');
        }

        $task = WeeklyTask::findOrFail($id);
        $task->update([
            'approval_status' => 'APPROVED',
            'decline_reason' => null,
            'approved_by' => $user->id,
            'approved_at' => now(),
        ]);

        AuditLog::log('APPROVE_WEEKLY_TASK', 'weekly_tasks', "GM approved weekly task #{$task->id}: {$task->task_title}", $task->id);

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Weekly task approved.',
                'approval_status' => 'APPROVED',
            ]);
        }

        return back()->with('success', "Weekly task \"{$task->task_title}\" approved.");
    }

    public function declineTask(Request $request, $id)
    {
        $user = Auth::user();
        if (!$user->isGM() && !$user->isSuperAdmin()) {
            abort(403, 'Only the General Manager can decline weekly tasks.');
        }

        $validated = $request->validate([
            'decline_reason' => 'required|string|max:1000',
        ]);

        $task = WeeklyTask::findOrFail($id);
        $task->update([
            'approval_status' => 'DECLINED',
            'decline_reason' => $validated['decline_reason'],
            'approved_by' => $user->id,
            'approved_at' => now(),
        ]);

        AuditLog::log('DECLINE_WEEKLY_TASK', 'weekly_tasks', "GM declined weekly task #{$task->id}: {$validated['decline_reason']}", $task->id);

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Weekly task declined.',
                'approval_status' => 'DECLINED',
                'decline_reason' => $validated['decline_reason'],
            ]);
        }

        return back()->with('success', "Weekly task \"{$task->task_title}\" declined.");
    }

    public function saveGmComment(Request $request, $id)
    {
        $user = Auth::user();
        if (!$user->isGM() && !$user->isSuperAdmin()) {
            abort(403, 'Only the General Manager or Administrator can comment on tasks.');
        }

        $validated = $request->validate([
            'gm_comment' => 'nullable|string|max:2000',
        ]);

        $task = WeeklyTask::with('department')->findOrFail($id);
        $comment = !empty($validated['gm_comment']) ? trim($validated['gm_comment']) : null;

        $task->update([
            'gm_comment' => $comment,
            'gm_comment_at' => $comment ? now() : null,
            'gm_comment_by' => $comment ? $user->id : null,
        ]);

        AuditLog::log('GM_COMMENT_WEEKLY_TASK', 'weekly_tasks', "GM commented on weekly task #{$task->id}: {$task->task_title}", $task->id);

        if (!empty($comment) && $task->department_id) {
            $deptCode = $task->department->department_code ?? "Dept #{$task->department_id}";
            $targetUrl = route('weekly.plans', [
                'department_id' => $task->department_id,
                'year' => $task->year,
                'month' => $task->month,
                'week' => $task->week_number,
            ]);
            $safeTitle = htmlspecialchars($task->task_title, ENT_QUOTES, 'UTF-8');
            $safeComment = htmlspecialchars($comment, ENT_QUOTES, 'UTF-8');
            $safeAuthor = htmlspecialchars($user->full_name ?: $user->username, ENT_QUOTES, 'UTF-8');

            notify_department_head(
                (int) $task->department_id,
                "💬 GM Comment on Weekly Task ({$deptCode} - W{$task->week_number})",
                "The General Manager left feedback on a weekly task for <b>Week {$task->week_number} ({$task->month} {$task->year})</b>:\n\n"
                    . "• <b>Task:</b> {$safeTitle}\n"
                    . "• <b>GM Feedback:</b> {$safeComment}\n"
                    . "• <b>By:</b> {$safeAuthor}",
                $targetUrl
            );
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'GM comment saved successfully.',
                'gm_comment' => $task->gm_comment,
                'gm_comment_at' => $task->gm_comment_at ? $task->gm_comment_at->format('M d, Y H:i') : null,
                'gm_commenter' => $user->full_name ?: $user->username,
            ]);
        }

        return back()->with('success', "GM comment for weekly task \"{$task->task_title}\" saved" . (!empty($comment) ? ' and Department Head notified.' : '.'));
    }

    public function saveResultGmComment(Request $request, $id)
    {
        $user = Auth::user();
        if (!$user->isGM() && !$user->isSuperAdmin()) {
            abort(403, 'Only the General Manager or Administrator can comment on performance execution.');
        }

        $validated = $request->validate([
            'gm_comment' => 'nullable|string|max:2000',
        ]);

        $result = WeeklyTaskResult::with(['task', 'department'])->findOrFail($id);
        $comment = !empty($validated['gm_comment']) ? trim($validated['gm_comment']) : null;

        $result->update([
            'gm_comment' => $comment,
            'gm_comment_at' => $comment ? now() : null,
            'gm_comment_by' => $comment ? $user->id : null,
        ]);

        $taskTitle = $result->task ? $result->task->task_title : "Result #{$result->id}";
        AuditLog::log('GM_COMMENT_PERFORMANCE_RESULT', 'weekly_task_results', "GM commented on weekly performance result for {$taskTitle}", $result->id);

        $deptId = (int) ($result->department_id ?: ($result->task ? $result->task->department_id : 0));
        if (!empty($comment) && $deptId > 0) {
            $year = $result->year ?: ($result->task->year ?? '');
            $month = $result->month ?: ($result->task->month ?? '');
            $week = $result->week_number ?: ($result->task->week_number ?? 1);
            $deptCode = $result->department->department_code ?? ($result->task?->department->department_code ?? "Dept #{$deptId}");
            $targetUrl = route('weekly.performance', [
                'department_id' => $deptId,
                'year' => $year,
                'month' => $month,
                'week' => $week,
            ]);
            $safeTitle = htmlspecialchars($taskTitle, ENT_QUOTES, 'UTF-8');
            $safeComment = htmlspecialchars($comment, ENT_QUOTES, 'UTF-8');
            $safeAuthor = htmlspecialchars($user->full_name ?: $user->username, ENT_QUOTES, 'UTF-8');

            notify_department_head(
                $deptId,
                "💬 GM Comment on Weekly Performance ({$deptCode} - W{$week})",
                "The General Manager left feedback on a weekly performance evaluation for <b>Week {$week} ({$month} {$year})</b>:\n\n"
                    . "• <b>Task:</b> {$safeTitle}\n"
                    . "• <b>GM Feedback:</b> {$safeComment}\n"
                    . "• <b>By:</b> {$safeAuthor}",
                $targetUrl
            );
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'GM performance comment saved successfully.',
                'gm_comment' => $result->gm_comment,
                'gm_comment_at' => $result->gm_comment_at ? $result->gm_comment_at->format('M d, Y H:i') : null,
                'gm_commenter' => $user->full_name ?: $user->username,
            ]);
        }

        return back()->with('success', 'GM comment for performance result saved' . (!empty($comment) ? ' and Department Head notified.' : '.'));
    }
}
