{{--
    Export button the plan does not grant. A real <button> with
    aria-disabled rather than `disabled`: a disabled button leaves the tab
    order and fires no hover events, which is how the old span-with-
    pointer-events-none hid the lock reason from every input. This one stays
    focusable and explains itself on hover, focus and tap; it performs no
    action.

    @param string      $label
    @param string      $icon
    @param string      $tipId      unique id for aria-describedby
    @param string|null $planName   cheapest plan granting analytics exports
    @param bool        $compact
--}}
@php
    $compact = $compact ?? false;
    $reason = filled($planName ?? null)
        ? "Exports are available on the {$planName} plan."
        : 'Exports are not included in your plan.';
@endphp
<span class="analytics-export-lock">
    <button
        type="button"
        @class([
            'pcd-btn pcd-btn--secondary pcd-btn--secondary-sky pcd-btn--section-edit analytics-export-btn--locked',
            'pcd-btn--compact' => $compact,
        ])
        aria-disabled="true"
        aria-describedby="{{ $tipId }}"
        x-on:click.prevent
    >
        <x-ui.icon name="lock-closed" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
        <span class="pcd-btn__label">{{ $label }}</span>
    </button>
    @component('filament.physio.pages.partials.analytics-info-tip', [
        'tipId' => $tipId,
        'trigger' => false,
    ])
        {{ $reason }}
    @endcomponent
</span>
