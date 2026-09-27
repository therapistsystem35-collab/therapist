{{--
    Empty state for a chart panel. The defaults suit period-scoped charts,
    where a wider range is a real remedy; panels where it is not pass their
    own title and description.
--}}
@props([
    'height' => 220,
    'icon' => 'chart-bar',
    'title' => 'No data for this period',
    'description' => 'Try selecting a wider date range',
])

<div class="analytics-chart-empty-wrap" style="height: {{ (int) $height }}px;">
    <x-ui.empty-state
        :title="$title"
        :description="$description"
        size="compact"
    >
        <x-slot:icon>
            <x-ui.icon :name="$icon" class="tl-empty-state__icon" aria-hidden="true" />
        </x-slot:icon>
    </x-ui.empty-state>
</div>
