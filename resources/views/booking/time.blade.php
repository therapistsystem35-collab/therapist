@extends('booking.layout')

@section('title', __('booking.time.title'))

@section('content')
    @include('booking.partials.progress', ['title' => __('booking.time.title')])

    @include('booking.partials.errors')

    @if (! $hasAny)
        @include('booking.partials.status-page', [
            'icon' => 'clock',
            'title' => __('booking.time.no_days'),
            'lead' => __('booking.time.no_days_next'),
            'clinicPhone' => $clinicPhone,
        ])
    @else
        <div class="grid gap-8" data-booking-calendar data-times-url="{{ route('booking.public.times', ['slug' => $slug]) }}">
            @include('booking.partials.calendar')
            {{-- The times are swapped in place when a day is picked. A live region that is replaced is never
                 read out, so this line stays and says what loaded (booking-public.js). --}}
            <p class="sr-only" role="status" aria-live="polite" data-times-status data-loading-label="{{ __('booking.time.loading') }}"></p>
            <div data-times-slot>
                @include('booking.partials.times')
            </div>
        </div>
    @endif
@endsection
