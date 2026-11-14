{{--
    Full-page lock for a plan feature (first used by Reminders). Generic so any Physio page can
    show it in place of its content: the page passes only copy and the upgrade link, never data.
    Styles: public/css/filament/Physio/feature-lock-screen.css (prefix tl-feature-lock), added to a
    page through PhysioStyleRegistry.

    @include('filament.physio.partials.feature-lock-screen', [
        'title' => string,
        'body' => string,
        'planName' => ?string,   // the plan that unlocks it; null shows no plan badge
        'buttonLabel' => string,
        'buttonUrl' => string,   // the Subscription page
        'footnote' => ?string,
    ])
--}}
@php
    $planName = filled($planName ?? null) ? (string) $planName : null;
    $footnote = filled($footnote ?? null) ? (string) $footnote : null;
@endphp

<section class="tl-feature-lock" aria-labelledby="tl-feature-lock-title">
    <div class="tl-feature-lock__card">
        <span class="tl-feature-lock__icon-wrap" aria-hidden="true">
            <x-ui.icon name="lock-closed" class="tl-feature-lock__icon" />
        </span>

        @if ($planName !== null)
            <p class="tl-feature-lock__badge">{{ $planName }} plan</p>
        @endif

        <h2 id="tl-feature-lock-title" class="tl-feature-lock__title">{{ $title }}</h2>
        <p class="tl-feature-lock__body">{{ $body }}</p>

        <a href="{{ $buttonUrl }}" class="tl-feature-lock__button">
            <span>{{ $buttonLabel }}</span>
            <x-ui.icon name="chevron-right" class="tl-feature-lock__button-icon" />
        </a>

        @if ($footnote !== null)
            <p class="tl-feature-lock__footnote">{{ $footnote }}</p>
        @endif
    </div>
</section>
