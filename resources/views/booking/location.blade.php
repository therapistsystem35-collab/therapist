@extends('booking.layout')

@section('title', __('booking.location.title'))

@section('content')
    @include('booking.partials.progress', ['title' => __('booking.location.title')])

    @include('booking.partials.errors')

    {{-- Choosing a card goes straight on. --}}
    <form method="post" action="{{ route('booking.public.location.choose', ['slug' => $slug]) }}" class="grid gap-3 sm:grid-cols-2">
        @csrf
        @foreach ($rows as $row)
            @php($location = $row['location'])
            <div class="tlb-choice flex-col gap-1 @if ($row['nextDate'] === null) cursor-not-allowed opacity-60 @endif">
                <button type="submit" name="location_id" value="{{ $location->id }}" class="tlb-choice__stretch cursor-pointer border-0 bg-transparent p-0 text-start text-[1.05rem] font-bold text-inherit disabled:cursor-not-allowed" @disabled($row['nextDate'] === null) data-location-choice>
                    <span class="inline-flex items-center gap-1.5"><x-heroicon-o-map-pin class="size-5 flex-none text-tl-blue" aria-hidden="true" />{{ $location->name }}</span>
                </button>
                @if (trim((string) $location->address) !== '')
                    <span class="text-tl-muted">{{ $location->address }}</span>
                @endif
                <span class="text-sm @if ($row['nextDate'] === null) text-tl-muted @else font-semibold text-tl-green-dark @endif">
                    @if ($row['nextDate'] !== null)
                        {{ __('booking.location.next_available', ['date' => \Carbon\CarbonImmutable::parse($row['nextDate'])->translatedFormat('l j F')]) }}
                    @else
                        {{ __('booking.location.none') }}
                    @endif
                </span>
                @if ($directions[$location->id] ?? null)
                    <a class="tlb-link relative z-10 inline-flex min-h-8 w-fit items-center text-sm font-semibold" href="{{ $directions[$location->id] }}" rel="noopener noreferrer" target="_blank">{{ __('booking.get_directions') }}</a>
                @endif
            </div>
        @endforeach
    </form>
@endsection
