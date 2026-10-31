@extends('booking.layout')

@section('title', __('booking.taken.title'))

@section('content')
    <div class="w-full">
        <h1 class="mt-0 mb-2 text-[clamp(1.375rem,6vw,1.75rem)] text-balance leading-tight font-bold">{{ __('booking.taken.title') }}</h1>

        @if (count($slots) > 0)
            <p class="mt-0 mb-2 text-tl-muted">{{ __('booking.taken.lead') }}</p>
            {{-- The same two facts as the times step: the session length, then the zone. --}}
            <p class="mt-0 mb-5 text-sm text-tl-muted" data-taken-facts>
                <span class="block">{{ __('booking.time.session', ['minutes' => __('booking.minutes', ['count' => $duration])]) }}</span>
                <span class="block">{{ __('booking.zone_hint', ['zone' => $zoneLabel]) }}</span>
            </p>
            <form method="post" action="{{ route('booking.public.time.choose', ['slug' => $slug]) }}" class="tlb-form">
                @csrf
                {{-- The asked day first, nearest time first, then the next days. --}}
                @foreach (collect($slots)->groupBy('date') as $date => $daySlots)
                    <fieldset class="m-0 mb-4 border-0 p-0">
                        <legend class="mb-2 p-0 text-[0.95rem] font-semibold text-tl-muted">{{ \App\Domains\Booking\Support\BookingPatientDate::day(\Carbon\CarbonImmutable::parse($date)) }}</legend>
                        <div class="tlb-chips">
                            @foreach ($daySlots as $slot)
                                <label class="tlb-chip">
                                    <input type="radio" data-slot name="slot" value="{{ $slot->date }}|{{ $slot->startTime }}" required>
                                    <span>{{ \App\Domains\Booking\Support\BookingPatientDate::time($slot->startTime) }}</span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach
                <div class="tlb-actionbar">
                    <button type="submit" class="tlb-btn tlb-btn--primary">{{ __('booking.continue') }}</button>
                </div>
            </form>
        @else
            <p class="mt-0 mb-5 text-tl-muted">{{ __('booking.taken.none') }}</p>
            @if (($clinicPhone ?? '') !== '')
                @include('booking.partials.phone-button', ['clinicPhone' => $clinicPhone, 'quiet' => true])
            @endif
        @endif

        <p class="mt-5 mb-0"><a class="tlb-btn tlb-btn--secondary" href="{{ route('booking.public.time', ['slug' => $slug]) }}">{{ __('booking.taken.pick_other_day') }}</a></p>
    </div>
@endsection
