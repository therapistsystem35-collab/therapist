@extends('booking.layout')

@section('title', __('booking.location.title'))

@section('content')
    @include('booking.partials.progress', ['title' => __('booking.location.title')])

    @include('booking.partials.errors')

    {{-- Choosing a card goes straight on. --}}
    <form method="post" action="{{ route('booking.public.location.choose', ['slug' => $slug]) }}" class="grid gap-3">
        @csrf
        @foreach ($rows as $row)
            @php($location = $row['location'])
            {{-- The button names the place; the address and the next time are read with it. --}}
            @php($described = trim((trim((string) $location->address) !== '' ? 'loc-'.$location->id.'-address ' : '').'loc-'.$location->id.'-next'))
            {{-- Back from a later step: the place picked before is marked, like the landing choice. --}}
            @php($chosen = ($selected ?? null) === (int) $location->id && $row['nextDate'] !== null)
            <div class="tlb-choice flex-col gap-1 pe-12 @if ($row['nextDate'] === null) cursor-not-allowed opacity-60 @endif" data-chosen="{{ $chosen ? 'true' : 'false' }}">
                <button type="submit" name="location_id" value="{{ $location->id }}" class="tlb-choice__stretch cursor-pointer border-0 bg-transparent p-0 text-start text-[1.05rem] font-bold text-inherit disabled:cursor-not-allowed" @disabled($row['nextDate'] === null) aria-describedby="{{ $described }}" @if ($chosen) aria-current="true" @endif data-location-choice>
                    <span class="inline-flex flex-wrap items-center gap-1.5"><x-heroicon-o-map-pin class="size-5 flex-none text-tl-blue" aria-hidden="true" />{{ $location->name }}
                        @if ($chosen)
                            <span class="sr-only">, {{ __('booking.location.chosen') }}</span>
                        @endif
                        @if ($soonestId === $location->id)
                            <span class="rounded-full bg-tl-pale-green px-2 py-0.5 text-xs font-bold text-tl-green-dark" data-soonest>{{ __('booking.location.soonest') }}</span>
                        @endif
                    </span>
                </button>
                @if ($row['nextDate'] !== null)
                    {{-- The whole card is the button: the arrow says so. --}}
                    <x-heroicon-o-chevron-right class="pointer-events-none absolute end-4 top-1/2 size-5 -translate-y-1/2 text-tl-blue rtl:rotate-180" aria-hidden="true" />
                @endif
                @if (trim((string) $location->address) !== '')
                    <span class="text-tl-muted" id="loc-{{ $location->id }}-address">{{ $location->address }}</span>
                @endif
                <span id="loc-{{ $location->id }}-next" class="text-sm @if ($row['nextDate'] === null) text-tl-muted @else font-semibold text-tl-green-dark @endif">
                    @if ($row['nextDate'] !== null)
                        {{ __('booking.location.next_available', ['when' => $row['nextText']]) }}
                    @else
                        {{ __('booking.location.none') }}
                    @endif
                </span>
                @if ($directions[$location->id] ?? null)
                    <a class="tlb-link tlb-tap relative z-10 w-fit text-sm font-semibold" href="{{ $directions[$location->id] }}" rel="noopener noreferrer" target="_blank" aria-label="{{ __('booking.get_directions_to', ['name' => $location->name]) }}">{{ __('booking.get_directions') }}</a>
                @endif
            </div>
        @endforeach
    </form>
@endsection
