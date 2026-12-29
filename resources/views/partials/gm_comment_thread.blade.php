@php
    $replyBoxId = 'replyBox_' . preg_replace('/[^a-zA-Z0-9_]/', '_', $targetType . '_' . $targetId . '_' . ($sourceContext ?? 'main'));
    $repliesCollection = $replies ?? collect();
    $isCompact = !isset($compact) || (bool) $compact;
    $label = $commentLabel ?? 'GM Comment';
    $boxStyleClass = $boxThemeClass ?? 'bg-warning-subtle border text-dark';
    $titleClass = $titleColorClass ?? 'text-warning-emphasis';
    $iconClass = $headerIconClass ?? 'fas fa-comment-dots text-warning';
    $replyPlaceholderText = $replyPlaceholder ?? 'Write your response to the GM comment...';
    $boxClasses = $isCompact
        ? "mt-1.5 p-2 rounded-2 {$boxStyleClass}"
        : 'text-dark';
@endphp

<div class="{{ $boxClasses }}" style="font-size: {{ $isCompact ? '0.78rem' : '0.86rem' }};">
    <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
        <div class="d-flex align-items-center gap-1.5 fw-semibold {{ $titleClass }} flex-wrap">
            @if($isCompact)
                <i class="{{ $iconClass }}"></i>
                <span>{{ $label }}</span>
            @endif
            @if(!empty($authorBadge))
                <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle" style="font-size: 0.66rem;">{{ $authorBadge }}</span>
            @endif
            @if(!empty($commentAt))
                <span class="text-muted fw-normal" style="font-size: 0.7rem;">({{ $commentAt instanceof \Carbon\Carbon ? $commentAt->diffForHumans() : format_ethiopian_datetime($commentAt) }})</span>
            @endif
        </div>
        @if(!empty($targetId))
            <button type="button"
                    class="btn btn-xs btn-outline-primary py-0 px-1.5 fw-semibold flex-shrink-0"
                    style="font-size: 0.7rem;"
                    data-bs-toggle="collapse"
                    data-bs-target="#{{ $replyBoxId }}"
                    aria-expanded="false"
                    aria-controls="{{ $replyBoxId }}">
                <i class="fas fa-reply me-1"></i>Reply{{ $repliesCollection->count() > 0 ? ' (' . $repliesCollection->count() . ')' : '' }}
            </button>
        @endif
    </div>

    <div class="{{ $isCompact ? 'text-secondary' : 'text-dark' }}" style="white-space: pre-wrap;">{{ $comment }}</div>

    @if($repliesCollection->isNotEmpty())
        <div class="mt-2 ps-2 border-start border-2 border-primary-subtle d-flex flex-column gap-1.5">
            @foreach($repliesCollection as $rep)
                @php
                    $isExecReply = in_array($rep->author_role, ['GM', 'Admin'], true);
                    $repAuthor = $rep->user ? ($rep->user->full_name ?: $rep->user->username) : 'User';
                @endphp
                <div class="p-1.5 rounded bg-white border border-light-subtle shadow-xs">
                    <div class="d-flex align-items-center justify-content-between gap-2 mb-0.5 flex-wrap">
                        <span class="fw-semibold text-dark" style="font-size: 0.72rem;">
                            <i class="fas fa-reply fa-xs text-primary me-1"></i>{{ $repAuthor }}
                            @if($rep->author_role)
                                <span class="badge {{ $isExecReply ? 'bg-warning-subtle text-warning-emphasis border border-warning-subtle' : 'bg-primary-subtle text-primary border border-primary-subtle' }} ms-1" style="font-size: 0.63rem;">
                                    {{ $rep->author_role }}
                                </span>
                            @endif
                        </span>
                        @if($rep->created_at)
                            <span class="text-muted" style="font-size: 0.68rem;">{{ $rep->created_at->diffForHumans() }}</span>
                        @endif
                    </div>
                    <div class="text-dark" style="font-size: 0.77rem; white-space: pre-wrap;">{{ $rep->reply_text }}</div>
                </div>
            @endforeach
        </div>
    @endif

    @if(!empty($targetId))
        <div class="collapse mt-2" id="{{ $replyBoxId }}">
            <form method="POST" action="{{ route('comments.reply.store') }}" class="p-2 rounded bg-white border shadow-xs">
                @csrf
                <input type="hidden" name="target_type" value="{{ $targetType }}">
                <input type="hidden" name="target_id" value="{{ $targetId }}">
                @if(!empty($sourceContext))
                    <input type="hidden" name="source_context" value="{{ $sourceContext }}">
                @endif
                <label class="form-label small fw-semibold text-secondary mb-1" style="font-size: 0.72rem;">
                    Reply to {{ $itemTitle ?? 'Comment' }}
                </label>
                <textarea name="reply_text" rows="2" class="form-control form-control-sm mb-1.5" placeholder="{{ $replyPlaceholderText }}" required maxlength="2000"></textarea>
                <div class="d-flex justify-content-end gap-1">
                    <button type="button" class="btn btn-xs btn-outline-secondary py-0.5 px-2" data-bs-toggle="collapse" data-bs-target="#{{ $replyBoxId }}">
                        Cancel
                    </button>
                    <button type="submit" class="btn btn-xs btn-primary py-0.5 px-2 fw-semibold">
                        <i class="fas fa-paper-plane me-1"></i>Send Reply
                    </button>
                </div>
            </form>
        </div>
    @endif
</div>
