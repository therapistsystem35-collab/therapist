@props([
    'planName',
    'height' => 220,
])

<div
    class="analytics-feature-lock"
    style="min-height: {{ (int) $height }}px;"
    role="status"
    aria-label="Available on {{ $planName }} plan"
>
    <div class="analytics-feature-lock__badge">
        <x-ui.icon name="lock-closed" class="analytics-feature-lock__icon" aria-hidden="true" />
        <span>Available on {{ $planName }} plan</span>
    </div>
    <p class="analytics-feature-lock__hint">Upgrade your subscription to unlock this insight.</p>
</div>
