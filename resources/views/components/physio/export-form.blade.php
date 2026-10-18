@props([
    'route',
    'fields' => [],
    'buttonClass' => 'pcd-btn pcd-btn--secondary pcd-btn--secondary-sky pcd-btn--section-edit',
    'icon' => 'download',
    'label' => 'Export',
    'title' => null,
    'ariaLabel' => null,
    'compact' => false,
    'iconOnly' => false,
    'iconComponent' => 'ui.icon',
    'queuedTitle' => null,
    'queuedBody' => "We'll add a Download notification to your bell menu when it's ready.",
])

@php
    $resolvedQueuedTitle = $queuedTitle ?? ($label.' queued');
@endphp

<form
    method="POST"
    action="{{ route($route) }}"
    {{ $attributes->class(['inline' => $iconOnly]) }}
    x-data="{ submitting: false }"
    x-on:submit.prevent="
        if (submitting) return;
        submitting = true;
        const queue = window.__theralinkQueueExportForm;
        if (typeof queue !== 'function') {
            $el.submit();
            return;
        }
        queue($el, {
            title: @js($resolvedQueuedTitle),
            body: @js($queuedBody),
        }).finally(() => { submitting = false; });
    "
>
    @csrf
    @foreach ($fields as $name => $value)
        @if (is_array($value))
            @foreach ($value as $item)
                <input type="hidden" name="{{ $name }}[]" value="{{ $item }}">
            @endforeach
        @elseif ($value !== null && $value !== '')
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endif
    @endforeach
    <button
        type="submit"
        class="{{ $buttonClass }}{{ $compact ? ' pcd-btn--compact' : '' }}"
        x-bind:disabled="submitting"
        @if ($title) title="{{ $title }}" @endif
        @if ($ariaLabel) aria-label="{{ $ariaLabel }}" @endif
    >
        <x-dynamic-component :component="$iconComponent" :name="$icon" @class([
            'pcd-icon pcd-icon--sm',
            'appt-icon appt-icon--sm' => $iconOnly,
        ]) aria-hidden="true" />
        @unless ($iconOnly)
            <span class="pcd-btn__label" x-text="submitting ? 'Queuing…' : @js($label)"></span>
        @endunless
    </button>
</form>
