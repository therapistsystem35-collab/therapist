{{-- Read-only case metadata (status, body area, severity, timeline). --}}
<div class="pcd-case-info-meta">
    <div class="pcd-case-info-meta__item">
        <p class="pcd-case-info-meta__label">Status</p>
        <p class="pcd-case-info-meta__value">
            @if ($case->status === 'active')
                <span class="pcd-status-line pcd-status-line--active">
                    <span class="pcd-status-line__dot" aria-hidden="true"></span>
                    Active
                </span>
            @elseif ($case->status === 'on_hold')
                <span class="pcd-status-line pcd-status-line--hold">
                    <span class="pcd-status-line__dot" aria-hidden="true"></span>
                    On Hold
                </span>
            @else
                <span class="pcd-status-line pcd-status-line--closed">
                    <span class="pcd-status-line__dot" aria-hidden="true"></span>
                    Closed
                </span>
            @endif
        </p>
    </div>
    <div class="pcd-case-info-meta__item">
        <p class="pcd-case-info-meta__label">Body area</p>
        <p class="pcd-case-info-meta__value {{ $case->body_area ? '' : 'is-empty' }}">{{ $case->body_area ?: '—' }}</p>
    </div>
    <div class="pcd-case-info-meta__item">
        <p class="pcd-case-info-meta__label">Severity</p>
        <p class="pcd-case-info-meta__value {{ $caseSeverityLabel ? '' : 'is-empty' }}">{{ $caseSeverityLabel ?? '—' }}</p>
    </div>
    <div class="pcd-case-info-meta__item">
        <p class="pcd-case-info-meta__label">Timeline</p>
        <p class="pcd-case-info-meta__value">
            {{ $case->injury_date?->format('M d, Y') ?? '—' }}
            @if ($case->end_date)
                <span class="pcd-case-info-meta__sep">→</span> {{ $case->end_date->format('M d, Y') }}
            @else
                <span class="pcd-case-info-meta__sep">·</span> <span class="pcd-meta-line__ongoing">Ongoing</span>
            @endif
        </p>
    </div>
</div>
