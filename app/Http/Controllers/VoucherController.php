<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\MonthlyPlan;
use App\Models\MonthlySubmission;
use App\Models\QuarterlySubmission;
use App\Models\Submission;
use App\Models\WeeklyAchievement;
use App\Models\WeeklyChallenge;
use App\Models\WeeklyReport;
use App\Models\WeeklyTask;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class VoucherController extends Controller
{
    /**
     * Render the official Monthly Strategic & Operational Plan Voucher
     */
    public function monthly(Request $request)
    {
        if (kaldis_setting('voucher_enabled', 'true') === 'false') {
            return back()->with('error', 'Official vouchers are currently disabled by System Administrator.');
        }

        $user = Auth::user();
        $selectedYear = $request->query('year', kaldis_setting('current_planning_year', config('kaldis.current_planning_year')));
        $selectedMonth = $request->query('month', kaldis_setting('current_planning_month', config('kaldis.current_planning_month')));

        if ($user->canAccessAllDepartments()) {
            $requestedDeptId = $request->query('department_id');
            if (empty($requestedDeptId)) {
                return redirect()->route('monthly.plans', ['year' => $selectedYear, 'month' => $selectedMonth])
                    ->with('info', 'Please select a department first to view its Monthly Plan Voucher.');
            }
            $deptId = (int)$requestedDeptId;
        } else {
            $deptId = (int)$user->department_id;
        }

        $department = Department::with('head')->findOrFail($deptId);

        // Fetch Submission record first so GM does not see unsubmitted department draft plans
        $submission = MonthlySubmission::with('submitter')
            ->where('department_id', $deptId)
            ->where('year', $selectedYear)
            ->where('month', $selectedMonth)
            ->first();

        $isSubmitted = is_monthly_plan_submitted($submission);

        // Fetch all monthly plans (hide non-GM draft plans when GM views unsubmitted package)
        $plans = MonthlyPlan::with('annualGoal')
            ->where('department_id', $deptId)
            ->where('year', $selectedYear)
            ->where('month', $selectedMonth)
            ->when($user->isGM() && !$isSubmitted, fn($q) => $q->where('plan_type', 'GM_ADDED'))
            ->orderBy('plan_type', 'desc')
            ->orderBy('id')
            ->get();

        $strategyPlans = $plans->where('plan_type', 'STRATEGY');
        $operationalPlans = $plans->where('plan_type', 'OPERATIONAL');
        $gmAddedPlans = $plans->where('plan_type', 'GM_ADDED');

        // Calculate timing status
        $timingStatus = 'NOT_SUBMITTED';
        if ($submission && ($submission->isDelayApproved() || $submission->status === 'DELAY_APPROVED')) {
            $timingStatus = 'DELAY_APPROVED';
        } elseif ($submission && $submission->submitted_at) {
            $timingStatus = $submission->status ?: 'ON_TIME';
        } elseif ($submission && in_array($submission->status, ['ON_TIME', 'LATE', 'SUBMITTED', 'APPROVED'])) {
            $timingStatus = $submission->status === 'SUBMITTED' ? 'ON_TIME' : $submission->status;
        }

        $allDepartments = $user->canAccessAllDepartments()
            ? Department::where('active', 1)->orderBy('department_name')->get()
            : collect([$department]);

        return view('vouchers.monthly', compact(
            'department',
            'plans',
            'strategyPlans',
            'operationalPlans',
            'gmAddedPlans',
            'submission',
            'timingStatus',
            'allDepartments',
            'selectedYear',
            'selectedMonth'
        ));
    }

    /**
     * Render the official Weekly Performance & Execution Report Voucher
     */
    public function weekly(Request $request)
    {
        if (kaldis_setting('voucher_enabled', 'true') === 'false') {
            return back()->with('error', 'Official vouchers are currently disabled by System Administrator.');
        }

        $user = Auth::user();
        $selectedYear = $request->query('year', kaldis_setting('current_planning_year', config('kaldis.current_planning_year')));
        $selectedMonth = $request->query('month', kaldis_setting('current_planning_month', config('kaldis.current_planning_month')));
        $selectedWeek = (int)$request->query('week', 1);
        $voucherType = strtolower($request->query('type', 'performance')) === 'plan' ? 'plan' : 'performance';

        if ($user->canAccessAllDepartments()) {
            $requestedDeptId = $request->query('department_id');
            if (empty($requestedDeptId)) {
                $targetRoute = $voucherType === 'plan' ? 'weekly.plans' : 'weekly.performance';
                return redirect()->route($targetRoute, ['year' => $selectedYear, 'month' => $selectedMonth, 'week' => $selectedWeek])
                    ->with('info', 'Please select a department first to view its Weekly Voucher.');
            }
            $deptId = (int)$requestedDeptId;
        } else {
            $deptId = (int)$user->department_id;
        }

        $department = Department::with('head')->findOrFail($deptId);

        // Fetch Weekly Report and Submission
        $report = WeeklyReport::with('submitter')
            ->where('department_id', $deptId)
            ->where('year', $selectedYear)
            ->where('month', $selectedMonth)
            ->where('week_number', $selectedWeek)
            ->first();

        $submission = Submission::with('submitter')
            ->where('department_id', $deptId)
            ->where('year', $selectedYear)
            ->where('month', $selectedMonth)
            ->where('week_number', $selectedWeek)
            ->first();

        // Tasks list with results
        $isSubmitted = ($voucherType === 'plan')
            ? is_weekly_plan_submitted($weeklyPlan, $submission)
            : is_weekly_performance_submitted($report, $submission);
        $isDraftHiddenForGm = $user->isGM() && !$isSubmitted;

        if ($isDraftHiddenForGm && $voucherType !== 'plan') {
            $tasks = collect();
            $achievements = collect();
            $challenges = collect();
        } else {
            $tasks = WeeklyTask::with(['monthlyPlan.annualGoal', 'result'])
                ->where('department_id', $deptId)
                ->where('year', $selectedYear)
                ->where('month', $selectedMonth)
                ->where('week_number', $selectedWeek)
                ->when($isDraftHiddenForGm && $voucherType === 'plan', fn($q) => $q->where('plan_type', 'GM_ADDED'))
                ->orderBy('plan_type', 'desc')
                ->orderBy('id')
                ->get();

            $achievements = $isDraftHiddenForGm
                ? collect()
                : WeeklyAchievement::where('department_id', $deptId)
                    ->where('year', $selectedYear)
                    ->where('month', $selectedMonth)
                    ->where('week_number', $selectedWeek)
                    ->get();

            $challenges = $isDraftHiddenForGm
                ? collect()
                : WeeklyChallenge::where('department_id', $deptId)
                    ->where('year', $selectedYear)
                    ->where('month', $selectedMonth)
                    ->where('week_number', $selectedWeek)
                    ->get();
        }

        $totalTasks = $tasks->count();
        $doneTasks = $tasks->filter(fn($t) => $t->result && $t->result->result === 'DONE')->count();
        $notDoneTasks = $tasks->filter(fn($t) => $t->result && $t->result->result === 'NOT_DONE')->count();
        $completionPct = $totalTasks > 0 ? round(($doneTasks / $totalTasks) * 100, 1) : 0;

        // Timing status
        $weeklyPlan = \App\Models\WeeklyPlan::where('department_id', $deptId)
            ->where('year', $selectedYear)
            ->where('month', $selectedMonth)
            ->where('week_number', $selectedWeek)
            ->first();

        if ($voucherType === 'plan') {
            $planDeadlineCarbon = function_exists('get_weekly_plan_deadline')
                ? get_weekly_plan_deadline($selectedYear, $selectedMonth, $selectedWeek)['deadline_carbon']
                : null;
            if ($weeklyPlan && ($weeklyPlan->isDelayApproved() || $weeklyPlan->submission_status === 'DELAY_APPROVED')) {
                $timingStatus = 'DELAY_APPROVED';
            } elseif ($weeklyPlan && $totalTasks > 0 && (!empty($weeklyPlan->submitted_at) || in_array($weeklyPlan->status, ['SUBMITTED', 'APPROVED', 'LOCKED']))) {
                if ($weeklyPlan->submission_status === 'LATE') {
                    $timingStatus = 'LATE';
                } elseif ($weeklyPlan->submitted_at && $planDeadlineCarbon && $weeklyPlan->submitted_at->copy()->timezone('Africa/Addis_Ababa')->gt($planDeadlineCarbon)) {
                    $timingStatus = 'LATE';
                } else {
                    $timingStatus = $weeklyPlan->submission_status ?: 'ON_TIME';
                }
            } else {
                $timingStatus = 'NOT_SUBMITTED';
            }
        } else {
            $perfEval = evaluate_weekly_cycle_compliance($deptId, $selectedYear, $selectedMonth, $selectedWeek, [
                'report' => $report,
                'submission' => $submission,
                'upcoming_plan' => null,
                'live_total' => $totalTasks,
                'live_done' => $doneTasks,
                'live_not_done' => $notDoneTasks,
                'upcoming_plan_tasks' => 0,
            ]);
            $timingStatus = in_array($perfEval['perf_status'], ['DELAY_APPROVED', 'ON_TIME', 'LATE'])
                ? $perfEval['perf_status']
                : 'NOT_SUBMITTED';
        }

        $allDepartments = $user->canAccessAllDepartments()
            ? Department::where('active', 1)->orderBy('department_name')->get()
            : collect([$department]);

        return view('vouchers.weekly', compact(
            'department',
            'report',
            'submission',
            'tasks',
            'achievements',
            'challenges',
            'totalTasks',
            'doneTasks',
            'notDoneTasks',
            'completionPct',
            'timingStatus',
            'allDepartments',
            'selectedYear',
            'selectedMonth',
            'selectedWeek',
            'voucherType'
        ));
    }

    /**
     * Render the official Quarterly Performance Report Voucher
     */
    public function quarterly(Request $request)
    {
        if (kaldis_setting('voucher_enabled', 'true') === 'false') {
            return back()->with('error', 'Official vouchers are currently disabled by System Administrator.');
        }

        $user = Auth::user();
        $selectedYear = $request->query('year', kaldis_setting('current_planning_year', config('kaldis.current_planning_year')));
        $quarters = get_ethiopian_quarters();
        $selectedQuarter = $request->query('quarter', get_current_planning_quarter());
        if (!array_key_exists($selectedQuarter, $quarters)) {
            $selectedQuarter = 'Q1';
        }

        if ($user->canAccessAllDepartments()) {
            $requestedDeptId = $request->query('department_id');
            if (empty($requestedDeptId)) {
                return redirect()->route('performance.quarterly', ['year' => $selectedYear, 'quarter' => $selectedQuarter])
                    ->with('info', 'Please select a department first to view its Quarterly Voucher.');
            }
            $deptId = (int)$requestedDeptId;
        } else {
            $deptId = (int)$user->department_id;
        }

        $department = Department::with('head')->findOrFail($deptId);
        $quarterInfo = $quarters[$selectedQuarter];
        $quarterMonths = $quarterInfo['months'];

        $plans = MonthlyPlan::with('annualGoal')
            ->where('department_id', $deptId)
            ->where('year', $selectedYear)
            ->whereIn('month', $quarterMonths)
            ->orderByRaw("FIELD(month, '" . implode("','", $quarterMonths) . "')")
            ->orderBy('plan_type', 'desc')
            ->orderBy('id')
            ->get();

        $submission = QuarterlySubmission::with(['submitter', 'reviewer'])
            ->where('department_id', $deptId)
            ->where('year', $selectedYear)
            ->where('quarter', $selectedQuarter)
            ->first();

        $totalPlans = $plans->count();
        $donePlans = $plans->where('performance_status', 'DONE')->count();
        $partialPlans = $plans->where('performance_status', 'PARTIAL')->count();
        $notDonePlans = $plans->where('performance_status', 'NOT_DONE')->count();

        $allDepartments = $user->canAccessAllDepartments()
            ? Department::where('active', 1)->orderBy('department_name')->get()
            : collect([$department]);

        return view('vouchers.quarterly', compact(
            'department',
            'plans',
            'submission',
            'quarterInfo',
            'quarterMonths',
            'selectedYear',
            'selectedQuarter',
            'totalPlans',
            'donePlans',
            'partialPlans',
            'notDonePlans',
            'allDepartments'
        ));
    }
}
