@extends('booking.layout')

@section('title', __('booking.landing.title', ['name' => $therapist->fullName()]))

@section('content')
    <h1 class="mt-2 mb-2 text-2xl leading-tight font-bold">{{ __('booking.landing.title', ['name' => $therapist->fullName()]) }}</h1>
    <p class="mb-4 text-tl-muted">{{ __('booking.landing.lead') }}</p>

    @include('booking.partials.errors')

    @if (count($locations) === 0)
        <div class="my-3 rounded-2xl border border-tl-line bg-white p-4 [&_p]:my-1">
            <p><strong>{{ __('booking.landing.no_locations') }}</strong></p>
            <p>{{ __('booking.landing.no_locations_next') }}</p>
            @if (trim((string) $therapist->phone) !== '')
                <p><a class="text-tl-blue underline" href="tel:{{ preg_replace('/[^+\d]/', '', $therapist->phone) }}">{{ __('booking.call_clinic', ['phone' => $therapist->phone]) }}</a></p>
            @endif
        </div>
    @else
        <div class="my-3 rounded-2xl border border-tl-line bg-white p-4 [&_p]:my-1">
            @if ($single)
                <p class="text-[1.05rem]"><strong>{{ $single->name }}</strong></p>
                @if (trim((string) $single->address) !== '')
                    <p class="my-1 text-tl-muted">{{ $single->address }}</p>
                @endif
                @if ($directionsUrl)
                    <p><a class="text-tl-blue underline" href="{{ $directionsUrl }}" rel="noopener noreferrer" target="_blank">{{ __('booking.get_directions') }}</a></p>
                @endif
            @else
                <p class="text-[1.05rem]"><strong>{{ __('booking.landing.locations_count', ['count' => count($locations)]) }}</strong></p>
            @endif
        </div>

        <h2 class="mt-6 mb-2 text-lg font-bold">{{ __('booking.landing.who') }}</h2>
        <form method="post" action="{{ route('booking.public.type', ['slug' => $slug]) }}" class="grid gap-3 sm:grid-cols-2">
            @csrf
            <button type="submit" name="patient_type" value="new" data-chosen="{{ $chosen?->value === 'new' ? 'true' : 'false' }}" class="flex min-h-[72px] w-full cursor-pointer flex-col items-start gap-0.5 rounded-2xl border-2 bg-white px-4 py-3.5 text-start hover:border-tl-blue focus-visible:border-tl-blue @if ($chosen?->value === 'new') border-tl-blue @else border-tl-line @endif">
                <span class="text-[1.05rem] font-bold">{{ __('booking.landing.new') }}</span>
                <span class="text-[0.9rem] text-tl-muted">{{ __('booking.landing.new_hint') }}</span>
            </button>
            <button type="submit" name="patient_type" value="returning" data-chosen="{{ $chosen?->value === 'returning' ? 'true' : 'false' }}" class="flex min-h-[72px] w-full cursor-pointer flex-col items-start gap-0.5 rounded-2xl border-2 bg-white px-4 py-3.5 text-start hover:border-tl-blue focus-visible:border-tl-blue @if ($chosen?->value === 'returning') border-tl-blue @else border-tl-line @endif">
                <span class="text-[1.05rem] font-bold">{{ __('booking.landing.returning') }}</span>
                <span class="text-[0.9rem] text-tl-muted">{{ __('booking.landing.returning_hint') }}</span>
            </button>
        </form>
    @endif
@endsection
