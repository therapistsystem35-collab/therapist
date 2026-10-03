@extends('booking.layout')

@section('title', __('booking.landing.title', ['name' => $therapist->fullName()]))

@section('content')
    <h1 class="bk-title">{{ __('booking.landing.title', ['name' => $therapist->fullName()]) }}</h1>
    <p class="bk-lead">{{ __('booking.landing.lead') }}</p>

    @include('booking.partials.errors')

    @if (count($locations) === 0)
        <div class="bk-card">
            <p><strong>{{ __('booking.landing.no_locations') }}</strong></p>
            <p>{{ __('booking.landing.no_locations_next') }}</p>
            @if (trim((string) $therapist->phone) !== '')
                <p><a class="bk-link" href="tel:{{ preg_replace('/[^+\d]/', '', $therapist->phone) }}">{{ __('booking.call_clinic', ['phone' => $therapist->phone]) }}</a></p>
            @endif
        </div>
    @else
        <div class="bk-card">
            @if ($single)
                <p class="bk-place"><strong>{{ $single->name }}</strong></p>
                @if (trim((string) $single->address) !== '')
                    <p class="bk-muted">{{ $single->address }}</p>
                @endif
                @if ($directionsUrl)
                    <p><a class="bk-link" href="{{ $directionsUrl }}" rel="noopener noreferrer" target="_blank">{{ __('booking.get_directions') }}</a></p>
                @endif
            @else
                <p class="bk-place"><strong>{{ __('booking.landing.locations_count', ['count' => count($locations)]) }}</strong></p>
            @endif
        </div>

        <h2 class="bk-h2">{{ __('booking.landing.who') }}</h2>
        <form method="post" action="{{ route('booking.public.type', ['slug' => $slug]) }}" class="bk-choices">
            @csrf
            <button type="submit" name="patient_type" value="new" class="bk-choice @if ($chosen?->value === 'new') bk-choice--on @endif">
                <span class="bk-choice__title">{{ __('booking.landing.new') }}</span>
                <span class="bk-choice__hint">{{ __('booking.landing.new_hint') }}</span>
            </button>
            <button type="submit" name="patient_type" value="returning" class="bk-choice @if ($chosen?->value === 'returning') bk-choice--on @endif">
                <span class="bk-choice__title">{{ __('booking.landing.returning') }}</span>
                <span class="bk-choice__hint">{{ __('booking.landing.returning_hint') }}</span>
            </button>
        </form>
    @endif
@endsection
