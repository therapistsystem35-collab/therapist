@extends('booking.layout')

@section('title', __('booking.location.title'))

@section('content')
    <a class="my-1 inline-flex min-h-8 items-center text-tl-blue no-underline before:me-1 before:content-['‹'] rtl:before:content-['›']" href="{{ route('booking.public.landing', ['slug' => $slug]) }}">{{ __('booking.back') }}</a>
    <h1 class="mt-2 mb-2 text-2xl leading-tight font-bold">{{ __('booking.location.title') }}</h1>

    @include('booking.partials.errors')

    <div class="grid gap-3">
        @foreach ($rows as $row)
            @php($location = $row['location'])
            <form method="post" action="{{ route('booking.public.location.choose', ['slug' => $slug]) }}" class="my-3 rounded-2xl border border-tl-line bg-white p-4 [&_p]:my-1 @if ($row['nextDate'] === null) opacity-60 @endif">
                @csrf
                <input type="hidden" name="location_id" value="{{ $location->id }}">
                <p class="text-[1.05rem]"><strong>{{ $location->name }}</strong></p>
                @if (trim((string) $location->address) !== '')
                    <p class="my-1 text-tl-muted">{{ $location->address }}</p>
                @endif
                @if ($directions[$location->id] ?? null)
                    <p><a class="text-tl-blue underline" href="{{ $directions[$location->id] }}" rel="noopener noreferrer" target="_blank">{{ __('booking.get_directions') }}</a></p>
                @endif
                @if ($row['nextDate'] !== null)
                    <p class="my-1 text-tl-muted">{{ __('booking.location.next_available', ['date' => \Carbon\CarbonImmutable::parse($row['nextDate'])->translatedFormat('l j F')]) }}</p>
                    <button type="submit" class="inline-flex min-h-12 cursor-pointer items-center justify-center rounded-xl border-2 px-5 py-2.5 font-bold no-underline border-tl-blue bg-white text-tl-blue transition-colors hover:bg-tl-blue/10 disabled:cursor-not-allowed disabled:opacity-50">{{ __('booking.location.choose') }}</button>
                @else
                    <p class="my-1 text-tl-muted">{{ __('booking.location.none') }}</p>
                    <button type="button" class="inline-flex min-h-12 cursor-pointer items-center justify-center rounded-xl border-2 px-5 py-2.5 font-bold no-underline border-tl-blue bg-white text-tl-blue transition-colors hover:bg-tl-blue/10 disabled:cursor-not-allowed disabled:opacity-50" disabled>{{ __('booking.location.choose') }}</button>
                @endif
            </form>
        @endforeach
    </div>
@endsection
