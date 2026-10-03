@extends('booking.layout')

@section('title', __('booking.location.title'))

@section('content')
    <a class="bk-back" href="{{ route('booking.public.landing', ['slug' => $slug]) }}">{{ __('booking.back') }}</a>
    <h1 class="bk-title">{{ __('booking.location.title') }}</h1>

    @include('booking.partials.errors')

    <div class="bk-stack">
        @foreach ($rows as $row)
            @php($location = $row['location'])
            <form method="post" action="{{ route('booking.public.location.choose', ['slug' => $slug]) }}" class="bk-card @if ($row['nextDate'] === null) bk-card--disabled @endif">
                @csrf
                <input type="hidden" name="location_id" value="{{ $location->id }}">
                <p class="bk-place"><strong>{{ $location->name }}</strong></p>
                @if (trim((string) $location->address) !== '')
                    <p class="bk-muted">{{ $location->address }}</p>
                @endif
                @if ($directions[$location->id] ?? null)
                    <p><a class="bk-link" href="{{ $directions[$location->id] }}" rel="noopener noreferrer" target="_blank">{{ __('booking.get_directions') }}</a></p>
                @endif
                @if ($row['nextDate'] !== null)
                    <p class="bk-muted">{{ __('booking.location.next_available', ['date' => \Carbon\CarbonImmutable::parse($row['nextDate'])->translatedFormat('l j F')]) }}</p>
                    <button type="submit" class="bk-button">{{ __('booking.location.choose') }}</button>
                @else
                    <p class="bk-muted">{{ __('booking.location.none') }}</p>
                    <button type="button" class="bk-button" disabled>{{ __('booking.location.choose') }}</button>
                @endif
            </form>
        @endforeach
    </div>
@endsection
