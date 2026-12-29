<?php

namespace App\Http\Controllers;

use App\Models\AnnualGoal;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\MonthlyStrategyActivation;
use App\Models\StrategyComment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class StrategyController extends Controller
{
    public function annualGoals(Request $request)
    {
        $user = Auth::user();
        $selectedYear = $request->query('year', kaldis_setting('current_planning_year', config('kaldis.current_planning_year')));
        $selectedMonth = $request->query('month', kaldis_setting('current_planning_month', config('kaldis.current_planning_month')));
        $perspective = $request->query('perspective');
        $departmentId = $request->query('department_id');

        $query = AnnualGoal::with([
            'departments',
            'strategyComments' => function ($q) use ($selectedYear, $selectedMonth, $user, $departmentId) {
                $q->where('year', $selectedYear)
                  ->where('month', $selectedMonth)
                  ->with(['department', 'user', 'commentReplies.user'])
                  ->orderBy('created_at');
                if ($user->isDeptHead()) {
                    $q->where('department_id', $user->department_id);
                } elseif (!empty($departmentId)) {
                    $q->where('department_id', (int)$departmentId);
                }
            },
        ])->where('year', $selectedYear);

        $hasPerspectiveCol = Schema::hasColumn('annual_goals', 'perspective');

        if ($perspective && $hasPerspectiveCol) {
            $query->where('perspective', $perspective);
        }

        if ($user->isDeptHead()) {
            $userDeptId = $user->department_id;
            $departmentId = $userDeptId;
            $query->where(function ($q) use ($userDeptId) {
                $q->where(function ($emptyQ) {
                    $emptyQ->whereDoesntHave('departments')
                           ->whereNull('responsible_department_id');
                })
                ->orWhere('responsible_department_id', $userDeptId)
                ->orWhereHas('departments', fn($sub) => $sub->where('departments.id', $userDeptId));
            });
            $departments = Department::where('id', $userDeptId)->get();
        } else {
            if ($departmentId) {
                $query->where(function ($q) use ($departmentId) {
                    $q->where('responsible_department_id', $departmentId)
                      ->orWhereHas('departments', fn($sub) => $sub->where('departments.id', $departmentId));
                });
            }
            $departments = Department::where('active', 1)->orderBy('department_name')->get();
        }

        $goals = $query->orderBy('goal_code')->get();

        // Fetch active goal IDs according to GM activation for the selected year and month
        $activeQuery = MonthlyStrategyActivation::where('year', $selectedYear)
            ->where('month', $selectedMonth)
            ->where('active', 'YES');
        if ($user->isDeptHead() && $user->department_id) {
            $deptScopeId = $user->department_id;
            $activeQuery->where(function ($q) use ($deptScopeId) {
                $q->where('department_id', $deptScopeId)->orWhereNull('department_id');
            });
        }
        $activeGoalIds = $activeQuery->pluck('annual_goal_id')
            ->unique()
            ->toArray();

        $perspectives = $hasPerspectiveCol
            ? AnnualGoal::where('year', $selectedYear)
                ->distinct()
                ->pluck('perspective')
                ->filter()
            : collect([]);

        return view('strategy.annual', compact('goals', 'departments', 'perspectives', 'selectedYear', 'selectedMonth', 'activeGoalIds', 'perspective', 'departmentId'));
    }

    public function monthlyActivation(Request $request)
    {
        $selectedYear = $request->query('year', kaldis_setting('current_planning_year', config('kaldis.current_planning_year')));
        $selectedMonth = $request->query('month', kaldis_setting('current_planning_month', config('kaldis.current_planning_month')));
        $search = trim($request->query('search', ''));
        $selectedStatus = strtoupper(trim($request->query('status', 'ALL'))); // ALL, TRUE/ACTIVE, FALSE/INACTIVE
        $selectedDept = (int)$request->query('department_id', 0);
        $perPage = (int)$request->query('per_page', 10);
        if ($perPage < 5 || $perPage > 200) {
            $perPage = 10;
        }

        // Fast indexed lookup of active goal IDs for the selected period
        $activeGoalIds = MonthlyStrategyActivation::where('year', $selectedYear)
            ->where('month', $selectedMonth)
            ->where('active', 'YES')
            ->pluck('annual_goal_id')
            ->unique()
            ->toArray();

        // Overall master counts for this year & month
        $totalCount = AnnualGoal::where('year', $selectedYear)
            ->where('status', 'ACTIVE')
            ->count();
        $activeCount = count($activeGoalIds);
        $inactiveCount = max(0, $totalCount - $activeCount);

        // Build filtered query for the paginated table
        $query = AnnualGoal::with([
            'departments' => fn($q) => $q->orderBy('is_primary', 'desc'),
            'strategyComments' => function ($q) use ($selectedYear, $selectedMonth, $selectedDept) {
                $q->where('year', $selectedYear)
                  ->where('month', $selectedMonth)
                  ->with(['department', 'user', 'commentReplies.user'])
                  ->orderBy('created_at');
                if ($selectedDept > 0) {
                    $q->where('department_id', $selectedDept);
                }
            },
        ])->where('year', $selectedYear)
          ->where('status', 'ACTIVE');

        if (!empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('goal_code', 'LIKE', "%{$search}%")
                  ->orWhere('title', 'LIKE', "%{$search}%")
                  ->orWhere('definition_of_done', 'LIKE', "%{$search}%")
                  ->orWhere('annual_target', 'LIKE', "%{$search}%")
                  ->orWhereHas('departments', function ($dq) use ($search) {
                      $dq->where('department_name', 'LIKE', "%{$search}%")
                         ->orWhere('department_code', 'LIKE', "%{$search}%");
                  });
            });
        }

        if ($selectedDept > 0) {
            $query->where(function ($q) use ($selectedDept) {
                $q->where('responsible_department_id', $selectedDept)
                  ->orWhereHas('departments', fn($dq) => $dq->where('departments.id', $selectedDept));
            });
        }

        if ($selectedStatus === 'TRUE' || $selectedStatus === 'ACTIVE') {
            $query->whereIn('id', $activeGoalIds);
        } elseif ($selectedStatus === 'FALSE' || $selectedStatus === 'INACTIVE') {
            $query->whereNotIn('id', $activeGoalIds);
        }

        $goals = $query->orderBy('goal_code')->paginate($perPage, ['*'], 'page', max(1, (int)$request->query('page', 1)))->withQueryString();

        $departments = Department::where('active', 1)->orderBy('department_name')->get();

        return view('strategy.activation', compact(
            'goals',
            'activeGoalIds',
            'selectedYear',
            'selectedMonth',
            'search',
            'selectedStatus',
            'selectedDept',
            'perPage',
            'activeCount',
            'inactiveCount',
            'totalCount',
            'departments'
        ));
    }

    public function toggleActivation(Request $request)
    {
        $validated = $request->validate([
            'annual_goal_id' => 'required|exists:annual_goals,id',
            'year' => 'required|string',
            'month' => 'required|string',
            'is_active' => 'required|boolean',
        ]);

        try {
            $goal = AnnualGoal::with('departments')->findOrFail($validated['annual_goal_id']);
            $newStatus = $validated['is_active'] ? 'YES' : 'NO';
            $userId = Auth::id();
            $now = now();

            $deptIds = $this->resolveDepartmentIdsForGoal($goal);
            $records = [];
            foreach ($deptIds as $dId) {
                $records[] = [
                    'annual_goal_id' => $goal->id,
                    'department_id' => $dId,
                    'year' => $validated['year'],
                    'month' => $validated['month'],
                    'active' => $newStatus,
                    'activated_by' => $userId,
                    'activated_at' => $now,
                    'updated_by' => $userId,
                    'updated_at' => $now,
                ];
            }

            if (!empty($records)) {
                MonthlyStrategyActivation::upsert(
                    $records,
                    ['annual_goal_id', 'department_id', 'year', 'month'],
                    ['active', 'updated_by', 'updated_at']
                );
            }

            $action = $validated['is_active'] ? 'ACTIVATED' : 'DEACTIVATED';
            AuditLog::log(
                'STRATEGY_ACTIVATION',
                'strategy',
                "General Manager {$action} strategy {$goal->goal_code} ({$goal->title}) for {$validated['month']} {$validated['year']}",
                $goal->id
            );

            $activeGoalIds = MonthlyStrategyActivation::where('year', $validated['year'])
                ->where('month', $validated['month'])
                ->where('active', 'YES')
                ->pluck('annual_goal_id')
                ->unique()
                ->toArray();

            $activeCount = count($activeGoalIds);
            $totalCount = AnnualGoal::where('year', $validated['year'])->where('status', 'ACTIVE')->count();

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'is_active' => (bool)$validated['is_active'],
                    'goal_id' => $goal->id,
                    'active_count' => $activeCount,
                    'inactive_count' => max(0, $totalCount - $activeCount),
                    'total_count' => $totalCount,
                    'message' => "Strategy {$goal->goal_code} {$action} for {$validated['month']} {$validated['year']}.",
                ]);
            }

            return back()->with('success', "Strategy {$goal->goal_code} {$action} successfully.");
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Failed to toggle strategy activation: " . $e->getMessage(), ['exception' => $e]);
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to update strategy activation. Please try again or check department assignment.',
                ], 500);
            }
            return back()->with('error', 'Failed to update strategy activation.');
        }
    }

    public function bulkActivation(Request $request)
    {
        $validated = $request->validate([
            'year' => 'required|string',
            'month' => 'required|string',
            'is_active' => 'required|boolean',
            'annual_goal_ids' => 'nullable|array',
            'annual_goal_ids.*' => 'integer',
            'all' => 'nullable|boolean',
        ]);

        try {
            $year = $validated['year'];
            $month = $validated['month'];
            $isActive = (bool)$validated['is_active'];
            $newStatus = $isActive ? 'YES' : 'NO';
            $userId = Auth::id();
            $now = now();

            if (!empty($validated['all'])) {
                $goals = AnnualGoal::with('departments')
                    ->where('year', $year)
                    ->where('status', 'ACTIVE')
                    ->get();
            } elseif (!empty($validated['annual_goal_ids'])) {
                $goals = AnnualGoal::with('departments')
                    ->whereIn('id', $validated['annual_goal_ids'])
                    ->get();
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'No strategy plans selected for bulk action.'
                ], 422);
            }

            if ($goals->isEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No matching active strategy plans found.'
                ], 404);
            }

            $records = [];
            $goalIds = [];
            foreach ($goals as $goal) {
                $goalIds[] = $goal->id;
                $deptIds = $this->resolveDepartmentIdsForGoal($goal);
                foreach ($deptIds as $dId) {
                    $records[] = [
                        'annual_goal_id' => $goal->id,
                        'department_id' => $dId,
                        'year' => $year,
                        'month' => $month,
                        'active' => $newStatus,
                        'activated_by' => $userId,
                        'activated_at' => $now,
                        'updated_by' => $userId,
                        'updated_at' => $now,
                    ];
                }
            }

            if (!empty($records)) {
                foreach (array_chunk($records, 200) as $chunk) {
                    MonthlyStrategyActivation::upsert(
                        $chunk,
                        ['annual_goal_id', 'department_id', 'year', 'month'],
                        ['active', 'updated_by', 'updated_at']
                    );
                }
            }

            $actionWord = $isActive ? 'ACTIVATED' : 'DEACTIVATED';
            $actionTitle = $isActive ? 'TRUE (Active)' : 'FALSE (Inactive)';
            $count = count($goalIds);

            AuditLog::log(
                'BULK_STRATEGY_ACTIVATION',
                'strategy',
                "General Manager {$actionWord} {$count} strategy plan(s) in bulk for {$month} {$year}",
                null
            );

            $activeGoalIds = MonthlyStrategyActivation::where('year', $year)
                ->where('month', $month)
                ->where('active', 'YES')
                ->pluck('annual_goal_id')
                ->unique()
                ->toArray();

            $activeCount = count($activeGoalIds);
            $totalCount = AnnualGoal::where('year', $year)->where('status', 'ACTIVE')->count();

            return response()->json([
                'success' => true,
                'is_active' => $isActive,
                'goal_ids' => $goalIds,
                'active_count' => $activeCount,
                'inactive_count' => max(0, $totalCount - $activeCount),
                'total_count' => $totalCount,
                'message' => "Successfully set {$count} strategic plan(s) to {$actionTitle}."
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Failed to execute bulk strategy activation: " . $e->getMessage(), ['exception' => $e]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to execute bulk strategy action. Please check server logs.',
            ], 500);
        }
    }

    /**
     * Resolve the target department IDs for a goal's activation.
     * Ensures we NEVER pass NULL department_id to monthly_strategy_activations.
     */
    protected function resolveDepartmentIdsForGoal(AnnualGoal $goal): array
    {
        // 1. Check if the goal has assigned departments via relation
        $deptIds = $goal->departments ? $goal->departments->pluck('id')->filter()->all() : [];
        if (!empty($deptIds)) {
            return array_values(array_unique(array_map('intval', $deptIds)));
        }

        // 2. Check if responsible_department_id is set and points to an existing department
        if (!empty($goal->responsible_department_id)) {
            $respDept = Department::find($goal->responsible_department_id);
            if ($respDept) {
                \Illuminate\Support\Facades\DB::table('annual_goal_departments')->insertOrIgnore([
                    'annual_goal_id' => $goal->id,
                    'department_id' => $respDept->id,
                    'is_primary' => 1,
                    'created_at' => now(),
                ]);
                return [(int)$respDept->id];
            }
        }

        // 3. Fallback: Check if this is one of the known official goals (G01-G58)
        $officialDeptMap = [
            'G01' => 'PM',  'G02' => 'PM',  'G03' => 'PM',  'G04' => 'TND', 'G05' => 'QAR',
            'G06' => 'OPS', 'G07' => 'MKT', 'G08' => 'DGM', 'G09' => 'OPS', 'G10' => 'MKT',
            'G11' => 'MKT', 'G12' => 'MKT', 'G13' => 'MKT', 'G14' => 'MKT', 'G15' => 'MKT',
            'G16' => 'MKT', 'G17' => 'MKT', 'G18' => 'MKT', 'G19' => 'FB',  'G20' => 'FB',
            'G21' => 'FB',  'G22' => 'SCM', 'G23' => 'FIN', 'G24' => 'SCM', 'G25' => 'SCM',
            'G26' => 'SCM', 'G27' => 'SCM', 'G28' => 'QAR', 'G29' => 'IT',  'G30' => 'SCM',
            'G31' => 'IT',  'G32' => 'OPS', 'G33' => 'FB',  'G34' => 'FB',  'G35' => 'MKT',
            'G36' => 'OPS', 'G37' => 'FIN', 'G38' => 'FIN', 'G39' => 'FIN', 'G40' => 'FIN',
            'G41' => 'FIN', 'G42' => 'FIN', 'G43' => 'HR',  'G44' => 'HR',  'G45' => 'HR',
            'G46' => 'FIN', 'G47' => 'FIN', 'G48' => 'OPS', 'G49' => 'LOG', 'G50' => 'LOG',
            'G51' => 'BI',  'G52' => 'BI',  'G53' => 'BI',  'G54' => 'BI',  'G55' => 'BI',
            'G56' => 'BI',  'G57' => 'BI',  'G58' => 'BI',
        ];

        $code = strtoupper(trim($goal->goal_code ?? ''));
        if (isset($officialDeptMap[$code])) {
            $deptCode = $officialDeptMap[$code];
            $matchedDept = Department::where('department_code', $deptCode)
                ->orWhere('department_code', 'LIKE', "%{$deptCode}%")
                ->first();
            if ($matchedDept) {
                $goal->update(['responsible_department_id' => $matchedDept->id]);
                \Illuminate\Support\Facades\DB::table('annual_goal_departments')->insertOrIgnore([
                    'annual_goal_id' => $goal->id,
                    'department_id' => $matchedDept->id,
                    'is_primary' => 1,
                    'created_at' => now(),
                ]);
                return [(int)$matchedDept->id];
            }
        }

        // 4. If the goal is Company-Wide / Enterprise (no specific department),
        // activate for ALL active departments so every department can participate
        // and department_id is NEVER NULL!
        $allActiveDeptIds = Department::where('active', 1)->pluck('id')->filter()->all();
        if (!empty($allActiveDeptIds)) {
            return array_values(array_map('intval', $allActiveDeptIds));
        }

        // 5. Ultimate safety net: any department ID
        $firstDeptId = Department::value('id');
        return $firstDeptId ? [(int)$firstDeptId] : [];
    }

    public function storeGoal(Request $request)
    {
        if (!Auth::user()->hasPermission('create_edit_annual_goals')) {
            abort(403, 'Permission denied. Only authorized roles (Admin / GM) can create strategic plans.');
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'goal_code' => 'nullable|string|max:20',
            'definition_of_done' => 'required|string',
            'annual_target' => 'nullable|string|max:255',
            'responsible_department_id' => 'required|exists:departments,id',
            'co_owner_department_ids' => 'nullable|array',
            'co_owner_department_ids.*' => 'exists:departments,id',
            'priority' => 'nullable|in:HIGH,MEDIUM,LOW',
            'perspective' => 'nullable|in:Financial,Customer,Internal Process,Learning & Growth',
            'weight' => 'nullable|integer|min:0|max:100',
            'year' => 'nullable|string|max:50',
            'activate_for_month' => 'nullable|string|max:50',
        ]);

        $year = !empty($validated['year']) ? $validated['year'] : kaldis_setting('current_planning_year', config('kaldis.current_planning_year', '2019 E.C.'));
        $target = !empty($validated['annual_target']) ? $validated['annual_target'] : $validated['definition_of_done'];

        // Auto-generate goal_code if empty
        $goalCode = trim($validated['goal_code'] ?? '');
        if (empty($goalCode)) {
            $lastGoal = AnnualGoal::where('year', $year)
                ->where('goal_code', 'LIKE', 'G%')
                ->orderByRaw('CAST(SUBSTRING(goal_code, 2) AS UNSIGNED) DESC')
                ->first();
            $nextNum = 1;
            if ($lastGoal && preg_match('/^G(\d+)$/', $lastGoal->goal_code, $matches)) {
                $nextNum = ((int)$matches[1]) + 1;
            } else {
                $nextNum = AnnualGoal::where('year', $year)->count() + 1;
            }
            $goalCode = sprintf('G%02d', $nextNum);
        }

        $goal = AnnualGoal::create([
            'goal_code' => $goalCode,
            'title' => $validated['title'],
            'definition_of_done' => $validated['definition_of_done'],
            'responsible_department_id' => $validated['responsible_department_id'],
            'annual_target' => $target,
            'priority' => $validated['priority'] ?? 'HIGH',
            'notes' => null,
            'status' => 'ACTIVE',
            'year' => $year,
            'perspective' => $validated['perspective'] ?? 'Internal Process',
            'weight' => $validated['weight'] ?? 0,
            'created_by' => Auth::id(),
        ]);

        // Attach departments
        $deptIds = [(int)$validated['responsible_department_id']];
        if (!empty($validated['co_owner_department_ids'])) {
            $deptIds = array_unique(array_merge($deptIds, array_map('intval', $validated['co_owner_department_ids'])));
        }
        $syncData = [];
        foreach ($deptIds as $dId) {
            $syncData[$dId] = ['is_primary' => ($dId == $validated['responsible_department_id']) ? 1 : 0];
        }
        $goal->departments()->sync($syncData);

        // Optionally activate immediately for the month
        if (!empty($validated['activate_for_month'])) {
            $month = $validated['activate_for_month'];
            $now = now();
            $records = [];
            foreach ($deptIds as $dId) {
                $records[] = [
                    'annual_goal_id' => $goal->id,
                    'department_id' => $dId,
                    'year' => $year,
                    'month' => $month,
                    'active' => 'YES',
                    'activated_by' => Auth::id(),
                    'activated_at' => $now,
                    'updated_by' => Auth::id(),
                    'updated_at' => $now,
                ];
            }
            MonthlyStrategyActivation::upsert(
                $records,
                ['annual_goal_id', 'department_id', 'year', 'month'],
                ['active', 'activated_by', 'activated_at', 'updated_by', 'updated_at']
            );
        }

        AuditLog::log('CREATE_ANNUAL_GOAL', 'strategy', "Created strategic plan {$goal->goal_code}: {$goal->title}", $goal->id);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Strategic plan {$goal->goal_code} created successfully.",
                'goal' => $goal,
            ]);
        }

        return back()->with('success', "Strategic plan {$goal->goal_code} created successfully.");
    }

    public function updateGoal(Request $request, $id)
    {
        if (!Auth::user()->hasPermission('create_edit_annual_goals')) {
            abort(403, 'Permission denied. Only authorized roles (Admin / GM) can edit strategic plans.');
        }

        $goal = AnnualGoal::findOrFail($id);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'goal_code' => 'required|string|max:20',
            'definition_of_done' => 'required|string',
            'annual_target' => 'nullable|string|max:255',
            'responsible_department_id' => 'required|exists:departments,id',
            'co_owner_department_ids' => 'nullable|array',
            'co_owner_department_ids.*' => 'exists:departments,id',
            'priority' => 'nullable|in:HIGH,MEDIUM,LOW',
            'perspective' => 'nullable|in:Financial,Customer,Internal Process,Learning & Growth',
            'weight' => 'nullable|integer|min:0|max:100',
            'year' => 'nullable|string|max:50',
            'status' => 'nullable|in:ACTIVE,INACTIVE',
        ]);

        $year = !empty($validated['year']) ? $validated['year'] : $goal->year;
        $target = !empty($validated['annual_target']) ? $validated['annual_target'] : $validated['definition_of_done'];

        $goal->update([
            'goal_code' => trim($validated['goal_code']),
            'title' => $validated['title'],
            'definition_of_done' => $validated['definition_of_done'],
            'responsible_department_id' => $validated['responsible_department_id'],
            'annual_target' => $target,
            'priority' => $validated['priority'] ?? $goal->priority ?? 'HIGH',
            'perspective' => $validated['perspective'] ?? $goal->perspective ?? 'Internal Process',
            'weight' => array_key_exists('weight', $validated) && $validated['weight'] !== null ? (int)$validated['weight'] : ($goal->weight ?? 0),
            'year' => $year,
            'status' => $validated['status'] ?? $goal->status ?? 'ACTIVE',
        ]);

        $deptIds = [(int)$validated['responsible_department_id']];
        if (!empty($validated['co_owner_department_ids'])) {
            $deptIds = array_unique(array_merge($deptIds, array_map('intval', $validated['co_owner_department_ids'])));
        }
        $syncData = [];
        foreach ($deptIds as $dId) {
            $syncData[$dId] = ['is_primary' => ($dId == $validated['responsible_department_id']) ? 1 : 0];
        }
        $goal->departments()->sync($syncData);

        AuditLog::log('UPDATE_ANNUAL_GOAL', 'strategy', "Updated strategic plan {$goal->goal_code}: {$goal->title}", $goal->id);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Strategic plan {$goal->goal_code} updated successfully.",
                'goal' => $goal->fresh('departments'),
            ]);
        }

        return back()->with('success', "Strategic plan {$goal->goal_code} updated successfully.");
    }

    public function destroyGoal(Request $request, $id)
    {
        if (!Auth::user()->hasPermission('delete_annual_goals')) {
            abort(403, 'Permission denied. Only authorized roles (Admin / GM) can delete strategic plans.');
        }

        $goal = AnnualGoal::findOrFail($id);
        $code = $goal->goal_code;
        $title = $goal->title;

        DB::transaction(function () use ($goal) {
            if (Schema::hasTable('monthly_strategy_activations')) {
                MonthlyStrategyActivation::where('annual_goal_id', $goal->id)->delete();
            }
            if (Schema::hasTable('annual_goal_departments')) {
                $goal->departments()->detach();
            }
            if (Schema::hasTable('monthly_plans') && Schema::hasColumn('monthly_plans', 'annual_goal_id')) {
                DB::table('monthly_plans')->where('annual_goal_id', $goal->id)->update(['annual_goal_id' => null]);
            }
            if (Schema::hasTable('weekly_tasks') && Schema::hasColumn('weekly_tasks', 'annual_goal_id')) {
                DB::table('weekly_tasks')->where('annual_goal_id', $goal->id)->update(['annual_goal_id' => null]);
            }
            $goal->delete();
        });

        AuditLog::log('DELETE_ANNUAL_GOAL', 'strategy', "Deleted strategic plan {$code}: {$title}", $id);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Strategic plan {$code} deleted successfully.",
            ]);
        }

        return back()->with('success', "Strategic plan {$code} deleted successfully.");
    }

    /**
     * Department Head (or Admin) adds a comment on a GM-Activated Strategic Plan.
     */
    public function storeGoalComment(Request $request, $id)
    {
        $user = Auth::user();
        $validated = $request->validate([
            'year' => 'required|string|max:50',
            'month' => 'required|string|max:50',
            'department_id' => 'nullable|exists:departments,id',
            'comment_text' => 'required|string|max:2000',
        ]);

        $goal = AnnualGoal::with('departments')->findOrFail($id);
        $year = trim($validated['year']);
        $month = trim($validated['month']);
        $commentText = trim($validated['comment_text']);

        if ($commentText === '') {
            return back()->with('error', 'Comment text cannot be empty.');
        }

        if ($user->canAccessAllDepartments()) {
            $deptId = (int) ($validated['department_id'] ?: ($goal->responsible_department_id ?: ($goal->departments->first()->id ?? 0)));
            if ($deptId <= 0) {
                $deptId = (int) Department::where('active', 1)->value('id');
            }
            $isActivated = MonthlyStrategyActivation::where('annual_goal_id', $goal->id)
                ->where('year', $year)
                ->where('month', $month)
                ->where('active', 'YES')
                ->exists();
        } else {
            $deptId = (int) $user->department_id;
            if ($deptId <= 0) {
                abort(403, 'No department assigned to your account.');
            }

            $assignedIds = $goal->departments ? $goal->departments->pluck('id')->map(fn($d) => (int) $d)->all() : [];
            if (!empty($goal->responsible_department_id)) {
                $assignedIds[] = (int) $goal->responsible_department_id;
            }
            $assignedIds = array_unique($assignedIds);

            if (!empty($assignedIds) && !in_array($deptId, $assignedIds, true)) {
                abort(403, 'Unauthorized: your department is not assigned to this strategic plan.');
            }

            $isActivated = MonthlyStrategyActivation::where('annual_goal_id', $goal->id)
                ->where('year', $year)
                ->where('month', $month)
                ->where('active', 'YES')
                ->where(function ($q) use ($deptId) {
                    $q->where('department_id', $deptId)->orWhereNull('department_id');
                })
                ->exists();
        }

        if (!$isActivated) {
            return back()->with('error', "Comments can only be added to Strategic Plans activated by General Management for {$month} {$year}.");
        }

        $strategyComment = StrategyComment::create([
            'annual_goal_id' => $goal->id,
            'department_id' => $deptId,
            'year' => $year,
            'month' => $month,
            'user_id' => $user->id,
            'comment_text' => $commentText,
        ]);

        $dept = Department::find($deptId);
        $deptCode = $dept->department_code ?? "Dept #{$deptId}";
        $deptName = htmlspecialchars($dept->department_name ?? 'Department', ENT_QUOTES, 'UTF-8');
        $safeGoalTitle = htmlspecialchars("[{$goal->goal_code}] {$goal->title}", ENT_QUOTES, 'UTF-8');
        $safeComment = htmlspecialchars($commentText, ENT_QUOTES, 'UTF-8');
        $safeAuthor = htmlspecialchars($user->full_name ?: $user->username, ENT_QUOTES, 'UTF-8');

        AuditLog::log(
            'COMMENT_STRATEGY_GOAL',
            'strategy',
            "{$deptCode} ({$user->name}) commented on active strategic plan {$goal->goal_code} ({$month} {$year}): {$commentText}",
            $strategyComment->id
        );

        $activationUrl = route('strategy.activation', [
            'year' => $year,
            'month' => $month,
            'search' => $goal->goal_code,
        ]);

        $replyMarkup = [
            'inline_keyboard' => [
                [
                    ['text' => '💬 View & Reply to Strategy Comment', 'url' => $activationUrl],
                ],
            ],
        ];

        notify_gm_submission(
            "💬 Active Strategy Comment: {$deptCode} ({$goal->goal_code})",
            "<b>{$deptName}</b> commented on an Active Strategic Plan for <b>{$month} {$year}</b>:\n\n"
                . "• <b>Strategy:</b> {$safeGoalTitle}\n"
                . "• <b>Comment:</b> {$safeComment}\n"
                . "• <b>By:</b> {$safeAuthor}",
            $deptId,
            $activationUrl,
            $replyMarkup
        );

        return back()->with('success', "Comment added to Active Strategic Plan {$goal->goal_code} and General Manager notified.");
    }
}
