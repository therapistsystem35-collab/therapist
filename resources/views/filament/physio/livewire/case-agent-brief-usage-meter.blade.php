<div wire:key="physio-brief-usage">
    @if ($enabled)
        <div class="physio-brief-usage group-data-[collapsible=icon]:hidden">
            <div class="physio-brief-usage__row">
                <span class="physio-brief-usage__label">Case briefs</span>
                <span class="physio-brief-usage__count">{{ $used }} / {{ $limit }}</span>
            </div>
            <div
                class="physio-brief-usage__track"
                role="progressbar"
                aria-label="Case brief usage"
                aria-valuemin="0"
                aria-valuemax="{{ $limit }}"
                aria-valuenow="{{ $used }}"
            >
                <div class="physio-brief-usage__fill" style="width: {{ $percent }}%"></div>
            </div>
        </div>
    @endif
</div>
