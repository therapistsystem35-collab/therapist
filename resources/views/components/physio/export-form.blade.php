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
])

<form method="POST" action="{{ route($route) }}" {{ $attributes->class(['inline' => $iconOnly]) }}>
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
        @if ($title) title="{{ $title }}" @endif
        @if ($ariaLabel) aria-label="{{ $ariaLabel }}" @endif
    >
        <x-dynamic-component :component="$iconComponent" :name="$icon" @class([
            'pcd-icon pcd-icon--sm',
            'appt-icon appt-icon--sm' => $iconOnly,
        ]) aria-hidden="true" />
        @unless ($iconOnly)
            <span class="pcd-btn__label">{{ $label }}</span>
        @endunless
    </button>
</form>
