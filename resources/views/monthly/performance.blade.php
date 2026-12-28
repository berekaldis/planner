@extends('layouts.app')

@section('title', 'Monthly Performance Execution - ' . ($department ? $department->department_name : 'Select Department'))

@section('content')
<!-- Header -->
<div class="d-flex flex-column flex-sm-row justify-content-between align-items-start align-items-sm-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold text-dark mb-1">Monthly Performance Execution</h4>
        <p class="text-muted small mb-0">{{ $department ? $department->department_name : 'Select a Department' }} &bull; {{ $selectedMonth }} {{ $selectedYear }}</p>
    </div>
    @if($department)
        <div class="d-flex flex-wrap gap-2">
            @if(kaldis_setting('voucher_enabled', 'true') === 'true')
                <a href="{{ route('monthly.voucher', ['department_id' => $department->id, 'year' => $selectedYear, 'month' => $selectedMonth]) }}" class="btn btn-outline-dark btn-sm" target="_blank" title="Open Official Voucher in new tab">
                    <i class="fas fa-file-invoice me-1"></i> View Official Voucher
                </a>
            @endif
            <a href="{{ route('monthly.plans', ['department_id' => $department->id, 'year' => $selectedYear, 'month' => $selectedMonth]) }}" class="btn btn-outline-secondary btn-sm">
                <i class="fas fa-tasks me-1"></i> View / Edit Monthly Plans
            </a>
            <a href="{{ route('weekly.performance', ['department_id' => $department->id, 'year' => $selectedYear, 'month' => $selectedMonth]) }}" class="btn btn-outline-primary btn-sm">
                <i class="fas fa-clipboard-check me-1"></i> Weekly Performance
            </a>
        </div>
    @endif
</div>

<!-- Filters Bar -->
<div class="filter-bar mb-4">
    <form method="GET" action="{{ route('monthly.performance') }}" class="row g-2 align-items-center">
        @if(auth()->user()->canAccessAllDepartments())
            <div class="col-md-4">
                <label class="form-label small text-muted mb-1">Department</label>
                <select name="department_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="" {{ !$department ? 'selected' : '' }}>-- Select Department --</option>
                    @foreach($allDepartments as $d)
                        <option value="{{ $d->id }}" {{ ($department && $department->id == $d->id) ? 'selected' : '' }}>
                            {{ $d->department_name }} ({{ $d->department_code }})
                        </option>
                    @endforeach
                </select>
            </div>
        @elseif($department)
            <input type="hidden" name="department_id" value="{{ $department->id }}">
        @endif

        <div class="col-md-4">
            <label class="form-label small text-muted mb-1">Planning Month</label>
            <select name="month" class="form-select form-select-sm" onchange="this.form.submit()">
                @foreach(config('kaldis.ethiopian_months') as $m)
                    <option value="{{ $m }}" {{ $selectedMonth === $m ? 'selected' : '' }}>{{ $m }}</option>
                @endforeach
            </select>
        </div>

        <div class="col-md-4">
            <label class="form-label small text-muted mb-1">Planning Year</label>
            <select name="year" class="form-select form-select-sm" onchange="this.form.submit()">
                @foreach(config('kaldis.planning_years') as $y)
                    <option value="{{ $y }}" {{ $selectedYear === $y ? 'selected' : '' }}>{{ $y }}</option>
                @endforeach
            </select>
        </div>
    </form>
</div>

@if(!$department)
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
            <h6 class="fw-bold mb-0 text-dark">
                <i class="fas fa-building text-warning me-2"></i> Select a Department — {{ $selectedMonth }} {{ $selectedYear }}
            </h6>
            <span class="badge bg-light text-secondary border">{{ $allDepartments->count() }} Departments (Sorted by Name)</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Department</th>
                        <th class="text-center">Planned</th>
                        <th class="text-center">Done</th>
                        <th class="text-center">Partial</th>
                        <th class="text-center">Not Done</th>
                        <th>Completion Rate</th>
                        <th class="text-center">Report Status</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($deptSummaries ?? [] as $ds)
                        @php
                            $d = $ds['department'];
                            $dsRep = $ds['report'];
                        @endphp
                        <tr>
                            <td>
                                <div class="fw-semibold text-dark">{{ $d->department_name }}</div>
                                <div class="small text-muted">{{ $d->department_code }}</div>
                            </td>
                            <td class="text-center fw-bold">{{ $ds['total'] }}</td>
                            <td class="text-center text-success fw-bold">{{ $ds['done'] }}</td>
                            <td class="text-center text-warning fw-bold">{{ $ds['partial'] }}</td>
                            <td class="text-center text-danger fw-bold">{{ $ds['not_done'] }}</td>
                            <td style="min-width: 140px;">
                                <div class="d-flex align-items-center gap-2">
                                    <div class="progress flex-grow-1" style="height: 6px;">
                                        <div class="progress-bar {{ $ds['rate'] >= 80 ? 'bg-success' : ($ds['rate'] >= 50 ? 'bg-warning' : 'bg-danger') }}" style="width: {{ $ds['rate'] }}%;"></div>
                                    </div>
                                    <span class="small fw-semibold">{{ $ds['rate'] }}%</span>
                                </div>
                            </td>
                            <td class="text-center">
                                @if($dsRep && $dsRep->status === 'SUBMITTED')
                                    {!! format_submission_status_badge($dsRep->submission_status ?: 'SUBMITTED', $dsRep->delay_status, $dsRep->delay_reason) !!}
                                    @if(!empty($dsRep->approval_status) && $dsRep->approval_status !== 'PENDING')
                                        <div class="mt-1">
                                            <span class="badge {{ $dsRep->approval_status === 'APPROVED' ? 'bg-success' : 'bg-warning text-dark' }}" style="font-size: 0.65rem;">
                                                GM: {{ str_replace('_', ' ', $dsRep->approval_status) }}
                                            </span>
                                        </div>
                                    @endif
                                @else
                                    <span class="badge bg-light text-secondary border">{{ auth()->user()->isGM() ? 'Not Submitted' : 'Draft / Not Submitted' }}</span>
                                @endif
                            </td>
                            <td class="text-end">
                                <a href="{{ route('monthly.performance', ['department_id' => $d->id, 'year' => $selectedYear, 'month' => $selectedMonth]) }}" class="btn btn-sm btn-kaldis">
                                    <i class="fas fa-arrow-right me-1"></i> View / Edit
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@elseif(!empty($isDraftHiddenForGm))
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body py-5 text-center">
            <div class="mb-3">
                <span class="badge bg-secondary-subtle text-secondary border px-3 py-2">
                    <i class="fas fa-lock me-1"></i> Not Submitted Yet
                </span>
            </div>
            <h5 class="fw-bold text-dark mb-2">{{ $department->department_name }} — {{ $selectedMonth }} {{ $selectedYear }}</h5>
            <p class="text-muted small mb-0" style="max-width: 560px; margin: 0 auto;">
                This department has not submitted its Monthly Performance Report to General Management yet.
                Draft performance evaluations are hidden until the Department Head clicks <strong>Submit Report to GM</strong>.
            </p>
        </div>
    </div>
