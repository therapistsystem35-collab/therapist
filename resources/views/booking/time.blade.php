@extends('booking.layout')

@section('title', __('booking.time.title'))

@section('content')
    <a class="bk-back" href="{{ route('booking.public.'.($multipleLocations ? 'location' : 'landing'), ['slug' => $slug]) }}">{{ __('booking.back') }}</a>
    <h1 class="bk-title">{{ __('booking.time.title') }}</h1>
    <p class="bk-muted">
        {{ __('booking.time.location', ['name' => $location->name]) }}
        @if ($multipleLocations)
            · <a class="bk-link" href="{{ route('booking.public.location', ['slug' => $slug]) }}">{{ __('booking.time.change_location') }}</a>
        @endif
    </p>

    @include('booking.partials.errors')

    @if (! $hasAny)
        <div class="bk-card">
            <p><strong>{{ __('booking.time.no_days') }}</strong></p>
            <p>{{ __('booking.time.no_days_next') }}</p>
            @if ($clinicPhone !== '')
                <p><a class="bk-link" href="tel:{{ preg_replace('/[^+\d]/', '', $clinicPhone) }}">{{ __('booking.call_clinic', ['phone' => $clinicPhone]) }}</a></p>
            @endif
        </div>
    @else
        <h2 class="bk-h2">{{ __('booking.time.day') }}</h2>
        <ul class="bk-days" role="list">
            @foreach ($days as $day)
                <li>
                    @if ($day['available'])
                        <a class="bk-day @if ($day['date'] === $date) bk-day--on @endif" href="{{ route('booking.public.time', ['slug' => $slug, 'date' => $day['date']]) }}" @if ($day['date'] === $date) aria-current="date" @endif>
                            <span class="bk-day__name">{{ $day['carbon']->translatedFormat('D') }}</span>
                            <span class="bk-day__num">{{ $day['carbon']->translatedFormat('j') }}</span>
                            <span class="bk-day__month">{{ $day['carbon']->translatedFormat('M') }}</span>
                        </a>
                    @else
                        <span class="bk-day bk-day--off" aria-disabled="true">
                            <span class="bk-day__name">{{ $day['carbon']->translatedFormat('D') }}</span>
                            <span class="bk-day__num">{{ $day['carbon']->translatedFormat('j') }}</span>
                            <span class="bk-day__month">{{ $day['carbon']->translatedFormat('M') }}</span>
                        </span>
                    @endif
                </li>
            @endforeach
        </ul>

        @if ($dateCarbon)
            <h2 class="bk-h2">{{ $dateCarbon->translatedFormat('l j F') }}</h2>
            <p class="bk-muted">
                {{ __('booking.time.session', ['minutes' => __('booking.minutes', ['count' => $duration])]) }}
                @if ($zoneLabel) · {{ __('booking.zone_hint', ['zone' => $zoneLabel]) }} @endif
            </p>
        @endif

        @php($any = collect($grouped)->flatten(1)->isNotEmpty())
        @if (! $any)
            <p>{{ __('booking.time.no_slots') }}</p>
        @endif

        <form method="post" action="{{ route('booking.public.time.choose', ['slug' => $slug]) }}">
            @csrf
            <input type="hidden" name="date" value="{{ $date }}">
            @foreach (['morning', 'afternoon', 'evening'] as $part)
                @if (! empty($grouped[$part]))
                    <h3 class="bk-h3">{{ __('booking.time.'.$part) }}</h3>
                    <div class="bk-slots">
                        @foreach ($grouped[$part] as $slot)
                            <button type="submit" name="time" value="{{ $slot->startTime }}" class="bk-slot">{{ \Carbon\CarbonImmutable::createFromFormat('H:i', $slot->startTime)->translatedFormat('g:i A') }}</button>
                        @endforeach
                    </div>
                @endif
            @endforeach
        </form>
    @endif
@endsection
