<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Escalation;
use App\Models\Submission;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Models\WeeklyReport;
use App\Models\WeeklyTask;
use App\Services\TelegramService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DeadlineCheckCommand extends Command
{
    protected $signature = 'kaldis:deadline-check 
                            {--week= : Inspection performance week number (1 to 5)}
                            {--month= : Specific Ethiopian Month}
                            {--year= : Specific Planning Year}
                            {--target=all : Target recipients: "all", "gm", or "heads"}
                            {--force : Force send and bypass cache debounce}';

    protected $description = 'Evaluate weekly report and planning deadline compliance, flag delinquent departments, and send escalation alerts and GM executive summary via Telegram';

    public function handle(TelegramService $telegram): int
    {
        $ethPeriod = function_exists('get_ethiopian_period') ? get_ethiopian_period() : ['week' => 1];
        $currentEthWeek = (int)($ethPeriod['week'] ?? 1);

        $year = $this->option('year') ?: kaldis_setting('current_planning_year', config('kaldis.current_planning_year', '2019 E.C.'));
        $month = $this->option('month') ?: kaldis_setting('current_planning_month', config('kaldis.current_planning_month', 'Meskerem'));
        
        // If week option is passed, evaluate that performance week.
        // Otherwise, in the weekly cycle, on Monday of Week W, the report due is for Week W - 1 (or previous month Week 5 if W=1).
        if ($this->option('week')) {
            $week = (int)$this->option('week');
            $perfYear = $year;
            $perfMonth = $month;
        } else {
            $prevPeriod = function_exists('get_previous_planning_week')
                ? get_previous_planning_week($year, $month, $currentEthWeek)
                : ['year' => $year, 'month' => $month, 'week' => ($currentEthWeek > 1 ? $currentEthWeek - 1 : 1)];
            $perfYear = $prevPeriod['year'];
            $perfMonth = $prevPeriod['month'];
            $week = $prevPeriod['week'];
        }
        $year = $perfYear;
        $month = $perfMonth;
        $nextPeriod = function_exists('get_next_planning_week')
            ? get_next_planning_week($year, $month, $week)
            : ['year' => $year, 'month' => $month, 'week' => min(5, $week + 1)];
        $planWeek = $nextPeriod['week'];
        $target = strtolower((string)($this->option('target') ?: 'all'));
        $force = (bool)$this->option('force');

        $deadlineInfo = function_exists('get_weekly_cycle_deadline')
            ? get_weekly_cycle_deadline($year, $month, $week)
            : ['deadline_carbon' => Carbon::now(), 'deadline_display' => 'Monday 6:30 LT (12:30 PM)'];
        $deadlineCarbon = $deadlineInfo['deadline_carbon'] ?? Carbon::now();
        $deadlineFormatted = $deadlineInfo['deadline_display'] ?? "Monday 6:30 LT (12:30 PM)";

        $this->info("Checking Monday 6:30 LT (12:30 PM) deadline compliance for Week {$week} Performance & Week {$planWeek} Plan ({$month} {$year})...");

        $departments = Department::where('active', 1)->with('head')->orderBy('department_name')->get();
        $totalDepts = $departments->count();
        $deptIds = $departments->pluck('id')->toArray();

        $perfAggs = DB::table('weekly_tasks as wt')
            ->leftJoin('weekly_task_results as wtr', 'wt.id', '=', 'wtr.weekly_task_id')
            ->where('wt.year', $year)
            ->where('wt.month', $month)
            ->where('wt.week_number', $week)
            ->whereIn('wt.department_id', $deptIds)
            ->select(
                'wt.department_id',
                DB::raw('COUNT(wt.id) as total'),
                DB::raw("SUM(CASE WHEN wtr.result = 'DONE' THEN 1 ELSE 0 END) as done"),
                DB::raw("SUM(CASE WHEN wtr.result = 'NOT_DONE' THEN 1 ELSE 0 END) as not_done")
            )
            ->groupBy('wt.department_id')
            ->get()
            ->keyBy('department_id');

        $upcomingPlanCounts = WeeklyTask::where('year', $nextPeriod['year'])
            ->where('month', $nextPeriod['month'])
            ->where('week_number', $planWeek)
            ->whereIn('department_id', $deptIds)
            ->selectRaw('department_id, COUNT(*) as total')
            ->groupBy('department_id')
            ->pluck('total', 'department_id');

        $submissionsByDept = Submission::where('year', $year)
            ->where('month', $month)
            ->where('week_number', $week)
            ->whereIn('department_id', $deptIds)
            ->get()
            ->keyBy('department_id');

        $reportsByDept = WeeklyReport::where('year', $year)
            ->where('month', $month)
            ->where('week_number', $week)
            ->whereIn('department_id', $deptIds)
            ->get()
            ->keyBy('department_id');

        $plansByDept = WeeklyPlan::where('year', $nextPeriod['year'])
            ->where('month', $nextPeriod['month'])
            ->where('week_number', $planWeek)
            ->whereIn('department_id', $deptIds)
            ->get()
            ->keyBy('department_id');

        $onTimeDepts = [];
        $lateDepts = [];
        $delayApprovedDepts = [];
        $missingDepts = [];
        $escalationsSent = 0;

        foreach ($departments as $dept) {
            $submission = $submissionsByDept->get($dept->id);
            $report = $reportsByDept->get($dept->id);
            $upcomingPlan = $plansByDept->get($dept->id);
            $agg = $perfAggs->get($dept->id);

            $liveTotal = (int)($agg->total ?? 0);
            $liveDone = (int)($agg->done ?? 0);
            $liveNotDone = (int)($agg->not_done ?? 0);
            $upcomingPlanTasks = (int)($upcomingPlanCounts[$dept->id] ?? 0);

            $eval = evaluate_weekly_cycle_compliance($dept->id, $year, $month, $week, [
                'report' => $report,
                'submission' => $submission,
                'upcoming_plan' => $upcomingPlan,
                'live_total' => $liveTotal,
                'live_done' => $liveDone,
                'live_not_done' => $liveNotDone,
                'upcoming_plan_tasks' => $upcomingPlanTasks,
                'deadline_carbon' => $deadlineCarbon,
            ]);

            $status = $eval['status'];
            $submittedAt = $eval['submitted_at'];
            $doneTasks = $eval['live_done'];
            $totalTasks = $eval['live_total'];
            $rate = $eval['live_rate'];

            // Sync stale WeeklyReport counters if live tasks exist so DB and closing report never diverge
            if ($report && $liveTotal > 0 && ((int)$report->total_tasks !== $liveTotal || (int)$report->done_tasks !== $liveDone || (float)$report->completion_percentage !== (float)$rate)) {
                $report->total_tasks = $liveTotal;
                $report->done_tasks = $liveDone;
                $report->not_done_tasks = $liveNotDone;
                $report->completion_percentage = $rate;
                $report->save();
            }

            if ($status === 'DELAY_APPROVED') {
                $delayReason = $eval['delay_reason'] ?? 'Approved by GM';
                $delayApprovedDepts[] = [
                    'dept' => $dept,
                    'done' => $doneTasks,
                    'total' => $totalTasks,
                    'rate' => $rate,
                    'plan_tasks' => $upcomingPlanTasks,
                    'submitted_at' => $submittedAt,
                    'delay_reason' => $delayReason,
                ];
                $this->info("✓ Excused (Delay Approved by GM): {$dept->department_name}");
            } elseif ($status === 'ON_TIME') {
                $onTimeDepts[] = [
                    'dept' => $dept,
                    'done' => $doneTasks,
                    'total' => $totalTasks,
                    'rate' => $rate,
                    'plan_tasks' => $upcomingPlanTasks,
                    'submitted_at' => $submittedAt,
                ];
            } elseif ($status === 'LATE') {
                $lateDepts[] = [
                    'dept' => $dept,
                    'done' => $doneTasks,
                    'total' => $totalTasks,
                    'rate' => $rate,
                    'plan_tasks' => $upcomingPlanTasks,
                    'submitted_at' => $submittedAt,
                ];
            } else {
                // MISSING / NOT SUBMITTED
                $missingDepts[] = [
                    'dept' => $dept,
                    'done' => $doneTasks,
                    'total' => $totalTasks,
                    'rate' => $rate,
                    'plan_tasks' => $upcomingPlanTasks,
                ];

                if ($target === 'all' || $target === 'heads') {
                    // Create or update MISSING report record without wiping live task completion stats
                    WeeklyReport::updateOrCreate([
                        'department_id' => $dept->id,
                        'year' => $year,
                        'month' => $month,
                        'week_number' => $week,
                    ], [
                        'status' => 'DRAFT',
                        'submission_status' => 'MISSING',
                        'total_tasks' => $liveTotal,
                        'done_tasks' => $liveDone,
                        'not_done_tasks' => $liveNotDone,
                        'completion_percentage' => $rate,
                        'notes' => 'Weekly performance report not submitted by Monday 6:30 LT (12:30 PM) cutoff.',
                    ]);

                    // Create or update MISSING submission record
                    Submission::updateOrCreate([
                        'department_id' => $dept->id,
                        'year' => $year,
                        'month' => $month,
                        'week_number' => $week,
                    ], [
                        'status' => 'MISSING',
                        'approval_status' => 'PENDING',
                        'deadline_at' => $deadlineCarbon,
                        'remarks' => 'Monday 6:30 LT (12:30 PM) cutoff expired without submission.',
                    ]);

                    // Record Level 1 Escalation
                    Escalation::firstOrCreate([
                        'department_id' => $dept->id,
                        'year' => $year,
                        'month' => $month,
                        'week_number' => $week,
                        'escalation_level' => 1,
                    ], [
                        'missed_weeks_count' => 1,
                        'channel' => 'TELEGRAM',
                        'status' => 'OPEN',
                        'triggered_at' => Carbon::now(),
                    ]);

                    $this->warn("- Flagged MISSING: {$dept->department_name}");

                    // Send Telegram Escalation Alert to Department Head
                    $head = $dept->head;
                    if (!$head && $dept->head_user_id) {
                        $head = User::find($dept->head_user_id);
                    }
                    if (!$head) {
                        $head = User::where('department_id', $dept->id)
                            ->whereHas('role', fn($q) => $q->whereIn('name', ['dept_head', 'department_head']))
                            ->first();
                    }

                    $chatId = null;
                    if ($head && !empty($head->telegram_chat_id) && $head->telegram_chat_id !== '123456789') {
                        $chatId = trim((string)$head->telegram_chat_id);
                    } elseif ($head) {
                        $tu = DB::table('telegram_users')->where('user_id', $head->id)->where('is_active', 1)->first();
                        if ($tu && !empty($tu->telegram_user_id) && $tu->telegram_user_id !== '123456789') {
                            $chatId = trim((string)$tu->telegram_user_id);
                        }
                    }

                    if (empty($chatId)) {
                        $tu = DB::table('telegram_users')->where('department_id', $dept->id)->where('is_active', 1)->first();
                        if ($tu && !empty($tu->telegram_user_id) && $tu->telegram_user_id !== '123456789') {
                            $chatId = trim((string)$tu->telegram_user_id);
                        }
                    }

                    if ($telegram->isConfigured() && !empty($chatId)) {
                        $safeDeptName = htmlspecialchars($dept->department_name, ENT_QUOTES, 'UTF-8');
                        $safeHeadName = htmlspecialchars($head ? $head->full_name : 'Department Head', ENT_QUOTES, 'UTF-8');
                        $perfUrl = url('/weekly/performance?week=' . $week . '&year=' . urlencode($year) . '&month=' . urlencode($month));

                        $msg = "🚨 <b>Kaldis Deadline Escalation Alert</b>\n\n"
                             . "Attention: <b>{$safeHeadName}</b> ({$safeDeptName})\n\n"
                             . "The official weekly submission deadline for <b>{$safeDeptName}</b> (Week {$week} Performance &amp; Week {$planWeek} Plan &bull; {$month} {$year}) expired on <b>Monday 6:30 LT (12:30 PM)</b> without a submitted report.\n\n"
                             . "⚠️ A <b>Level 1 Escalation</b> has been registered in the system.\n"
                             . "Please evaluate your tasks and submit your execution report immediately.\n\n"
                             . "☕ <i>Kaldis Coffee PLC — Executive Operations</i>\n"
                             . "📅 <i>" . format_ethiopian_datetime() . "</i>";

                        $replyMarkup = [
                            'inline_keyboard' => [
                                [
                                    ['text' => '🌐 Submit Performance Report Now', 'url' => $perfUrl]
                                ]
                            ]
                        ];

                        $res = $telegram->sendMessage($chatId, $msg, $replyMarkup);
                        if (!empty($res['ok'])) {
                            $escalationsSent++;
                        }
                    }
                }
            }
        }

        $onTimeCount = count($onTimeDepts);
        $lateCount = count($lateDepts);
        $delayApprovedCount = count($delayApprovedDepts);
        $missingCount = count($missingDepts);
        $submittedCount = $onTimeCount + $lateCount + $delayApprovedCount;
        $complianceRate = $totalDepts > 0 ? round(($submittedCount / $totalDepts) * 100, 1) : 0;

        // Dispatch Company-Wide Executive Summary Report to General Management (GM)
        $gmSummaryDelivered = 0;
        if (($target === 'all' || $target === 'gm') && $telegram->isConfigured()) {
            $gmChatIds = [];

            // Query General Management (GM) users ONLY
            $gmUsers = User::where(function ($query) {
                $query->whereHas('role', function ($q) {
                    $q->whereIn('name', ['gm_management', 'gm', 'general_manager']);
                })->orWhere('role_id', 2);
            })->where('is_active', 1)->get();

            foreach ($gmUsers as $gm) {
                if (!empty($gm->telegram_chat_id) && $gm->telegram_chat_id !== '123456789') {
                    $gmChatIds[] = trim((string)$gm->telegram_chat_id);
                }
            }

            // Also check telegram_users table for linked GM accounts
            try {
                $linkedGmIds = DB::table('telegram_users')
                    ->whereIn('user_id', $gmUsers->pluck('id'))
                    ->where('is_active', 1)
                    ->pluck('telegram_user_id')
                    ->toArray();
                foreach ($linkedGmIds as $lcid) {
                    $lcid = trim((string)$lcid);
                    if (!empty($lcid) && $lcid !== '123456789') {
                        $gmChatIds[] = $lcid;
                    }
                }
            } catch (\Throwable $e) {}

            // Check system settings for escalation_recipients_gm
            $recipients = kaldis_setting('escalation_recipients_gm', '');
            if (!empty($recipients)) {
                foreach (explode(',', $recipients) as $r) {
                    $r = trim($r);
                    if ($r !== '123456789' && (is_numeric($r) || str_starts_with($r, '-') || str_starts_with($r, '@'))) {
                        $gmChatIds[] = $r;
                    }
                }
            }

            $groupChatId = kaldis_setting('telegram_chat_id', env('TELEGRAM_CHAT_ID', ''));
            if (!empty($groupChatId)) {
                $gmChatIds[] = trim((string)$groupChatId);
            }

            $gmChatIds = array_unique(array_filter($gmChatIds));
            // Ensure IT Department chat ID is excluded from company-wide GM executive compliance reports
            $adminChatId = User::where('username', 'admin')->value('telegram_chat_id') ?: '814523272';
            $gmChatIds = array_values(array_diff($gmChatIds, [(string)$adminChatId, '814523272']));

            $cacheKey = "gm_weekly_compliance_report_{$year}_{$month}_{$week}_" . date('Ymd');
            if ($force || !Cache::has($cacheKey)) {
                if (!empty($gmChatIds)) {
                    $execMsg = "📊 <b>Kaldis Executive Weekly Cutoff Report</b>\n";
                    $execMsg .= "📅 <b>Cycle:</b> Week {$week} Performance &amp; Week {$planWeek} Plan &bull; {$month} {$year}\n";
                    $execMsg .= "⏰ <b>Submission Cutoff:</b> Monday 6:30 LT (12:30 PM)\n";
                    $execMsg .= "📢 <b>Evaluation Broadcast:</b> Monday 9:00 LT (3:00 PM)\n\n";

                    $execMsg .= "📈 <b>Company Submission Performance:</b>\n";
                    $execMsg .= "• Total Departments: <b>{$totalDepts}</b>\n";
                    $execMsg .= "• 🟢 Submitted On-Time: <b>{$onTimeCount}</b>\n";
                    if ($lateCount > 0) {
                        $execMsg .= "• 🟡 Submitted Late: <b>{$lateCount}</b>\n";
                    }
                    if ($delayApprovedCount > 0) {
                        $execMsg .= "• 🔵 Delay Approved (Excused): <b>{$delayApprovedCount}</b>\n";
                    }
                    $execMsg .= "• 🔴 Missing / Delinquent: <b>{$missingCount}</b>\n";
                    $execMsg .= "• 🎯 Submission Compliance: <b>{$complianceRate}%</b>\n\n";

                    if (!empty($onTimeDepts)) {
                        $execMsg .= "🟢 <b>ON-TIME SUBMISSIONS (በሰዓቱ ያስገቡ):</b>\n";
                        foreach ($onTimeDepts as $item) {
                            $safeDept = htmlspecialchars($item['dept']->department_name, ENT_QUOTES, 'UTF-8');
                            $perfPart = $item['total'] > 0
                                ? "{$item['rate']}% completion ({$item['done']}/{$item['total']} tasks)"
                                : "No W{$week} tasks";
                            $planInfo = $item['plan_tasks'] > 0 ? " &bull; W{$planWeek} Plan: {$item['plan_tasks']} tasks" : "";
                            $execMsg .= "• <b>{$safeDept}</b> — {$perfPart}{$planInfo}\n";
                        }
                        $execMsg .= "\n";
                    }

                    if (!empty($delayApprovedDepts)) {
                        $execMsg .= "🔵 <b>DELAY APPROVED BY GM (በዋና ስራ አስኪያጅ የተፈቀደ):</b>\n";
                        foreach ($delayApprovedDepts as $item) {
                            $safeDept = htmlspecialchars($item['dept']->department_name, ENT_QUOTES, 'UTF-8');
                            $perfPart = $item['total'] > 0
                                ? "{$item['rate']}% completion ({$item['done']}/{$item['total']} tasks)"
                                : "No W{$week} tasks";
                            $planInfo = $item['plan_tasks'] > 0 ? " &bull; W{$planWeek} Plan: {$item['plan_tasks']} tasks" : "";
                            $execMsg .= "• <b>{$safeDept}</b> — {$perfPart}{$planInfo} &bull; <i>Excused by GM</i>\n";
                        }
                        $execMsg .= "\n";
                    }

                    if (!empty($lateDepts)) {
                        $execMsg .= "🟡 <b>LATE SUBMISSIONS (ዘግይተው ያስገቡ):</b>\n";
                        foreach ($lateDepts as $item) {
                            $safeDept = htmlspecialchars($item['dept']->department_name, ENT_QUOTES, 'UTF-8');
                            $perfPart = $item['total'] > 0
                                ? "{$item['rate']}% completion ({$item['done']}/{$item['total']} tasks)"
                                : "No W{$week} tasks";
                            $planInfo = $item['plan_tasks'] > 0 ? " &bull; W{$planWeek} Plan: {$item['plan_tasks']} tasks" : "";
                            $lateTimeStr = $item['submitted_at'] ? " &bull; Submitted " . format_ethiopian_time($item['submitted_at'], true) : "";
                            $execMsg .= "• <b>{$safeDept}</b> — {$perfPart}{$planInfo}{$lateTimeStr}\n";
                        }
                        $execMsg .= "\n";
                    }

                    if (!empty($missingDepts)) {
                        $execMsg .= "🔴 <b>NOT SUBMITTED / DELINQUENT (ያላስገቡ / የቀሩ):</b>\n";
                        foreach ($missingDepts as $item) {
                            $safeDept = htmlspecialchars($item['dept']->department_name, ENT_QUOTES, 'UTF-8');
                            $headName = $item['dept']->head ? $item['dept']->head->full_name : 'No Head Assigned';
                            $safeHead = htmlspecialchars($headName, ENT_QUOTES, 'UTF-8');
                            $perfDraft = ($item['total'] ?? 0) > 0 ? " | W{$week}: {$item['rate']}% ({$item['done']}/{$item['total']} not submitted)" : "";
                            $execMsg .= "• <b>{$safeDept}</b> ({$safeHead}) — <i>Missing W{$week} Perf &amp; W{$planWeek} Plan{$perfDraft}</i>\n";
                        }
                        $execMsg .= "\n";
                    }

                    $dashboardUrl = url('/management/dashboard?year=' . urlencode($year) . '&month=' . urlencode($month) . '&week=' . $week);
                    $execMsg .= "☕ <i>Kaldis Coffee PLC — Planning &amp; Operational Governance</i>";

                    $replyMarkup = [
                        'inline_keyboard' => [
                            [
                                ['text' => '🌐 Open GM Executive Dashboard & Vouchers', 'url' => $dashboardUrl]
                            ]
                        ]
                    ];

                    foreach ($gmChatIds as $cid) {
                        $res = $telegram->sendMessage($cid, $execMsg, $replyMarkup);
                        if (!empty($res['ok'])) {
                            $gmSummaryDelivered++;
                        }
                    }

                    Cache::put($cacheKey, true, now()->addHours(12));
                }
            } else {
                $this->info("GM Executive report already dispatched today for Week {$week}. Use --force to resend.");
            }
        }

        AuditLog::log(
            'DEADLINE_CHECK',
            'system',
            "Evaluated Week {$week} Perf & Week {$planWeek} Plan cutoff ({$month} {$year}). On-Time: {$onTimeCount}, Late: {$lateCount}, Delay Approved: {$delayApprovedCount}, Missing: {$missingCount}. Head alerts: {$escalationsSent}, GM Executive summaries: {$gmSummaryDelivered}"
        );

        $this->info("Completed. {$missingCount} departments flagged. Escalations sent: {$escalationsSent}. GM Executive summaries delivered: {$gmSummaryDelivered}.");

        return Command::SUCCESS;
    }
}