@else
    <!-- Performance Report Submission Status Banner -->
    @if($report && $report->status === 'SUBMITTED')
        <div class="alert alert-success border-0 shadow-sm d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
            <div>
                <div class="d-flex align-items-center gap-2 mb-1">
                    <i class="fas fa-check-circle fs-5"></i>
                    <strong>Monthly Performance Report Submitted to GM</strong>
                    {!! format_submission_status_badge($report->submission_status ?: 'SUBMITTED', $report->delay_status, $report->delay_reason) !!}
                    @if(!empty($report->approval_status))
                        <span class="badge {{ $report->approval_status === 'APPROVED' ? 'bg-dark' : ($report->approval_status === 'REVISION_REQUESTED' ? 'bg-warning text-dark' : 'bg-secondary') }}">
                            GM: {{ str_replace('_', ' ', $report->approval_status) }}
                        </span>
                    @endif
                </div>
                <div class="small text-muted">
                    Submitted on <strong>{{ format_ethiopian_datetime($report->submitted_at) }}</strong>
                    @if($report->submitter) by {{ $report->submitter->full_name }} @endif
                    @if($report->notes)
                        &bull; Summary: <em>"{{ $report->notes }}"</em>
                    @endif
                </div>
            </div>
            @if(!auth()->user()->isGM())
                <div>
                    <button type="button" class="btn btn-sm btn-outline-success fw-semibold" data-bs-toggle="modal" data-bs-target="#submitMonthlyReportModal">
                        <i class="fas fa-redo me-1"></i> Re-Submit Report
                    </button>
                </div>
            @endif
        </div>
    @else
        <div class="alert alert-secondary border-0 shadow-sm d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
            <div>
                <div class="d-flex align-items-center gap-2 mb-1">
                    <i class="fas fa-file-signature fs-5 text-dark"></i>
                    <strong class="text-dark">Monthly Performance Report — Draft</strong>
                    <span class="badge bg-secondary">NOT YET SUBMITTED TO GM</span>
                    @if(!empty($deadlineInfo['deadline_formatted']))
                        <span class="badge {{ !empty($deadlineInfo['is_late']) ? 'bg-warning text-dark' : 'bg-success-subtle text-success border border-success-subtle' }}">
                            <i class="far fa-clock me-1"></i> Due {{ $deadlineInfo['deadline_formatted'] }} ({{ !empty($deadlineInfo['is_late']) ? 'Late' : 'On-Time' }})
                        </span>
                    @endif
                </div>
                <div class="small text-muted">
                    Evaluate each monthly plan deliverable as DONE or NOT DONE below, then click <strong>Submit Report to GM</strong> so management can review and confirm performance.
                </div>
            </div>
            @if(!auth()->user()->isGM())
                <div>
                    <button type="button" class="btn btn-sm btn-success fw-semibold" data-bs-toggle="modal" data-bs-target="#submitMonthlyReportModal" {{ ($totalPlans === 0 || $unratedPlans > 0) ? 'disabled' : '' }} title="{{ $unratedPlans > 0 ? 'Evaluate all pending plans before submitting' : '' }}">
                        <i class="fas fa-paper-plane me-1"></i> Submit Report to GM
                    </button>
                </div>
            @endif
        </div>
    @endif

    @if($report && $report->gm_feedback)
        <div class="card border-start border-4 border-primary shadow-sm mb-4">
            <div class="card-body py-3 px-4">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="fw-bold text-primary small text-uppercase">
                        <i class="fas fa-comment-dots me-1"></i> General Manager Executive Feedback
                    </span>
                    <span class="small text-muted">{{ $report->gm_feedback_at ? format_ethiopian_datetime($report->gm_feedback_at) : ($report->reviewed_at ? format_ethiopian_datetime($report->reviewed_at) : '') }}</span>
                </div>
                @include('partials.gm_comment_thread', [
                    'comment' => $report->gm_feedback,
                    'commentAt' => null,
                    'commentLabel' => 'Executive Feedback',
                    'replies' => $report->commentReplies ?? collect(),
                    'targetType' => 'monthly_report',
                    'targetId' => $report->id,
                    'itemTitle' => 'Monthly Performance Executive Feedback',
                    'sourceContext' => 'monthly_performance',
                    'compact' => false,
                ])
            </div>
        </div>
    @endif

    <!-- Performance Summary Strip -->
    <div class="card border-0 shadow-sm mb-4 bg-white">
        <div class="card-body py-3">
            <div class="row align-items-center text-center g-3">
                <div class="col-6 col-md-2">
                    <div class="small text-muted text-uppercase fw-semibold" style="font-size: 0.7rem;">Monthly Plans</div>
                    <div class="h4 fw-bold text-dark mb-0">{{ $totalPlans }}</div>
                </div>
                <div class="col-6 col-md-2 border-start">
                    <div class="small text-muted text-uppercase fw-semibold" style="font-size: 0.7rem;">Done</div>
                    <div class="h4 fw-bold text-success mb-0">{{ $donePlans }}</div>
                </div>
                <div class="col-6 col-md-2 border-start">
                    <div class="small text-muted text-uppercase fw-semibold" style="font-size: 0.7rem;">Partial</div>
                    <div class="h4 fw-bold text-warning mb-0">{{ $partialPlans }}</div>
                </div>
                <div class="col-6 col-md-2 border-start">
                    <div class="small text-muted text-uppercase fw-semibold" style="font-size: 0.7rem;">Not Done</div>
                    <div class="h4 fw-bold text-danger mb-0">{{ $notDonePlans }}</div>
                </div>
                <div class="col-12 col-md-4 border-start">
                    <div class="small text-muted text-uppercase fw-semibold mb-1" style="font-size: 0.7rem;">Monthly Completion Rate</div>
                    <div class="d-flex align-items-center justify-content-center gap-3">
                        <span class="h3 fw-bold text-dark mb-0">{{ $completionRate }}%</span>
                        <div class="progress flex-grow-1" style="height: 10px; max-width: 140px;">
                            <div class="progress-bar {{ $completionRate >= 80 ? 'bg-success' : ($completionRate >= 50 ? 'bg-warning' : 'bg-danger') }}" style="width: {{ $completionRate }}%;"></div>
                        </div>
                    </div>
                    <div class="small text-muted mt-1" style="font-size: 0.72rem;">
                        Linked Weekly Execution: {{ $weeklyStats->done_tasks ?? 0 }} / {{ $weeklyStats->total_tasks ?? 0 }} weekly tasks done
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Monthly Plans Evaluation Sheet -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white py-3 border-bottom d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
            <div>
                <h6 class="fw-bold mb-0 text-dark">
                    <i class="fas fa-list-check text-primary me-2"></i> Monthly Plan Deliverables — {{ $selectedMonth }} {{ $selectedYear }}
                </h6>
                <p class="small text-muted mb-0">
                    Department Heads record initial binary evaluation (DONE / NOT DONE) once per deliverable. General Management / Super Admin can override status, update details, and post feedback at any time.
                </p>
            </div>
            @if($unratedPlans > 0)
                <span class="badge bg-warning text-dark">
                    <i class="fas fa-hourglass-half me-1"></i> {{ $unratedPlans }} Pending Evaluation
                </span>
            @elseif($totalPlans > 0)
                <span class="badge bg-success-subtle text-success border border-success-subtle">
                    <i class="fas fa-check-double me-1"></i> All Deliverables Evaluated
                </span>
            @endif
        </div>

        @if($plans->isEmpty())
            <div class="card-body text-center py-5 text-muted">
                <i class="fas {{ !empty($isDraftHiddenForGm) ? 'fa-lock text-primary' : 'fa-clipboard-list text-secondary' }} fs-2 mb-2 opacity-50"></i>
                @if(!empty($isDraftHiddenForGm))
                    <p class="mb-0 fw-semibold">Performance draft is hidden until {{ $department->department_name }} submits the {{ $selectedMonth }} {{ $selectedYear }} Monthly Performance Report.</p>
                @else
                    <p class="mb-2 fw-semibold">No monthly plan deliverables found for {{ $department->department_name }} in {{ $selectedMonth }} {{ $selectedYear }}.</p>
                    <a href="{{ route('monthly.plans', ['department_id' => $department->id, 'year' => $selectedYear, 'month' => $selectedMonth]) }}" class="btn btn-sm btn-kaldis">
                        <i class="fas fa-plus-circle me-1"></i> Add Monthly Plans
                    </a>
                @endif
            </div>
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 34%;">Monthly Deliverable & Target</th>
                            <th style="width: 14%;" class="text-center">Weekly Progress</th>
                            <th style="width: 12%;" class="text-center">Status</th>
                            <th style="width: 24%;">Performance Notes & Reasons</th>
                            <th style="width: 16%;" class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($plans as $plan)
                            @php
                                $status = strtoupper((string) ($plan->performance_status ?? 'PENDING'));
                                $isDone = ($status === 'DONE');
                                $isPartial = ($status === 'PARTIAL');
                                $isNotDone = ($status === 'NOT_DONE' || $status === 'NOT DONE');
                                $isEvaluated = ($isDone || $isPartial || $isNotDone);

                                $linkedTasks = $plan->weeklyTasks ?? collect();
                                $linkedTotal = $linkedTasks->count();
                                $linkedDone = $linkedTasks->filter(fn($t) => $t->result && strtoupper(str_replace('_', ' ', (string) $t->result->result)) === 'DONE')->count();

                                $cleanNotes = $plan->notes;
                                $cleanNextAction = null;
                                if ($plan->notes && str_starts_with($plan->notes, 'Next Action:')) {
                                    $cleanNextAction = trim(substr($plan->notes, strlen('Next Action:')));
                                    $cleanNotes = null;
                                }
                            @endphp
                            <tr>
                                <td>
                                    <div class="d-flex flex-wrap align-items-center gap-1 mb-1">
                                        @if($plan->plan_type === 'GM_ADDED')
                                            <span class="badge bg-dark text-white" style="font-size: 0.65rem;">GM Added</span>
                                        @elseif($plan->plan_type === 'STRATEGY')
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle" style="font-size: 0.65rem;">Strategy</span>
                                        @else
                                            <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle" style="font-size: 0.65rem;">Operational</span>
                                        @endif

                                        @if($plan->annualGoal)
                                            <span class="badge bg-light text-dark border" style="font-size: 0.65rem;">{{ $plan->annualGoal->goal_code }}</span>
                                        @endif
                                    </div>
                                    <div class="fw-bold text-dark">{{ $plan->title }}</div>
                                    @if($plan->monthly_target)
                                        <div class="small text-muted mt-1">
                                            <strong>Target:</strong> {{ $plan->monthly_target }}
                                        </div>
                                    @endif
                                    @if($plan->definition_of_done)
                                        <div class="small text-muted">
                                            <strong>DoD:</strong> {{ $plan->definition_of_done }}
                                        </div>
                                    @endif
                                    @if($plan->gm_comment)
                                        @include('partials.gm_comment_thread', [
                                            'comment' => $plan->gm_comment,
                                            'commentAt' => $plan->gm_comment_at,
                                            'commentLabel' => 'GM Feedback',
                                            'replies' => $plan->commentReplies ?? collect(),
                                            'targetType' => 'monthly_plan',
                                            'targetId' => $plan->id,
                                            'itemTitle' => $plan->title,
                                            'sourceContext' => 'monthly_performance',
                                            'compact' => true,
                                        ])
                                    @endif
                                </td>

                                <td class="text-center">
                                    @if($linkedTotal > 0)
                                        <span class="badge bg-light text-dark border">{{ $linkedDone }} / {{ $linkedTotal }} Done</span>
                                        <div class="progress mt-1 mx-auto" style="height: 5px; max-width: 90px;">
                                            <div class="progress-bar bg-info" style="width: {{ round(($linkedDone / $linkedTotal) * 100) }}%;"></div>
                                        </div>
                                    @else
                                        <span class="text-muted small">—</span>
                                    @endif
                                </td>

                                <td class="text-center">
                                    @if($isDone)
                                        <span class="badge bg-success px-2 py-1"><i class="fas fa-check me-1"></i> DONE</span>
                                        <div class="small text-success fw-bold mt-1">{{ (int) ($plan->achievement_percentage ?? 100) }}%</div>
                                    @elseif($isPartial)
                                        <span class="badge bg-warning text-dark px-2 py-1"><i class="fas fa-adjust me-1"></i> PARTIAL</span>
                                        <div class="small text-dark fw-bold mt-1">{{ (int) ($plan->achievement_percentage ?? 50) }}%</div>
                                    @elseif($isNotDone)
                                        <span class="badge bg-danger px-2 py-1"><i class="fas fa-times me-1"></i> NOT DONE</span>
                                        <div class="small text-danger fw-bold mt-1">{{ (int) ($plan->achievement_percentage ?? 0) }}%</div>
                                    @else
                                        <span class="badge bg-secondary-subtle text-secondary border px-2 py-1">PENDING</span>
                                    @endif
                                </td>

                                <td>
                                    @if($isNotDone)
                                        @if($plan->completion_notes)
                                            <div class="small text-danger mb-1">
                                                <strong>Reason:</strong> {{ $plan->completion_notes }}
                                            </div>
                                        @endif
                                        @if($cleanNextAction)
                                            <div class="small text-dark mb-1">
                                                <strong>Next Action:</strong> {{ $cleanNextAction }}
                                            </div>
                                        @elseif($cleanNotes)
                                            <div class="small text-dark mb-1">{{ $cleanNotes }}</div>
                                        @endif
                                        @if($plan->actual_result && $plan->actual_result !== $plan->completion_notes)
                                            <div class="small text-muted">{{ $plan->actual_result }}</div>
                                        @endif
                                    @elseif($isEvaluated)
                                        @if($plan->completion_notes || $plan->actual_result)
                                            <div class="small text-dark">{{ $plan->completion_notes ?? $plan->actual_result }}</div>
                                        @else
                                            <span class="text-muted small fst-italic">No remarks added</span>
                                        @endif
                                    @else
                                        <span class="text-muted small fst-italic">Awaiting performance evaluation</span>
                                    @endif
                                </td>

                                <td class="text-end">
                                    <div class="d-flex flex-column align-items-end gap-1">
                                        @php
                                            $perfEditCheck = $isEvaluated
                                                ? kaldis_can_edit_item('monthly_performance', (int)($plan->perf_edit_count ?? 0), auth()->user(), (int)$plan->department_id, $plan)
                                                : null;
                                        @endphp
                                        @if(!$isEvaluated)
                                            <div class="btn-group btn-group-sm">
                                                <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#doneMonthlyModal" onclick='setupDoneMonthlyModal(@json($plan->id), @json($plan->title))'>
                                                    <i class="fas fa-check me-1"></i> Done
                                                </button>
                                                <button type="button" class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#notDoneMonthlyModal" onclick='setupNotDoneMonthlyModal(@json($plan->id), @json($plan->title))'>
                                                    <i class="fas fa-times me-1"></i> Not Done
                                                </button>
                                            </div>
                                        @elseif(!$perfEditCheck || !$perfEditCheck['allowed'])
                                            <span class="badge bg-light text-secondary border" title="{{ $perfEditCheck['reason'] ?? 'Locked after evaluation' }}">
                                                <i class="fas fa-lock me-1"></i> Locked{{ ($perfEditCheck && $perfEditCheck['limit_reached']) ? " ({$perfEditCheck['used']}/{$perfEditCheck['max']})" : '' }}
                                            </span>
                                        @endif

                                        @if((auth()->user()->isGM() || auth()->user()->isSuperAdmin()) || ($isEvaluated && $perfEditCheck && $perfEditCheck['allowed']))
                                            @php
                                                $editPayload = [
                                                    'id' => $plan->id,
                                                    'title' => $plan->title,
                                                    'status' => $isNotDone ? 'NOT_DONE' : ($isPartial ? 'PARTIAL' : 'DONE'),
                                                    'achievement_percentage' => (int) ($plan->achievement_percentage ?? ($isDone ? 100 : ($isPartial ? 50 : 0))),
                                                    'comment' => $plan->completion_notes ?? $plan->actual_result ?? '',
                                                    'explanation' => $isNotDone ? ($plan->completion_notes ?? '') : '',
                                                    'next_action' => $cleanNextAction ?? '',
                                                    'edit_used' => $perfEditCheck['used'] ?? 0,
                                                    'edit_max' => $perfEditCheck['max'] ?? -1,
                                                    'edit_unlimited' => $perfEditCheck['unlimited'] ?? true,
                                                ];
                                            @endphp
                                            <div class="d-flex gap-1 mt-1">
                                                @if(auth()->user()->isGM() || auth()->user()->isSuperAdmin())
                                                    <button type="button" class="btn btn-outline-primary btn-xs px-2 py-1" style="font-size: 0.72rem;"
                                                        onclick='openGmCommentMonthlyModal(@json($plan->id), @json($plan->title), @json($plan->gm_comment ?? ""))'>
                                                        <i class="fas fa-comment-medical me-1"></i> GM Note
                                                    </button>
                                                @endif
                                                @if((auth()->user()->isGM() || auth()->user()->isSuperAdmin()) ? auth()->user()->hasPermission('edit_monthly_performance') : ($isEvaluated && $perfEditCheck && $perfEditCheck['allowed']))
                                                    <button type="button" class="btn btn-primary btn-xs px-2 py-1" style="font-size: 0.72rem;"
                                                        onclick='openAdminEditMonthlyPerfModal(@json($editPayload))'
                                                        title="{{ ($perfEditCheck && !$perfEditCheck['unlimited']) ? 'Remaining edits: ' . $perfEditCheck['remaining'] . '/' . $perfEditCheck['max'] : 'Edit monthly performance status' }}">
                                                        <i class="fas fa-edit me-1"></i> Edit Status{{ ($perfEditCheck && !$perfEditCheck['unlimited']) ? " ({$perfEditCheck['remaining']}/{$perfEditCheck['max']})" : '' }}
                                                    </button>
                                                @endif
                                            </div>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <!-- GM Executive Decision & Review Card (Visible to GM / Super Admin) -->
    @if(auth()->user()->isGM() || auth()->user()->isSuperAdmin())
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white py-3 border-bottom">
                <h6 class="fw-bold mb-0 text-dark">
                    <i class="fas fa-gavel text-primary me-2"></i> General Manager Review & Executive Approval — {{ $department->department_name }} ({{ $selectedMonth }} {{ $selectedYear }})
                </h6>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('monthly.performance.feedback') }}">
                    @csrf
                    <input type="hidden" name="department_id" value="{{ $department->id }}">
                    <input type="hidden" name="year" value="{{ $selectedYear }}">
                    <input type="hidden" name="month" value="{{ $selectedMonth }}">

                    <div class="row g-3 align-items-end">
                        <div class="col-md-3">
                            <label class="form-label small fw-bold text-secondary">Executive Decision <span class="text-danger">*</span></label>
                            <select name="approval_status" class="form-select form-select-sm" required>
                                <option value="APPROVED" {{ ($report?->approval_status ?? '') === 'APPROVED' ? 'selected' : '' }}>APPROVED</option>
                                <option value="REVISION_REQUESTED" {{ ($report?->approval_status ?? '') === 'REVISION_REQUESTED' ? 'selected' : '' }}>REVISION REQUESTED</option>
                                <option value="PENDING" {{ ($report?->approval_status ?? 'PENDING') === 'PENDING' ? 'selected' : '' }}>PENDING</option>
                            </select>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label small fw-bold text-secondary">GM Executive Feedback <span class="text-danger">*</span></label>
                            <input type="text" name="gm_feedback" class="form-control form-control-sm" value="{{ $report?->gm_feedback ?? '' }}" placeholder="Enter overall review feedback for the Department Head (notified via Telegram)..." required>
                        </div>
                        <div class="col-md-2 text-end">
                            <button type="submit" class="btn btn-sm btn-primary w-100 fw-semibold">
                                <i class="fas fa-save me-1"></i> Save Decision
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- Modal: Done Monthly Plan Evaluation -->
    <div class="modal fade" id="doneMonthlyModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content border-0 shadow">
                <form method="POST" action="{{ route('monthly.performance.evaluate') }}">
                    @csrf
                    <input type="hidden" name="monthly_plan_id" id="doneMonthlyPlanId">
                    <input type="hidden" name="status" value="DONE">

                    <div class="modal-header bg-light">
                        <h5 class="modal-title fw-bold text-dark fs-6"><i class="fas fa-check-circle text-success me-2"></i> Confirm DONE Evaluation</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="alert alert-warning py-2 px-3 small mb-3 border-0">
                            <i class="fas fa-lock me-1"></i> <strong>Permanent Decision:</strong> Once recorded by the department, binary monthly evaluations are locked for Department Heads. General Management can adjust them later if required.
                        </div>
                        <div class="mb-3">
                            <label class="form-label small text-muted">Monthly Deliverable</label>
                            <div id="doneMonthlyPlanTitle" class="fw-bold text-dark"></div>
                        </div>

                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="form-label small fw-bold text-secondary mb-0">Actual Result / Output Note</label>
                                <span class="badge bg-secondary-subtle text-secondary fw-normal">Optional</span>
                            </div>
                            <textarea name="comment" class="form-control" rows="3" placeholder="Add optional comments, outputs achieved, or execution remarks..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-sm btn-success fw-semibold">
                            <i class="fas fa-check me-1"></i> Save DONE Record
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal: Not Done Monthly Plan Evaluation -->
    <div class="modal fade" id="notDoneMonthlyModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content border-0 shadow">
                <form method="POST" action="{{ route('monthly.performance.evaluate') }}">
                    @csrf
                    <input type="hidden" name="monthly_plan_id" id="notDoneMonthlyPlanId">
                    <input type="hidden" name="status" value="NOT_DONE">

                    <div class="modal-header bg-light">
                        <h5 class="modal-title fw-bold text-dark fs-6"><i class="fas fa-exclamation-triangle text-danger me-2"></i> Record NOT DONE Reason</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="alert alert-warning py-2 px-3 small mb-3 border-0">
                            <i class="fas fa-lock me-1"></i> <strong>Permanent Decision:</strong> Once recorded by the department, binary monthly evaluations are locked for Department Heads.
                        </div>
                        <div class="mb-3">
                            <label class="form-label small text-muted">Monthly Deliverable</label>
                            <div id="notDoneMonthlyPlanTitle" class="fw-bold text-dark"></div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-bold text-secondary">Detailed Explanation <span class="text-danger">*</span></label>
                            <textarea name="reason_explanation" class="form-control" rows="2" placeholder="Specific explanation of why the monthly target was not reached..." required></textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-bold text-secondary">Corrective Next Action <span class="text-danger">*</span></label>
                            <textarea name="next_action" class="form-control" rows="2" placeholder="What specific action will be taken to resolve this?" required></textarea>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-sm btn-danger">Save NOT DONE Record</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal: Submit Monthly Performance Report to GM -->
    <div class="modal fade" id="submitMonthlyReportModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content border-0 shadow">
                <form method="POST" action="{{ route('monthly.performance.submit') }}">
                    @csrf
                    <input type="hidden" name="department_id" value="{{ $department->id }}">
                    <input type="hidden" name="year" value="{{ $selectedYear }}">
                    <input type="hidden" name="month" value="{{ $selectedMonth }}">

                    <div class="modal-header bg-light">
                        <h5 class="modal-title fw-bold text-dark fs-6">
                            <i class="fas fa-paper-plane text-success me-2"></i> Submit Monthly Performance Report to GM
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="alert alert-light border small mb-3">
                            <strong>Period:</strong> {{ $selectedMonth }} {{ $selectedYear }}<br>
                            <strong>Result:</strong> {{ $donePlans }} Done, {{ $partialPlans }} Partial, {{ $notDonePlans }} Not Done (<strong>{{ $completionRate }}%</strong>)
                            @if(!empty($deadlineInfo['deadline_formatted']))
                                <br><strong>Deadline:</strong> {{ $deadlineInfo['deadline_formatted'] }}
                                <span class="badge {{ !empty($deadlineInfo['is_late']) ? 'bg-warning text-dark' : 'bg-success' }} ms-1">
                                    {{ !empty($deadlineInfo['is_late']) ? 'Late' : 'On-Time' }}
                                </span>
                            @endif
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-secondary">Monthly Performance Summary Note</label>
                            <textarea name="notes" class="form-control" rows="2" placeholder="Overall monthly accomplishments or executive summary note...">{{ $report?->notes ?? '' }}</textarea>
                        </div>
                        <div class="mb-0">
                            <label class="form-label small fw-semibold text-secondary">Key Challenges Faced <span class="text-muted fw-normal">(Optional)</span></label>
                            <textarea name="challenges" class="form-control" rows="2" placeholder="Key operational challenges or support needed from management...">{{ $report?->challenges ?? '' }}</textarea>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-sm btn-success fw-semibold">
                            <i class="fas fa-paper-plane me-1"></i> Confirm & Submit to GM
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @if(auth()->user()->isGM() || auth()->user()->isSuperAdmin())
    <!-- Modal: GM Item Comment -->
    <div class="modal fade" id="gmCommentMonthlyPerfModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content border-0 shadow">
                <form id="gmCommentMonthlyPerfForm" method="POST" action="">
                    @csrf
                    <div class="modal-header bg-light">
                        <h5 class="modal-title fw-bold text-dark fs-6"><i class="fas fa-comment-medical text-primary me-2"></i> GM Feedback on Monthly Deliverable</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="mb-3">
                            <label class="form-label small text-muted">Deliverable</label>
                            <div id="gmCommentMonthlyTitle" class="fw-bold text-dark"></div>
                        </div>
                        <div class="mb-0">
                            <label class="form-label small fw-bold text-secondary">GM Feedback & Comment <span class="text-danger">*</span></label>
                            <textarea name="gm_comment" id="gmCommentMonthlyInput" class="form-control" rows="3" placeholder="Enter your feedback or comment for the Department Head (notified via Telegram)..." required></textarea>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-sm btn-primary fw-semibold">
                            <i class="fas fa-save me-1"></i> Save & Notify Dept Head
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif

    @if(auth()->user()->hasPermission('edit_monthly_performance'))
    <!-- Modal: Edit Monthly Performance Evaluation -->
    <div class="modal fade" id="adminEditMonthlyPerfModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content border-0 shadow">
                <form id="adminEditMonthlyPerfForm" method="POST" action="">
                    @csrf
                    @method('PUT')

                    <div class="modal-header bg-primary text-white">
                        <h5 class="modal-title fw-bold fs-6">
                            <i class="fas fa-edit me-2"></i> Edit Monthly Performance Evaluation
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>

                    <div class="modal-body p-4">
                        <div class="alert alert-info py-2 px-3 small mb-3 border-0">
                            <i class="fas fa-shield-halved me-1"></i>
                            <strong>{{ (auth()->user()->isGM() || auth()->user()->isSuperAdmin()) ? 'Executive Override:' : 'Edit Permission:' }}</strong>
                            Adjust completion status and remarks.
                            <span id="editMonthlyPerfRepeatNotice" class="fw-semibold text-primary ms-1"></span>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small text-muted mb-1">Monthly Deliverable</label>
                            <div id="adminEditMonthlyTitle" class="fw-bold text-dark fs-6"></div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-bold text-secondary text-uppercase">Evaluation Status <span class="text-danger">*</span></label>
                            <div class="d-flex flex-wrap gap-3">
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="result" id="adminMonthlyResultDone" value="DONE" onchange="toggleAdminMonthlyPerfFields(this.value)">
                                    <label class="form-check-label fw-bold text-success" for="adminMonthlyResultDone">
                                        <i class="fas fa-check-circle me-1"></i> DONE
                                    </label>
                                </div>
                                @if(auth()->user()->isGM() || auth()->user()->isSuperAdmin())
                                    <div class="form-check form-check-inline">
                                        <input class="form-check-input" type="radio" name="result" id="adminMonthlyResultPartial" value="PARTIAL" onchange="toggleAdminMonthlyPerfFields(this.value)">
                                        <label class="form-check-label fw-bold text-warning" for="adminMonthlyResultPartial">
                                            <i class="fas fa-adjust me-1"></i> PARTIAL
                                        </label>
                                    </div>
                                @endif
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="result" id="adminMonthlyResultNotDone" value="NOT_DONE" onchange="toggleAdminMonthlyPerfFields(this.value)">
                                    <label class="form-check-label fw-bold text-danger" for="adminMonthlyResultNotDone">
                                        <i class="fas fa-times-circle me-1"></i> NOT DONE
                                    </label>
                                </div>
                            </div>
                        </div>

                        <!-- Percentage for PARTIAL -->
                        <div id="adminMonthlyPartialSection" class="mb-3" style="display: none;">
                            <label class="form-label small fw-bold text-secondary text-uppercase">Achievement Percentage (%) <span class="text-danger">*</span></label>
                            <input type="number" name="achievement_percentage" id="adminMonthlyPercentage" class="form-control" min="0" max="100" value="50">
                        </div>

                        <!-- Fields for DONE / PARTIAL -->
                        <div id="adminMonthlyDoneSection" class="mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="form-label small fw-bold text-secondary text-uppercase mb-0">Actual Result / Output Note</label>
                                <span class="badge bg-secondary-subtle text-secondary fw-normal">Optional</span>
                            </div>
                            <textarea name="comment" id="adminEditMonthlyComment" class="form-control" rows="3" placeholder="Add optional comments, outputs achieved, or execution remarks..."></textarea>
                        </div>

                        <!-- Fields for NOT_DONE -->
                        <div id="adminMonthlyNotDoneSection" class="mb-3" style="display: none;">
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-secondary text-uppercase">Reason Why Status is NOT DONE <span class="text-danger">*</span></label>
                                <textarea name="not_done_explanation" id="adminEditMonthlyExplanation" class="form-control" rows="2" placeholder="Specify why this deliverable is being marked as NOT DONE..."></textarea>
                            </div>

                            <div class="mb-0">
                                <label class="form-label small fw-bold text-secondary text-uppercase">Corrective Next Action <span class="text-muted fw-normal text-lowercase">(optional)</span></label>
                                <textarea name="next_action" id="adminEditMonthlyNextAction" class="form-control" rows="2" placeholder="What specific action will be taken to resolve this?"></textarea>
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-sm btn-primary fw-semibold">
                            <i class="fas fa-save me-1"></i> Update Evaluation
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif
@endif
@endsection

