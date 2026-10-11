{{-- Dose box of one exercise card. Prop: $exercise (dose items, frequency lines). Renders nothing when both are empty. --}}
@if ($exercise['dose'] !== [] || $exercise['frequency'] !== [])
    <div class="ep-dose">
        <div class="ep-dose-title">Your dose</div>
        @foreach ($exercise['dose'] as $dose)
            <div class="ep-dose-item">
                <div class="ep-dose-value">{{ $dose['value'] }}</div>
                <div class="ep-label">{{ $dose['label'] }}</div>
            </div>
        @endforeach
        <div class="ep-clear"></div>
        @foreach ($exercise['frequency'] as $part)
            <div class="ep-dose-how">{{ $part }}</div>
        @endforeach
    </div>
@endif
