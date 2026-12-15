<?php

namespace App\Http\Controllers;

use App\Models\AnnualGoal;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\MonthlyPlan;
use App\Models\MonthlyStrategyActivation;
use App\Models\MonthlySubmission;
use App\Models\QuarterlySubmission;
use App\Models\Role;
use App\Models\Submission;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\WeeklyTask;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminController extends Controller
{
    public function dashboard()
    {
        $currentYear = kaldis_setting('current_planning_year', config('kaldis.current_planning_year', '2019 E.C.'));
        $currentMonth = kaldis_setting('current_planning_month', config('kaldis.current_planning_month', 'Hidar'));

        // Core Counts
        $userCount = User::count();
        $activeUserCount = User::where('is_active', 1)->count();
        $deptCount = Department::count();
        $activeDeptCount = Department::where('active', 1)->count();
        $goalCount = AnnualGoal::where('status', 'ACTIVE')->count();
        $auditCount = AuditLog::count();

        // Departments & Leadership Coverage
        $departments = Department::with('head', 'annualGoals')->orderBy('department_name')->get();
        $deptsWithHead = $departments->whereNotNull('head_user_id')->count();
        $deptsVacant = $departments->whereNull('head_user_id')->count();

        // Strategy Activation Stats for Current Month
        $activatedGoalsCount = MonthlyStrategyActivation::where('year', $currentYear)
            ->where('month', $currentMonth)
            ->where('active', 'YES')
            ->distinct('annual_goal_id')
            ->count('annual_goal_id');

        // Monthly & Weekly Activity in Current Month
        $monthlyPlansCount = MonthlyPlan::where('year', $currentYear)->where('month', $currentMonth)->count();
        $monthlySubmittedCount = MonthlySubmission::where('year', $currentYear)->where('month', $currentMonth)->count();
        $weeklyTasksCount = WeeklyTask::where('year', $currentYear)->where('month', $currentMonth)->count();
        $weeklyDoneCount = DB::table('weekly_tasks as wt')
            ->join('weekly_task_results as wtr', 'wt.id', '=', 'wtr.weekly_task_id')
            ->where('wt.year', $currentYear)
            ->where('wt.month', $currentMonth)
            ->where('wtr.result', 'DONE')
            ->count();
        $executionRate = $weeklyTasksCount > 0 ? round(($weeklyDoneCount / $weeklyTasksCount) * 100, 1) : 0;

        // Telegram Stats
        $telegramEnabled = (bool)kaldis_setting('telegram_notifications_enabled', true);
        $telegramStats = [
            'total' => Schema::hasTable('telegram_messages') ? DB::table('telegram_messages')->count() : 0,
            'sent' => Schema::hasTable('telegram_messages') ? DB::table('telegram_messages')->where('status', 'SENT')->count() : 0,
            'failed' => Schema::hasTable('telegram_messages') ? DB::table('telegram_messages')->where('status', 'FAILED')->count() : 0,
            'subscribed_users' => User::whereNotNull('telegram_chat_id')->where('telegram_chat_id', '!=', '')->count(),
        ];

        // Recent Audit Logs
        $recentAudits = AuditLog::with('user')->orderByDesc('id')->take(12)->get();

        return view('admin.dashboard', compact(
            'userCount',
            'activeUserCount',
            'deptCount',
            'activeDeptCount',
            'goalCount',
            'auditCount',
            'departments',
            'deptsWithHead',
            'deptsVacant',
            'currentYear',
            'currentMonth',
            'activatedGoalsCount',
            'monthlyPlansCount',
            'monthlySubmittedCount',
            'weeklyTasksCount',
            'weeklyDoneCount',
            'executionRate',
            'telegramEnabled',
            'telegramStats',
            'recentAudits'
        ));
    }

    public function users(Request $request)
    {
        $statusFilter = strtoupper($request->query('status', ''));

        $query = User::with(['role', 'department'])->orderBy('id');
        if ($statusFilter === 'ACTIVE') {
            $query->where('is_active', 1);
        } elseif ($statusFilter === 'INACTIVE') {
            $query->where('is_active', 0);
        }

        $users = $query->get();
        $totalCount = User::count();
        $activeCount = User::where('is_active', 1)->count();
        $inactiveCount = User::where('is_active', 0)->count();

        $roles = Role::orderBy('id')->get();
        $departments = Department::where('active', 1)->orderBy('department_name')->get();

        return view('admin.users', compact('users', 'roles', 'departments', 'totalCount', 'activeCount', 'inactiveCount', 'statusFilter'));
    }

    public function storeUser(Request $request)
    {
        $validated = $request->validate([
            'username' => 'required|string|unique:users,username',
            'full_name' => 'required|string|max:100',
            'email' => 'required|email|unique:users,email',
            'password' => 'nullable|string|min:6',
            'role_id' => 'required|exists:roles,id',
            'department_id' => 'nullable|exists:departments,id',
            'telegram_chat_id' => 'nullable|string',
            'status' => 'required|in:ACTIVE,INACTIVE',
        ]);

        $rawPassword = !empty($validated['password']) ? $validated['password'] : 'kaldis123';
        $validated['password_hash'] = Hash::make($rawPassword);
        $validated['is_active'] = ($validated['status'] === 'ACTIVE') ? 1 : 0;
        $validated['must_change_password'] = 1;
        $validated['password_changed_at'] = null;
        unset($validated['password'], $validated['status']);

        $user = User::create($validated);

        AuditLog::log('CREATE_USER', 'admin', "Created user account {$user->username} (must change password on first login)", $user->id);

        return back()->with('success', "User account {$user->username} created successfully (Initial password: {$rawPassword}). User will be required to change password on first login.");
    }

    public function updateUser(Request $request, $id)
    {
        $user = User::findOrFail($id);

        $validated = $request->validate([
            'username' => 'required|string|max:50|unique:users,username,' . $id,
            'full_name' => 'required|string|max:100',
            'email' => 'required|email|unique:users,email,' . $id,
            'password' => 'nullable|string|min:6',
            'role_id' => 'required|exists:roles,id',
            'department_id' => 'nullable|exists:departments,id',
            'telegram_chat_id' => 'nullable|string',
            'status' => 'required|in:ACTIVE,INACTIVE',
        ]);

        if ($user->id === auth()->id() && $validated['status'] === 'INACTIVE') {
            return back()->with('error', 'You cannot deactivate your own administrator account.');
        }

        $updateData = [
            'username' => $validated['username'],
            'full_name' => $validated['full_name'],
            'email' => $validated['email'],
            'role_id' => $validated['role_id'],
            'department_id' => $validated['department_id'],
            'telegram_chat_id' => $validated['telegram_chat_id'] ?? null,
            'is_active' => ($validated['status'] === 'ACTIVE') ? 1 : 0,
        ];

        if (!empty($validated['password'])) {
            $updateData['password_hash'] = Hash::make($validated['password']);
        }

        $mustChange = $request->boolean('must_change_password') ? 1 : 0;
        $updateData['must_change_password'] = $mustChange;
        if ($mustChange && empty($user->must_change_password)) {
            $updateData['password_changed_at'] = null;
        }

        $user->update($updateData);

        AuditLog::log('UPDATE_USER', 'admin', "Updated user account {$user->username}", $user->id);

        return back()->with('success', "User account {$user->username} updated successfully.");
    }

    public function toggleUserStatus($id)
    {
        $user = User::findOrFail($id);

        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot disable your own administrator account.');
        }

        $user->is_active = !$user->is_active;
        $user->save();

        $statusText = $user->is_active ? 'ACTIVE' : 'INACTIVE';
        $label = $user->is_active ? 'enabled' : 'disabled';
        $action = $user->is_active ? 'USER_ACTIVATED' : 'USER_DEACTIVATED';

        AuditLog::log($action, 'admin', "Changed user account '{$user->username}' status to {$statusText} ({$label})", $user->id);

        return back()->with('success', "User account '{$user->username}' has been {$label} successfully.");
    }

    public function toggleForcePassword($id)
    {
        $user = User::findOrFail($id);
        $user->must_change_password = !$user->must_change_password;
        if ($user->must_change_password) {
            $user->password_changed_at = null;
        }
        $user->save();

        $state = $user->must_change_password ? 'Required on Next Login' : 'Disabled';
        AuditLog::log('TOGGLE_FORCE_PASSWORD', 'admin', "Set force password change for '{$user->username}' to {$state}", $user->id);

        return back()->with('success', "Password change for user '{$user->username}' is now {$state}.");
    }

    public function resetUserPassword($id)
    {
        $user = User::findOrFail($id);
        $defaultPassword = 'kaldis123';
        $user->password_hash = Hash::make($defaultPassword);
        $user->must_change_password = 1;
        $user->password_changed_at = null;
        $user->save();

        AuditLog::log('RESET_PASSWORD_DEFAULT', 'admin', "Reset password for user '{$user->username}' to default and forced change on next login", $user->id);

        return back()->with('success', "Password for '{$user->username}' has been reset to '{$defaultPassword}'. The user is required to set a new password on their next login.");
    }

    public function bulkForcePassword(Request $request)
    {
        $affected = User::where('role_id', '!=', 1)
            ->update([
                'must_change_password' => 1,
                'password_changed_at' => null,
            ]);

        AuditLog::log('BULK_FORCE_PASSWORD', 'admin', "Enforced mandatory password change for all {$affected} department accounts on next login");

        return back()->with('success', "Mandatory password change has been successfully enforced for all {$affected} department accounts on their next login.");
    }

    public function destroyUser($id)
    {
        $user = User::findOrFail($id);

        // Prevent deleting oneself
        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot delete your own account.');
        }

        $username = $user->username;

        try {
            DB::transaction(function () use ($user) {
                // Clear any department head reference
                DB::table('departments')->where('head_user_id', $user->id)->update(['head_user_id' => null]);
                $user->delete();
            });

            AuditLog::log('DELETE_USER', 'admin', "Deleted user account {$username}", $id);
            return back()->with('success', "User account {$username} deleted successfully.");
        } catch (\Throwable $e) {
            $user->update(['is_active' => 0]);
            AuditLog::log('DEACTIVATE_USER', 'admin', "Deactivated user account {$username} due to existing linked records", $id);
            return back()->with('warning', "User account '{$username}' is referenced by system records and has been safely set to INACTIVE instead of deleted.");
        }
    }

    public function departments()
    {
        $departments = Department::with(['head', 'annualGoals'])->orderBy('department_name')->get();
        $users = User::where('is_active', 1)->orderBy('full_name')->get();
        $annualGoals = \App\Models\AnnualGoal::orderBy('goal_code')->get();

        return view('admin.departments', compact('departments', 'users', 'annualGoals'));
    }

    public function storeDepartment(Request $request)
    {
        $validated = $request->validate([
            'department_code' => 'required|string|max:20|unique:departments,department_code',
            'department_name' => 'required|string|max:150|unique:departments,department_name',
            'head_user_id' => 'nullable|exists:users,id',
            'active' => 'nullable',
            'annual_goal_ids' => 'nullable|array',
            'annual_goal_ids.*' => 'exists:annual_goals,id',
        ]);

        $active = in_array($request->input('active', '1'), ['1', 1, 'ACTIVE', true], true) ? 1 : 0;

        $dept = Department::create([
            'department_code' => strtoupper(trim($validated['department_code'])),
            'department_name' => trim($validated['department_name']),
            'head_user_id' => $validated['head_user_id'] ?: null,
            'active' => $active,
        ]);

        if (!empty($validated['annual_goal_ids'])) {
            $dept->annualGoals()->sync($validated['annual_goal_ids']);
            AnnualGoal::whereIn('id', $validated['annual_goal_ids'])
                ->whereNull('responsible_department_id')
                ->update(['responsible_department_id' => $dept->id]);
        }

        AuditLog::log('CREATE_DEPARTMENT', 'department', "Created department {$dept->department_name} ({$dept->department_code})", null, null, $dept->toArray());

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'type' => 'success',
                'message' => "Department '{$dept->department_name}' created successfully.",
                'department' => $dept,
            ]);
        }

        return back()->with('success', "Department '{$dept->department_name}' created successfully.");
    }

    public function updateDepartment(Request $request, $id)
    {
        $dept = Department::findOrFail($id);

        $validated = $request->validate([
            'department_code' => 'required|string|max:20|unique:departments,department_code,' . $dept->id,
            'department_name' => 'required|string|max:150|unique:departments,department_name,' . $dept->id,
            'head_user_id' => 'nullable|exists:users,id',
            'active' => 'nullable',
            'annual_goal_ids' => 'nullable|array',
            'annual_goal_ids.*' => 'exists:annual_goals,id',
        ]);

        $active = in_array($request->input('active', '1'), ['1', 1, 'ACTIVE', true], true) ? 1 : 0;

        $dept->update([
            'department_code' => strtoupper(trim($validated['department_code'])),
            'department_name' => trim($validated['department_name']),
            'head_user_id' => $validated['head_user_id'] ?: null,
            'active' => $active,
        ]);

        if ($request->has('annual_goal_ids')) {
            $goalIds = $validated['annual_goal_ids'] ?? [];
            $dept->annualGoals()->sync($goalIds);
            if (!empty($goalIds)) {
                AnnualGoal::whereIn('id', $goalIds)
                    ->whereNull('responsible_department_id')
                    ->update(['responsible_department_id' => $dept->id]);
            }
        }

        AuditLog::log('UPDATE_DEPARTMENT', 'department', "Updated department {$dept->department_name} ({$dept->department_code})", null, null, $dept->toArray());

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'type' => 'success',
                'message' => "Department '{$dept->department_name}' updated successfully.",
                'department' => $dept,
            ]);
        }

        return back()->with('success', "Department '{$dept->department_name}' updated successfully.");
    }

    public function destroyDepartment(Request $request, $id)
    {
        $dept = Department::findOrFail($id);

        try {
            DB::transaction(function () use ($dept) {
                // 1. Disassociate users from this department
                DB::table('users')->where('department_id', $dept->id)->update(['department_id' => null]);
                $dept->update(['head_user_id' => null]);

                // 2. Disassociate or clean up telegram records
                if (Schema::hasTable('telegram_messages')) {
                    DB::table('telegram_messages')->where('department_id', $dept->id)->update(['department_id' => null]);
                }
                if (Schema::hasTable('telegram_users')) {
                    DB::table('telegram_users')->where('department_id', $dept->id)->update(['department_id' => null]);
                }

                // 3. Clean up notifications, escalations, monthly strategy activations
                if (Schema::hasTable('notifications')) {
                    DB::table('notifications')->where('department_id', $dept->id)->delete();
                }
                if (Schema::hasTable('escalations')) {
                    DB::table('escalations')->where('department_id', $dept->id)->delete();
                }
                if (Schema::hasTable('monthly_strategy_activations')) {
                    DB::table('monthly_strategy_activations')->where('department_id', $dept->id)->delete();
                }

                // 4. Submissions & Reports
                if (Schema::hasTable('quarterly_submissions')) {
                    DB::table('quarterly_submissions')->where('department_id', $dept->id)->delete();
                }
                if (Schema::hasTable('monthly_submissions')) {
                    DB::table('monthly_submissions')->where('department_id', $dept->id)->delete();
                }
                if (Schema::hasTable('weekly_submissions')) {
                    DB::table('weekly_submissions')->where('department_id', $dept->id)->delete();
                }
                if (Schema::hasTable('submissions')) {
                    DB::table('submissions')->where('department_id', $dept->id)->delete();
                }
                if (Schema::hasTable('weekly_reports')) {
                    DB::table('weekly_reports')->where('department_id', $dept->id)->delete();
                }

                // 5. Weekly task results, achievements, challenges, tasks & plans
                if (Schema::hasTable('weekly_task_results')) {
                    DB::table('weekly_task_results')->where('department_id', $dept->id)->delete();
                }
                if (Schema::hasTable('weekly_achievements')) {
                    DB::table('weekly_achievements')->where('department_id', $dept->id)->delete();
                }
                if (Schema::hasTable('weekly_challenges')) {
                    DB::table('weekly_challenges')->where('department_id', $dept->id)->delete();
                }
                DB::table('weekly_tasks')->where('department_id', $dept->id)->delete();
                DB::table('weekly_plans')->where('department_id', $dept->id)->delete();
                DB::table('monthly_plans')->where('department_id', $dept->id)->delete();

                // 6. Annual Goals disassociation & detach
                DB::table('annual_goals')->where('responsible_department_id', $dept->id)->update(['responsible_department_id' => null]);
                $dept->annualGoals()->detach();

                // 7. Delete department
                $dept->delete();
            });

            AuditLog::log('DELETE_DEPARTMENT', 'department', "Permanently deleted department {$dept->department_name} ({$dept->department_code})", $dept->id);

            $msg = "Department '{$dept->department_name}' was successfully deleted.";
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'type' => 'success',
                    'action' => 'deleted',
                    'message' => $msg,
                ]);
            }
            return back()->with('success', $msg);
        } catch (\Throwable $e) {
            $msg = "Failed to delete department '{$dept->department_name}': " . $e->getMessage();
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'type' => 'danger',
                    'message' => $msg,
                ], 500);
            }
            return back()->with('error', $msg);
        }
    }

    public function reactivateDepartment(Request $request, $id)
    {
        $dept = Department::findOrFail($id);
        $dept->update(['active' => 1]);

        AuditLog::log('REACTIVATE_DEPARTMENT', 'department', "Reactivated department {$dept->department_name} ({$dept->department_code})", $dept->id);

        $msg = "Department '{$dept->department_name}' has been reactivated successfully.";
        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'type' => 'success',
                'action' => 'reactivated',
                'message' => $msg,
                'department' => $dept,
            ]);
        }

        return back()->with('success', $msg);
    }

    public function settings()
    {
        $settings = SystemSetting::all()->keyBy('setting_key');
        $roles = Role::withCount('users')->get();

        $permissionMatrix = [
            'Strategy & Executive Governance' => [
                'View Corporate Annual Goals' => [
                    'desc' => 'View high-level corporate strategic objectives and department assignments',
                    'super_admin' => true, 'gm_management' => true, 'dept_head' => true, 'it_admin' => true,
                ],
                'Create & Edit Annual Goals' => [
                    'desc' => 'Define annual strategic goals, targets and departmental weightings',
                    'super_admin' => true, 'gm_management' => true, 'dept_head' => false, 'it_admin' => false,
                ],
                'Monthly Strategic Activation' => [
                    'desc' => 'Activate and prioritize specific annual goals for current Ethiopian month',
                    'super_admin' => true, 'gm_management' => true, 'dept_head' => false, 'it_admin' => false,
                ],
                'Access GM Executive Dashboard' => [
                    'desc' => 'Executive KPI tracking, cross-department submission heatmaps & scorecards',
                    'super_admin' => true, 'gm_management' => true, 'dept_head' => false, 'it_admin' => false,
                ],
                'Send Executive Telegram Reminders' => [
                    'desc' => 'Dispatch direct executive alerts and nudges to missing department heads',
                    'super_admin' => true, 'gm_management' => true, 'dept_head' => false, 'it_admin' => true,
                ],
                'GM Item-by-Item Plan & Performance Comments' => [
                    'desc' => 'Allow General Manager to add granular comments on individual plans, tasks, and performance results',
                    'super_admin' => true, 'gm_management' => true, 'dept_head' => false, 'it_admin' => false,
                ],
            ],
            'Department Operations & Planning' => [
                'Formulate Monthly Plans' => [
                    'desc' => 'Create and draft departmental operational initiatives linked to active goals',
                    'super_admin' => true, 'gm_management' => false, 'dept_head' => true, 'it_admin' => false,
                ],
                'Submit Monthly Package (Day 26)' => [
                    'desc' => 'Transmit final monthly plan package before Day 26 (17:00) cutoff in Ethiopian Calendar',
                    'super_admin' => true, 'gm_management' => false, 'dept_head' => true, 'it_admin' => false,
                ],
                'Schedule Weekly Tasks' => [
                    'desc' => 'Breakdown monthly initiatives into actionable weekly deliverables for staff',
                    'super_admin' => true, 'gm_management' => false, 'dept_head' => true, 'it_admin' => false,
                ],
                'Evaluate Weekly Execution' => [
                    'desc' => 'Grade task results (DONE / NOT DONE) and assign root cause failure categories',
                    'super_admin' => true, 'gm_management' => false, 'dept_head' => true, 'it_admin' => false,
                ],
            ],
            'Reporting, Compliance & Official Vouchers' => [
                'Submit Weekly Performance Report' => [
                    'desc' => 'Transmit weekly execution scorecard before Monday 6:30 LT (12:30 PM) deadline',
                    'super_admin' => true, 'gm_management' => false, 'dept_head' => true, 'it_admin' => false,
                ],
                'Generate Official Monthly Voucher' => [
                    'desc' => 'Access and print cryptographically-verified official monthly plan voucher with security token',
                    'super_admin' => true, 'gm_management' => true, 'dept_head' => true, 'it_admin' => true,
                ],
                'Generate Official Weekly Voucher' => [
                    'desc' => 'Access and print signed official weekly execution confirmation voucher',
                    'super_admin' => true, 'gm_management' => true, 'dept_head' => true, 'it_admin' => true,
                ],
                'Organization Scorecard Analytics' => [
                    'desc' => 'View 13-department compliance, timely submission rates and historical trends',
                    'super_admin' => true, 'gm_management' => true, 'dept_head' => false, 'it_admin' => false,
                ],
                'Not Done Tasks Analysis' => [
                    'desc' => 'Review incomplete tasks, explanations, and recovery action plans',
                    'super_admin' => true, 'gm_management' => true, 'dept_head' => true, 'it_admin' => false,
                ],
                'Deadline Escalation Tracking' => [
                    'desc' => 'Review multi-tier escalation triggers for consecutive missed submissions',
                    'super_admin' => true, 'gm_management' => true, 'dept_head' => false, 'it_admin' => false,
                ],
            ],
            'System Administration & Security' => [
                'Master Administration Access' => [
                    'desc' => 'Access core administrative panels, configuration and database parameters',
                    'super_admin' => true, 'gm_management' => false, 'dept_head' => false, 'it_admin' => true,
                ],
                'Manage User Accounts & Roles' => [
                    'desc' => 'Create, edit, reset passwords, and assign system roles and departments',
                    'super_admin' => true, 'gm_management' => false, 'dept_head' => false, 'it_admin' => false,
                ],
                'Manage Departments' => [
                    'desc' => 'Create, edit, and configure corporate operational departments',
                    'super_admin' => true, 'gm_management' => false, 'dept_head' => false, 'it_admin' => false,
                ],
                'Configure Deadlines & Parameters' => [
                    'desc' => 'Update Ethiopian calendar cycles, Day 26 cutoff, and Monday reporting rules',
                    'super_admin' => true, 'gm_management' => false, 'dept_head' => false, 'it_admin' => true,
                ],
                'Telegram Bot & Webhook Setup' => [
                    'desc' => 'Configure Bot Father token, webhook URL, diagnostic tester, and polling',
                    'super_admin' => true, 'gm_management' => false, 'dept_head' => false, 'it_admin' => true,
                ],
                'Immutable Audit Trail' => [
                    'desc' => 'Inspect comprehensive security audit logs and system trail',
                    'super_admin' => true, 'gm_management' => false, 'dept_head' => false, 'it_admin' => true,
                ],
            ],
            'Data Scoping & Boundary Rules' => [
                'Enterprise-Wide Data Scope' => [
                    'desc' => 'Unrestricted access to data across all 13 company operational units',
                    'super_admin' => true, 'gm_management' => true, 'dept_head' => false, 'it_admin' => true,
                ],
                'Department-Scoped Isolation' => [
                    'desc' => 'Access is strictly limited to user assigned department only',
                    'super_admin' => false, 'gm_management' => false, 'dept_head' => true, 'it_admin' => false,
                ],
            ],
        ];

        // Overlay custom permissions configured by Admin if saved
        $customPermsRaw = $settings['custom_role_permissions']->setting_value ?? null;
        $customPerms = !empty($customPermsRaw) ? json_decode($customPermsRaw, true) : null;

        if (is_array($customPerms)) {
            foreach ($permissionMatrix as $cat => &$perms) {
                foreach ($perms as $pName => &$pData) {
                    $pKey = \Illuminate\Support\Str::slug($pName, '_');
                    foreach (['super_admin', 'gm_management', 'dept_head', 'it_admin'] as $rName) {
                        if (isset($customPerms[$rName]) && array_key_exists($pKey, $customPerms[$rName])) {
                            $pData[$rName] = !empty($customPerms[$rName][$pKey]);
                        }
                    }
                }
            }
            unset($perms, $pData);
        }

        return view('admin.settings', compact('settings', 'roles', 'permissionMatrix'));
    }

    public function updateSettings(Request $request)
    {
        $inputs = $request->except(['_token']);

        if ($request->has('save_permissions')) {
            $submittedPerms = $request->input('permissions', []);
            SystemSetting::set('custom_role_permissions', json_encode($submittedPerms));
            AuditLog::log('UPDATE_PERMISSIONS', 'admin', "Updated dynamic role permissions matrix");
            return back()->with('success', 'Role permissions matrix updated successfully.');
        }

        if ($request->has('reset_permissions')) {
            SystemSetting::set('custom_role_permissions', '');
            AuditLog::log('RESET_PERMISSIONS', 'admin', "Restored role permissions matrix to default");
            return back()->with('success', 'Role permissions restored to system defaults.');
        }

        if (isset($inputs['monthly_plan_deadline_day'])) {
            $inputs['monthly_deadline_day'] = $inputs['monthly_plan_deadline_day'];
        }

        foreach ($inputs as $key => $val) {
            if ($key !== 'permissions') {
                if (is_array($val)) {
                    $val = implode(',', $val);
                }
                SystemSetting::set($key, (string)$val);
            }
        }

        AuditLog::log('UPDATE_SETTINGS', 'admin', "Updated system configuration settings");

        return back()->with('success', 'System settings saved successfully.');
    }

    public function auditLogs(Request $request)
    {
        $query = AuditLog::orderByDesc('id');

        if ($request->has('module') && $request->module) {
            $query->where('module', $request->module);
        }
        if ($request->has('action') && $request->action) {
            $query->where('action', $request->action);
        }

        $logs = $query->paginate(30);

        return view('admin.audit', compact('logs'));
    }

    /**
     * Reports & Tracking Hub with Company-Wide Compliance & Metrics
     */
    public function reports(Request $request)
    {
        $selectedYear = $request->query('year', kaldis_setting('current_planning_year', config('kaldis.current_planning_year')));
        $selectedMonth = $request->query('month', kaldis_setting('current_planning_month', config('kaldis.current_planning_month')));
        $quarters = get_ethiopian_quarters();
        $selectedQuarter = $request->query('quarter', get_quarter_by_month($selectedMonth));
        if (!array_key_exists($selectedQuarter, $quarters)) {
            $selectedQuarter = 'Q1';
        }

        $departments = Department::where('active', 1)->orderBy('department_name')->get();
        $deptIds = $departments->pluck('id')->toArray();

        // 1. Monthly Submissions by department
        $monthlySubmissions = MonthlySubmission::where('year', $selectedYear)
            ->where('month', $selectedMonth)
            ->whereIn('department_id', $deptIds)
            ->get()
            ->keyBy('department_id');

        // 2. Monthly Plans count by department
        $monthlyPlansCount = MonthlyPlan::where('year', $selectedYear)
            ->where('month', $selectedMonth)
            ->whereIn('department_id', $deptIds)
            ->selectRaw('department_id, plan_type, COUNT(*) as count')
            ->groupBy('department_id', 'plan_type')
            ->get()
            ->groupBy('department_id');

        // 3. Weekly tasks aggregated for selectedMonth & year
        $weeklyTaskStats = DB::table('weekly_tasks as wt')
            ->leftJoin('weekly_task_results as wtr', 'wt.id', '=', 'wtr.weekly_task_id')
            ->where('wt.year', $selectedYear)
            ->where('wt.month', $selectedMonth)
            ->whereIn('wt.department_id', $deptIds)
            ->selectRaw("
                wt.department_id,
                COUNT(wt.id) as total_tasks,
                SUM(CASE WHEN wtr.result = 'DONE' THEN 1 ELSE 0 END) as done_tasks,
                SUM(CASE WHEN wtr.result = 'NOT_DONE' THEN 1 ELSE 0 END) as not_done_tasks
            ")
            ->groupBy('wt.department_id')
            ->get()
            ->keyBy('department_id');

        // 4. Weekly submissions count (only genuinely submitted weeks, excluding MISSING/DRAFT placeholders)
        $weeklySubmissionsCount = Submission::where('year', $selectedYear)
            ->where('month', $selectedMonth)
            ->whereIn('department_id', $deptIds)
            ->whereIn('status', ['ON_TIME', 'LATE', 'DELAY_APPROVED', 'SUBMITTED'])
            ->whereNotNull('submitted_at')
            ->selectRaw('department_id, COUNT(*) as submitted_weeks')
            ->groupBy('department_id')
            ->get()
            ->keyBy('department_id');

        // 5. Quarterly submissions for selectedQuarter
        $quarterlySubmissions = QuarterlySubmission::where('year', $selectedYear)
            ->where('quarter', $selectedQuarter)
            ->whereIn('department_id', $deptIds)
            ->get()
            ->keyBy('department_id');

        $complianceRows = [];
        $totalMonthlySubmitted = 0;
        $totalDelayed = 0;
        $totalWeeklyTasksAll = 0;
        $doneWeeklyTasksAll = 0;
        $totalQuarterlySubmitted = 0;

        foreach ($departments as $dept) {
            $mSub = $monthlySubmissions->get($dept->id);
            $plansCollection = $monthlyPlansCount->get($dept->id, collect());
            $stratCount = $plansCollection->where('plan_type', 'STRATEGY')->sum('count');
            $opsCount = $plansCollection->where('plan_type', 'OPERATIONAL')->sum('count');
            $gmAddedCount = $plansCollection->where('plan_type', 'GM_ADDED')->sum('count');
            $totalMPlans = $stratCount + $opsCount + $gmAddedCount;

            $wStat = $weeklyTaskStats->get($dept->id);
            $wTotal = $wStat ? (int)$wStat->total_tasks : 0;
            $wDone = $wStat ? (int)$wStat->done_tasks : 0;
            $wNotDone = $wStat ? (int)$wStat->not_done_tasks : 0;
            $wRate = $wTotal > 0 ? round(($wDone / $wTotal) * 100, 1) : 0;

            $wSub = $weeklySubmissionsCount->get($dept->id);
            $weeksSubmitted = $wSub ? (int)$wSub->submitted_weeks : 0;

            $qSub = $quarterlySubmissions->get($dept->id);

            // Determine status_key accurately
            $statusKey = 'NOT_STARTED';
            $isMonthlySubmitted = $mSub && ($mSub->isDelayApproved() || ($mSub->submitted_at && in_array($mSub->status, ['ON_TIME', 'LATE', 'SUBMITTED', 'APPROVED']) && $totalMPlans > 0));
            if ($isMonthlySubmitted) {
                $totalMonthlySubmitted++;
                if ($mSub->isDelayApproved() || $mSub->status === 'LATE') {
                    $statusKey = 'DELAYED';
                    $totalDelayed++;
                } else {
                    $statusKey = 'SUBMITTED';
                }
            } elseif ($mSub && $mSub->isDelayPending()) {
                $statusKey = 'DELAYED';
                $totalDelayed++;
            } elseif ($totalMPlans > 0) {
                $statusKey = 'DRAFT';
            }

            if ($qSub && $qSub->status === 'SUBMITTED') {
                $totalQuarterlySubmitted++;
            }
            $totalWeeklyTasksAll += $wTotal;
            $doneWeeklyTasksAll += $wDone;

            $complianceRows[] = [
                'department' => $dept,
                'status_key' => $statusKey,
                'monthly_submission' => $mSub,
                'monthly_plans_total' => $totalMPlans,
                'monthly_strat_count' => $stratCount,
                'monthly_ops_count' => $opsCount,
                'weekly_tasks_total' => $wTotal,
                'weekly_done' => $wDone,
                'weekly_not_done' => $wNotDone,
                'weekly_rate' => $wRate,
                'weeks_submitted' => $weeksSubmitted,
                'quarterly_submission' => $qSub,
            ];
        }

        $overallWeeklyRate = $totalWeeklyTasksAll > 0 ? round(($doneWeeklyTasksAll / $totalWeeklyTasksAll) * 100, 1) : 0;
        $doneWeeklyTasksCount = $doneWeeklyTasksAll;
        $notDoneWeeklyTasksCount = $totalWeeklyTasksAll - $doneWeeklyTasksAll;

        return view('admin.reports', compact(
            'departments',
            'complianceRows',
            'selectedYear',
            'selectedMonth',
            'selectedQuarter',
            'quarters',
            'totalMonthlySubmitted',
            'totalDelayed',
            'totalQuarterlySubmitted',
            'totalWeeklyTasksAll',
            'doneWeeklyTasksCount',
            'notDoneWeeklyTasksCount',
            'overallWeeklyRate'
        ));
    }

    /**
     * Export Comprehensive Compliance & Performance Report to Excel (UTF-8 CSV format)
     */
    public function exportExcel(Request $request): StreamedResponse
    {
        $selectedYear = $request->query('year', kaldis_setting('current_planning_year', config('kaldis.current_planning_year')));
        $selectedMonth = $request->query('month', kaldis_setting('current_planning_month', config('kaldis.current_planning_month')));
        $quarters = get_ethiopian_quarters();
        $selectedQuarter = $request->query('quarter', get_quarter_by_month($selectedMonth));
        if (!array_key_exists($selectedQuarter, $quarters)) {
            $selectedQuarter = 'Q1';
        }

        $departments = Department::where('active', 1)->orderBy('department_name')->get();
        $deptIds = $departments->pluck('id')->toArray();

        $monthlySubmissions = MonthlySubmission::where('year', $selectedYear)
            ->where('month', $selectedMonth)
            ->whereIn('department_id', $deptIds)
            ->get()
            ->keyBy('department_id');

        $monthlyPlansCount = MonthlyPlan::where('year', $selectedYear)
            ->where('month', $selectedMonth)
            ->whereIn('department_id', $deptIds)
            ->selectRaw('department_id, plan_type, COUNT(*) as count')
            ->groupBy('department_id', 'plan_type')
            ->get()
            ->groupBy('department_id');

        $weeklyTaskStats = DB::table('weekly_tasks as wt')
            ->leftJoin('weekly_task_results as wtr', 'wt.id', '=', 'wtr.weekly_task_id')
            ->where('wt.year', $selectedYear)
            ->where('wt.month', $selectedMonth)
            ->whereIn('wt.department_id', $deptIds)
            ->selectRaw("
                wt.department_id,
                COUNT(wt.id) as total_tasks,
                SUM(CASE WHEN wtr.result = 'DONE' THEN 1 ELSE 0 END) as done_tasks,
                SUM(CASE WHEN wtr.result = 'NOT_DONE' THEN 1 ELSE 0 END) as not_done_tasks
            ")
            ->groupBy('wt.department_id')
            ->get()
            ->keyBy('department_id');

        $weeklySubmissionsCount = Submission::where('year', $selectedYear)
            ->where('month', $selectedMonth)
            ->whereIn('department_id', $deptIds)
            ->whereIn('status', ['ON_TIME', 'LATE', 'DELAY_APPROVED', 'SUBMITTED'])
            ->whereNotNull('submitted_at')
            ->selectRaw('department_id, COUNT(*) as submitted_weeks')
            ->groupBy('department_id')
            ->get()
            ->keyBy('department_id');

        $quarterlySubmissions = QuarterlySubmission::where('year', $selectedYear)
            ->where('quarter', $selectedQuarter)
            ->whereIn('department_id', $deptIds)
            ->get()
            ->keyBy('department_id');

        $filename = "Kaldis_Company_Compliance_and_Performance_{$selectedMonth}_{$selectedYear}.csv";

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $callback = function () use (
            $departments,
            $selectedYear,
            $selectedMonth,
            $selectedQuarter,
            $quarters,
            $monthlySubmissions,
            $monthlyPlansCount,
            $weeklyTaskStats,
            $weeklySubmissionsCount,
            $quarterlySubmissions
        ) {
            $file = fopen('php://output', 'w');
            // Write UTF-8 BOM for Microsoft Excel
            fputs($file, "\xEF\xBB\xBF");

            // Report Header
            fputcsv($file, ['KALDIS COFFEE PLC - STRATEGIC PLANNING & PERFORMANCE MANAGEMENT SYSTEM']);
            fputcsv($file, ['REPORTS & TRACKING - COMPANY-WIDE PERFORMANCE & COMPLIANCE SCORECARD']);
            fputcsv($file, ['Planning Year', $selectedYear]);
            fputcsv($file, ['Monthly Scope', $selectedMonth]);
            fputcsv($file, ['Quarterly Scope', $quarters[$selectedQuarter]['name'] . ' [' . implode(', ', $quarters[$selectedQuarter]['months']) . ']']);
            fputcsv($file, ['Generated On', now()->format('Y-m-d H:i:s')]);
            fputcsv($file, ['Generated By', auth()->user()->full_name ?? auth()->user()->username]);
            fputcsv($file, []);

            // Summary Table Headers
            fputcsv($file, [
                'Department Code',
                'Department Name',
                'Monthly Plan Package Status',
                'Monthly Submission Timing',
                'Total Monthly Plans',
                'Strategy Plans',
                'Operational Plans',
                'Monthly GM Approval',
                'Weekly Tasks Scheduled',
                'Weekly Tasks Done',
                'Weekly Tasks Not Done',
                'Weekly Execution Rate %',
                'Weekly Reports Submitted',
                'Quarter (' . $selectedQuarter . ') Submission Status',
                'Quarterly Completion Rate %',
                'Quarterly GM Approval',
                'Overall Compliance Rating',
            ]);

            foreach ($departments as $dept) {
                $mSub = $monthlySubmissions->get($dept->id);
                $plans = $monthlyPlansCount->get($dept->id, collect());
                $strat = $plans->where('plan_type', 'STRATEGY')->sum('count');
                $ops = $plans->where('plan_type', 'OPERATIONAL')->sum('count');
                $gmAdded = $plans->where('plan_type', 'GM_ADDED')->sum('count');
                $totalM = $strat + $ops + $gmAdded;

                $wStat = $weeklyTaskStats->get($dept->id);
                $wTotal = $wStat ? (int)$wStat->total_tasks : 0;
                $wDone = $wStat ? (int)$wStat->done_tasks : 0;
                $wNotDone = $wStat ? (int)$wStat->not_done_tasks : 0;
                $wRate = $wTotal > 0 ? round(($wDone / $wTotal) * 100, 1) : 0;

                $wSub = $weeklySubmissionsCount->get($dept->id);
                $weeksSub = $wSub ? (int)$wSub->submitted_weeks : 0;

                $qSub = $quarterlySubmissions->get($dept->id);

                $mStatus = ($mSub && ($mSub->submitted_at || $mSub->isDelayApproved())) ? 'SUBMITTED' : ($totalM > 0 ? 'DRAFT' : 'NOT_STARTED');
                if ($mSub && $mSub->isDelayApproved()) {
                    $mTiming = 'DELAY APPROVED (Excused by GM)';
                } else {
                    $mTiming = $mSub && $mSub->submitted_at ? ($mSub->status ?: 'ON_TIME') : 'N/A';
                }
                $mAppr = $mSub ? ($mSub->approval_status ?: 'PENDING') : 'N/A';

                $qStatus = $qSub ? $qSub->status : 'NOT_SUBMITTED';
                $qScore = $qSub ? ($qSub->completion_percentage . '%') : 'N/A';
                $qAppr = $qSub ? ($qSub->approval_status ?: 'PENDING') : 'N/A';

                $complianceRating = 'HIGH COMPLIANT';
                if ($mStatus !== 'SUBMITTED' || $weeksSub < 2) {
                    $complianceRating = 'ACTION REQUIRED';
                } elseif ($wRate < 60) {
                    $complianceRating = 'PARTIAL COMPLIANT';
                }

                fputcsv($file, [
                    $dept->department_code,
                    $dept->department_name,
                    $mStatus,
                    $mTiming,
                    $totalM,
                    $strat,
                    $ops,
                    $mAppr,
                    $wTotal,
                    $wDone,
                    $wNotDone,
                    $wRate . '%',
                    $weeksSub . ' Weeks',
                    $qStatus,
                    $qScore,
                    $qAppr,
                    $complianceRating,
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
