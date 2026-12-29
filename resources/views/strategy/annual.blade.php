@extends('layouts.app')

@section('title', 'Annual Strategy Plan')

@section('content')
@php
    $canCreateEditStrategy = auth()->user()->hasPermission('create_edit_annual_goals');
    $canDeleteStrategy = auth()->user()->hasPermission('delete_annual_goals');
@endphp
<!-- Header -->
<div class="d-flex flex-column flex-sm-row justify-content-between align-items-start align-items-sm-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold text-dark mb-1">Annual Strategy Plan</h4>
        <p class="text-muted small mb-0">Master Corporate Strategic Objectives &bull; Status for {{ $selectedMonth }} {{ $selectedYear }}</p>
    </div>
    @if($canCreateEditStrategy)
        <div>
            <button type="button" class="btn btn-sm btn-kaldis shadow-sm" data-bs-toggle="modal" data-bs-target="#createAnnualGoalModal">
                <i class="fas fa-plus-circle me-1"></i> Add Strategic Plan
            </button>
        </div>
    @endif
</div>

<!-- Filters Bar -->
<div class="filter-bar mb-4">
    <form method="GET" action="{{ route('strategy.annual') }}" class="row g-2 align-items-center">
        <div class="col-sm-6 col-md-2">
            <label class="form-label small text-muted mb-1">Planning Year</label>
            <select name="year" class="form-select form-select-sm" onchange="this.form.submit()">
                @foreach(config('kaldis.planning_years') as $y)
                    <option value="{{ $y }}" {{ $selectedYear === $y ? 'selected' : '' }}>{{ $y }}</option>
                @endforeach
            </select>
        </div>

        <div class="col-sm-6 col-md-2">
            <label class="form-label small text-muted mb-1">Activation Month</label>
            <select name="month" class="form-select form-select-sm" onchange="this.form.submit()">
                @foreach(config('kaldis.ethiopian_months') as $m)
                    <option value="{{ $m }}" {{ ($selectedMonth ?? '') === $m ? 'selected' : '' }}>{{ $m }}</option>
                @endforeach
            </select>
        </div>

        <div class="col-sm-6 col-md-3">
            <label class="form-label small text-muted mb-1">Perspective</label>
            <select name="perspective" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">All Perspectives</option>
                @foreach($perspectives as $p)
                    <option value="{{ $p }}" {{ $perspective === $p ? 'selected' : '' }}>{{ $p }}</option>
                @endforeach
            </select>
        </div>

        <div class="col-sm-6 col-md-3">
            <label class="form-label small text-muted mb-1">Owner Department</label>
            <select name="department_id" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">All Departments</option>
                @foreach($departments as $d)
                    <option value="{{ $d->id }}" {{ $departmentId == $d->id ? 'selected' : '' }}>{{ $d->department_name }}</option>
                @endforeach
            </select>
        </div>

        <div class="col-12 col-md-2">
            <label class="form-label small text-muted mb-1">Search Strategy</label>
            <input type="text" id="strategySearchInput" class="form-control form-control-sm" placeholder="Filter goals live...">
        </div>
    </form>
</div>

