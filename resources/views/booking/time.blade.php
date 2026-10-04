@extends('booking.layout')

@section('title', __('booking.time.title'))

@section('content')
    @include('booking.partials.progress', ['title' => __('booking.time.title')])

    <p class="mt-0 mb-5 text-tl-muted">
        {{ __('booking.time.location', ['name' => $location->name]) }}
        @if ($multipleLocations)
            · <a class="tlb-link" href="{{ route('booking.public.location', ['slug' => $slug]) }}">{{ __('booking.time.change_location') }}</a>
        @endif
    </p>

    @include('booking.partials.errors')

    @if (! $hasAny)
        @include('booking.partials.status-page', [
            'icon' => 'clock',
            'title' => __('booking.time.no_days'),
            'lead' => __('booking.time.no_days_next'),
            'clinicPhone' => $clinicPhone,
        ])
    @else
        <div class="grid gap-8 lg:grid-cols-[minmax(0,22rem)_minmax(0,1fr)]" data-booking-calendar data-times-url="{{ route('booking.public.times', ['slug' => $slug]) }}">
            @include('booking.partials.calendar')
            <div data-times-slot>
                @include('booking.partials.times')
            </div>
        </div>
    @endif
@endsection