@section('scripts')
<script>
    function setupDoneMonthlyModal(planId, title) {
        document.getElementById('doneMonthlyPlanId').value = planId;
        document.getElementById('doneMonthlyPlanTitle').textContent = title;
        const form = document.querySelector('#doneMonthlyModal form');
        if (form) {
            const comment = form.querySelector('textarea[name="comment"]');
            if (comment) comment.value = '';
        }
    }

    function setupNotDoneMonthlyModal(planId, title) {
        document.getElementById('notDoneMonthlyPlanId').value = planId;
        document.getElementById('notDoneMonthlyPlanTitle').textContent = title;
        const form = document.querySelector('#notDoneMonthlyModal form');
        if (form) {
            const exp = form.querySelector('textarea[name="reason_explanation"]');
            if (exp) exp.value = '';
            const next = form.querySelector('textarea[name="next_action"]');
            if (next) next.value = '';
        }
    }

    function openGmCommentMonthlyModal(planId, title, comment) {
        const form = document.getElementById('gmCommentMonthlyPerfForm');
        if (!form) return;
        form.action = "{{ url('/monthly/performance') }}/" + planId + "/gm-comment";
        document.getElementById('gmCommentMonthlyTitle').textContent = title;
        document.getElementById('gmCommentMonthlyInput').value = comment || '';
        const modal = new bootstrap.Modal(document.getElementById('gmCommentMonthlyPerfModal'));
        modal.show();
    }

    function toggleAdminMonthlyPerfFields(status) {
        const doneSec = document.getElementById('adminMonthlyDoneSection');
        const partialSec = document.getElementById('adminMonthlyPartialSection');
        const notDoneSec = document.getElementById('adminMonthlyNotDoneSection');
        const explanationInput = document.getElementById('adminEditMonthlyExplanation');
        const pctInput = document.getElementById('adminMonthlyPercentage');

        if (status === 'NOT_DONE') {
            if (doneSec) doneSec.style.display = 'none';
            if (partialSec) partialSec.style.display = 'none';
            if (notDoneSec) notDoneSec.style.display = 'block';
            if (explanationInput) explanationInput.required = true;
            if (pctInput) pctInput.required = false;
        } else if (status === 'PARTIAL') {
            if (doneSec) doneSec.style.display = 'block';
            if (partialSec) partialSec.style.display = 'block';
            if (notDoneSec) notDoneSec.style.display = 'none';
            if (explanationInput) explanationInput.required = false;
            if (pctInput) pctInput.required = true;
        } else {
            if (doneSec) doneSec.style.display = 'block';
            if (partialSec) partialSec.style.display = 'none';
            if (notDoneSec) notDoneSec.style.display = 'none';
            if (explanationInput) explanationInput.required = false;
            if (pctInput) pctInput.required = false;
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        const adminEditForm = document.getElementById('adminEditMonthlyPerfForm');
        if (adminEditForm) {
            adminEditForm.addEventListener('submit', function (e) {
                const notDoneRadio = document.getElementById('adminMonthlyResultNotDone');
                const explanationInput = document.getElementById('adminEditMonthlyExplanation');
                if (notDoneRadio && notDoneRadio.checked && explanationInput && explanationInput.value.trim() === '') {
                    e.preventDefault();
                    explanationInput.focus();
                    alert('Please enter the reason why you are changing the performance status to NOT DONE.');
                }
            });
        }
    });

    function openAdminEditMonthlyPerfModal(data) {
        const form = document.getElementById('adminEditMonthlyPerfForm');
        if (!form) return;
        form.action = "{{ url('/monthly/performance') }}/" + data.id + "/update";
        document.getElementById('adminEditMonthlyTitle').textContent = data.title;

        if (data.status === 'NOT_DONE') {
            document.getElementById('adminMonthlyResultNotDone').checked = true;
            toggleAdminMonthlyPerfFields('NOT_DONE');
        } else if (data.status === 'PARTIAL') {
            document.getElementById('adminMonthlyResultPartial').checked = true;
            toggleAdminMonthlyPerfFields('PARTIAL');
        } else {
            document.getElementById('adminMonthlyResultDone').checked = true;
            toggleAdminMonthlyPerfFields('DONE');
        }

        document.getElementById('adminMonthlyPercentage').value = data.achievement_percentage ?? 50;
        document.getElementById('adminEditMonthlyComment').value = data.comment || '';
        document.getElementById('adminEditMonthlyExplanation').value = data.explanation || '';
        document.getElementById('adminEditMonthlyNextAction').value = data.next_action || '';

        const noticeEl = document.getElementById('editMonthlyPerfRepeatNotice');
        if (noticeEl) {
            noticeEl.textContent = (!data.edit_unlimited && data.edit_max >= 0)
                ? `(Edits used: ${data.edit_used || 0}/${data.edit_max})`
                : '';
        }

        const modal = new bootstrap.Modal(document.getElementById('adminEditMonthlyPerfModal'));
        modal.show();
    }
</script>
@endsection
