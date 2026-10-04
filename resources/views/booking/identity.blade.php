@extends('booking.layout')

@section('title', __('booking.identity.title_new'))

@section('content')
    <a class="my-1 inline-flex min-h-8 items-center text-tl-blue no-underline before:me-1 before:content-['‹'] rtl:before:content-['›']" href="{{ route('booking.public.time', ['slug' => $slug]) }}">{{ __('booking.back') }}</a>

    @include('booking.partials.errors')

    <form method="post" action="{{ route('booking.public.identity.save', ['slug' => $slug]) }}" class="block" novalidate>
        @csrf

        @if ($type?->value === 'returning' && count($candidates) > 0)
            <h1 class="mt-2 mb-2 text-2xl leading-tight font-bold">{{ __('booking.identity.title_returning') }}</h1>
            <p class="mb-4 text-tl-muted">{{ __('booking.identity.pick_lead') }}</p>

            <fieldset class="m-0 mb-3 grid gap-2 border-0 p-0">
                @foreach ($candidates as $candidate)
                    <label class="my-1.5 flex min-h-12 items-center gap-2.5 rounded-xl border border-tl-line bg-white px-3 py-2 [&_input]:size-5 [&_input]:flex-none">
                        <input type="radio" name="choice" value="patient:{{ $candidate->patientId }}" @checked($selectedPatientId === $candidate->patientId) required>
                        <span>{{ $candidate->maskedName }}</span>
                    </label>
                @endforeach
                <label class="my-1.5 flex min-h-12 items-center gap-2.5 rounded-xl border border-tl-line bg-white px-3 py-2 [&_input]:size-5 [&_input]:flex-none">
                    <input type="radio" name="choice" value="new" @checked($selectedPatientId === null && old('full_name'))>
                    <span>{{ __('booking.identity.someone_new') }}</span>
                </label>
            </fieldset>

            <label class="mt-3 mb-1.5 block font-semibold" for="full_name">{{ __('booking.identity.name_label') }}</label>
            <input class="block min-h-12 w-full rounded-xl border border-tl-line bg-white px-3 py-2.5 text-inherit focus-visible:border-tl-blue focus-visible:outline-3 focus-visible:outline-tl-blue/35" id="full_name" name="full_name" type="text" autocomplete="name" maxlength="100" value="{{ $fullName }}">
            <p class="mt-1 mb-3 text-sm text-tl-muted">{{ __('booking.identity.name_hint') }}</p>
            <button type="submit" class="mt-3 mb-1 w-full inline-flex min-h-12 cursor-pointer items-center justify-center rounded-xl border-2 px-5 py-2.5 font-bold no-underline border-tl-blue bg-tl-blue text-white shadow-[0_8px_20px_rgba(32,127,191,0.28)] transition-colors hover:border-tl-blue-dark hover:bg-tl-blue-dark disabled:cursor-not-allowed disabled:opacity-50">{{ __('booking.continue') }}</button>
        @else
            @if ($type?->value === 'returning')
                <h1 class="mt-2 mb-2 text-2xl leading-tight font-bold">{{ __('booking.identity.title_returning') }}</h1>
                <p class="mb-4 text-tl-muted">{{ __('booking.identity.no_candidates') }}</p>
            @else
                <h1 class="mt-2 mb-2 text-2xl leading-tight font-bold">{{ __('booking.identity.title_new') }}</h1>
            @endif

            <input type="hidden" name="choice" value="new">
            <label class="mt-3 mb-1.5 block font-semibold" for="full_name">{{ __('booking.identity.name_label') }}</label>
            <input class="block min-h-12 w-full rounded-xl border border-tl-line bg-white px-3 py-2.5 text-inherit focus-visible:border-tl-blue focus-visible:outline-3 focus-visible:outline-tl-blue/35" id="full_name" name="full_name" type="text" autocomplete="name" maxlength="100" value="{{ $fullName }}" required>
            <p class="mt-1 mb-3 text-sm text-tl-muted">{{ __('booking.identity.name_hint') }}</p>
            <button type="submit" class="mt-3 mb-1 w-full inline-flex min-h-12 cursor-pointer items-center justify-center rounded-xl border-2 px-5 py-2.5 font-bold no-underline border-tl-blue bg-tl-blue text-white shadow-[0_8px_20px_rgba(32,127,191,0.28)] transition-colors hover:border-tl-blue-dark hover:bg-tl-blue-dark disabled:cursor-not-allowed disabled:opacity-50">
                {{ $type?->value === 'returning' ? __('booking.identity.continue_new') : __('booking.continue') }}
            </button>
        @endif
    </form>
@endsection
