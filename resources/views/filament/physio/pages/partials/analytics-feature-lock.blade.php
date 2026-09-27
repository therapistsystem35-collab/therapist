{{--
    Locked panel. $planName is the cheapest purchasable plan that grants this
    panel (Analysis::upgradePlanFor()), or null when no plan does — then the
    lock says it is not included rather than naming a plan that cannot help.
--}}
@props([
    'planName' => null,
    'height' => 220,
])

@php
    $lockLabel = filled($planName)
        ? "Available on {$planName} plan"
        : 'Not included in your plan';
@endphp

<div
    class="analytics-feature-lock"
    style="min-height: {{ (int) $height }}px;"
    role="status"
    aria-label="{{ $lockLabel }}"
>
    <div class="analytics-feature-lock__badge">
        <x-ui.icon name="lock-closed" class="analytics-feature-lock__icon" aria-hidden="true" />
        <span>{{ $lockLabel }}</span>
    </div>
    <p class="analytics-feature-lock__hint">
        {{ filled($planName) ? 'Upgrade your subscription to unlock this insight.' : 'Contact support if you need this insight.' }}
    </p>
</div>
