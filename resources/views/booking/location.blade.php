@extends('booking.layout')

@section('title', __('booking.location.title'))

@section('content')
    @include('booking.partials.progress', ['title' => __('booking.location.title')])

    @include('booking.partials.errors')

    <form method="post" action="{{ route('booking.public.location.choose', ['slug' => $slug]) }}">
        @csrf
        <fieldset class="m-0 grid gap-3 border-0 p-0">
            <legend class="sr-only">{{ __('booking.location.title') }}</legend>
            @foreach ($rows as $row)
                @php($location = $row['location'])
                <label class="tlb-choice flex-col sm:flex-row sm:items-start">
                    <input type="radio" name="location_id" value="{{ $location->id }}" required @checked($selected === $location->id) @disabled($row['nextDate'] === null)>
                    <span class="flex min-w-0 flex-1 flex-col gap-1">
                        <span class="text-[1.05rem] font-bold">{{ $location->name }}</span>
                        @if (trim((string) $location->address) !== '')
                            <span class="text-tl-muted">{{ $location->address }}</span>
                        @endif
                        <span class="text-sm @if ($row['nextDate'] === null) text-tl-muted @else font-semibold text-tl-ok @endif">
                            @if ($row['nextDate'] !== null)
                                {{ __('booking.location.next_available', ['date' => \Carbon\CarbonImmutable::parse($row['nextDate'])->translatedFormat('l j F')]) }}
                            @else
                                {{ __('booking.location.none') }}
                            @endif
                        </span>
                        @if ($directions[$location->id] ?? null)
                            <a class="tlb-link relative z-10 w-fit text-sm font-semibold" href="{{ $directions[$location->id] }}" rel="noopener noreferrer" target="_blank">{{ __('booking.get_directions') }}</a>
                        @endif
                    </span>
                </label>
            @endforeach
        </fieldset>

        <div class="mt-6">
            <button type="submit" class="tlb-btn tlb-btn--primary">{{ __('booking.continue') }}</button>
        </div>
    </form>
@endsection
