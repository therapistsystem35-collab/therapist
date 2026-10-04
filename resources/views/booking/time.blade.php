@extends('booking.layout')

@section('title', __('booking.time.title'))

@section('content')
    <a class="my-1 inline-flex min-h-8 items-center text-tl-blue no-underline before:me-1 before:content-['‹'] rtl:before:content-['›']" href="{{ route('booking.public.'.($multipleLocations ? 'location' : 'landing'), ['slug' => $slug]) }}">{{ __('booking.back') }}</a>
    <h1 class="mt-2 mb-2 text-2xl leading-tight font-bold">{{ __('booking.time.title') }}</h1>
    <p class="my-1 text-tl-muted">
        {{ __('booking.time.location', ['name' => $location->name]) }}
        @if ($multipleLocations)
            · <a class="text-tl-blue underline" href="{{ route('booking.public.location', ['slug' => $slug]) }}">{{ __('booking.time.change_location') }}</a>
        @endif
    </p>

    @include('booking.partials.errors')

    @if (! $hasAny)
        <div class="my-3 rounded-2xl border border-tl-line bg-white p-4 [&_p]:my-1">
            <p><strong>{{ __('booking.time.no_days') }}</strong></p>
            <p>{{ __('booking.time.no_days_next') }}</p>
            @if ($clinicPhone !== '')
                <p><a class="text-tl-blue underline" href="tel:{{ preg_replace('/[^+\d]/', '', $clinicPhone) }}">{{ __('booking.call_clinic', ['phone' => $clinicPhone]) }}</a></p>
            @endif
        </div>
    @else
        <h2 class="mt-6 mb-2 text-lg font-bold">{{ __('booking.time.day') }}</h2>
        <ul class="m-0 grid list-none auto-cols-[62px] grid-flow-col snap-x snap-proximity gap-2 overflow-x-auto p-0 pb-1" role="list">
            @foreach ($days as $day)
                <li>
                    @if ($day['available'])
                        <a data-day="{{ $day['date'] === $date ? 'on' : 'open' }}" class="flex min-h-[76px] flex-col items-center justify-center rounded-xl border px-0 py-1.5 no-underline snap-start @if ($day['date'] === $date) border-tl-blue bg-tl-blue text-white @else border-tl-line bg-white text-inherit @endif" href="{{ route('booking.public.time', ['slug' => $slug, 'date' => $day['date']]) }}" @if ($day['date'] === $date) aria-current="date" @endif>
                            <span class="text-xs @if ($day['date'] === $date) text-white @else text-tl-muted @endif">{{ $day['carbon']->translatedFormat('D') }}</span>
                            <span class="text-xl font-bold">{{ $day['carbon']->translatedFormat('j') }}</span>
                            <span class="text-xs @if ($day['date'] === $date) text-white @else text-tl-muted @endif">{{ $day['carbon']->translatedFormat('M') }}</span>
                        </a>
                    @else
                        <span data-day="off" class="flex min-h-[76px] flex-col items-center justify-center rounded-xl border px-0 py-1.5 no-underline snap-start border-tl-line bg-white text-inherit opacity-35" aria-disabled="true">
                            <span class="text-xs text-tl-muted">{{ $day['carbon']->translatedFormat('D') }}</span>
                            <span class="text-xl font-bold">{{ $day['carbon']->translatedFormat('j') }}</span>
                            <span class="text-xs text-tl-muted">{{ $day['carbon']->translatedFormat('M') }}</span>
                        </span>
                    @endif
                </li>
            @endforeach
        </ul>

        @if ($dateCarbon)
            <h2 class="mt-6 mb-2 text-lg font-bold">{{ $dateCarbon->translatedFormat('l j F') }}</h2>
            <p class="my-1 text-tl-muted">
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
                    <h3 class="mt-4 mb-1.5 text-[0.95rem] font-semibold text-tl-muted">{{ __('booking.time.'.$part) }}</h3>
                    <div class="mt-2 mb-4 grid grid-cols-[repeat(auto-fill,minmax(96px,1fr))] gap-2">
                        @foreach ($grouped[$part] as $slot)
                            <button type="submit" data-slot name="time" value="{{ $slot->startTime }}" class="min-h-12 cursor-pointer rounded-xl border border-tl-blue bg-white font-bold text-tl-blue hover:bg-tl-blue hover:text-white focus-visible:bg-tl-blue focus-visible:text-white">{{ \Carbon\CarbonImmutable::createFromFormat('H:i', $slot->startTime)->translatedFormat('g:i A') }}</button>
                        @endforeach
                    </div>
                @endif
            @endforeach
        </form>
    @endif
@endsection