<!-- Goals Table -->
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span><i class="fas fa-chess-knight me-1 text-secondary"></i> Strategic Objectives ({{ $goals->count() }} Plans)</span>
        <span class="badge bg-light text-secondary border">GM Status: {{ $selectedMonth }} {{ $selectedYear }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0" id="annualGoalsTable">
            <thead>
                <tr>
                    <th style="width: 80px;">Code</th>
                    <th style="width: 140px;">Perspective</th>
                    <th>Goal Title & Target Description</th>
                    <th>Definition of Done (DoD)</th>
                    <th style="width: 90px;" class="text-center">Weight</th>
                    <th>Owner Departments</th>
                    <th style="width: 100px;" class="text-center">Status</th>
                    @if($canCreateEditStrategy || $canDeleteStrategy)
                        <th style="width: 120px;" class="text-end">Actions</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse($goals as $goal)
                    @php
                        $leadDeptId = (int) ($goal->responsible_department_id ?: ($goal->departments->firstWhere('pivot.is_primary', 1)->id ?? ($goal->departments->first()->id ?? 0)));
                        $coOwnerIds = $goal->departments->pluck('id')->map(fn($id) => (int) $id)->filter(fn($id) => $id !== $leadDeptId)->values()->all();
                        $isActivated = in_array($goal->id, $activeGoalIds ?? []);
                        $goalComments = $goal->strategyComments ?? collect();
                        $canDeptComment = $isActivated && (auth()->user()->isDeptHead() || auth()->user()->isSuperAdmin());
                        $editGoalPayload = [
                            'id' => $goal->id,
                            'goal_code' => $goal->goal_code,
                            'title' => $goal->title,
                            'annual_target' => $goal->annual_target,
                            'definition_of_done' => $goal->definition_of_done,
                            'perspective' => $goal->perspective ?? 'Internal Process',
                            'priority' => $goal->priority ?? 'HIGH',
                            'weight' => (int) ($goal->weight ?? 0),
                            'year' => $goal->year ?? $selectedYear,
                            'status' => $goal->status ?? 'ACTIVE',
                            'responsible_department_id' => $leadDeptId,
                            'co_owner_department_ids' => $coOwnerIds,
                        ];
                    @endphp
                    <tr>
                        <td>
                            <span class="badge bg-dark font-monospace">{{ $goal->goal_code }}</span>
                        </td>
                        <td>
                            <span class="badge bg-light text-secondary border small">{{ $goal->perspective }}</span>
                        </td>
                        <td>
                            <strong class="text-dark">{{ $goal->goal_title }}</strong>
                            @if($goal->target_description)
                                <div class="small text-muted mt-1">{{ $goal->target_description }}</div>
                            @endif

                            @if($goalComments->isNotEmpty())
                                <div class="mt-2 d-flex flex-column gap-1.5">
                                    @foreach($goalComments as $sc)
                                        @php
                                            $scDeptCode = $sc->department?->department_code ?? 'Dept';
                                            $scAuthor = $sc->user ? ($sc->user->full_name ?: $sc->user->username) : 'Dept Head';
                                        @endphp
                                        @include('partials.gm_comment_thread', [
                                            'comment' => $sc->comment_text,
                                            'commentAt' => $sc->created_at,
                                            'commentLabel' => "Dept Comment ({$scDeptCode})",
                                            'authorBadge' => $scAuthor,
                                            'boxThemeClass' => 'bg-info-subtle border border-info-subtle text-dark',
                                            'titleColorClass' => 'text-info-emphasis',
                                            'headerIconClass' => 'fas fa-comment-alt text-info',
                                            'replyPlaceholder' => (auth()->user()->isGM() || auth()->user()->isSuperAdmin()) ? 'Write GM reply to department comment...' : 'Write a follow-up reply...',
                                            'replies' => $sc->commentReplies ?? collect(),
                                            'targetType' => 'strategy_comment',
                                            'targetId' => $sc->id,
                                            'itemTitle' => "[{$goal->goal_code}] {$goal->goal_title}",
                                            'sourceContext' => 'strategy_annual',
                                            'compact' => true,
                                        ])
                                    @endforeach
                                </div>
                            @endif

                            @if($canDeptComment)
                                <div class="mt-2">
                                    <button type="button"
                                            class="btn btn-xs btn-outline-warning text-dark py-0.5 px-2 fw-semibold"
                                            style="font-size: 0.72rem;"
                                            data-bs-toggle="collapse"
                                            data-bs-target="#addStrategyCommentAnnual_{{ $goal->id }}">
                                        <i class="fas fa-comment-medical me-1"></i>Add Comment ({{ $selectedMonth }})
                                    </button>
                                    <div class="collapse mt-2" id="addStrategyCommentAnnual_{{ $goal->id }}">
                                        <form method="POST" action="{{ route('strategy.goals.comment', $goal->id) }}" class="p-2 rounded bg-light border shadow-xs">
                                            @csrf
                                            <input type="hidden" name="year" value="{{ $selectedYear }}">
                                            <input type="hidden" name="month" value="{{ $selectedMonth }}">
                                            @if(auth()->user()->canAccessAllDepartments() && $leadDeptId > 0)
                                                <input type="hidden" name="department_id" value="{{ $leadDeptId }}">
                                            @endif
                                            <textarea name="comment_text" rows="2" class="form-control form-control-sm mb-1.5" placeholder="Add your department's comment on this GM-activated strategic plan for {{ $selectedMonth }}..." required maxlength="2000"></textarea>
                                            <div class="d-flex justify-content-end gap-1">
                                                <button type="button" class="btn btn-xs btn-outline-secondary py-0.5 px-2" data-bs-toggle="collapse" data-bs-target="#addStrategyCommentAnnual_{{ $goal->id }}">Cancel</button>
                                                <button type="submit" class="btn btn-xs btn-primary py-0.5 px-2 fw-semibold">
                                                    <i class="fas fa-paper-plane me-1"></i>Submit Comment
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            @endif
                        </td>
                        <td>
                            <div class="small text-secondary">{{ $goal->definition_of_done }}</div>
                        </td>
                        <td class="text-center">
                            <span class="fw-bold">{{ $goal->weight }}%</span>
                        </td>
                        <td>
                            <div class="d-flex flex-wrap gap-1">
                                @foreach($goal->departments as $dept)
                                    <span class="badge bg-secondary-subtle text-secondary small">
                                        {{ $dept->department_code }}
                                    </span>
                                @endforeach
                            </div>
                        </td>
                        <td class="text-center">
                            @if($isActivated)
                                <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1" title="Activated by GM for {{ $selectedMonth }}">
                                    <i class="fas fa-check-circle me-1"></i>Active
                                </span>
                            @else
                                <span class="badge bg-secondary-subtle text-secondary border px-2 py-1" title="Inactive in GM Activation for {{ $selectedMonth }}">
                                    <i class="fas fa-circle-xmark me-1"></i>Inactive
                                </span>
                            @endif
                        </td>
                        @if($canCreateEditStrategy || $canDeleteStrategy)
                            <td class="text-end">
                                <div class="d-inline-flex gap-1">
                                    @if($canCreateEditStrategy)
                                        <button type="button" class="btn btn-xs btn-outline-primary px-2 py-1" title="Edit Strategic Plan"
                                                onclick='openEditAnnualGoalModal(@json($editGoalPayload))'>
                                            <i class="fas fa-edit"></i>
                                        </button>
                                    @endif
                                    @if($canDeleteStrategy)
                                        <form method="POST" action="{{ route('strategy.goals.destroy', $goal->id) }}" class="d-inline"
                                              onsubmit="return confirm('Delete strategic plan {{ $goal->goal_code }}? Existing linked monthly plans will remain intact with their strategy link cleared.');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-xs btn-outline-danger px-2 py-1" title="Delete Strategic Plan">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ ($canCreateEditStrategy || $canDeleteStrategy) ? 8 : 7 }}" class="empty-state py-5">
                            <i class="fas fa-folder-open d-block opacity-25"></i>
                            <h6>No strategic goals found for this criteria</h6>
                            <p class="small text-muted">Adjust your filter options above.</p>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@if($canCreateEditStrategy)
