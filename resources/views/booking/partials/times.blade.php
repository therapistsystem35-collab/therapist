{{-- The times for the picked day. Rendered with the page and on its own by /times when a day is
     picked. Needs: $slug, $date, $dateCarbon, $grouped, $duration, $zoneLabel, $nextDate, $calendar.
     Optional: $selectedTime (H:i) marks the time already in the session as picked. --}}
<section class="tlb-times scroll-mt-4" aria-labelledby="times-title" data-times>
    @if ($dateCarbon)
        <h2 id="times-title" class="mt-0 mb-1 text-lg font-bold">{{ __('booking.time.available_on', ['date' => \App\Domains\Booking\Support\BookingPatientDate::day($dateCarbon)]) }}</h2>
        {{-- Two facts, two lines: the session length, then the zone. --}}
        <p class="mt-0 mb-4 text-sm text-tl-muted">
            <span class="block">{{ __('booking.time.session', ['minutes' => __('booking.minutes', ['count' => $duration])]) }}</span>
            <span class="block">{{ __('booking.zone_hint', ['zone' => $zoneLabel]) }}</span>
        </p>
    @else
        <h2 id="times-title" class="mt-0 mb-1 text-lg font-bold">{{ __('booking.time.available_title') }}</h2>
    @endif

    @php($any = collect($grouped)->flatten(1)->isNotEmpty())

    @if (! $any)
        <div class="tlb-alert tlb-alert--warn mt-2" role="status">
            <p class="m-0 font-semibold">{{ $dateCarbon ? __('booking.time.no_slots') : __('booking.time.no_slots_month') }}</p>
            @if ($nextDate)
                <p class="mt-3 mb-0"><a class="tlb-btn tlb-btn--secondary" href="{{ route('booking.public.time', ['slug' => $slug, 'date' => $nextDate['date'], 'month' => $nextDate['month']]) }}" data-next-day="{{ $nextDate['date'] }}">{{ __('booking.time.next_day', ['date' => \App\Domains\Booking\Support\BookingPatientDate::day($nextDate['carbon'])]) }}</a></p>
            @endif
        </div>
    @else
        <form method="post" action="{{ route('booking.public.time.choose', ['slug' => $slug]) }}" class="tlb-form">
            @csrf
            <input type="hidden" name="date" value="{{ $date }}">
            @foreach (['morning', 'afternoon', 'evening'] as $part)
                @if (! empty($grouped[$part]))
                    <fieldset class="m-0 mb-4 border-0 p-0">
                        <legend class="mb-2 p-0 text-[0.95rem] font-semibold text-tl-muted">{{ __('booking.time.'.$part) }}</legend>
                        <div class="tlb-chips">
                            @foreach ($grouped[$part] as $slot)
                                <label class="tlb-chip">
                                    <input type="radio" data-slot name="time" value="{{ $slot->startTime }}" required @checked($slot->startTime === ($selectedTime ?? null))>
                                    <span>{{ \App\Domains\Booking\Support\BookingPatientDate::time($slot->startTime) }}</span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endif
            @endforeach

            <div class="tlb-actionbar tlb-continue">
                <button type="submit" class="tlb-btn tlb-btn--primary">{{ __('booking.continue') }}</button>
            </div>
        </form>
    @endif
</section>
