@extends('booking.layout')

@section('title', __('booking.taken.title'))

@section('content')
    <div class="mx-auto max-w-xl">
        <h1 class="mt-0 mb-2 text-2xl leading-tight font-bold">{{ __('booking.taken.title') }}</h1>

        @if (count($slots) > 0)
            <p class="mt-0 mb-5 text-tl-muted">{{ __('booking.taken.lead') }}</p>
            <form method="post" action="{{ route('booking.public.time.choose', ['slug' => $slug]) }}">
                @csrf
                <div class="grid grid-cols-[repeat(auto-fill,minmax(5.5rem,1fr))] gap-2">
                    @foreach ($slots as $slot)
                        <label class="tlb-chip">
                            <input type="radio" data-slot name="slot" value="{{ $slot->date }}|{{ $slot->startTime }}" required>
                            <span>{{ \Carbon\CarbonImmutable::createFromFormat('H:i', $slot->startTime)->translatedFormat('g:i A') }}</span>
                        </label>
                    @endforeach
                </div>
                <div class="mt-8">
                    <button type="submit" class="tlb-btn tlb-btn--primary">{{ __('booking.continue') }}</button>
                </div>
            </form>
        @else
            <p class="mt-0 mb-5 text-tl-muted">{{ __('booking.taken.none') }}</p>
        @endif

        <p class="mt-5 mb-0"><a class="tlb-btn tlb-btn--secondary" href="{{ route('booking.public.time', ['slug' => $slug]) }}">{{ __('booking.taken.pick_other_day') }}</a></p>
    </div>
@endsection