<!-- Modal: Add Strategic Plan -->
<div class="modal fade" id="createAnnualGoalModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header bg-warning bg-opacity-10 py-3 border-bottom">
                <h5 class="modal-title fw-bold text-dark fs-6"><i class="fas fa-plus-circle text-warning me-2"></i> Add Strategic Plan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="{{ route('strategy.goals.store') }}">
                @csrf
                <div class="modal-body p-4">
                    <div class="row g-3 mb-3">
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold text-secondary">Goal Code <small class="text-muted">(Auto)</small></label>
                            <input type="text" name="goal_code" class="form-control font-monospace" placeholder="Auto (e.g. G59)">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold text-secondary">Perspective</label>
                            <select name="perspective" class="form-select">
                                <option value="Financial">Financial</option>
                                <option value="Customer">Customer</option>
                                <option value="Internal Process" selected>Internal Process</option>
                                <option value="Learning & Growth">Learning &amp; Growth</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-semibold text-secondary">Weight %</label>
                            <input type="number" name="weight" class="form-control" min="0" max="100" value="0">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-semibold text-secondary">Year <span class="text-danger">*</span></label>
                            <select name="year" class="form-select" required>
                                @foreach(config('kaldis.planning_years') as $y)
                                    <option value="{{ $y }}" {{ $selectedYear === $y ? 'selected' : '' }}>{{ $y }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary">Strategic Objective / Title <span class="text-danger">*</span></label>
                        <input type="text" name="title" class="form-control" placeholder="Enter strategic goal title..." required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary">Annual Target Description</label>
                        <input type="text" name="annual_target" class="form-control" placeholder="Annual quantitative target summary (defaults to DoD if blank)...">
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary">Definition of Done (DoD) <span class="text-danger">*</span></label>
                        <textarea name="definition_of_done" class="form-control" rows="2" placeholder="Specific completion criteria..." required></textarea>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-secondary">Lead Responsible Department <span class="text-danger">*</span></label>
                            <select name="responsible_department_id" class="form-select" required>
                                <option value="">-- Select Lead Department --</option>
                                @foreach($departments as $dept)
                                    <option value="{{ $dept->id }}">{{ $dept->department_name }} ({{ $dept->department_code }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-secondary">Co-Owner Departments <small class="text-muted">(Optional)</small></label>
                            <select name="co_owner_department_ids[]" class="form-select" multiple>
                                @foreach($departments as $dept)
                                    <option value="{{ $dept->id }}">{{ $dept->department_name }} ({{ $dept->department_code }})</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="form-check p-3 bg-light rounded-3 border">
                        <input class="form-check-input ms-0 me-2" type="checkbox" name="activate_for_month" value="{{ $selectedMonth }}" id="annualActivateMonthCheck" checked>
                        <label class="form-check-label small fw-semibold text-dark" for="annualActivateMonthCheck">
                            Activate immediately for {{ $selectedMonth }} {{ $selectedYear }}
                        </label>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-kaldis fw-semibold">
                        <i class="fas fa-save me-1"></i> Save Strategic Plan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal: Edit Strategic Plan -->
<div class="modal fade" id="editAnnualGoalModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header bg-primary text-white py-3 border-bottom">
                <h5 class="modal-title fw-bold fs-6"><i class="fas fa-edit me-2"></i> Edit Strategic Plan</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form id="editAnnualGoalForm" method="POST" action="">
                @csrf
                @method('PUT')
                <div class="modal-body p-4">
                    <div class="row g-3 mb-3">
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold text-secondary">Goal Code <span class="text-danger">*</span></label>
                            <input type="text" name="goal_code" id="editGoalCode" class="form-control font-monospace" required>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold text-secondary">Perspective</label>
                            <select name="perspective" id="editGoalPerspective" class="form-select">
                                <option value="Financial">Financial</option>
                                <option value="Customer">Customer</option>
                                <option value="Internal Process">Internal Process</option>
                                <option value="Learning & Growth">Learning &amp; Growth</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-semibold text-secondary">Weight %</label>
                            <input type="number" name="weight" id="editGoalWeight" class="form-control" min="0" max="100">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-semibold text-secondary">Year <span class="text-danger">*</span></label>
                            <select name="year" id="editGoalYear" class="form-select" required>
                                @foreach(config('kaldis.planning_years') as $y)
                                    <option value="{{ $y }}">{{ $y }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary">Strategic Objective / Title <span class="text-danger">*</span></label>
                        <input type="text" name="title" id="editGoalTitle" class="form-control" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary">Annual Target Description</label>
                        <input type="text" name="annual_target" id="editGoalTarget" class="form-control">
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary">Definition of Done (DoD) <span class="text-danger">*</span></label>
                        <textarea name="definition_of_done" id="editGoalDod" class="form-control" rows="2" required></textarea>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold text-secondary">Lead Responsible Department <span class="text-danger">*</span></label>
                            <select name="responsible_department_id" id="editGoalLeadDept" class="form-select" required>
                                <option value="">-- Select Lead Department --</option>
                                @foreach($departments as $dept)
                                    <option value="{{ $dept->id }}">{{ $dept->department_name }} ({{ $dept->department_code }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold text-secondary">Co-Owner Departments</label>
                            <select name="co_owner_department_ids[]" id="editGoalCoDepts" class="form-select" multiple>
                                @foreach($departments as $dept)
                                    <option value="{{ $dept->id }}">{{ $dept->department_name }} ({{ $dept->department_code }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-semibold text-secondary">Master Status</label>
                            <select name="status" id="editGoalStatus" class="form-select">
                                <option value="ACTIVE">ACTIVE</option>
                                <option value="INACTIVE">INACTIVE</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary fw-semibold">
                        <i class="fas fa-save me-1"></i> Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif
@endsection

@section('scripts')
<script>
    setupLiveSearch('strategySearchInput', 'annualGoalsTable');

    function openEditAnnualGoalModal(data) {
        const form = document.getElementById('editAnnualGoalForm');
        if (!form) return;
        form.action = "{{ url('/strategy/goals') }}/" + data.id;
        document.getElementById('editGoalCode').value = data.goal_code || '';
        document.getElementById('editGoalPerspective').value = data.perspective || 'Internal Process';
        document.getElementById('editGoalWeight').value = data.weight ?? 0;
        document.getElementById('editGoalYear').value = data.year || '';
        document.getElementById('editGoalTitle').value = data.title || '';
        document.getElementById('editGoalTarget').value = data.annual_target || '';
        document.getElementById('editGoalDod').value = data.definition_of_done || '';
        document.getElementById('editGoalLeadDept').value = data.responsible_department_id || '';
        document.getElementById('editGoalStatus').value = data.status || 'ACTIVE';

        const coSelect = document.getElementById('editGoalCoDepts');
        const coIds = (data.co_owner_department_ids || []).map(String);
        if (coSelect) {
            Array.from(coSelect.options).forEach(opt => {
                opt.selected = coIds.includes(String(opt.value));
            });
        }

        const modal = new bootstrap.Modal(document.getElementById('editAnnualGoalModal'));
        modal.show();
    }
</script>
@endsection
