<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CommentReplyController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MonthlyPerformanceController;
use App\Http\Controllers\MonthlyPlanController;
use App\Http\Controllers\PerformanceController;
use App\Http\Controllers\QuarterlyPerformanceController;
use App\Http\Controllers\StrategyController;
use App\Http\Controllers\TelegramController;
use App\Http\Controllers\VoucherController;
use App\Http\Controllers\WeeklyPlanController;
use Illuminate\Support\Facades\Route;

// Public Telegram Webhook Endpoints
Route::match(['GET', 'POST'], '/telegram/webhook', [TelegramController::class, 'webhook'])->name('telegram.webhook');
Route::match(['GET', 'POST'], '/telegram/webhook.php', [TelegramController::class, 'webhook']);
Route::any('/api/cron/run', [TelegramController::class, 'runAutomation'])->name('cron.run');

// Direct Favicon & Icon Serving Routes
Route::get('/favicon.ico', function () {
    $path = public_path('favicon.ico');
    if (!file_exists($path)) {
        $path = base_path('favicon.ico');
    }
    return response()->file($path, [
        'Content-Type' => 'image/x-icon',
        'Cache-Control' => 'public, max-age=604800, immutable',
    ]);
});

Route::get('/favicon{size}.png', function ($size = '') {
    $filename = 'favicon' . $size . '.png';
    $path = public_path($filename);
    if (!file_exists($path)) {
        $path = base_path($filename);
    }
    if (file_exists($path)) {
        return response()->file($path, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=604800, immutable',
        ]);
    }
    abort(404);
})->where('size', '(-16x16|-32x32|-48x48)?');

Route::get('/apple-touch-icon{suffix}.png', function ($suffix = '') {
    $path = public_path('apple-touch-icon.png');
    if (!file_exists($path)) {
        $path = base_path('apple-touch-icon.png');
    }
    if (file_exists($path)) {
        return response()->file($path, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=604800, immutable',
        ]);
    }
    abort(404);
})->where('suffix', '.*');

Route::get('/site.webmanifest', function () {
    $path = public_path('site.webmanifest');
    if (!file_exists($path)) {
        $path = base_path('site.webmanifest');
    }
    if (file_exists($path)) {
        return response()->file($path, [
            'Content-Type' => 'application/manifest+json',
            'Cache-Control' => 'public, max-age=604800',
        ]);
    }
    abort(404);
});

// Guest Authentication Routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.post');
});

