{{-- Month calendar, Monday first. Open days are links (they work without JavaScript); the script
     loads the times for a day in place. Needs: $calendar, $slug. --}}
<section aria-labelledby="calendar-title">
    <h2 id="calendar-title" class="mt-0 mb-3 text-lg font-bold">{{ __('booking.time.choose_date') }}</h2>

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

    <table class="w-full table-fixed border-collapse text-center" role="grid" aria-labelledby="calendar-title">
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
                        <td class="p-0.5">
                            @if (! $day['inMonth'])
                                <span class="tlb-day" aria-hidden="true"></span>
                            @elseif ($day['open'])
                                <a class="tlb-day tlb-day--open @if ($day['today']) tlb-day--today @endif"
                                   href="{{ route('booking.public.time', ['slug' => $slug, 'date' => $day['date'], 'month' => $calendar['month']]) }}"
                                   aria-pressed="{{ $day['selected'] ? 'true' : 'false' }}"
                                   aria-label="{{ $day['label'] }}"
                                   data-cal-day="{{ $day['date'] }}">{{ $day['day'] }}</a>
                            @else
                                <span class="tlb-day tlb-day--off @if ($day['today']) tlb-day--today @endif" aria-disabled="true" aria-label="{{ $day['label'] }}" data-day-off="{{ $day['date'] }}">{{ $day['day'] }}</span>
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="mt-2 mb-0 flex items-center gap-2 text-xs text-tl-muted"><span class="inline-block size-3 rounded-[4px] bg-tl-tint" aria-hidden="true"></span>{{ __('booking.time.legend_open') }}</p>
</section>
