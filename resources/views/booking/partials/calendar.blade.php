{{-- Month calendar, Monday first. Open days are links (they work without JavaScript); the script
     loads the times for a day in place. Needs: $calendar, $slug. --}}
{{-- No heading of its own: the step title above already says "Pick a day and time". --}}
<section aria-label="{{ __('booking.time.choose_date') }}">

    <div class="mb-3 flex items-center justify-between gap-2">
        @if ($calendar['prev'])
            <a class="tlb-cal__nav" href="{{ route('booking.public.time', ['slug' => $slug, 'month' => $calendar['prev']]) }}" aria-label="{{ __('booking.time.prev_month') }}" data-cal-prev>
                <x-heroicon-o-chevron-left class="size-5 rtl:rotate-180" aria-hidden="true" />
            </a>
        @else
            <span class="tlb-cal__nav" aria-disabled="true" aria-label="{{ __('booking.time.prev_month') }}" role="link" data-cal-prev><x-heroicon-o-chevron-left class="size-5 rtl:rotate-180" aria-hidden="true" /></span>
        @endif

        <p class="m-0 text-base font-bold" aria-live="polite" data-cal-month="{{ $calendar['month'] }}">{{ $calendar['label'] }}</p>

        @if ($calendar['next'])
            <a class="tlb-cal__nav" href="{{ route('booking.public.time', ['slug' => $slug, 'month' => $calendar['next']]) }}" aria-label="{{ __('booking.time.next_month') }}" data-cal-next>
                <x-heroicon-o-chevron-right class="size-5 rtl:rotate-180" aria-hidden="true" />
            </a>
        @else
            <span class="tlb-cal__nav" aria-disabled="true" aria-label="{{ __('booking.time.next_month') }}" role="link" data-cal-next><x-heroicon-o-chevron-right class="size-5 rtl:rotate-180" aria-hidden="true" /></span>
        @endif
    </div>

    {{-- A plain table of links: they work as links without the script. With it the month is one tab stop and
         the arrow keys move between open days (booking-public.js), which then names the hint as the table's description. Under 360px the table
         reaches a little into the page gutters, so each day is at least 44px wide (booking-public.css). --}}
    <p id="cal-keys-hint" hidden>{{ __('booking.time.keys_hint') }}</p>
    <table class="tlb-cal-grid table-fixed border-separate border-spacing-x-0 border-spacing-y-1 text-center" aria-label="{{ $calendar['label'] }}" data-cal-grid data-keys-hint="cal-keys-hint">
        <thead>
            <tr>
                @foreach ($calendar['weekdays'] as $weekday)
                    <th scope="col" class="pb-1.5 text-xs font-semibold text-tl-muted">{{ $weekday }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($calendar['weeks'] as $week)
                <tr>
                    @foreach ($week as $day)
                        <td class="p-0">
                            @if (! $day['inMonth'])
                                <span class="tlb-day" aria-hidden="true"></span>
                            @elseif ($day['open'])
                                <a class="tlb-day tlb-day--open @if ($day['today']) tlb-day--today @endif"
                                   href="{{ route('booking.public.time', ['slug' => $slug, 'date' => $day['date'], 'month' => $calendar['month']]) }}"
                                   @if ($day['selected']) aria-current="true" @endif
                                   aria-label="{{ $day['label'] }}"
                                   data-cal-day="{{ $day['date'] }}">{{ $day['day'] }}</a>
                            @elseif ($day['beyond'])
                                <span class="tlb-day tlb-day--beyond" data-day-beyond="{{ $day['date'] }}">{{ $day['day'] }}<span class="sr-only">, {{ __('booking.time.day_beyond') }}</span></span>
                            @else
                                <span class="tlb-day tlb-day--off @if ($day['past']) tlb-day--past @endif @if ($day['today']) tlb-day--today @endif" data-day-off="{{ $day['date'] }}">{{ $day['day'] }}<span class="sr-only">, {{ __('booking.time.day_closed') }}</span></span>
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
    {{-- Manrope's word space is narrow at 12px ("Days with free times" read as one word): a little extra
         word spacing, and more room between the entries. --}}
    <p class="mt-2 mb-0 flex flex-wrap items-center gap-x-5 gap-y-1.5 text-xs leading-5 text-tl-muted [word-spacing:0.2em]" aria-hidden="true">
        {{-- Each swatch is a small day tile with a number, so it reads as a day and not as a checkbox. --}}
        <span class="inline-flex items-center gap-2"><span class="tlb-legend-day tlb-day--open">12</span>{{ __('booking.time.legend_open') }}</span>
        @if ($calendar['hasBeyond'])
            <span class="inline-flex items-center gap-2"><span class="tlb-legend-day tlb-day--beyond">28</span>{{ __('booking.time.legend_beyond') }}</span>
        @endif
        <span class="inline-flex items-center gap-2"><span class="inline-block size-1.5 rounded-full bg-tl-muted"></span>{{ __('booking.time.legend_today') }}</span>
    </p>
</section>
