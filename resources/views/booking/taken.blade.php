@extends('booking.layout')

@section('title', __('booking.taken.title'))

@section('content')
    <h1 class="bk-title">{{ __('booking.taken.title') }}</h1>

    @if (count($slots) > 0)
        <p class="bk-lead">{{ __('booking.taken.lead') }}</p>
        <form method="post" action="{{ route('booking.public.time.choose', ['slug' => $slug]) }}">
            @csrf
            <div class="bk-slots">
                @foreach ($slots as $slot)
                    <button type="submit" name="slot" value="{{ $slot->date }}|{{ $slot->startTime }}" class="bk-slot">
                        {{ \Carbon\CarbonImmutable::createFromFormat('H:i', $slot->startTime)->translatedFormat('g:i A') }}
                    </button>
                @endforeach
            </div>
        </form>
    @else
        <p class="bk-lead">{{ __('booking.taken.none') }}</p>
    @endif

    <p><a class="bk-button" href="{{ route('booking.public.time', ['slug' => $slug]) }}">{{ __('booking.taken.pick_other_day') }}</a></p>
@endsection
