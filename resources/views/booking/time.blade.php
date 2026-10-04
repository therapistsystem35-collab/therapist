@extends('booking.layout')

@section('title', __('booking.time.title'))

@section('content')
    @include('booking.partials.progress', ['title' => __('booking.time.title')])

    <p class="mt-0 mb-4 text-tl-muted">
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
        <h2 class="mt-0 mb-2 text-lg font-bold">{{ __('booking.time.day') }}</h2>
        <ul class="m-0 grid list-none auto-cols-[4.25rem] grid-flow-col snap-x snap-proximity gap-2 overflow-x-auto p-0 pb-2" role="list">
            @foreach ($days as $day)
                @php($isToday = $day['date'] === $today)
                @php($isSelected = $day['date'] === $date)
                <li>
                    @if ($day['available'])
                        <a data-day="{{ $isSelected ? 'on' : 'open' }}" class="flex min-h-[5.25rem] snap-start flex-col items-center justify-center rounded-xl border px-0 py-1.5 no-underline focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-tl-blue/55 @if ($isSelected) border-tl-blue bg-tl-blue text-white @else border-tl-line bg-white text-inherit hover:border-tl-blue @endif" href="{{ route('booking.public.time', ['slug' => $slug, 'date' => $day['date']]) }}" @if ($isSelected) aria-current="date" @endif>
                            <span class="text-xs @if ($isSelected) text-white @else text-tl-muted @endif">{{ $day['carbon']->translatedFormat('D') }}</span>
                            <span class="text-xl font-bold">{{ $day['carbon']->translatedFormat('j') }}</span>
                            <span class="text-xs @if ($isSelected) text-white @else text-tl-muted @endif">{{ $isToday ? __('booking.time.today') : $day['carbon']->translatedFormat('M') }}</span>
                        </a>
                    @else
                        <span data-day="off" class="flex min-h-[5.25rem] snap-start flex-col items-center justify-center rounded-xl border border-dashed border-tl-line bg-tl-canvas px-0 py-1.5 text-tl-muted opacity-60" aria-disabled="true">
                            <span class="text-xs">{{ $day['carbon']->translatedFormat('D') }}</span>
                            <span class="text-xl font-bold">{{ $day['carbon']->translatedFormat('j') }}</span>
                            <span class="text-xs">{{ $isToday ? __('booking.time.today') : $day['carbon']->translatedFormat('M') }}</span>
                        </span>
                    @endif
                </li>
            @endforeach
        </ul>

        @if ($dateCarbon)
            <h2 class="mt-6 mb-1 text-lg font-bold">{{ $dateCarbon->translatedFormat('l j F') }}</h2>
            <p class="m-0 text-sm text-tl-muted">
                {{ __('booking.time.session', ['minutes' => __('booking.minutes', ['count' => $duration])]) }}
                · {{ __('booking.zone_hint', ['zone' => $zoneLabel]) }}
            </p>
        @endif

        @php($any = collect($grouped)->flatten(1)->isNotEmpty())

        @if (! $any)
            <div class="tlb-alert tlb-alert--warn mt-4" role="status">
                <p class="m-0 font-semibold">{{ __('booking.time.no_slots') }}</p>
                @if ($nextDate)
                    <p class="mt-3 mb-0"><a class="tlb-btn tlb-btn--secondary" href="{{ route('booking.public.time', ['slug' => $slug, 'date' => $nextDate['date']]) }}">{{ __('booking.time.next_day', ['date' => $nextDate['carbon']->translatedFormat('l j F')]) }}</a></p>
                @endif
            </div>
        @else
            <form method="post" action="{{ route('booking.public.time.choose', ['slug' => $slug]) }}">
                @csrf
                <input type="hidden" name="date" value="{{ $date }}">
                @foreach (['morning', 'afternoon', 'evening'] as $part)
                    @if (! empty($grouped[$part]))
                        <fieldset class="m-0 mt-5 border-0 p-0">
                            <legend class="mb-2 p-0 text-[0.95rem] font-semibold text-tl-muted">{{ __('booking.time.'.$part) }}</legend>
                            <div class="grid grid-cols-[repeat(auto-fill,minmax(5.5rem,1fr))] gap-2">
                                @foreach ($grouped[$part] as $slot)
                                    <label class="tlb-chip">
                                        <input type="radio" data-slot name="time" value="{{ $slot->startTime }}" required>
                                        <span>{{ \Carbon\CarbonImmutable::createFromFormat('H:i', $slot->startTime)->translatedFormat('g:i A') }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    @endif
                @endforeach

                <div class="mt-8">
                    <button type="submit" class="tlb-btn tlb-btn--primary">{{ __('booking.continue') }}</button>
                </div>
            </form>
        @endif
    @endif
@endsection
