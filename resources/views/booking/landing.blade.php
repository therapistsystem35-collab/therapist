@extends('booking.layout')

@section('title', __('booking.landing.title', ['name' => $therapistName]))

@section('content')
    @include('booking.partials.errors')

    @if (count($locations) === 0)
        @include('booking.partials.status-page', [
            'icon' => 'clock',
            'title' => __('booking.landing.no_locations'),
            'lead' => __('booking.landing.no_locations_next'),
            'clinicPhone' => $clinicPhone,
        ])
    @else
        <div class="mx-auto max-w-2xl">
            <h1 class="mt-0 mb-1 text-center text-2xl leading-tight font-bold sm:text-[1.75rem]">{{ __('booking.landing.who') }}</h1>
            <p class="mt-0 mb-6 text-center text-tl-muted">{{ __('booking.landing.lead') }}</p>

            @if ($nextAvailable)
                <p class="mx-auto mt-0 mb-6 flex w-fit items-center gap-2 rounded-full bg-tl-pale-green px-4 py-1.5 text-sm font-semibold text-tl-green-dark" data-next-available>
                    <x-heroicon-o-calendar-days class="size-4 flex-none" aria-hidden="true" />
                    <span>{{ __('booking.landing.next_available', ['day' => $nextAvailable['date']->translatedFormat('l j F'), 'time' => \Carbon\CarbonImmutable::createFromFormat('H:i', $nextAvailable['time'])->translatedFormat('g:i A')]) }}</span>
                </p>
            @endif

            <form method="post" action="{{ route('booking.public.type', ['slug' => $slug]) }}" class="grid gap-4 sm:grid-cols-2">
                @csrf
                <button type="submit" name="patient_type" value="new" data-chosen="{{ $chosen?->value === 'new' ? 'true' : 'false' }}" class="tlb-choice min-h-44 flex-col items-center justify-center gap-2 p-6 text-center @if ($chosen?->value === 'new') border-tl-blue bg-tl-tint @endif">
                    <span class="flex size-14 items-center justify-center rounded-full bg-tl-tint text-tl-blue" aria-hidden="true"><x-heroicon-o-user-plus class="size-7" /></span>
                    <span class="text-lg font-bold">{{ __('booking.landing.new') }}</span>
                    <span class="text-[0.95rem] text-tl-muted">{{ __('booking.landing.new_hint') }}</span>
                </button>
                <button type="submit" name="patient_type" value="returning" data-chosen="{{ $chosen?->value === 'returning' ? 'true' : 'false' }}" class="tlb-choice min-h-44 flex-col items-center justify-center gap-2 p-6 text-center @if ($chosen?->value === 'returning') border-tl-blue bg-tl-tint @endif">
                    <span class="flex size-14 items-center justify-center rounded-full bg-tl-tint text-tl-blue" aria-hidden="true"><x-heroicon-o-user-circle class="size-7" /></span>
                    <span class="text-lg font-bold">{{ __('booking.landing.returning') }}</span>
                    <span class="text-[0.95rem] text-tl-muted">{{ __('booking.landing.returning_hint') }}</span>
                </button>
            </form>
        </div>
    @endif
@endsection
