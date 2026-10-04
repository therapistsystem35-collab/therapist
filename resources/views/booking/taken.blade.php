@extends('booking.layout')

@section('title', __('booking.taken.title'))

@section('content')
    <h1 class="mt-2 mb-2 text-2xl leading-tight font-bold">{{ __('booking.taken.title') }}</h1>

    @if (count($slots) > 0)
        <p class="mb-4 text-tl-muted">{{ __('booking.taken.lead') }}</p>
        <form method="post" action="{{ route('booking.public.time.choose', ['slug' => $slug]) }}">
            @csrf
            <div class="mt-2 mb-4 grid grid-cols-[repeat(auto-fill,minmax(96px,1fr))] gap-2">
                @foreach ($slots as $slot)
                    <button type="submit" data-slot name="slot" value="{{ $slot->date }}|{{ $slot->startTime }}" class="min-h-12 cursor-pointer rounded-xl border border-tl-blue bg-white font-bold text-tl-blue hover:bg-tl-blue hover:text-white focus-visible:bg-tl-blue focus-visible:text-white">
                        {{ \Carbon\CarbonImmutable::createFromFormat('H:i', $slot->startTime)->translatedFormat('g:i A') }}
                    </button>
                @endforeach
            </div>
        </form>
    @else
        <p class="mb-4 text-tl-muted">{{ __('booking.taken.none') }}</p>
    @endif

    <p><a class="inline-flex min-h-12 cursor-pointer items-center justify-center rounded-xl border-2 px-5 py-2.5 font-bold no-underline border-tl-blue bg-white text-tl-blue transition-colors hover:bg-tl-blue/10 disabled:cursor-not-allowed disabled:opacity-50" href="{{ route('booking.public.time', ['slug' => $slug]) }}">{{ __('booking.taken.pick_other_day') }}</a></p>
@endsection
