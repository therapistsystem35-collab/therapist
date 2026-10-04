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
        <div class="w-full">
            <h1 class="mt-0 mb-1 text-center text-[clamp(1.375rem,6vw,1.75rem)] text-balance leading-tight font-bold">{{ __('booking.landing.who') }}</h1>
            <p class="mt-0 mb-6 text-center text-tl-muted">{{ __('booking.landing.lead') }}</p>

            @if ($nextAvailable)
                <p class="mx-auto mt-0 mb-6 flex w-fit items-center gap-2 rounded-full bg-tl-pale-green px-4 py-1.5 text-sm font-semibold text-tl-green-dark" data-next-available>
                    <x-heroicon-o-calendar-days class="size-4 flex-none" aria-hidden="true" />
                    <span>{{ __('booking.landing.next_available', ['day' => $nextAvailable['date']->translatedFormat('l j F'), 'time' => \Carbon\CarbonImmutable::createFromFormat('H:i', $nextAvailable['time'])->translatedFormat('g:i A')]) }}</span>
                </p>
            @endif

            <form method="post" action="{{ route('booking.public.type', ['slug' => $slug]) }}" class="grid gap-3 min-[600px]:grid-cols-2 min-[600px]:gap-4">
                @csrf
                <button type="submit" name="patient_type" value="new" data-chosen="{{ $chosen?->value === 'new' ? 'true' : 'false' }}" class="tlb-choice min-h-28 items-center gap-4 p-4 text-start min-[600px]:min-h-44 min-[600px]:flex-col min-[600px]:justify-center min-[600px]:gap-2 min-[600px]:p-6 min-[600px]:text-center @if ($chosen?->value === 'new') border-tl-blue bg-tl-tint @endif">
                    <span class="flex size-14 flex-none items-center justify-center rounded-full bg-tl-tint text-tl-blue" aria-hidden="true"><x-heroicon-o-user-plus class="size-7" /></span>
                    <span class="flex min-w-0 flex-col gap-1"><span class="text-lg font-bold">{{ __('booking.landing.new') }}</span>
                    <span class="text-[0.95rem] text-tl-muted">{{ __('booking.landing.new_hint') }}</span></span>
                </button>
                <button type="submit" name="patient_type" value="returning" data-chosen="{{ $chosen?->value === 'returning' ? 'true' : 'false' }}" class="tlb-choice min-h-28 items-center gap-4 p-4 text-start min-[600px]:min-h-44 min-[600px]:flex-col min-[600px]:justify-center min-[600px]:gap-2 min-[600px]:p-6 min-[600px]:text-center @if ($chosen?->value === 'returning') border-tl-blue bg-tl-tint @endif">
                    <span class="flex size-14 flex-none items-center justify-center rounded-full bg-tl-tint text-tl-blue" aria-hidden="true"><x-heroicon-o-user-circle class="size-7" /></span>
                    <span class="flex min-w-0 flex-col gap-1"><span class="text-lg font-bold">{{ __('booking.landing.returning') }}</span>
                    <span class="text-[0.95rem] text-tl-muted">{{ __('booking.landing.returning_hint') }}</span></span>
                </button>
            </form>
        </div>
    @endif
@endsection