// Authenticated Routes
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/', [DashboardController::class, 'overview'])->name('dashboard');
    Route::get('/overview', [DashboardController::class, 'overview'])->name('overview');

    // User Profile & Password Management
    Route::get('/password/change', [AuthController::class, 'showChangePassword'])->name('password.change');
    Route::post('/password/change', [AuthController::class, 'updatePassword'])->name('password.update');

    // Dashboards & Executive Views
    Route::get('/management/dashboard', [DashboardController::class, 'gm'])->name('dashboard.gm');
    Route::get('/management/plans', [DashboardController::class, 'gm'])->name('management.plans');
    Route::post('/management/remind', [DashboardController::class, 'remind'])->name('management.remind');
    Route::get('/management/remind', fn() => redirect()->route('dashboard.gm'));
    Route::match(['GET', 'POST'], '/management/run-telegram-check', [DashboardController::class, 'runTelegramCheck'])->name('management.run_telegram_check');
    Route::get('/department/dashboard', [DashboardController::class, 'department'])->name('dashboard.department');

    // Strategy & Monthly Activation
    Route::get('/strategy/annual', [StrategyController::class, 'annualGoals'])->name('strategy.annual');
    Route::post('/strategy/goals', [StrategyController::class, 'storeGoal'])->name('strategy.goals.store');
    Route::put('/strategy/goals/{id}', [StrategyController::class, 'updateGoal'])->name('strategy.goals.update');
    Route::delete('/strategy/goals/{id}', [StrategyController::class, 'destroyGoal'])->name('strategy.goals.destroy');
    Route::post('/strategy/goals/{id}/comment', [StrategyController::class, 'storeGoalComment'])->name('strategy.goals.comment');
    Route::get('/strategy/activation', [StrategyController::class, 'monthlyActivation'])->name('strategy.activation');
    Route::post('/strategy/activation/toggle', [StrategyController::class, 'toggleActivation'])->name('strategy.activation.toggle');
    Route::post('/strategy/activation/bulk', [StrategyController::class, 'bulkActivation'])->name('strategy.activation.bulk');

    // Monthly Planning
    Route::get('/monthly/plans', [MonthlyPlanController::class, 'index'])->name('monthly.plans');
    Route::post('/monthly/plans', [MonthlyPlanController::class, 'store'])->name('monthly.plans.store');
    Route::post('/monthly/plans/bulk-approve', [MonthlyPlanController::class, 'bulkApprove'])->name('monthly.plans.bulk_approve');
    Route::post('/monthly/plans/{id}/approve', [MonthlyPlanController::class, 'approve'])->name('monthly.plans.approve');
    Route::post('/monthly/plans/{id}/decline', [MonthlyPlanController::class, 'decline'])->name('monthly.plans.decline');
    Route::post('/monthly/plans/{id}/gm-comment', [MonthlyPlanController::class, 'saveGmComment'])->name('monthly.plans.gm_comment');
    Route::post('/monthly/submit-package', [MonthlyPlanController::class, 'submitPackage'])->name('monthly.plans.submit_package');
    Route::post('/monthly/delay-reason', [MonthlyPlanController::class, 'submitDelayReason'])->name('monthly.delay_reason');
    Route::post('/monthly/feedback', [MonthlyPlanController::class, 'saveFeedback'])->name('monthly.feedback');
    Route::put('/monthly/plans/{id}', [MonthlyPlanController::class, 'update'])->name('monthly.plans.update');
    Route::get('/monthly/plans/{id}', function ($id) {
        $plan = \App\Models\MonthlyPlan::find($id);
        if ($plan) {
            return redirect()->route('monthly.plans', [
                'department_id' => $plan->department_id,
                'year' => $plan->year,
                'month' => $plan->month,
            ]);
        }
        return redirect()->route('monthly.plans');
    });
    Route::delete('/monthly/plans/{id}', [MonthlyPlanController::class, 'destroy'])->name('monthly.plans.destroy');

    // Monthly Performance Execution (Like Weekly Performance)
    Route::get('/monthly/performance', [MonthlyPerformanceController::class, 'execution'])->name('monthly.performance');
    Route::post('/monthly/performance/evaluate', [MonthlyPerformanceController::class, 'saveEvaluation'])->name('monthly.performance.evaluate');
    Route::match(['PUT', 'POST'], '/monthly/performance/{id}/update', [MonthlyPerformanceController::class, 'updateResult'])->name('monthly.performance.update');
    Route::post('/monthly/performance/{id}/gm-comment', [MonthlyPerformanceController::class, 'saveItemGmComment'])->name('monthly.performance.gm_comment');
    Route::post('/monthly/performance/submit', [MonthlyPerformanceController::class, 'submitReport'])->name('monthly.performance.submit');
    Route::post('/monthly/performance/feedback', [MonthlyPerformanceController::class, 'saveFeedback'])->name('monthly.performance.feedback');

    // Weekly Planning
    Route::get('/weekly/plans', [WeeklyPlanController::class, 'index'])->name('weekly.plans');
    Route::get('/weekly/tasks', [WeeklyPlanController::class, 'index'])->name('weekly.tasks');
    Route::post('/weekly/tasks', [WeeklyPlanController::class, 'storeTask'])->name('weekly.tasks.store');
    Route::put('/weekly/tasks/{id}', [WeeklyPlanController::class, 'updateTask'])->name('weekly.tasks.update');
    Route::get('/weekly/tasks/{id}', function ($id) {
        $task = \App\Models\WeeklyTask::find($id);
        if ($task) {
            return redirect()->route('weekly.plans', [
                'department_id' => $task->department_id,
                'year' => $task->year,
                'month' => $task->month,
                'week' => $task->week_number,
            ]);
        }
        return redirect()->route('weekly.plans');
    });
    Route::post('/weekly/tasks/bulk-approve', [WeeklyPlanController::class, 'bulkApproveTasks'])->name('weekly.tasks.bulk_approve');
    Route::post('/weekly/tasks/{id}/approve', [WeeklyPlanController::class, 'approveTask'])->name('weekly.tasks.approve');
    Route::post('/weekly/tasks/{id}/decline', [WeeklyPlanController::class, 'declineTask'])->name('weekly.tasks.decline');
    Route::post('/weekly/tasks/{id}/gm-comment', [WeeklyPlanController::class, 'saveGmComment'])->name('weekly.tasks.gm_comment');
    Route::post('/weekly/plans/submit', [WeeklyPlanController::class, 'submitPlan'])->name('weekly.plans.submit');
    Route::post('/weekly/plans/delay-reason', [WeeklyPlanController::class, 'submitDelayReason'])->name('weekly.plans.delay_reason');
    Route::delete('/weekly/tasks/{id}', [WeeklyPlanController::class, 'destroyTask'])->name('weekly.tasks.destroy');

    // Weekly Performance Execution
    Route::get('/weekly/performance', [PerformanceController::class, 'execution'])->name('weekly.performance');
    Route::post('/weekly/performance/evaluate', [PerformanceController::class, 'saveEvaluation'])->name('weekly.performance.evaluate');
    Route::match(['PUT', 'POST'], '/weekly/performance/{id}/update', [PerformanceController::class, 'updateResult'])->name('weekly.performance.update');
    Route::match(['PUT', 'POST'], '/weekly/performance/results/{id}', [PerformanceController::class, 'updateResult'])->name('weekly.performance.update_result');
    Route::get('/weekly/performance/{id}/update', function ($id) {
        $task = \App\Models\WeeklyTask::find($id);
        if (!$task) {
            $result = \App\Models\WeeklyTaskResult::find($id);
            if ($result) {
                $task = $result->weeklyTask;
            }
        }
        if ($task) {
            return redirect()->route('weekly.performance', [
                'department_id' => $task->department_id,
                'year' => $task->year,
                'month' => $task->month,
                'week' => $task->week_number,
            ]);
        }
        return redirect()->route('weekly.performance');
    });
    Route::get('/weekly/performance/results/{id}', fn($id) => redirect()->route('weekly.performance'));
    Route::post('/weekly/performance/{id}/gm-comment', [WeeklyPlanController::class, 'saveResultGmComment'])->name('weekly.performance.gm_comment');
    Route::post('/weekly/results/{id}/gm-comment', [WeeklyPlanController::class, 'saveResultGmComment'])->name('weekly.results.gm_comment');
    Route::get('/weekly/achievements', fn() => redirect()->route('performance.achievements'));
    Route::post('/weekly/achievements', [PerformanceController::class, 'saveAchievement'])->name('weekly.achievements.store');
    Route::delete('/weekly/achievements/{id}', [PerformanceController::class, 'deleteAchievement'])->name('weekly.achievements.destroy');
    Route::get('/weekly/challenges', fn() => redirect()->route('performance.challenges'));
    Route::post('/weekly/challenges', [PerformanceController::class, 'saveChallenge'])->name('weekly.challenges.store');
    Route::delete('/weekly/challenges/{id}', [PerformanceController::class, 'deleteChallenge'])->name('weekly.challenges.destroy');
    Route::post('/weekly/submit', [PerformanceController::class, 'submitReport'])->name('weekly.report.submit');
    Route::post('/weekly/performance/delay-reason', [PerformanceController::class, 'submitDelayReason'])->name('weekly.performance.delay_reason');
    Route::post('/weekly/feedback', [PerformanceController::class, 'saveWeeklyFeedback'])->name('weekly.feedback');

    // Comment Replies (Department Head & GM threaded responses on Plan/Performance comments)
    Route::post('/comments/reply', [CommentReplyController::class, 'store'])->name('comments.reply.store');

    // Delay Reason GM Approval (GM & Super Admin)
    Route::post('/management/delay-approval', [DashboardController::class, 'reviewDelayReason'])->name('management.delay_approval');

    // Bulk Quarterly Performance Submission Module (All 3 Months)
    Route::prefix('performance/quarterly')->name('performance.quarterly')->group(function () {
        Route::get('/', [QuarterlyPerformanceController::class, 'index']);
        Route::post('/add-plan', [QuarterlyPerformanceController::class, 'addPlan'])->name('.add_plan');
        Route::delete('/plan/{id}', [QuarterlyPerformanceController::class, 'deletePlan'])->name('.delete_plan');
        Route::post('/save-evaluation', [QuarterlyPerformanceController::class, 'saveEvaluation'])->name('.save_evaluation');
        Route::post('/submit', [QuarterlyPerformanceController::class, 'submitQuarter'])->name('.submit');
        Route::post('/feedback', [QuarterlyPerformanceController::class, 'saveFeedback'])->name('.feedback');
        Route::get('/export', [QuarterlyPerformanceController::class, 'exportExcel'])->name('.export');
    });

    // Vouchers (Official Printable & Document Layouts)
    Route::get('/monthly/voucher', [VoucherController::class, 'monthly'])->name('monthly.voucher');
    Route::get('/weekly/voucher', [VoucherController::class, 'weekly'])->name('weekly.voucher');
    Route::get('/quarterly/voucher', [VoucherController::class, 'quarterly'])->name('quarterly.voucher');

    // Scorecards & Organization Performance
    Route::get('/performance/weekly', [PerformanceController::class, 'weeklyScorecard'])->name('performance.weekly');
    Route::get('/performance/monthly', [PerformanceController::class, 'monthlyScorecard'])->name('performance.monthly');
    Route::get('/performance/not-done', [PerformanceController::class, 'notDoneAnalysis'])->name('performance.not_done');
    Route::get('/performance/achievements', [PerformanceController::class, 'achievementsFeed'])->name('performance.achievements');
    Route::get('/performance/challenges', [PerformanceController::class, 'challengesFeed'])->name('performance.challenges');

    // Telegram Bot Integration & Live Status (Strictly Super Admin & IT Admin)
    Route::middleware('role:SUPER_ADMIN,IT_ADMIN')->prefix('telegram')->name('telegram.')->group(function () {
        Route::get('/status', [TelegramController::class, 'status'])->name('status');
        Route::post('/test-connection', [TelegramController::class, 'testConnection'])->name('test');
        Route::post('/update-token', [TelegramController::class, 'updateToken'])->name('update_token');
        Route::post('/send-test', [TelegramController::class, 'sendTestMessage'])->name('send_test');
        Route::get('/webhook/info', [TelegramController::class, 'webhookInfo'])->name('webhook.info');
        Route::post('/webhook/set', [TelegramController::class, 'setWebhook'])->name('webhook.set');
        Route::post('/webhook/delete', [TelegramController::class, 'deleteWebhook'])->name('webhook.delete');
        Route::post('/poll', [TelegramController::class, 'poll'])->name('poll');
        Route::any('/run-automation', [TelegramController::class, 'runAutomation'])->name('run_automation');
    });

    // Executive & Governance Reports (Accessible to Super Admin, IT Admin, GM, and HR)
    Route::middleware('role:SUPER_ADMIN,IT_ADMIN,GM_MANAGEMENT,GM,GENERAL_MANAGER')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/reports', [AdminController::class, 'reports'])->name('reports');
        Route::get('/reports/export', [AdminController::class, 'exportExcel'])->name('reports.export');
    });

    // Super Admin Area (Strictly Super Administrator)
    Route::middleware('role:SUPER_ADMIN')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('dashboard');
        Route::get('/users', [AdminController::class, 'users'])->name('users');
        Route::post('/users', [AdminController::class, 'storeUser'])->name('users.store');
        Route::put('/users/{id}', [AdminController::class, 'updateUser'])->name('users.update');
        Route::post('/users/{id}/toggle-status', [AdminController::class, 'toggleUserStatus'])->name('users.toggle_status');
        Route::post('/users/{id}/force-password', [AdminController::class, 'toggleForcePassword'])->name('users.force_password');
        Route::post('/users/{id}/reset-password', [AdminController::class, 'resetUserPassword'])->name('users.reset_password');
        Route::post('/users/bulk-force-password', [AdminController::class, 'bulkForcePassword'])->name('users.bulk_force_password');
        Route::delete('/users/{id}', [AdminController::class, 'destroyUser'])->name('users.destroy');
        Route::get('/departments', [AdminController::class, 'departments'])->name('departments');
        Route::post('/departments', [AdminController::class, 'storeDepartment'])->name('departments.store');
        Route::put('/departments/{id}', [AdminController::class, 'updateDepartment'])->name('departments.update');
        Route::delete('/departments/{id}', [AdminController::class, 'destroyDepartment'])->name('departments.destroy');
        Route::patch('/departments/{id}/reactivate', [AdminController::class, 'reactivateDepartment'])->name('departments.reactivate');
        Route::get('/settings', [AdminController::class, 'settings'])->name('settings');
        Route::post('/settings', [AdminController::class, 'updateSettings'])->name('settings.update');
        Route::get('/audit-logs', [AdminController::class, 'auditLogs'])->name('audit');
    });
});
